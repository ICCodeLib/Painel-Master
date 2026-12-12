package main

// Servidor local da tela: só 127.0.0.1, porta aleatória, chave de
// acesso na URL (cookie) p/ outro programa/site local não mexer.
// Configuração exige senha: a sessão fica só na memória da página
// (fechou/reabriu a janela, pede a senha de novo) e expira em 30 min.

import (
	"context"
	_ "embed"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"strings"
	"time"
)

//go:embed ui.html
var uiHTML []byte

const duracaoSessao = 30 * time.Minute

func (a *app) handler() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("/", a.pagina)
	mux.HandleFunc("/api/ping", a.ping)
	mux.HandleFunc("/api/estado", a.estado)
	mux.HandleFunc("/api/verificar", a.verificarHandler)
	mux.HandleFunc("/api/atualizar", a.atualizarHandler)
	mux.HandleFunc("/api/atualizar-painel", a.atualizarPainelHandler)
	mux.HandleFunc("/api/config/desbloquear", a.desbloquearHandler)
	mux.HandleFunc("/api/config", a.configHandler)
	mux.HandleFunc("/api/config/testar", a.testarHandler)
	mux.HandleFunc("/api/config/instalar", a.instalarHandler)
	mux.HandleFunc("/api/encerrar", a.encerrarHandler)
	return a.proteger(mux)
}

// proteger: só conexão local, Host local (contra DNS rebinding),
// Origin local nos POST e cookie com a chave de acesso.
func (a *app) proteger(proximo http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		ip, _, _ := net.SplitHostPort(r.RemoteAddr)
		if ipObj := net.ParseIP(ip); ipObj == nil || !ipObj.IsLoopback() {
			http.Error(w, "só local", http.StatusForbidden)
			return
		}
		host := r.Host
		if h, _, err := net.SplitHostPort(host); err == nil {
			host = h
		}
		if host != "127.0.0.1" && host != "localhost" && host != "::1" {
			http.Error(w, "host inválido", http.StatusForbidden)
			return
		}
		if r.Method == http.MethodPost {
			if origem := r.Header.Get("Origin"); origem != "" &&
				!strings.HasPrefix(origem, "http://127.0.0.1") &&
				!strings.HasPrefix(origem, "http://localhost") {
				http.Error(w, "origem inválida", http.StatusForbidden)
				return
			}
		}
		if a.chaveAcesso != "" && r.URL.Path != "/api/ping" {
			chave := r.URL.Query().Get("k")
			if cookie, err := r.Cookie("chave"); err == nil && chave == "" {
				chave = cookie.Value
			}
			if chave != a.chaveAcesso {
				http.Error(w, "acesso negado", http.StatusForbidden)
				return
			}
			if r.URL.Query().Get("k") == a.chaveAcesso {
				http.SetCookie(w, &http.Cookie{Name: "chave", Value: a.chaveAcesso,
					Path: "/", HttpOnly: true, SameSite: http.SameSiteStrictMode})
			}
		}
		proximo.ServeHTTP(w, r)
	})
}

func responderJSON(w http.ResponseWriter, status int, v any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(v)
}

func erroJSON(w http.ResponseWriter, status int, msg string) {
	responderJSON(w, status, map[string]any{"ok": false, "erro": msg})
}

func lerJSON(r *http.Request, v any) error {
	defer r.Body.Close()
	return json.NewDecoder(io.LimitReader(r.Body, 64<<10)).Decode(v)
}

func (a *app) pagina(w http.ResponseWriter, r *http.Request) {
	if r.URL.Path != "/" {
		http.NotFound(w, r)
		return
	}
	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	w.Header().Set("Cache-Control", "no-store")
	_, _ = w.Write(uiHTML)
}

// ping: instância já aberta responde p/ a segunda abertura só
// mostrar a janela (mesmo processo, trabalho segue).
func (a *app) ping(w http.ResponseWriter, r *http.Request) {
	if a.chaveAcesso != "" && r.URL.Query().Get("k") != a.chaveAcesso {
		http.Error(w, "acesso negado", http.StatusForbidden)
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true, "app": nomeApp, "versao": versaoApp})
}

