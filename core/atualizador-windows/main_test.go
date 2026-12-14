package main

import (
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

// PBKDF2-HMAC-SHA256: vetor conhecido (senha "password", salt "salt", 1 iteração).
func TestPBKDF2VetorConhecido(t *testing.T) {
	dk := pbkdf2([]byte("password"), []byte("salt"), 1, 32, sha256.New)
	esperado := "120fb6cffcf8b32c43e7225256c4f837a86548c92ccc35480805987cb70be17b"
	if hex.EncodeToString(dk) != esperado {
		t.Fatalf("pbkdf2 = %x, esperado %s", dk, esperado)
	}
}

func TestSenhaConfereENaoConfere(t *testing.T) {
	salt, hash, err := definirSenha("minha-senha")
	if err != nil {
		t.Fatal(err)
	}
	if !conferirSenha("minha-senha", salt, hash, iteracoesSenha) {
		t.Error("senha certa não conferiu")
	}
	if conferirSenha("outra-senha", salt, hash, iteracoesSenha) {
		t.Error("senha errada conferiu")
	}
	if _, _, err := definirSenha("abc"); err == nil {
		t.Error("senha curta deveria ser recusada")
	}
	// Salt aleatório: mesma senha, hashes diferentes.
	salt2, hash2, _ := definirSenha("minha-senha")
	if salt == salt2 || hash == hash2 {
		t.Error("salt não é aleatório")
	}
}

func TestURLAPI(t *testing.T) {
	casos := map[string]string{
		"https://site.com.br/painel":           "https://site.com.br/painel/index.php?api=atualizador&route=config",
		"https://site.com.br/painel/":          "https://site.com.br/painel/index.php?api=atualizador&route=config",
		"https://site.com.br/painel/index.php": "https://site.com.br/painel/index.php?api=atualizador&route=config",
		"site.com.br":                          "https://site.com.br/index.php?api=atualizador&route=config",
	}
	for entrada, esperado := range casos {
		got, err := urlAPI(entrada, "config", nil)
		if err != nil || got != esperado {
			t.Errorf("urlAPI(%q) = %q, %v; esperado %q", entrada, got, err, esperado)
		}
	}
}

func TestTokenMascarado(t *testing.T) {
	if got := tokenMascarado("abcdef123456"); got != "••••3456" {
		t.Errorf("tokenMascarado = %q", got)
	}
	if got := tokenMascarado("abc"); got != "••••" {
		t.Errorf("tokenMascarado curto = %q", got)
	}
}

// Config salva/carrega; token não aparece no log.
func TestConfigSalvaCarregaSemVazarTokenNoLog(t *testing.T) {
	dir := t.TempDir()
	a := novoApp(dir, dir)
	a.cfg.PainelURL = "https://exemplo.com/painel"
	a.cfg.Token = "token-secreto-123456"
	a.cfg.PastaExe = filepath.Join(dir, "programas")
	if err := a.salvarConfig(); err != nil {
		t.Fatal(err)
	}
	a.log("INFO", "teste com token=token-secreto-123456 e Authorization: Bearer token-secreto-123456")
	log, _ := os.ReadFile(filepath.Join(dir, "logs", "atualizador.log"))
	if strings.Contains(string(log), "token-secreto-123456") {
		t.Fatalf("token vazou no log: %s", log)
	}
	b := novoApp(dir, dir)
	if b.cfg.Token != "token-secreto-123456" || b.cfg.PainelURL != a.cfg.PainelURL {
		t.Errorf("config não recarregou: %+v", b.cfg)
	}
	info, err := os.Stat(caminhoConfig(dir))
	if err == nil && info.Mode().Perm()&0o077 != 0 {
		t.Errorf("config.json com permissão larga: %v", info.Mode())
	}
}

// Servidor de teste que imita o contrato do Painel.
type painelFalso struct {
	conteudo []byte // binário do pacote
	hash     string // hash anunciado (pode ser errado de propósito)
	token    string
	viuAuth  string
}

func (p *painelFalso) handler() http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		p.viuAuth = r.Header.Get("Authorization")
		if p.viuAuth != "Bearer "+p.token {
			w.WriteHeader(http.StatusUnauthorized)
			fmt.Fprint(w, `{"ok":false,"erro":"token inválido"}`)
			return
		}
		switch r.URL.Query().Get("route") {
		case "config":
			fmt.Fprintf(w, `{"ok":true,"local":{"nome":"Loja Teste"},"painel":{"versao":"1.7.2m"},
				"modulos":[{"slug":"pdv","nome":"PDV","versao":"1.7.2"}],
				"pacotes":[{"id":"abc123","nome":"PDV Caixa","arquivo":"PDV-Caixa.exe",
				"versao":"3.1.0","sha256":%q,"tamanho":%d}],
				"atualizado_em":"2026-12-12 05:00:00"}`, p.hash, len(p.conteudo))
		case "baixar":
			if r.URL.Query().Get("id") != "abc123" {
				w.WriteHeader(http.StatusNotFound)
				fmt.Fprint(w, `{"ok":false,"erro":"pacote não encontrado"}`)
				return
			}
			_, _ = w.Write(p.conteudo)
		case "atualizar_painel":
			fmt.Fprint(w, `{"ok":true,"resumo":"Painel atualizado p/ 1.7.3m."}`)
		default:
			w.WriteHeader(http.StatusNotFound)
			fmt.Fprint(w, `{"ok":false,"erro":"rota desconhecida"}`)
		}
	})
}

