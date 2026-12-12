//go:build !windows

package main

// Fora do Windows (testes/CI): avisos no stderr, sem atalho/registro.

import (
	"fmt"
	"os"
	"os/exec"
)

func messageBox(titulo, texto string, erro bool) {
	fmt.Fprintf(os.Stderr, "%s: %s\n", titulo, texto)
}

func confirmar(titulo, texto string) bool { return false }

func esconderJanela(cmd *exec.Cmd) {}

func abrirNavegadorPadrao(endereco string) error {
	return fmt.Errorf("abrir navegador padrão só no Windows")
}

func criarAtalhoERegistro(exe string) error {
	return fmt.Errorf("atalho/registro só existem no Windows")
}

func removerAtalhoERegistro() (string, error) {
	return "", fmt.Errorf("atalho/registro só existem no Windows")
}

func definirIniciarComWindows(ligar bool, exe string) error {
	return fmt.Errorf("iniciar com o Windows só existe no Windows")
}

func agendarRemocaoPastaInstalada(dir string) error {
	return fmt.Errorf("remoção agendada só existe no Windows")
}
