package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestNormalizarURL(t *testing.T) {
	casos := []struct{ entrada, esperado string }{
		{"http://clientes.exemplo.com.br/index.php/pdv_caixa?terminal=abc",
			"https://clientes.exemplo.com.br/index.php/pdv_caixa?pm_app=1&terminal=abc"},
		{"http://192.168.0.10/mapos/index.php/pdv_caixa",
			"http://192.168.0.10/mapos/index.php/pdv_caixa?pm_app=1"},
		{"http://localhost:8081/index.php/pdv_caixa?pm_app=1",
			"http://localhost:8081/index.php/pdv_caixa?pm_app=1"},
		{"clientes.exemplo.com.br/index.php/pdv_caixa",
			"https://clientes.exemplo.com.br/index.php/pdv_caixa?pm_app=1"},
	}
	for _, c := range casos {
		got, _, err := normalizarURL(c.entrada)
		if err != nil || got != c.esperado {
			t.Errorf("normalizarURL(%q) = %q, %v; esperado %q", c.entrada, got, err, c.esperado)
		}
	}
	if _, _, err := normalizarURL(""); err == nil {
		t.Error("URL vazia deveria falhar")
	}
}

func TestMascararSegredos(t *testing.T) {
	got := mascararSegredos("url=https://x/pdv_caixa?terminal=SEGREDO&pm_app=1 senha=123")
	if strings.Contains(got, "SEGREDO") || strings.Contains(got, "123") {
		t.Errorf("segredo vazou: %s", got)
	}
}

func TestSalvarPreservaDesconhecidosELogs(t *testing.T) {
	dir := t.TempDir()
	_ = os.MkdirAll(filepath.Join(dir, "dados"), 0o755)
	_ = os.WriteFile(filepath.Join(dir, "dados", "pdv-caixa.json"),
		[]byte(`{"url":"https://x/index.php/pdv_caixa","campo_futuro":{"a":1}}`), 0o644)
	cfg, bruto, _ := carregarConfig(dir)
	cfg.ImpressoraPadrao = "EPSON TM-T20"
	if err := salvarConfig(dir, cfg, bruto); err != nil {
		t.Fatal(err)
	}
	dados, _ := os.ReadFile(filepath.Join(dir, "dados", "pdv-caixa.json"))
	if !strings.Contains(string(dados), "campo_futuro") || !strings.Contains(string(dados), "EPSON TM-T20") {
		t.Errorf("json salvo perdeu campo: %s", dados)
	}
	logLocal(dir, "INFO", "primeiro terminal=SEGREDO")
	logLocal(dir, "ERRO", "segundo")
	logs := logsRecentes(dir, 10)
	if len(logs) != 2 || !strings.Contains(logs[0], "segundo") {
		t.Errorf("logs recentes fora de ordem: %v", logs)
	}
	if strings.Contains(strings.Join(logs, " "), "SEGREDO") {
		t.Errorf("token vazou no log: %v", logs)
	}
}

func TestLinhasTesteLargura(t *testing.T) {
	for _, mm := range []int{58, 80} {
		limite := 42
		if mm == 58 {
			limite = 30
		}
		for _, l := range linhasTeste("Caixa 1", "EPSON TM-T20", mm) {
			if len(l) > limite && !strings.HasPrefix(l, "Impressora:") {
				t.Errorf("bobina %d: linha longa demais %q", mm, l)
			}
		}
	}
}
