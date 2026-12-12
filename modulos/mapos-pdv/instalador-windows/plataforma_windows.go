//go:build windows

package main

import (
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

// messageBox mostra aviso visível (o .exe é GUI, sem console).
func messageBox(titulo, texto string, erro bool) {
	user32 := syscall.NewLazyDLL("user32.dll")
	proc := user32.NewProc("MessageBoxW")
	t, _ := syscall.UTF16PtrFromString(titulo)
	m, _ := syscall.UTF16PtrFromString(texto)
	icone := uintptr(0x40) // MB_ICONINFORMATION
	if erro {
		icone = 0x10 // MB_ICONERROR
	}
	proc.Call(0, uintptr(unsafe.Pointer(m)), uintptr(unsafe.Pointer(t)), icone)
}

func esconderJanela(cmd *exec.Cmd) {
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
}

// ------------------------------------------------------------------
// Desinstalar / fila de impressão (Windows, sem admin: só perfil do
// usuário). Valores sempre por variável de ambiente — nunca
// interpolados no script (nome de impressora não injeta comando).
// ------------------------------------------------------------------

// removerAtalhosEIniciarWindows apaga os atalhos da Área de
// Trabalho e o de iniciar com o Windows (pasta Inicializar) e,
// por defesa, um eventual valor "PDV Caixa" em HKCU\...\Run.
func removerAtalhosEIniciarWindows() (string, error) {
	saida, err := rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; $removidos=@(); `+
			`foreach($nome in @('PDV Caixa.lnk','PDV Caixa - Configuracoes.lnk')){ `+
			`$p=Join-Path ([Environment]::GetFolderPath('Desktop')) $nome; `+
			`if(Test-Path $p){ Remove-Item $p -Force; $removidos+=$nome } }; `+
			`$startup=Join-Path ([Environment]::GetFolderPath('Startup')) 'PDV Caixa.lnk'; `+
			`if(Test-Path $startup){ Remove-Item $startup -Force; $removidos+='iniciar com o Windows' }; `+
			`$run='HKCU:\Software\Microsoft\Windows\CurrentVersion\Run'; `+
			`if((Get-ItemProperty -Path $run -Name 'PDV Caixa' -ErrorAction SilentlyContinue)){ `+
			`Remove-ItemProperty -Path $run -Name 'PDV Caixa'; $removidos+='registro de inicializacao' }; `+
			`if($removidos.Count){ 'Removidos: '+($removidos -join ', ')+'.' } else { 'Nenhum atalho do PDV encontrado (Area de Trabalho/inicializar).' }`,
		nil, 30*time.Second)
	if err != nil {
		return "", err
	}
	return saida, nil
}

// restaurarGerenciarImpressoraPadraoWindows remove o
// LegacyDefaultPrinterMode que a instalação gravou p/ fixar a
// impressora do caixa: o Windows volta a gerenciar a padrão.
func restaurarGerenciarImpressoraPadraoWindows() error {
	_, err := rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; `+
			`Remove-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows NT\CurrentVersion\Windows' `+
			`-Name LegacyDefaultPrinterMode; Write-Output 'OK'`,
		nil, 30*time.Second)
	return err
}