func (a *app) estado(w http.ResponseWriter, r *http.Request) {
	cfg := a.config()
	a.mu.Lock()
	ultima := a.ultima
	a.mu.Unlock()
	// Recalcula o estado local dos pacotes em cache (arquivo pode
	// ter sido trocado/apagado fora daqui).
	if ultima != nil {
		copia := *ultima
		copia.Pacotes = append([]pacoteInfo(nil), ultima.Pacotes...)
		pasta := a.pastaExeEfetiva(cfg)
		for i, p := range copia.Pacotes {
			copia.Pacotes[i].Estado = estadoLocal(pasta, p)
		}
		ultima = &copia
	}
	responderJSON(w, http.StatusOK, map[string]any{
		"ok":                 true,
		"versao_app":         versaoApp,
		"configurado":        cfg.configurado(),
		"tem_senha":          cfg.temSenha(),
		"nome_local":         cfg.NomeLocal,
		"verificar_ao_abrir": cfg.VerificarAoAbrir,
		"instalado":          a.instalado(),
		"verificacao":        ultima,
		"trabalho":           a.trabalhoAtual(),
		"log":                a.ultimasLinhasLog(30),
	})
}

func (a *app) verificarHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	v, err := a.verificar(r.Context())
	if err != nil {
		erroJSON(w, http.StatusBadGateway, err.Error())
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true, "verificacao": v})
}

// atualizarHandler: {id:"..."} um pacote, ou {todos:true} os pendentes.
func (a *app) atualizarHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	var pedido struct {
		ID    string `json:"id"`
		Todos bool   `json:"todos"`
	}
	_ = lerJSON(r, &pedido)
	cfg := a.config()
	if !cfg.configurado() {
		erroJSON(w, http.StatusBadRequest, "configure o endereço do Painel e o token do local primeiro")
		return
	}
	iniciou := a.iniciarTrabalho("Atualizar programas", func(progresso func(string, int)) (string, error) {
		ctx := context.Background()
		progresso("Verificando…", 0)
		v, err := a.verificar(ctx)
		if err != nil {
			return "", err
		}
		var alvos []pacoteInfo
		for _, p := range v.Pacotes {
			if pedido.Todos {
				if p.Estado != "atualizado" {
					alvos = append(alvos, p)
				}
			} else if p.ID == pedido.ID {
				alvos = append(alvos, p)
			}
		}
		if len(alvos) == 0 {
			if pedido.Todos {
				return "Tudo já está atualizado.", nil
			}
			return "", fmt.Errorf("pacote não encontrado — toque em Verificar e tente de novo")
		}
		var prontos []string
		for i, p := range alvos {
			base := i * 100 / len(alvos)
			fatia := 100 / len(alvos)
			err := a.atualizarUmPacote(ctx, cfg, p, func(etapa string, pct int) {
				progresso(etapa, base+pct*fatia/100)
			})
			if err != nil {
				if len(prontos) > 0 {
					return "", fmt.Errorf("%s (já atualizou: %s)", err.Error(), strings.Join(prontos, ", "))
				}
				return "", err
			}
			prontos = append(prontos, p.Nome)
		}
		_, _ = a.verificar(ctx) // atualiza os estados na tela
		if len(prontos) == 1 {
			return prontos[0] + " atualizado. Se ele estiver aberto, feche e abra de novo p/ usar a versão nova.", nil
		}
		return fmt.Sprintf("%d programas atualizados: %s. Se algum estiver aberto, feche e abra de novo.", len(prontos), strings.Join(prontos, ", ")), nil
	})
	if !iniciou {
		erroJSON(w, http.StatusConflict, "já tem uma atualização em andamento")
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true})
}

