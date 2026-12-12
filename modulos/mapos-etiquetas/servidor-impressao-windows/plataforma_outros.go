//go:build !windows

package main

// Fora do Windows (desenvolvimento/teste): imprimir grava os bytes
// ESC/POS em dados/saida-teste/ p/ conferência, sem fingir que
// imprimiu em papel. A bandeja não existe: o servidor roda em
// primeiro plano.

import (
	"fmt"
	"os"
	"path/filepath"
	"time"
)

func imprimirRawPlataforma(dir, impressora string, dados []byte, titulo string) error {
	pasta := filepath.Join(pastaDados(dir), "saida-teste")
	if err := os.MkdirAll(pasta, 0o755); err != nil {
		return err
	}
	nome := fmt.Sprintf("%s-%s.bin", time.Now().Format("20060102-150405"), impressora)
	return os.WriteFile(filepath.Join(pasta, nome), dados, 0o644)
}

func listarImpressorasPlataforma() ([]impressoraInfo, error) {
	return []impressoraInfo{}, nil
}

func limparFilaPlataforma(nome string) (string, error) {
	return "", fmt.Errorf("limpar fila só no Windows (este é o ambiente de teste)")
}

func definirIniciarComWindows(dir string, ativar bool) error {
	return fmt.Errorf("iniciar com o Windows só no Windows")
}

func abrirNavegador(url string) {}

func avisoPlataforma(titulo, texto string, erro bool) {
	fmt.Println(titulo+":", texto)
}

func rodarBandeja(dir string, porta int, aoSair func()) {
	fmt.Printf("Gerenciador de Impressões (teste, sem bandeja) em http://127.0.0.1:%d/\n", porta)
	select {}
}