// limparFilaImpressoraWindows exclui os trabalhos pendentes da
// impressora (vazia = padrão do Windows). Sem admin só saem os
// trabalhos do próprio usuário; se sobrar algum, o resumo diz
// quantos e que pode exigir administrador — nunca finge que limpou.
func limparFilaImpressoraWindows(nome string) (string, error) {
	saida, err := rodarPowerShell(
		`$ErrorActionPreference='Stop'; $nome=$env:PDV_IMPRESSORA; `+
			`if(-not $nome){ $padrao=Get-CimInstance Win32_Printer | Where-Object { $_.Default } | Select-Object -First 1; `+
			`if($padrao){ $nome=$padrao.Name } }; `+
			`if(-not $nome){ throw 'nenhuma impressora escolhida nem padrao no Windows' }; `+
			`$antes=@(Get-PrintJob -PrinterName $nome -ErrorAction SilentlyContinue).Count; `+
			`Get-PrintJob -PrinterName $nome -ErrorAction SilentlyContinue | Remove-PrintJob -ErrorAction SilentlyContinue; `+
			`Start-Sleep -Milliseconds 800; `+
			`$depois=@(Get-PrintJob -PrinterName $nome -ErrorAction SilentlyContinue).Count; `+
			`Write-Output ($nome+'|'+$antes+'|'+$depois)`,
		map[string]string{"PDV_IMPRESSORA": nome}, 60*time.Second)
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
		return fmt.Sprintf("Fila de %q: %d trabalho(s) removido(s), mas %d continua(m) pendente(s) — trabalho de outro usuário/sistema exige administrador do Windows (Configurações → Impressoras → fila, ou reiniciar o serviço Spooler como admin).",
			partes[0], antes-depois, depois), nil
	}
	if antes == 0 {
		return fmt.Sprintf("Fila de %q já estava vazia (nenhum trabalho pendente).", partes[0]), nil
	}
	return fmt.Sprintf("Fila de impressão de %q excluída: %d trabalho(s) pendente(s) removido(s).", partes[0], antes), nil
}

// agendarRemocaoArquivosAppWindows agenda (processo destacado) a
// remoção dos arquivos CONHECIDOS do app logo após este processo
// fechar — o .exe em execução não se apaga. Guardas: só roda se a
// pasta tiver dados/pdv-caixa.json ou dados/.instalado (pasta do
// PDV de verdade) e só apaga PDV-Caixa.exe + itens conhecidos de
// dados/ (preservando dados/logs se pedido); nunca a pasta toda.
func agendarRemocaoArquivosAppWindows(dir string, preservarLogs bool) error {
	if _, err := os.Stat(filepath.Join(dir, "dados", "pdv-caixa.json")); err != nil {
		if _, err2 := os.Stat(filepath.Join(dir, "dados", ".instalado")); err2 != nil {
			return fmt.Errorf("pasta sem dados/pdv-caixa.json nem marcador de instalação — não é a pasta do PDV")
		}
	}
	exe, _ := os.Executable()
	preservar := "0"
	if preservarLogs {
		preservar = "1"
	}
	script := `$ErrorActionPreference='SilentlyContinue'; ` +
		`for($i=0;$i -lt 60;$i++){ if(-not (Get-Process -Id ([int]$env:PDV_PID) -ErrorAction SilentlyContinue)){ break }; Start-Sleep -Seconds 1 }; ` +
		`Start-Sleep -Seconds 1; ` +
		`Remove-Item (Join-Path $env:PDV_DIR 'PDV-Caixa.exe') -Force; ` +
		`foreach($nome in @('Configuracoes-Locais.bat','Diagnostico.bat','Instalar-PDV.bat','PDV-Caixa.bat','Teste-Impressao.bat','Desinstalar-PDV.bat','Limpar-Fila-Impressao.bat','configuracoes-locais.html','instalar.ps1','pdv-caixa.ico','pdv-caixa.json','.instalado','.reparar-login-pendente')){ ` +
		`Remove-Item (Join-Path (Join-Path $env:PDV_DIR 'dados') $nome) -Force }; ` +
		`if($env:PDV_PRESERVAR_LOGS -ne '1'){ Remove-Item (Join-Path (Join-Path $env:PDV_DIR 'dados') 'logs') -Recurse -Force }; ` +
		`$dados=Join-Path $env:PDV_DIR 'dados'; ` +
		`if((Test-Path $dados) -and -not (Get-ChildItem $dados -Force)){ Remove-Item $dados -Force }`
	cmd := exec.Command("powershell.exe", "-NoProfile", "-NonInteractive",
		"-ExecutionPolicy", "Bypass", "-WindowStyle", "Hidden", "-Command", script)
	cmd.Env = append(os.Environ(),
		"PDV_DIR="+dir, "PDV_PID="+strconv.Itoa(os.Getpid()),
		"PDV_PRESERVAR_LOGS="+preservar, "PDV_EXE="+exe)
	esconderJanela(cmd)
	return cmd.Start()
}