func (a *app) atualizarPainelHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	cfg := a.config()
	if !cfg.configurado() {
		erroJSON(w, http.StatusBadRequest, "configure o endereço do Painel e o token do local primeiro")
		return
	}
	iniciou := a.iniciarTrabalho("Atualizar Painel e módulos", func(progresso func(string, int)) (string, error) {
		progresso("Pedindo a atualização ao Painel… (pode demorar)", 30)
		resumo, err := a.atualizarPainelRemoto(context.Background(), cfg)
		if err != nil {
			return "", err
		}
		progresso("Conferindo as versões…", 90)
		_, _ = a.verificar(context.Background())
		return resumo, nil
	})
	if !iniciou {
		erroJSON(w, http.StatusConflict, "já tem uma atualização em andamento")
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// ------------------------------------------------------------------
// Configuração com senha.
// ------------------------------------------------------------------

func (a *app) sessaoValida(r *http.Request) bool {
	token := r.Header.Get("X-Sessao")
	if token == "" {
		return false
	}
	a.mu.Lock()
	defer a.mu.Unlock()
	expira, ok := a.sessoes[token]
	if !ok || time.Now().After(expira) {
		delete(a.sessoes, token)
		return false
	}
	a.sessoes[token] = time.Now().Add(duracaoSessao)
	return true
}

func (a *app) novaSessao() string {
	token := tokenAleatorio(24)
	a.mu.Lock()
	a.sessoes[token] = time.Now().Add(duracaoSessao)
	a.mu.Unlock()
	return token
}

// desbloquearHandler: primeira vez define a senha (com confirmação);
// depois confere. Devolve a sessão (só memória da página).
func (a *app) desbloquearHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	var pedido struct {
		Senha       string `json:"senha"`
		Confirmacao string `json:"confirmacao"`
	}
	if err := lerJSON(r, &pedido); err != nil {
		erroJSON(w, http.StatusBadRequest, "pedido inválido")
		return
	}
	cfg := a.config()
	if !cfg.temSenha() {
		if pedido.Senha != pedido.Confirmacao {
			erroJSON(w, http.StatusBadRequest, "a confirmação não bate com a senha")
			return
		}
		salt, hash, err := definirSenha(pedido.Senha)
		if err != nil {
			erroJSON(w, http.StatusBadRequest, err.Error())
			return
		}
		a.mu.Lock()
		a.cfg.SenhaSalt, a.cfg.SenhaHash, a.cfg.SenhaIteracoes = salt, hash, iteracoesSenha
		a.mu.Unlock()
		if err := a.salvarConfig(); err != nil {
			erroJSON(w, http.StatusInternalServerError, "não consegui salvar: "+err.Error())
			return
		}
		a.log("INFO", "senha local das configurações definida")
	} else if !conferirSenha(pedido.Senha, cfg.SenhaSalt, cfg.SenhaHash, cfg.SenhaIteracoes) {
		a.log("AVISO", "tentativa de abrir configurações com senha errada")
		erroJSON(w, http.StatusUnauthorized, "senha errada")
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true, "sessao": a.novaSessao()})
}