func sha256Hex(dados []byte) string {
	h := sha256.Sum256(dados)
	return hex.EncodeToString(h[:])
}

// Atualização completa: verificar (estado), baixar, conferir hash,
// backup do antigo e troca do arquivo.
func TestAtualizacaoCompletaComServidorDeTeste(t *testing.T) {
	novo := []byte("MZ binario novo do PDV v3.1.0")
	painel := &painelFalso{conteudo: novo, hash: sha256Hex(novo), token: "tok-9999"}
	srv := httptest.NewServer(painel.handler())
	defer srv.Close()

	dir := t.TempDir()
	pastaExe := filepath.Join(dir, "programas")
	_ = os.MkdirAll(pastaExe, 0o755)
	antigo := []byte("MZ binario antigo")
	_ = os.WriteFile(filepath.Join(pastaExe, "PDV-Caixa.exe"), antigo, 0o644)

	a := novoApp(filepath.Join(dir, "dados"), dir)
	a.cfg.PainelURL = srv.URL + "/painel"
	a.cfg.Token = "tok-9999"
	a.cfg.PastaExe = pastaExe
	if err := a.salvarConfig(); err != nil {
		t.Fatal(err)
	}

	v, err := a.verificar(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if painel.viuAuth != "Bearer tok-9999" {
		t.Errorf("auth enviada: %q", painel.viuAuth)
	}
	if v.NomeLocal != "Loja Teste" || v.PainelVersao != "1.7.2m" || len(v.Pacotes) != 1 {
		t.Fatalf("verificação inesperada: %+v", v)
	}
	if v.Pacotes[0].Estado != "atualizacao" {
		t.Errorf("estado = %q, esperado atualizacao", v.Pacotes[0].Estado)
	}

	err = a.atualizarUmPacote(context.Background(), a.config(), v.Pacotes[0], func(string, int) {})
	if err != nil {
		t.Fatal(err)
	}
	gravado, _ := os.ReadFile(filepath.Join(pastaExe, "PDV-Caixa.exe"))
	if !bytes.Equal(gravado, novo) {
		t.Errorf("arquivo trocado = %q", gravado)
	}
	// Backup do antigo em backup/<data-hora>/PDV-Caixa.exe
	backups, _ := filepath.Glob(filepath.Join(pastaExe, "backup", "*", "PDV-Caixa.exe"))
	if len(backups) != 1 {
		t.Fatalf("backups encontrados: %v", backups)
	}
	copia, _ := os.ReadFile(backups[0])
	if !bytes.Equal(copia, antigo) {
		t.Errorf("backup = %q, esperado o antigo", copia)
	}
	// Depois da troca, estado vira atualizado.
	v2, err := a.verificar(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if v2.Pacotes[0].Estado != "atualizado" {
		t.Errorf("estado após atualizar = %q", v2.Pacotes[0].Estado)
	}
	// Log sem token.
	log, _ := os.ReadFile(filepath.Join(dir, "dados", "logs", "atualizador.log"))
	if strings.Contains(string(log), "tok-9999") {
		t.Errorf("token vazou no log")
	}
}

// Hash errado: não troca nada e avisa.
func TestHashErradoNaoTroca(t *testing.T) {
	novo := []byte("MZ binario novo")
	painel := &painelFalso{conteudo: novo, hash: sha256Hex([]byte("outra coisa")), token: "tok"}
	srv := httptest.NewServer(painel.handler())
	defer srv.Close()

	dir := t.TempDir()
	pastaExe := filepath.Join(dir, "programas")
	_ = os.MkdirAll(pastaExe, 0o755)
	antigo := []byte("MZ antigo que fica")
	_ = os.WriteFile(filepath.Join(pastaExe, "PDV-Caixa.exe"), antigo, 0o644)

	a := novoApp(filepath.Join(dir, "dados"), dir)
	a.cfg.PainelURL = srv.URL
	a.cfg.Token = "tok"
	a.cfg.PastaExe = pastaExe

	v, err := a.verificar(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	err = a.atualizarUmPacote(context.Background(), a.config(), v.Pacotes[0], func(string, int) {})
	if err == nil || !strings.Contains(err.Error(), "não confere") {
		t.Fatalf("esperava erro de hash, veio %v", err)
	}
	gravado, _ := os.ReadFile(filepath.Join(pastaExe, "PDV-Caixa.exe"))
	if !bytes.Equal(gravado, antigo) {
		t.Errorf("arquivo foi trocado apesar do hash errado: %q", gravado)
	}
	if _, err := os.Stat(filepath.Join(pastaExe, ".atualizando-PDV-Caixa.exe.tmp")); !os.IsNotExist(err) {
		t.Errorf("temporário sobrou")
	}
}

// Não instalado: instala do zero, sem backup.
func TestInstalaDoZero(t *testing.T) {
	novo := []byte("MZ novo")
	painel := &painelFalso{conteudo: novo, hash: sha256Hex(novo), token: "tok"}
	srv := httptest.NewServer(painel.handler())
	defer srv.Close()

	dir := t.TempDir()
	a := novoApp(filepath.Join(dir, "dados"), dir)
	a.cfg.PainelURL = srv.URL
	a.cfg.Token = "tok"
	a.cfg.PastaExe = filepath.Join(dir, "programas")

	v, err := a.verificar(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if v.Pacotes[0].Estado != "nao_instalado" {
		t.Fatalf("estado = %q", v.Pacotes[0].Estado)
	}
	if err := a.atualizarUmPacote(context.Background(), a.config(), v.Pacotes[0], func(string, int) {}); err != nil {
		t.Fatal(err)
	}
	gravado, _ := os.ReadFile(filepath.Join(dir, "programas", "PDV-Caixa.exe"))
	if !bytes.Equal(gravado, novo) {
		t.Errorf("não instalou: %q", gravado)
	}
}

// Erro do Painel vira mensagem curta; token errado é recusado.
func TestErroDoPainel(t *testing.T) {
	painel := &painelFalso{conteudo: []byte("x"), hash: "y", token: "certo"}
	srv := httptest.NewServer(painel.handler())
	defer srv.Close()
	a := novoApp(t.TempDir(), t.TempDir())
	a.cfg.PainelURL = srv.URL
	a.cfg.Token = "errado"
	if _, err := a.verificar(context.Background()); err == nil ||
		!strings.Contains(err.Error(), "token inválido") {
		t.Fatalf("esperava erro do Painel, veio %v", err)
	}
}

// Tela local: config exige senha/sessão e nunca devolve o token inteiro.
func TestServidorLocalConfigComSenha(t *testing.T) {
	dir := t.TempDir()
	a := novoApp(dir, dir)
	a.cfg.Token = "token-secreto-123456"
	srv := httptest.NewServer(a.handler())
	defer srv.Close()

	// Sem sessão: 401.
	resp, _ := http.Get(srv.URL + "/api/config")
	if resp.StatusCode != http.StatusUnauthorized {
		t.Fatalf("config sem sessão = %d", resp.StatusCode)
	}
	resp.Body.Close()

	// Define a senha (primeira vez) e pega a sessão.
	corpo, _ := json.Marshal(map[string]string{"senha": "1234", "confirmacao": "1234"})
	resp, err := http.Post(srv.URL+"/api/config/desbloquear", "application/json", bytes.NewReader(corpo))
	if err != nil {
		t.Fatal(err)
	}
	var desbloqueio struct {
		Sessao string `json:"sessao"`
	}
	_ = json.NewDecoder(resp.Body).Decode(&desbloqueio)
	resp.Body.Close()
	if desbloqueio.Sessao == "" {
		t.Fatal("sem sessão após definir senha")
	}

	// Senha errada depois de definida: 401.
	corpo, _ = json.Marshal(map[string]string{"senha": "errada"})
	resp, _ = http.Post(srv.URL+"/api/config/desbloquear", "application/json", bytes.NewReader(corpo))
	if resp.StatusCode != http.StatusUnauthorized {
		t.Fatalf("senha errada = %d", resp.StatusCode)
	}
	resp.Body.Close()

	// Com sessão: token só mascarado.
	req, _ := http.NewRequest(http.MethodGet, srv.URL+"/api/config", nil)
	req.Header.Set("X-Sessao", desbloqueio.Sessao)
	resp, err = http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	var cfgResp map[string]any
	_ = json.NewDecoder(resp.Body).Decode(&cfgResp)
	if cfgResp["token_mascarado"] != "••••3456" {
		t.Errorf("token_mascarado = %v", cfgResp["token_mascarado"])
	}
	bruto, _ := json.Marshal(cfgResp)
	if strings.Contains(string(bruto), "token-secreto") {
		t.Errorf("token inteiro vazou na resposta: %s", bruto)
	}
}

// Trabalho em segundo plano grava o resultado (reabrir mostra).
func TestTrabalhoGravaResultado(t *testing.T) {
	dir := t.TempDir()
	a := novoApp(dir, dir)
	if !a.iniciarTrabalho("Teste", func(progresso func(string, int)) (string, error) {
		progresso("Fazendo…", 50)
		return "Deu certo.", nil
	}) {
		t.Fatal("não iniciou")
	}
	// Segundo trabalho simultâneo é recusado (se ainda rodando) —
	// aqui só confere o término e a gravação.
	for i := 0; i < 100 && a.trabalhoAtual().Rodando; i++ {
		time.Sleep(10 * time.Millisecond)
	}
	if a.trabalhoAtual().Resultado != "Deu certo." {
		t.Fatalf("resultado = %+v", a.trabalhoAtual())
	}
	b := novoApp(dir, dir) // "reabrir"
	if b.trabalhoAtual().Resultado != "Deu certo." {
		t.Errorf("resultado não sobreviveu à reabertura: %+v", b.trabalhoAtual())
	}
}
