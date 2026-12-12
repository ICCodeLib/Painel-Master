//go:build windows

package main

// Windows: impressão RAW direto no spool (winspool.drv, sem driver
// de página nem confirmação), lista/fila via PowerShell com valores
// por variável de ambiente (nome de impressora nunca interpolado),
// ícone na bandeja ao lado do relógio (Shell_NotifyIcon) com menu
// Configurações / Teste / Limpar fila / Sair.

import (
	"context"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

func rodarPowerShell(script string, env map[string]string, limite time.Duration) (string, error) {
	ctx, cancelar := context.WithTimeout(context.Background(), limite)
	defer cancelar()
	cmd := exec.CommandContext(ctx, "powershell.exe", "-NoProfile", "-NonInteractive",
		"-ExecutionPolicy", "Bypass", "-Command", script)
	cmd.Env = os.Environ()
	for k, v := range env {
		cmd.Env = append(cmd.Env, k+"="+v)
	}
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	saida, err := cmd.CombinedOutput()
	texto := strings.TrimSpace(string(saida))
	if err != nil {
		if texto != "" {
			return texto, fmt.Errorf("%s", texto)
		}
		return texto, err
	}
	return texto, nil
}

func listarImpressorasPlataforma() ([]impressoraInfo, error) {
	saida, err := rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; `+
			`Get-CimInstance Win32_Printer | Sort-Object Name | ForEach-Object { `+
			`$_.Name + '|' + $(if($_.Default){'1'}else{'0'}) + '|' + $(if($_.WorkOffline){'1'}else{'0'}) }`,
		nil, 30*time.Second)
	if err != nil && saida == "" {
		return nil, fmt.Errorf("não listou as impressoras do Windows: %v", err)
	}
	var lista []impressoraInfo
	for _, linha := range strings.Split(saida, "\n") {
		partes := strings.Split(strings.TrimSpace(linha), "|")
		if len(partes) != 3 || partes[0] == "" {
			continue
		}
		lista = append(lista, impressoraInfo{Nome: partes[0], Padrao: partes[1] == "1", Offline: partes[2] == "1"})
	}
	return lista, nil
}

// limparFilaPlataforma exclui trabalhos pendentes da impressora
// (vazia = padrão). Sem admin só saem os do próprio usuário; o
// resumo diz quantos sobraram — nunca finge que limpou.
func limparFilaPlataforma(nome string) (string, error) {
	saida, err := rodarPowerShell(
		`$ErrorActionPreference='Stop'; $nome=$env:PM_IMPRESSORA; `+
			`if(-not $nome){ $padrao=Get-CimInstance Win32_Printer | Where-Object { $_.Default } | Select-Object -First 1; `+
			`if($padrao){ $nome=$padrao.Name } }; `+
			`if(-not $nome){ throw 'nenhuma impressora escolhida nem padrão no Windows' }; `+
			`$antes=@(Get-PrintJob -PrinterName $nome -ErrorAction SilentlyContinue).Count; `+
			`Get-PrintJob -PrinterName $nome -ErrorAction SilentlyContinue | Remove-PrintJob -ErrorAction SilentlyContinue; `+
			`Start-Sleep -Milliseconds 800; `+
			`$depois=@(Get-PrintJob -PrinterName $nome -ErrorAction SilentlyContinue).Count; `+
			`Write-Output ($nome+'|'+$antes+'|'+$depois)`,
		map[string]string{"PM_IMPRESSORA": nome}, 60*time.Second)
	if err != nil {
		return "", fmt.Errorf("não limpou a fila: %v", err)
	}
	partes := strings.Split(strings.TrimSpace(saida), "|")
	if len(partes) != 3 {
		return "Fila de impressão limpa: " + saida, nil
	}
	antes, _ := strconv.Atoi(partes[1])
	depois, _ := strconv.Atoi(partes[2])
	if depois > 0 {
		return fmt.Sprintf("Fila de %q: %d removido(s), mas %d continua(m) pendente(s) — trabalho de outro usuário/sistema exige administrador do Windows.", partes[0], antes-depois, depois), nil
	}
	if antes == 0 {
		return fmt.Sprintf("Fila de %q já estava vazia.", partes[0]), nil
	}
	return fmt.Sprintf("Fila de %q excluída: %d trabalho(s) removido(s).", partes[0], antes), nil
}

// imprimirRawPlataforma manda os bytes ESC/POS direto p/ a
// impressora (datatype RAW): sem diálogo, sem confirmação.
func imprimirRawPlataforma(dir, impressora string, dados []byte, titulo string) error {
	winspool := syscall.NewLazyDLL("winspool.drv")
	openPrinter := winspool.NewProc("OpenPrinterW")
	closePrinter := winspool.NewProc("ClosePrinter")
	startDoc := winspool.NewProc("StartDocPrinterW")
	endDoc := winspool.NewProc("EndDocPrinter")
	startPage := winspool.NewProc("StartPagePrinter")
	endPage := winspool.NewProc("EndPagePrinter")
	writePrinter := winspool.NewProc("WritePrinter")

	nomePtr, err := syscall.UTF16PtrFromString(impressora)
	if err != nil {
		return err
	}
	var handle uintptr
	ret, _, erroSys := openPrinter.Call(uintptr(unsafe.Pointer(nomePtr)),
		uintptr(unsafe.Pointer(&handle)), 0)
	if ret == 0 {
		return fmt.Errorf("OpenPrinter falhou (%v) — confira se a impressora existe e está ligada", erroSys)
	}
	defer closePrinter.Call(handle)

	tituloPtr, _ := syscall.UTF16PtrFromString(titulo)
	tipoPtr, _ := syscall.UTF16PtrFromString("RAW")
	docInfo := struct {
		DocName    *uint16
		OutputFile *uint16
		Datatype   *uint16
	}{tituloPtr, nil, tipoPtr}
	ret, _, erroSys = startDoc.Call(handle, 1, uintptr(unsafe.Pointer(&docInfo)))
	if ret == 0 {
		return fmt.Errorf("StartDocPrinter falhou (%v)", erroSys)
	}
	defer endDoc.Call(handle)
	if ret, _, _ := startPage.Call(handle); ret == 0 {
		return fmt.Errorf("StartPagePrinter falhou")
	}
	restante := dados
	for len(restante) > 0 {
		var escritos uint32
		ret, _, erroSys = writePrinter.Call(handle,
			uintptr(unsafe.Pointer(&restante[0])),
			uintptr(len(restante)), uintptr(unsafe.Pointer(&escritos)))
		if ret == 0 || escritos == 0 {
			endPage.Call(handle)
			return fmt.Errorf("WritePrinter falhou (%v)", erroSys)
		}
		restante = restante[escritos:]
	}
	endPage.Call(handle)
	return nil
}

func definirIniciarComWindows(dir string, ativar bool) error {
	exe, _ := os.Executable()
	if ativar {
		_, err := rodarPowerShell(
			`$run='HKCU:\Software\Microsoft\Windows\CurrentVersion\Run'; `+
				`Set-ItemProperty -Path $run -Name 'PM Impressao' -Value ('"' + $env:PM_EXE + '"'); Write-Output 'OK'`,
			map[string]string{"PM_EXE": exe}, 30*time.Second)
		return err
	}
	_, err := rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; `+
			`Remove-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' -Name 'PM Impressao'; Write-Output 'OK'`,
		nil, 30*time.Second)
	return err
}

