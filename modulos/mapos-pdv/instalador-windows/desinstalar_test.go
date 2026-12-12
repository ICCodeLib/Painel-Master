package main

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

// Monta pasta do app + perfil falsos e desinstala preservando fila
// offline/logs: config sai, logs ficam, IndexedDB/Local Storage
// ficam, cache/perfil-config saem. Fora do Windows, atalhos/
// impressora/fila viram aviso honesto (nunca sucesso fingido).
func TestDesinstalarPreservandoFilaLogs(t *testing.T) {
	dir := t.TempDir()
	local := t.TempDir()
	t.Setenv("LOCALAPPDATA", local)
	_ = os.MkdirAll(filepath.Join(dir, "dados", "logs"), 0o755)
	_ = os.WriteFile(filepath.Join(dir, "dados", "pdv-caixa.json"),
		[]byte(`{"url":"https://exemplo.invalid/index.php/pdv_caixa","iniciar_com_windows":true}`), 0o644)
	_ = os.WriteFile(filepath.Join(dir, "dados", ".instalado"), []byte("x"), 0o644)
	_ = os.WriteFile(filepath.Join(dir, "dados", "logs", "pdv-caixa.log"), []byte("log\n"), 0o644)
	perfil := pastaPerfil("perfil")
	for _, rel := range []string{
		filepath.Join("Default", "IndexedDB", "fila.leveldb"),
		filepath.Join("Default", "Local Storage", "leveldb"),
		filepath.Join("Default", "Cache"),
	} {
		_ = os.MkdirAll(filepath.Join(perfil, rel), 0o755)
	}
	_ = os.MkdirAll(pastaPerfil("perfil-config"), 0o755)

	feitos, avisos := desinstalar(dir, opcoesDesinstalar{
		PreservarFilaLogs: true, ApagarPerfil: true, ApagarDados: true,
		RestaurarImpressora: true, LimparFila: true,
	})
	if len(feitos) == 0 {
		t.Fatalf("nada feito: avisos=%v", avisos)
	}
	if _, err := os.Stat(filepath.Join(dir, "dados", "pdv-caixa.json")); !os.IsNotExist(err) {
		t.Errorf("config deveria ter sido apagada")
	}
	if _, err := os.Stat(filepath.Join(dir, "dados", "logs", "pdv-caixa.log")); err != nil {
		t.Errorf("logs deveriam ser preservados: %v", err)
	}
	if _, err := os.Stat(filepath.Join(perfil, "Default", "IndexedDB")); err != nil {
		t.Errorf("fila offline (IndexedDB) deveria ser preservada: %v", err)
	}
	if _, err := os.Stat(filepath.Join(perfil, "Default", "Local Storage")); err != nil {
		t.Errorf("Local Storage deveria ser preservado: %v", err)
	}
	if _, err := os.Stat(filepath.Join(perfil, "Default", "Cache")); !os.IsNotExist(err) {
		t.Errorf("cache do perfil deveria ter sido apagado")
	}
	if _, err := os.Stat(pastaPerfil("perfil-config")); !os.IsNotExist(err) {
		t.Errorf("perfil-config deveria ter sido apagado")
	}
	// Sem Windows (CI), passos do sistema são aviso, não sucesso.
	junto := strings.Join(append(feitos, avisos...), "\n")
	if !strings.Contains(junto, "preservando a fila offline") {
		t.Errorf("resultado deveria declarar a preservação: %s", junto)
	}
}

// Sem preservar: perfil e logs saem inteiros.
func TestDesinstalarSemPreservar(t *testing.T) {
	dir := t.TempDir()
	local := t.TempDir()
	t.Setenv("LOCALAPPDATA", local)
	_ = os.MkdirAll(filepath.Join(dir, "dados", "logs"), 0o755)
	_ = os.WriteFile(filepath.Join(dir, "dados", "pdv-caixa.json"), []byte(`{}`), 0o644)
	_ = os.MkdirAll(filepath.Join(pastaPerfil("perfil"), "Default", "IndexedDB"), 0o755)

	desinstalar(dir, opcoesDesinstalar{ApagarPerfil: true, ApagarDados: true})
	if _, err := os.Stat(filepath.Join(local, "PDV-Caixa")); !os.IsNotExist(err) {
		t.Errorf("perfil inteiro deveria ter sido apagado")
	}
	if _, err := os.Stat(filepath.Join(dir, "dados", "logs")); !os.IsNotExist(err) {
		t.Errorf("logs deveriam ter sido apagados sem preservar")
	}
}

// API: sem confirmação digitada, nada é removido (400); com
// confirmação, desinstala e devolve feitos/avisos. Limpar fila
// fora do Windows devolve erro honesto com ok:false.
func TestAPIDesinstalarConfirmacaoELimparFila(t *testing.T) {
	dir := t.TempDir()
	t.Setenv("LOCALAPPDATA", t.TempDir())
	_ = os.MkdirAll(filepath.Join(dir, "dados"), 0o755)
	_ = os.WriteFile(filepath.Join(dir, "dados", "pdv-caixa.json"), []byte(`{}`), 0o644)
	s := &servidorConfig{dir: dir, token: "tok", encerrar: make(chan struct{})}

	rec := httptest.NewRecorder()
	req := httptest.NewRequest(http.MethodPost, "/api/desinstalar",
		strings.NewReader(`{"confirmacao":"sim","apagar_dados":true}`))
	req.Header.Set("X-PDV-Token", "tok")
	s.apiDesinstalar(rec, req)
	if rec.Code != 400 {
		t.Fatalf("sem confirmação deveria ser 400, veio %d: %s", rec.Code, rec.Body.String())
	}
	if _, err := os.Stat(filepath.Join(dir, "dados", "pdv-caixa.json")); err != nil {
		t.Fatalf("nada deveria ter sido removido sem confirmação: %v", err)
	}

	rec = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodPost, "/api/desinstalar",
		strings.NewReader(`{"confirmacao":"DESINSTALAR","apagar_dados":true,"preservar_fila_logs":true}`))
	req.Header.Set("X-PDV-Token", "tok")
	s.apiDesinstalar(rec, req)
	var resp map[string]any
	_ = json.Unmarshal(rec.Body.Bytes(), &resp)
	if resp["ok"] != true || resp["feitos"] == nil {
		t.Fatalf("desinstalar com confirmação falhou: %s", rec.Body.String())
	}
	if _, err := os.Stat(filepath.Join(dir, "dados", "pdv-caixa.json")); !os.IsNotExist(err) {
		t.Errorf("config deveria ter sido apagada")
	}

	rec = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodPost, "/api/limpar-fila",
		strings.NewReader(`{"impressora":"EPSON TM-T20"}`))
	req.Header.Set("X-PDV-Token", "tok")
	s.apiLimparFila(rec, req)
	_ = json.Unmarshal(rec.Body.Bytes(), &resp)
	// No Windows limpa de verdade; fora dele, erro honesto.
	if resp["ok"] == false && !strings.Contains(rec.Body.String(), "Windows") {
		t.Errorf("erro de limpar fila deveria ser honesto: %s", rec.Body.String())
	}
}
