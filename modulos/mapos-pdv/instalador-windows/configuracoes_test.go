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

func TestConfiguracoesLogsAutomaticosESalvar(t *testing.T) {
	dir := t.TempDir()
	_ = os.MkdirAll(filepath.Join(dir, "dados"), 0o755)
	_ = os.WriteFile(filepath.Join(dir, "dados", "pdv-caixa.json"),
		[]byte(`{"url":"https://127.0.0.1:1/index.php/pdv_caixa","nome":"Caixa teste","campo_futuro":1}`), 0o644)
	logLocal(dir, "INFO", "evento de abertura")
	s := &servidorConfig{dir: dir, token: "tok", encerrar: make(chan struct{})}

	// Sem token: bloqueado.
	rec := httptest.NewRecorder()
	s.apiEstado(rec, httptest.NewRequest(http.MethodGet, "/api/estado", nil))
	if rec.Code != 403 {
		t.Fatalf("sem token deveria ser 403, veio %d", rec.Code)
	}
	// Com token: estado já traz logs (carga automática da página).
	rec = httptest.NewRecorder()
	req := httptest.NewRequest(http.MethodGet, "/api/estado", nil)
	req.Header.Set("X-PDV-Token", "tok")
	s.apiEstado(rec, req)
	if rec.Code != 200 || !strings.Contains(rec.Body.String(), "evento de abertura") {
		t.Fatalf("estado sem logs automáticos: %d %s", rec.Code, rec.Body.String())
	}
	// Salvar preserva campo desconhecido e grava impressora.
	corpo := `{"config":{"url":"https://127.0.0.1:1/index.php/pdv_caixa","nome":"Caixa 1","impressora_padrao":"EPSON TM-T20","largura_bobina_mm":58},"definir_padrao":false,"aplicar_opcoes":false}`
	rec = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodPost, "/api/salvar", strings.NewReader(corpo))
	req.Header.Set("X-PDV-Token", "tok")
	s.apiSalvar(rec, req)
	var resp map[string]any
	_ = json.Unmarshal(rec.Body.Bytes(), &resp)
	if resp["ok"] != true {
		t.Fatalf("salvar falhou: %s", rec.Body.String())
	}
	dados, _ := os.ReadFile(filepath.Join(dir, "dados", "pdv-caixa.json"))
	if !strings.Contains(string(dados), "campo_futuro") || !strings.Contains(string(dados), "EPSON TM-T20") {
		t.Errorf("json salvo incorreto: %s", dados)
	}
	// Exportar logs devolve anexo com o evento.
	rec = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodGet, "/api/logs/exportar?t=tok", nil)
	s.apiExportarLogs(rec, req)
	if !strings.Contains(rec.Header().Get("Content-Disposition"), "pdv-caixa-logs-") ||
		!strings.Contains(rec.Body.String(), "evento de abertura") {
		t.Errorf("exportação de logs incorreta: %s", rec.Body.String())
	}
}

// Ativar impressao sem confirmacao (um clique) + testar rede com
// logs na tela: grava silenciosa/impressora, estado mostra ativa e
// o teste de rede registra no log devolvido.
func TestAtivarSilenciosaETestarRede(t *testing.T) {
	// Servidor local faz o papel da base.
	base := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(200)
	}))
	defer base.Close()
	dir := t.TempDir()
	_ = os.MkdirAll(filepath.Join(dir, "dados"), 0o755)
	_ = os.WriteFile(filepath.Join(dir, "dados", "pdv-caixa.json"),
		[]byte(`{"url":"`+base.URL+`/index.php/pdv_caixa","nome":"Caixa teste"}`), 0o644)
	s := &servidorConfig{dir: dir, token: "tok", encerrar: make(chan struct{})}

	rec := httptest.NewRecorder()
	req := httptest.NewRequest(http.MethodPost, "/api/ativar-impressao-silenciosa",
		strings.NewReader(`{"impressora":"EPSON TM-T20"}`))
	req.Header.Set("X-PDV-Token", "tok")
	s.apiAtivarImpressaoSilenciosa(rec, req)
	var resp map[string]any
	_ = json.Unmarshal(rec.Body.Bytes(), &resp)
	if resp["ok"] != true {
		t.Fatalf("ativar falhou: %s", rec.Body.String())
	}
	dados, _ := os.ReadFile(filepath.Join(dir, "dados", "pdv-caixa.json"))
	if !strings.Contains(string(dados), `"impressao_silenciosa": true`) ||
		!strings.Contains(string(dados), "EPSON TM-T20") {
		t.Errorf("json apos ativar incorreto: %s", dados)
	}
	estado, _ := resp["estado"].(map[string]any)
	imp, _ := estado["impressao"].(map[string]any)
	if imp["silenciosa"] != true {
		t.Errorf("estado deveria mostrar silenciosa ativa: %v", imp)
	}
	cfgEstado, _ := estado["config"].(map[string]any)
	if cfgEstado["cache_atualizacao_minutos"] != float64(15) {
		t.Errorf("cache deveria autopreencher 15, veio %v", cfgEstado["cache_atualizacao_minutos"])
	}

	rec = httptest.NewRecorder()
	req = httptest.NewRequest(http.MethodPost, "/api/testar-rede", strings.NewReader(`{}`))
	req.Header.Set("X-PDV-Token", "tok")
	s.apiTestarRede(rec, req)
	_ = json.Unmarshal(rec.Body.Bytes(), &resp)
	if resp["ok"] != true || !strings.Contains(rec.Body.String(), "base alcançada") {
		t.Fatalf("teste de rede incorreto: %s", rec.Body.String())
	}
	if !strings.Contains(rec.Body.String(), "teste de rede:") {
		t.Errorf("logs do teste de rede deveriam voltar na tela: %s", rec.Body.String())
	}
	if got := testarRedeBase(""); !strings.Contains(got, "não configurada") {
		t.Errorf("sem URL deveria avisar: %s", got)
	}
}