func abrirNavegador(url string) {
	cmd := exec.Command("rundll32", "url.dll,FileProtocolHandler", url)
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	_ = cmd.Start()
}

func avisoPlataforma(titulo, texto string, erro bool) {
	user32 := syscall.NewLazyDLL("user32.dll")
	proc := user32.NewProc("MessageBoxW")
	t, _ := syscall.UTF16PtrFromString(titulo)
	m, _ := syscall.UTF16PtrFromString(texto)
	icone := uintptr(0x40)
	if erro {
		icone = 0x10
	}
	proc.Call(0, uintptr(unsafe.Pointer(m)), uintptr(unsafe.Pointer(t)), icone)
}

// ------------------------------------------------------------------
// Bandeja (ícone ao lado do relógio)
// ------------------------------------------------------------------

const (
	wmAppBandeja    = 0x8000 + 1 // WM_APP+1
	wmLButtonDblClk = 0x0203
	wmRButtonUp     = 0x0205
	wmCommand       = 0x0111
	wmDestroy       = 0x0002
	cmdConfig       = 1001
	cmdTeste        = 1002
	cmdLimparFila   = 1003
	cmdSair         = 1004
)

type notifyIconData struct {
	CbSize           uint32
	HWnd             uintptr
	UID              uint32
	UFlags           uint32
	UCallbackMessage uint32
	HIcon            uintptr
	SzTip            [128]uint16
	DwState          uint32
	DwStateMask      uint32
	SzInfo           [256]uint16
	UTimeoutVersion  uint32
	SzInfoTitle      [64]uint16
	DwInfoFlags      uint32
	GuidItem         [16]byte
	HBalloonIcon     uintptr
}

