//go:build !windows

package main

import (
	"fmt"
	"os"
	"os/exec"
)

// Fora do Windows (testes/CI): aviso vai para stderr.
func messageBox(titulo, texto string, erro bool) {
	fmt.Fprintf(os.Stderr, "%s: %s\n", titulo, texto)
}

func esconderJanela(cmd *exec.Cmd) {}

// Fora do Windows não há atalho/registro/fila do Windows p/
// desfazer: erro honesto (o restante da desinstalação — perfil e
// dados locais — continua funcionando e testável).
func removerAtalhosEIniciarWindows() (string, error) {
	return "", fmt.Errorf("atalhos/iniciar com o Windows só existem no Windows")
}

func restaurarGerenciarImpressoraPadraoWindows() error {
	return fmt.Errorf("impressora padrão forçada só existe no Windows")
}

func limparFilaImpressoraWindows(nome string) (string, error) {
	return "", fmt.Errorf("fila de impressão do Windows só pode ser limpa no Windows")
}

func agendarRemocaoArquivosAppWindows(dir string, preservarLogs bool) error {
	return fmt.Errorf("remoção agendada do .exe só existe no Windows")
}