// configHandler GET devolve as configurações (token só mascarado);
// POST salva (token vazio = mantém o atual; nova_senha opcional).
func (a *app) configHandler(w http.ResponseWriter, r *http.Request) {
	if !a.sessaoValida(r) {
		erroJSON(w, http.StatusUnauthorized, "desbloqueie com a senha primeiro")
		return
	}
	cfg := a.config()
	if r.Method == http.MethodGet {
		responderJSON(w, http.StatusOK, map[string]any{
			"ok":                  true,
			"painel_url":          cfg.PainelURL,
			"token_mascarado":     tokenMascarado(cfg.Token),
			"nome_local":          cfg.NomeLocal,
			"pasta_exe":           cfg.PastaExe,
			"pasta_exe_efetiva":   a.pastaExeEfetiva(cfg),
			"iniciar_com_windows": cfg.IniciarComWindows,
			"verificar_ao_abrir":  cfg.VerificarAoAbrir,
			"instalado":           a.instalado(),
			"pasta_instalacao":    pastaInstalacao(),
		})
		return
	}
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	var pedido struct {
		PainelURL         string `json:"painel_url"`
		Token             string `json:"token"` // vazio = mantém
		PastaExe          string `json:"pasta_exe"`
		IniciarComWindows bool   `json:"iniciar_com_windows"`
		VerificarAoAbrir  bool   `json:"verificar_ao_abrir"`
		NovaSenha         string `json:"nova_senha"`
	}
	if err := lerJSON(r, &pedido); err != nil {
		erroJSON(w, http.StatusBadRequest, "pedido inválido")
		return
	}
	if strings.TrimSpace(pedido.PainelURL) != "" {
		if _, err := urlAPI(pedido.PainelURL, "config", nil); err != nil {
			erroJSON(w, http.StatusBadRequest, err.Error())
			return
		}
	}
	aviso := ""
	a.mu.Lock()
	a.cfg.PainelURL = strings.TrimSpace(pedido.PainelURL)
	if strings.TrimSpace(pedido.Token) != "" {
		a.cfg.Token = strings.TrimSpace(pedido.Token)
	}
	a.cfg.PastaExe = strings.TrimSpace(pedido.PastaExe)
	a.cfg.VerificarAoAbrir = pedido.VerificarAoAbrir
	mudouIniciar := a.cfg.IniciarComWindows != pedido.IniciarComWindows
	a.cfg.IniciarComWindows = pedido.IniciarComWindows
	if pedido.NovaSenha != "" {
		salt, hash, err := definirSenha(pedido.NovaSenha)
		if err != nil {
			a.mu.Unlock()
			erroJSON(w, http.StatusBadRequest, err.Error())
			return
		}
		a.cfg.SenhaSalt, a.cfg.SenhaHash, a.cfg.SenhaIteracoes = salt, hash, iteracoesSenha
	}
	a.mu.Unlock()
	if err := a.salvarConfig(); err != nil {
		erroJSON(w, http.StatusInternalServerError, "não consegui salvar: "+err.Error())
		return
	}
	if mudouIniciar {
		if err := definirIniciarComWindows(pedido.IniciarComWindows, caminhoExeAtual()); err != nil {
			aviso = "Salvo, mas não consegui mexer no iniciar com o Windows: " + err.Error()
		}
	}
	a.log("INFO", "configurações salvas")
	responderJSON(w, http.StatusOK, map[string]any{"ok": true, "aviso": aviso,
		"token_mascarado": tokenMascarado(a.config().Token)})
}

// testarHandler confere endereço/token (informados ou salvos) no Painel.
func (a *app) testarHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	if !a.sessaoValida(r) {
		erroJSON(w, http.StatusUnauthorized, "desbloqueie com a senha primeiro")
		return
	}
	var pedido struct {
		PainelURL string `json:"painel_url"`
		Token     string `json:"token"`
	}
	_ = lerJSON(r, &pedido)
	cfg := a.config()
	if strings.TrimSpace(pedido.PainelURL) != "" {
		cfg.PainelURL = strings.TrimSpace(pedido.PainelURL)
	}
	if strings.TrimSpace(pedido.Token) != "" {
		cfg.Token = strings.TrimSpace(pedido.Token)
	}
	if !cfg.configurado() {
		erroJSON(w, http.StatusBadRequest, "informe o endereço do Painel e o token do local")
		return
	}
	rc, err := a.buscarConfig(r.Context(), cfg)
	if err != nil {
		erroJSON(w, http.StatusBadGateway, err.Error())
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true,
		"nome_local": rc.Local.Nome, "painel_versao": rc.Painel.Versao,
		"pacotes": len(rc.Pacotes)})
}

func (a *app) instalarHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	if !a.sessaoValida(r) {
		erroJSON(w, http.StatusUnauthorized, "desbloqueie com a senha primeiro")
		return
	}
	resumo, err := a.instalar()
	if err != nil {
		erroJSON(w, http.StatusInternalServerError, err.Error())
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true, "resumo": resumo})
}

func (a *app) encerrarHandler(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		erroJSON(w, http.StatusMethodNotAllowed, "método inválido")
		return
	}
	if !a.sessaoValida(r) {
		erroJSON(w, http.StatusUnauthorized, "desbloqueie com a senha primeiro")
		return
	}
	if a.trabalhoAtual().Rodando {
		erroJSON(w, http.StatusConflict, "tem uma atualização em andamento — espere terminar")
		return
	}
	responderJSON(w, http.StatusOK, map[string]any{"ok": true})
	a.log("INFO", "encerrado pela tela de configurações")
	if a.encerrar != nil {
		go func() {
			time.Sleep(300 * time.Millisecond)
			a.encerrar()
		}()
	}
}