var bandejaDir string
var bandejaPorta int
var bandejaAoSair func()
var bandejaIcone notifyIconData

func rodarBandeja(dir string, porta int, aoSair func()) {
	bandejaDir, bandejaPorta, bandejaAoSair = dir, porta, aoSair
	user32 := syscall.NewLazyDLL("user32.dll")
	kernel32 := syscall.NewLazyDLL("kernel32.dll")
	shell32 := syscall.NewLazyDLL("shell32.dll")

	hInstance, _, _ := kernel32.NewProc("GetModuleHandleW").Call(0)
	classeNome, _ := syscall.UTF16PtrFromString("PMImpressaoBandeja")
	wndProc := syscall.NewCallback(procBandeja)
	// WNDCLASSEXW
	classe := struct {
		CbSize        uint32
		Style         uint32
		LpfnWndProc   uintptr
		CbClsExtra    int32
		CbWndExtra    int32
		HInstance     uintptr
		HIcon         uintptr
		HCursor       uintptr
		HbrBackground uintptr
		LpszMenuName  *uint16
		LpszClassName *uint16
		HIconSm       uintptr
	}{LpfnWndProc: wndProc, HInstance: hInstance, LpszClassName: classeNome}
	classe.CbSize = uint32(unsafe.Sizeof(classe))
	user32.NewProc("RegisterClassExW").Call(uintptr(unsafe.Pointer(&classe)))

	titulo, _ := syscall.UTF16PtrFromString("Gerenciador de Impressões")
	hwnd, _, _ := user32.NewProc("CreateWindowExW").Call(
		0, uintptr(unsafe.Pointer(classeNome)), uintptr(unsafe.Pointer(titulo)),
		0, 0, 0, 0, 0, uintptr(^uintptr(2)), 0, hInstance, 0) // HWND_MESSAGE
	if hwnd == 0 {
		// Sem janela de bandeja o servidor continua de pé.
		select {}
	}

	// Ícone do próprio .exe; reserva: ícone padrão do Windows.
	exe, _ := os.Executable()
	exePtr, _ := syscall.UTF16PtrFromString(exe)
	hIcon, _, _ := shell32.NewProc("ExtractIconW").Call(hInstance, uintptr(unsafe.Pointer(exePtr)), 0)
	if hIcon <= 1 {
		hIcon, _, _ = user32.NewProc("LoadIconW").Call(0, 32512) // IDI_APPLICATION
	}
	bandejaIcone = notifyIconData{
		HWnd: hwnd, UID: 1,
		UFlags:           0x1 | 0x2 | 0x4, // MESSAGE|ICON|TIP
		UCallbackMessage: wmAppBandeja,
		HIcon:            hIcon,
	}
	bandejaIcone.CbSize = uint32(unsafe.Sizeof(bandejaIcone))
	dica := "Gerenciador de Impressões — Painel Master"
	for i, r := range dica {
		if i >= 127 {
			break
		}
		bandejaIcone.SzTip[i] = uint16(r)
	}
	shell32.NewProc("Shell_NotifyIconW").Call(0, uintptr(unsafe.Pointer(&bandejaIcone))) // NIM_ADD

	// Laço de mensagens (bloqueia até Sair).
	var msg struct {
		HWnd    uintptr
		Message uint32
		WParam  uintptr
		LParam  uintptr
		Time    uint32
		Pt      struct{ X, Y int32 }
	}
	getMessage := user32.NewProc("GetMessageW")
	translate := user32.NewProc("TranslateMessage")
	dispatch := user32.NewProc("DispatchMessageW")
	for {
		ret, _, _ := getMessage.Call(uintptr(unsafe.Pointer(&msg)), 0, 0, 0)
		if int32(ret) <= 0 {
			break
		}
		translate.Call(uintptr(unsafe.Pointer(&msg)))
		dispatch.Call(uintptr(unsafe.Pointer(&msg)))
	}
	shell32.NewProc("Shell_NotifyIconW").Call(2, uintptr(unsafe.Pointer(&bandejaIcone))) // NIM_DELETE
	if bandejaAoSair != nil {
		bandejaAoSair()
	}
	_ = filepath.Dir // (mantém import se o menu mudar)
}

