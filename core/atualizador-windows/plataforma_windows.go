//go:build windows

package main

// Parte Windows: avisos, atalho/registro via PowerShell (valores
// sempre por variável de ambiente — nunca interpolados no script),
// iniciar com o Windows (HKCU Run) e remoção agendada da pasta.
// Tudo no perfil do usuário, sem administrador.

import (
	"context"
	"fmt"
	"os"
	"os/exec"
	"strconv"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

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

// confirmar mostra Sim/Não e devolve true se Sim.
func confirmar(titulo, texto string) bool {
	user32 := syscall.NewLazyDLL("user32.dll")
	proc := user32.NewProc("MessageBoxW")
	t, _ := syscall.UTF16PtrFromString(titulo)
	m, _ := syscall.UTF16PtrFromString(texto)
	// MB_YESNO | MB_ICONQUESTION | MB_DEFBUTTON1
	ret, _, _ := proc.Call(0, uintptr(unsafe.Pointer(m)), uintptr(unsafe.Pointer(t)), 0x04|0x20)
	return ret == 6 // IDYES
}

func esconderJanela(cmd *exec.Cmd) {
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
}

func abrirNavegadorPadrao(endereco string) error {
	cmd := exec.Command("rundll32", "url.dll,FileProtocolHandler", endereco)
	esconderJanela(cmd)
	return cmd.Start()
}

func rodarPowerShell(script string, env map[string]string, limite time.Duration) (string, error) {
	ctx, cancel := context.WithTimeout(context.Background(), limite)
	defer cancel()
	cmd := exec.CommandContext(ctx, "powershell.exe", "-NoProfile", "-NonInteractive",
		"-ExecutionPolicy", "Bypass", "-Command", script)
	cmd.Env = os.Environ()
	for k, v := range env {
		cmd.Env = append(cmd.Env, k+"="+v)
	}
	esconderJanela(cmd)
	saida, err := cmd.CombinedOutput()
	texto := strings.TrimSpace(string(saida))
	if ctx.Err() == context.DeadlineExceeded {
		return texto, fmt.Errorf("PowerShell demorou mais de %s", limite)
	}
	if err != nil {
		if texto == "" {
			texto = err.Error()
		}
		return texto, fmt.Errorf("%s", texto)
	}
	return texto, nil
}

// criarAtalhoERegistro: atalho na Área de Trabalho (COM WScript.Shell)
// + HKCU\Software\Microsoft\Windows\CurrentVersion\Uninstall\PainelAtualizador.
func criarAtalhoERegistro(exe string) error {
	_, err := rodarPowerShell(
		`$ErrorActionPreference='Stop'; `+
			`$ws=New-Object -ComObject WScript.Shell; `+
			`$atalho=Join-Path ([Environment]::GetFolderPath('Desktop')) 'Painel Atualizador.lnk'; `+
			`$lnk=$ws.CreateShortcut($atalho); `+
			`$lnk.TargetPath=$env:PA_EXE; $lnk.WorkingDirectory=(Split-Path $env:PA_EXE); `+
			`$lnk.IconLocation=$env:PA_EXE+',0'; $lnk.Description='Atualizar os programas do Painel Master'; `+
			`$lnk.Save(); `+
			`$chave='HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\PainelAtualizador'; `+
			`New-Item -Path $chave -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name DisplayName -Value 'Painel Atualizador' -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name DisplayVersion -Value $env:PA_VERSAO -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name Publisher -Value 'Edgar Meireles' -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name InstallLocation -Value (Split-Path $env:PA_EXE) -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name DisplayIcon -Value $env:PA_EXE -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name UninstallString -Value ('"'+$env:PA_EXE+'" --desinstalar') -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name NoModify -Value 1 -PropertyType DWord -Force | Out-Null; `+
			`New-ItemProperty -Path $chave -Name NoRepair -Value 1 -PropertyType DWord -Force | Out-Null; `+
			`Write-Output 'OK'`,
		map[string]string{"PA_EXE": exe, "PA_VERSAO": versaoApp}, 30*time.Second)
	return err
}

func removerAtalhoERegistro() (string, error) {
	return rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; $removidos=@(); `+
			`$atalho=Join-Path ([Environment]::GetFolderPath('Desktop')) 'Painel Atualizador.lnk'; `+
			`if(Test-Path $atalho){ Remove-Item $atalho -Force; $removidos+='atalho da Area de Trabalho' }; `+
			`$chave='HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\PainelAtualizador'; `+
			`if(Test-Path $chave){ Remove-Item $chave -Recurse -Force; $removidos+='entrada de desinstalacao' }; `+
			`if($removidos.Count){ $removidos -join ', ' } else { 'nenhum atalho/registro encontrado' }`,
		nil, 30*time.Second)
}

// definirIniciarComWindows liga/desliga HKCU\...\Run.
func definirIniciarComWindows(ligar bool, exe string) error {
	if ligar {
		_, err := rodarPowerShell(
			`$ErrorActionPreference='Stop'; `+
				`New-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' `+
				`-Name 'Painel Atualizador' -Value ('"'+$env:PA_EXE+'" --iniciar') -Force | Out-Null; Write-Output 'OK'`,
			map[string]string{"PA_EXE": exe}, 30*time.Second)
		return err
	}
	_, err := rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; `+
			`Remove-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run' `+
			`-Name 'Painel Atualizador'; Write-Output 'OK'`,
		nil, 30*time.Second)
	return err
}

// agendarRemocaoPastaInstalada apaga, após este processo fechar, os
// itens CONHECIDOS da pasta instalada, preservando só logs/.
// Guardas: só roda com o marcador .instalado presente.
func agendarRemocaoPastaInstalada(dir string) error {
	if _, err := os.Stat(dir + `\` + ".instalado"); err != nil {
		return fmt.Errorf("pasta sem marcador de instalação — não vou apagar")
	}
	script := `$ErrorActionPreference='SilentlyContinue'; ` +
		`for($i=0;$i -lt 60;$i++){ if(-not (Get-Process -Id ([int]$env:PA_PID) -ErrorAction SilentlyContinue)){ break }; Start-Sleep -Seconds 1 }; ` +
		`Start-Sleep -Seconds 1; ` +
		`foreach($nome in @('Painel-Atualizador.exe','Painel-Atualizador.exe.old','Painel-Atualizador.exe.novo','config.json','config.json.tmp','instancia.json','ultima-verificacao.json','ultimo-resultado.json','.instalado')){ ` +
		`Remove-Item (Join-Path $env:PA_DIR $nome) -Force }; ` +
		`Remove-Item (Join-Path $env:PA_DIR 'perfil') -Recurse -Force`
	cmd := exec.Command("powershell.exe", "-NoProfile", "-NonInteractive",
		"-ExecutionPolicy", "Bypass", "-WindowStyle", "Hidden", "-Command", script)
	cmd.Env = append(os.Environ(), "PA_DIR="+dir, "PA_PID="+strconv.Itoa(os.Getpid()))
	esconderJanela(cmd)
	return cmd.Start()
}
