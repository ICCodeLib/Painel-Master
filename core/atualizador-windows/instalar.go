package main

// Autoinstalação (sem administrador, tudo no perfil do usuário):
//   --instalar    copia p/ %LOCALAPPDATA%\PainelAtualizador, cria
//                 atalho na Área de Trabalho e entrada de
//                 desinstalação (HKCU\...\Uninstall\PainelAtualizador)
//   --desinstalar remove atalho, iniciar-com-Windows, entrada de
//                 desinstalação e a pasta instalada — EXCETO a
//                 pasta logs/ (fica p/ diagnóstico; o config.json,
//                 com o token, é apagado junto).
// Iniciar com o Windows: HKCU\...\Run "Painel Atualizador".

import (
	"fmt"
	"os"
	"path/filepath"
	"strings"
)

// pastaInstalacao: %LOCALAPPDATA%\PainelAtualizador (mesma pasta dos dados).
func pastaInstalacao() string {
	base := os.Getenv("LOCALAPPDATA")
	if base == "" {
		base, _ = os.UserCacheDir()
	}
	return filepath.Join(base, pastaDados)
}

func caminhoExeAtual() string {
	exe, err := os.Executable()
	if err != nil {
		return nomeExe
	}
	if resolvido, err := filepath.EvalSymlinks(exe); err == nil {
		exe = resolvido
	}
	return exe
}

func mesmoCaminho(a, b string) bool {
	return strings.EqualFold(filepath.Clean(a), filepath.Clean(b))
}

// instalado: este .exe já está na pasta de instalação?
func (a *app) instalado() bool {
	return mesmoCaminho(a.dirExe, pastaInstalacao())
}

// instalar copia o .exe p/ a pasta de instalação e registra
// atalho + desinstalação. Devolve resumo curto.
func (a *app) instalar() (string, error) {
	destinoDir := pastaInstalacao()
	destino := filepath.Join(destinoDir, nomeExe)
	if err := os.MkdirAll(destinoDir, 0o755); err != nil {
		return "", fmt.Errorf("não consegui criar a pasta de instalação: %v", err)
	}
	atual := caminhoExeAtual()
	if !mesmoCaminho(atual, destino) {
		// Troca segura mesmo se a cópia instalada estiver em uso.
		temporario := destino + ".novo"
		if err := copiarArquivo(atual, temporario); err != nil {
			return "", fmt.Errorf("não consegui copiar o programa: %v", err)
		}
		if err := trocarArquivo(temporario, destino); err != nil {
			_ = os.Remove(temporario)
			return "", err
		}
	}
	_ = os.WriteFile(filepath.Join(destinoDir, ".instalado"),
		[]byte(nomeApp+" "+versaoApp+"\n"), 0o644)
	resumo := "Instalado em " + destinoDir + "."
	if err := criarAtalhoERegistro(destino); err != nil {
		resumo += " (Atalho/registro não criados: " + err.Error() + ")"
		a.log("AVISO", "instalar: atalho/registro falhou: "+err.Error())
	} else {
		resumo += " Atalho criado na Área de Trabalho."
	}
	if a.config().IniciarComWindows {
		_ = definirIniciarComWindows(true, destino)
	}
	a.log("INFO", "instalado em "+destinoDir)
	return resumo, nil
}

// desinstalar desfaz a instalação. A pasta instalada é apagada por
// processo destacado após este fechar (o .exe em execução não se
// apaga), preservando só logs/. Config/token vão junto.
func (a *app) desinstalar() (string, error) {
	var feitos []string
	if resumo, err := removerAtalhoERegistro(); err == nil && resumo != "" {
		feitos = append(feitos, resumo)
	} else if err != nil {
		a.log("AVISO", "desinstalar: atalho/registro: "+err.Error())
	}
	if err := definirIniciarComWindows(false, ""); err != nil {
		a.log("AVISO", "desinstalar: iniciar com Windows: "+err.Error())
	}
	destinoDir := pastaInstalacao()
	if _, err := os.Stat(filepath.Join(destinoDir, ".instalado")); err == nil {
		if err := agendarRemocaoPastaInstalada(destinoDir); err != nil {
			return "", fmt.Errorf("não consegui agendar a remoção da pasta: %v", err)
		}
		feitos = append(feitos, "pasta do programa será apagada ao fechar (só os logs ficam)")
	} else {
		feitos = append(feitos, "pasta de instalação não encontrada (nada p/ apagar)")
	}
	a.log("INFO", "desinstalação pedida: "+strings.Join(feitos, "; "))
	return "Desinstalado: " + strings.Join(feitos, "; ") + ".", nil
}