func procBandeja(hwnd uintptr, mensagem uint32, wParam, lParam uintptr) uintptr {
	user32 := syscall.NewLazyDLL("user32.dll")
	switch mensagem {
	case wmAppBandeja:
		if lParam == wmLButtonDblClk {
			abrirNavegador(fmt.Sprintf("http://127.0.0.1:%d/", bandejaPorta))
		} else if lParam == wmRButtonUp {
			menu, _, _ := user32.NewProc("CreatePopupMenu").Call()
			adicionar := func(id uintptr, texto string) {
				t, _ := syscall.UTF16PtrFromString(texto)
				user32.NewProc("AppendMenuW").Call(menu, 0, id, uintptr(unsafe.Pointer(t)))
			}
			adicionar(cmdConfig, "Configurações de impressão…")
			adicionar(cmdTeste, "Imprimir página de teste")
			adicionar(cmdLimparFila, "Excluir fila de impressão (padrão)")
			adicionar(cmdSair, "Sair")
			var ponto struct{ X, Y int32 }
			user32.NewProc("GetCursorPos").Call(uintptr(unsafe.Pointer(&ponto)))
			user32.NewProc("SetForegroundWindow").Call(hwnd)
			user32.NewProc("TrackPopupMenu").Call(menu, 0x0002, uintptr(ponto.X), uintptr(ponto.Y), 0, hwnd, 0)
			user32.NewProc("DestroyMenu").Call(menu)
		}
		return 0
	case wmCommand:
		switch wParam & 0xFFFF {
		case cmdConfig:
			abrirNavegador(fmt.Sprintf("http://127.0.0.1:%d/", bandejaPorta))
		case cmdTeste:
			go func() {
				serv := &servidor{dir: bandejaDir, fila: abrirFila(bandejaDir)}
				_, err := serv.executar(pedidoImpressao{
					Situacao: "padrao", Tipo: "teste", Origem: "bandeja",
					Linhas: []Linha{{Texto: "Painel Master — teste", Estilo: "titulo"},
						{Texto: time.Now().Format("02/01/2006 15:04:05")}},
				})
				if err != nil {
					avisoPlataforma("Gerenciador de Impressões", err.Error(), true)
				}
			}()
		case cmdLimparFila:
			go func() {
				cfg := carregarConfig(bandejaDir)
				sitCfg, _ := cfg.situacaoConfig("padrao")
				lista, _ := listarImpressorasPlataforma()
				nome, _ := resolverImpressora(sitCfg, lista)
				msg, err := limparFilaPlataforma(nome)
				if err != nil {
					avisoPlataforma("Gerenciador de Impressões", err.Error(), true)
				} else {
					avisoPlataforma("Gerenciador de Impressões", msg, false)
				}
			}()
		case cmdSair:
			user32.NewProc("PostQuitMessage").Call(0)
		}
		return 0
	case wmDestroy:
		user32.NewProc("PostQuitMessage").Call(0)
		return 0
	}
	ret, _, _ := user32.NewProc("DefWindowProcW").Call(hwnd, uintptr(mensagem), wParam, lParam)
	return ret
}
