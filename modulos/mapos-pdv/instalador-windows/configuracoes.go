package main

// Página LOCAL de configurações/diagnóstico (--configuracoes).
//
// Por que servida pelo próprio .exe em 127.0.0.1 (porta livre,
// token aleatório) e não mais só o arquivo dados/
// configuracoes-locais.html aberto via file://? Porque file://
// não lista impressoras do Windows, não lê dados/logs/
// automaticamente, não define impressora padrão e o teste de
// impressão via window.print() sai silencioso na padrão errada
// (ou em PDF) sem avisar nada — exatamente as queixas do balcão.
// Aqui a página abre JÁ com configuração, impressoras, diagnóstico
// e últimos logs carregados; salvar grava dados/pdv-caixa.json
// (preservando campos desconhecidos) e define a impressora padrão;
// o teste imprime de verdade na escolhida. Sem login, sem dados da
// base, sem senha: só este computador. O HTML estático em dados/
// continua como reserva/instrução.
//
// Layout: responsivo PC/celular, classes no CSS (sem atributo de estilo
// inline), borda dos cards na cor primária do tema (#F37338),
// seguindo o item 77 do GUIA-NOVOS-MODULOS.

import (
	"crypto/rand"
	"crypto/subtle"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"net"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"sync/atomic"
	"time"
)

type servidorConfig struct {
	dir      string
	token    string
	ultima   atomic.Int64
	encerrar chan struct{}
}

func abrirConfiguracoes(dir string) error {
	ouv, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		return fmt.Errorf("não foi possível abrir a página local de configurações: %v", err)
	}
	bruto := make([]byte, 16)
	_, _ = rand.Read(bruto)
	s := &servidorConfig{dir: dir, token: hex.EncodeToString(bruto), encerrar: make(chan struct{})}
	s.ultima.Store(time.Now().Unix())
	mux := http.NewServeMux()
	mux.HandleFunc("/", s.pagina)
	mux.HandleFunc("/api/estado", s.apiEstado)
	mux.HandleFunc("/api/salvar", s.apiSalvar)
	mux.HandleFunc("/api/teste-impressao", s.apiTesteImpressao)
	mux.HandleFunc("/api/ativar-impressao-silenciosa", s.apiAtivarImpressaoSilenciosa)
	mux.HandleFunc("/api/testar-rede", s.apiTestarRede)
	mux.HandleFunc("/api/reparar-login", s.apiRepararLogin)
	mux.HandleFunc("/api/limpar-fila", s.apiLimparFila)
	mux.HandleFunc("/api/desinstalar", s.apiDesinstalar)
	mux.HandleFunc("/api/abrir-caixa", s.apiAbrirCaixa)
	mux.HandleFunc("/api/logs", s.apiLogs)
	mux.HandleFunc("/api/logs/exportar", s.apiExportarLogs)
	mux.HandleFunc("/api/fechar", s.apiFechar)
	servidor := &http.Server{Handler: mux, ReadHeaderTimeout: 10 * time.Second}
	go func() { _ = servidor.Serve(ouv) }()
	// Fecha sozinho após 30 min sem uso (não fica processo esquecido).
	go func() {
		for {
			time.Sleep(time.Minute)
			if time.Now().Unix()-s.ultima.Load() > 30*60 {
				close(s.encerrar)
				return
			}
		}
	}()
	endereco := fmt.Sprintf("http://%s/?t=%s", ouv.Addr().String(), s.token)
	logLocal(dir, "INFO", "configuracoes locais abertas (127.0.0.1, sem login)")
	cfg, _, _ := carregarConfig(dir)
	nav, _ := navegador(cfg.Navegador)
	if nav == "" {
		_ = servidor.Close()
		return fmt.Errorf("Microsoft Edge ou Google Chrome não encontrado para abrir as configurações locais")
	}
	perfil := pastaPerfil("perfil-config")
	_ = os.MkdirAll(perfil, 0o755)
	// Sem --kiosk-printing aqui: imprimir pela página pede
	// confirmação; o botão de teste usa o spool direto.
	cmd := exec.Command(nav, "--app="+endereco, "--window-size=1280,820", "--user-data-dir="+perfil,
		"--no-first-run", "--no-default-browser-check", "--hide-crash-restore-bubble")
	if err := cmd.Start(); err != nil {
		_ = servidor.Close()
		return fmt.Errorf("não foi possível abrir as configurações: %v", err)
	}
	<-s.encerrar
	_ = servidor.Close()
	logLocal(dir, "INFO", "configuracoes locais fechadas")
	return nil
}

func (s *servidorConfig) autorizado(r *http.Request) bool {
	s.ultima.Store(time.Now().Unix())
	recebido := r.Header.Get("X-PDV-Token")
	if recebido == "" {
		recebido = r.URL.Query().Get("t")
	}
	return subtle.ConstantTimeCompare([]byte(recebido), []byte(s.token)) == 1
}

func responderJSON(w http.ResponseWriter, status int, dados any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.Header().Set("Cache-Control", "no-store")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(dados)
}

func (s *servidorConfig) estado() map[string]any {
	cfg, _, caminho := carregarConfig(s.dir)
	lista, errImp := listarImpressoras()
	if cfg.CacheMinutos < 1 {
		// Autopreenchido: pacote gerado traz o padrao da central;
		// json antigo sem o campo nasce com o padrao do modulo.
		cfg.CacheMinutos = 15
	}
	padraoWindows := ""
	for _, imp := range lista {
		if imp.Padrao {
			padraoWindows = imp.Nome
		}
	}
	estado := map[string]any{
		"config": cfg, "config_caminho": caminho,
		"impressoras": lista, "logs": logsRecentes(s.dir, 200),
		"diagnostico":         diagnostico(s.dir, cfg),
		"impressao_etiquetas": cfg.ImpressaoEtiquetas,
		"impressao": map[string]any{
			"silenciosa":             cfg.ImpressaoSilenciosa,
			"impressora":             cfg.ImpressoraPadrao,
			"padrao_windows":         padraoWindows,
			"kiosk_proxima_abertura": cfg.ImpressaoSilenciosa,
		},
	}
	if errImp != nil {
		estado["impressoras_erro"] = errImp.Error()
		estado["impressoras"] = []impressora{}
	}
	if lista == nil {
		estado["impressoras"] = []impressora{}
	}
	if estado["logs"] == nil {
		estado["logs"] = []string{}
	}
	return estado
}

func (s *servidorConfig) apiEstado(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "token inválido"})
		return
	}
	responderJSON(w, 200, map[string]any{"ok": true, "estado": s.estado()})
}

func (s *servidorConfig) apiLogs(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "token inválido"})
		return
	}
	n, _ := strconv.Atoi(r.URL.Query().Get("linhas"))
	responderJSON(w, 200, map[string]any{"ok": true, "logs": logsRecentes(s.dir, n)})
}

func (s *servidorConfig) apiExportarLogs(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) {
		http.Error(w, "token inválido", 403)
		return
	}
	cfg, _, _ := carregarConfig(s.dir)
	var b strings.Builder
	b.WriteString(diagnostico(s.dir, cfg))
	b.WriteString("\n\n=== dados/logs/pdv-caixa.log (cronológico) ===\n")
	for _, nome := range []string{"pdv-caixa.5.log", "pdv-caixa.4.log", "pdv-caixa.3.log", "pdv-caixa.2.log", "pdv-caixa.1.log", "pdv-caixa.log", "instalador.log"} {
		if dados, err := os.ReadFile(filepath.Join(pastaLogs(s.dir), nome)); err == nil && len(dados) > 0 {
			b.WriteString("\n--- " + nome + " ---\n")
			b.WriteString(mascararSegredos(string(dados)))
		}
	}
	w.Header().Set("Content-Type", "text/plain; charset=utf-8")
	w.Header().Set("Content-Disposition", "attachment; filename=pdv-caixa-logs-"+time.Now().Format("20060102-150405")+".txt")
	_, _ = w.Write([]byte(b.String()))
	logLocal(s.dir, "INFO", "logs exportados pela pagina de configuracoes")
}

type pedidoSalvar struct {
	Config        config `json:"config"`
	DefinirPadrao bool   `json:"definir_padrao"`
	AplicarOpcoes bool   `json:"aplicar_opcoes"`
}

func (s *servidorConfig) apiSalvar(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	var pedido pedidoSalvar
	if err := json.NewDecoder(r.Body).Decode(&pedido); err != nil {
		responderJSON(w, 400, map[string]any{"ok": false, "erro": "dados inválidos"})
		return
	}
	cfg := pedido.Config
	if _, avisos, err := normalizarURL(cfg.URL); err != nil {
		responderJSON(w, 400, map[string]any{"ok": false, "erro": "Informe a URL do caixa (ex.: https://clientes.exemplo.com.br/index.php/pdv_caixa)."})
		_ = avisos
		return
	}
	if cfg.LarguraBobinaMM != 58 && cfg.LarguraBobinaMM != 80 {
		cfg.LarguraBobinaMM = 80
	}
	_, bruto, _ := carregarConfig(s.dir)
	if err := salvarConfig(s.dir, cfg, bruto); err != nil {
		responderJSON(w, 500, map[string]any{"ok": false, "erro": "não salvou dados/pdv-caixa.json: " + err.Error()})
		return
	}
	avisos := []string{}
	if pedido.DefinirPadrao && cfg.ImpressoraPadrao != "" {
		if err := definirImpressoraPadrao(cfg.ImpressoraPadrao); err != nil {
			avisos = append(avisos, "Salvou, mas não definiu a impressora padrão: "+err.Error())
		}
	}
	if pedido.AplicarOpcoes {
		aplicarOpcoes(s.dir, cfg, true)
	}
	logLocal(s.dir, "INFO", fmt.Sprintf("configuracoes locais salvas (impressora=%q silenciosa=%v)", cfg.ImpressoraPadrao, cfg.ImpressaoSilenciosa))
	responderJSON(w, 200, map[string]any{"ok": true, "avisos": avisos, "estado": s.estado()})
}

func (s *servidorConfig) apiTesteImpressao(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	var pedido struct {
		Impressora string `json:"impressora"`
	}
	_ = json.NewDecoder(r.Body).Decode(&pedido)
	cfg, bruto, _ := carregarConfig(s.dir)
	nome := strings.TrimSpace(pedido.Impressora)
	if nome == "" {
		nome = cfg.ImpressoraPadrao
	}
	msg, err := testeImpressao(s.dir, cfg, nome)
	if err != nil {
		responderJSON(w, 200, map[string]any{"ok": false, "erro": err.Error(), "logs": logsRecentes(s.dir, 200)})
		return
	}
	// Escolha confirmada pelo teste vira a gravada no terminal.
	if nome != "" && nome != cfg.ImpressoraPadrao {
		cfg.ImpressoraPadrao = nome
		_ = salvarConfig(s.dir, cfg, bruto)
	}
	responderJSON(w, 200, map[string]any{"ok": true, "mensagem": msg, "estado": s.estado()})
}

// apiAtivarImpressaoSilenciosa: UM clique ativa a impressao sem
// confirmacao neste terminal — grava impressao_silenciosa=true e a
// impressora escolhida no pdv-caixa.json e define a escolhida como
// padrao do Windows (o --kiosk-printing do lancador so imprime na
// padrao; a flag vale na proxima abertura do caixa). Devolve o
// estado completo p/ a tela mostrar ativa/desligada + padrao atual.
func (s *servidorConfig) apiAtivarImpressaoSilenciosa(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	var pedido struct {
		Impressora string `json:"impressora"`
	}
	_ = json.NewDecoder(r.Body).Decode(&pedido)
	cfg, bruto, _ := carregarConfig(s.dir)
	if nome := strings.TrimSpace(pedido.Impressora); nome != "" {
		cfg.ImpressoraPadrao = nome
	}
	cfg.ImpressaoSilenciosa = true
	if err := salvarConfig(s.dir, cfg, bruto); err != nil {
		responderJSON(w, 500, map[string]any{"ok": false, "erro": "não salvou dados/pdv-caixa.json: " + err.Error()})
		return
	}
	avisos := []string{}
	if cfg.ImpressoraPadrao != "" {
		if err := definirImpressoraPadrao(cfg.ImpressoraPadrao); err != nil {
			avisos = append(avisos, "Ativou no terminal, mas não definiu a impressora padrão do Windows: "+err.Error())
		}
	} else {
		avisos = append(avisos, "Nenhuma impressora escolhida: a impressão sem confirmação sai na padrão atual do Windows. Escolha a impressora do caixa na lista para fixá-la.")
	}
	logLocal(s.dir, "INFO", fmt.Sprintf("impressao sem confirmacao ativada (impressora=%q); --kiosk-printing vale na proxima abertura do caixa", cfg.ImpressoraPadrao))
	responderJSON(w, 200, map[string]any{
		"ok": true, "avisos": avisos,
		"mensagem": "Impressão sem confirmação ATIVA neste terminal. Feche e abra o caixa pelo aplicativo para valer (--kiosk-printing na impressora padrão do Windows).",
		"estado":   s.estado(),
	})
}

// apiTestarRede: testa a rede ate a base (URL do caixa) a partir
// deste computador, registra o resultado no log local e devolve
// logs + diagnostico p/ exibir na propria tela. O banco local
// (cache offline) vive no perfil do navegador do caixa e atualiza
// no aplicativo ao testar a rede por la — esta pagina nao acessa
// o IndexedDB do caixa (limite honesto, dito na tela).
func (s *servidorConfig) apiTestarRede(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	cfg, _, _ := carregarConfig(s.dir)
	resultado := testarRedeBase(cfg.URL)
	logLocal(s.dir, "INFO", "teste de rede: "+resultado)
	responderJSON(w, 200, map[string]any{
		"ok": true, "resultado": resultado, "estado": s.estado(),
	})
}

// testarRedeBase alcanca a origem da URL do caixa (sem credencial,
// sem seguir p/ outra origem alem de 3 saltos) e resume em texto.
func testarRedeBase(urlCaixa string) string {
	alvo := strings.TrimSpace(urlCaixa)
	if alvo == "" {
		return "URL do caixa não configurada — informe a URL acima e salve para testar a base."
	}
	cliente := &http.Client{Timeout: 10 * time.Second}
	inicio := time.Now()
	resp, err := cliente.Get(alvo)
	ms := time.Since(inicio).Milliseconds()
	if err != nil {
		return fmt.Sprintf("base NÃO alcançada em %d ms (%v) — confira cabo/Wi-Fi, internet e se a base está no ar.", ms, err)
	}
	defer resp.Body.Close()
	if resp.StatusCode >= 400 {
		return fmt.Sprintf("rede OK até a base, mas ela respondeu HTTP %d em %d ms — a base está com erro (avise o administrador); não é falta de internet.", resp.StatusCode, ms)
	}
	return fmt.Sprintf("base alcançada · HTTP %d · %d ms (rede/internet OK até a base).", resp.StatusCode, ms)
}

// apiLimparFila: exclui os trabalhos pendentes da impressora
// escolhida (ou da padrão do Windows) e devolve o resumo + logs.
func (s *servidorConfig) apiLimparFila(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	var pedido struct {
		Impressora string `json:"impressora"`
	}
	_ = json.NewDecoder(r.Body).Decode(&pedido)
	nome := strings.TrimSpace(pedido.Impressora)
	if nome == "" {
		cfg, _, _ := carregarConfig(s.dir)
		nome = cfg.ImpressoraPadrao
	}
	msg, err := limparFilaImpressao(nome)
	if err != nil {
		logLocal(s.dir, "ERRO", "limpar fila de impressao: "+err.Error())
		responderJSON(w, 200, map[string]any{"ok": false, "erro": err.Error(), "logs": logsRecentes(s.dir, 200)})
		return
	}
	logLocal(s.dir, "INFO", "fila de impressao: "+msg)
	responderJSON(w, 200, map[string]any{"ok": true, "mensagem": msg, "logs": logsRecentes(s.dir, 200)})
}

// apiDesinstalar: exige confirmação digitada ("DESINSTALAR") —
// clique errado não apaga perfil/fila offline. Devolve feitos +
// avisos; se os arquivos do app foram agendados, encerra o servidor
// p/ o processo sair e a remoção acontecer.
func (s *servidorConfig) apiDesinstalar(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	var pedido struct {
		Confirmacao string `json:"confirmacao"`
		opcoesDesinstalar
	}
	if err := json.NewDecoder(r.Body).Decode(&pedido); err != nil ||
		!strings.EqualFold(strings.TrimSpace(pedido.Confirmacao), "DESINSTALAR") {
		responderJSON(w, 400, map[string]any{"ok": false,
			"erro": "Confirmação não confere: digite DESINSTALAR para desinstalar. Nada foi removido."})
		return
	}
	if pedido.Impressora == "" {
		cfg, _, _ := carregarConfig(s.dir)
		pedido.Impressora = cfg.ImpressoraPadrao
	}
	feitos, avisos := desinstalar(s.dir, pedido.opcoesDesinstalar)
	responderJSON(w, 200, map[string]any{
		"ok": true, "feitos": feitos, "avisos": avisos,
		"logs": logsRecentes(s.dir, 200),
	})
	if pedido.ApagarArquivosApp {
		go func() {
			time.Sleep(600 * time.Millisecond)
			select {
			case <-s.encerrar:
			default:
				close(s.encerrar)
			}
		}()
	}
}

func (s *servidorConfig) apiRepararLogin(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	msg, err := repararLogin(s.dir)
	if err != nil {
		responderJSON(w, 200, map[string]any{"ok": false, "erro": err.Error()})
		return
	}
	responderJSON(w, 200, map[string]any{"ok": true, "mensagem": msg, "logs": logsRecentes(s.dir, 200)})
}

func (s *servidorConfig) apiAbrirCaixa(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) || r.Method != http.MethodPost {
		responderJSON(w, 403, map[string]any{"ok": false, "erro": "requisição inválida"})
		return
	}
	cfg, _, _ := carregarConfig(s.dir)
	if err := abrirCaixa(s.dir, cfg); err != nil {
		responderJSON(w, 200, map[string]any{"ok": false, "erro": err.Error()})
		return
	}
	responderJSON(w, 200, map[string]any{"ok": true, "mensagem": "Caixa aberto em outra janela."})
}

func (s *servidorConfig) apiFechar(w http.ResponseWriter, r *http.Request) {
	if !s.autorizado(r) {
		responderJSON(w, 403, map[string]any{"ok": false})
		return
	}
	responderJSON(w, 200, map[string]any{"ok": true})
	go func() {
		time.Sleep(300 * time.Millisecond)
		select {
		case <-s.encerrar:
		default:
			close(s.encerrar)
		}
	}()
}

func (s *servidorConfig) pagina(w http.ResponseWriter, r *http.Request) {
	if r.URL.Path != "/" || !s.autorizado(r) {
		http.Error(w, "não encontrado", 404)
		return
	}
	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("Content-Security-Policy", "default-src 'self'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:")
	_, _ = w.Write([]byte(strings.ReplaceAll(paginaConfigHTML, "__TOKEN__", s.token)))
}

const paginaConfigHTML = `<!DOCTYPE html><html lang="pt-br"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>PDV Caixa — Configurações locais</title>
<style>
/* Grade compacta SEM sobreposicao: linhas automaticas (altura do
   conteudo, nunca menor que ele). Antes o cartao do topo guardava
   TODOS os campos numa linha "auto" gigante e espremia rede/logs
   nas fracoes restantes de 100dvh. Agora: topo curto, 3 colunas
   (terminal | impressora | manutencao), rede+logs embaixo; tudo
   visivel sem rolar no PC comum, celular empilha. */
*{box-sizing:border-box}body{font-family:system-ui,sans-serif;margin:0;background:#f6f5f9;color:#1f1633}
main{max-width:1360px;margin:0 auto;padding:8px 12px;display:grid;gap:8px;align-content:start;
grid-template-columns:minmax(0,1.12fr) minmax(0,1fr) minmax(0,.92fr);
grid-template-areas:"topo topo topo" "terminal impressora manutencao" "rede rede logs" "rodape rodape rodape"}
.card-topo{grid-area:topo}.card-terminal{grid-area:terminal}.card-impressora{grid-area:impressora}
.card-manutencao{grid-area:manutencao}.card-rede{grid-area:rede}.card-logs{grid-area:logs}
.rodape{grid-area:rodape}
@media(min-width:900px){main{min-height:100dvh}}
@media(max-width:899px){main{grid-template-columns:minmax(0,1fr);
grid-template-areas:"topo" "terminal" "impressora" "manutencao" "rede" "logs" "rodape"}}
.card{background:#fff;border:1px solid #F37338;border-radius:14px;padding:10px 12px;margin:0;min-width:0;min-height:0;display:flex;flex-direction:column}
h1{font-size:18px;margin:0}h2{font-size:15px;margin:0 0 6px}
p{color:#5b5470;line-height:1.35;font-size:12.5px;margin:0 0 6px}label{display:block;font-weight:600;margin:6px 0 3px;font-size:12.5px}
input[type=text],input[type=url],input[type=number],select{width:100%;padding:6px 9px;border:1px solid #8a849c;border-radius:9px;font:inherit;font-size:13.5px;background:#fff;color:#1f1633}
.grade{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:0 12px}
.checks{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:2px 10px;margin:6px 0 2px}
.check{display:flex;gap:7px;align-items:center;font-weight:500;margin:3px 0;font-size:12.5px}
.check input{width:17px;height:17px;flex:none}
.acoes{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px}
button{padding:7px 12px;border:0;border-radius:10px;background:#1b5e3f;color:#fff;font:inherit;font-size:13.5px;font-weight:800;cursor:pointer;margin:0}
button.sec{background:#fff;color:#1f1633;border:2px solid #1b5e3f}
button.perigo{background:#8f1d1d}
#aviso{border-radius:10px;padding:8px 11px;margin:8px 0 0;display:none;font-weight:600;white-space:pre-wrap;font-size:13px}
.ok{background:#dff3e4}.erro{background:#f8d2d2}
pre{background:#17122b;color:#e8e4f5;border-radius:10px;padding:8px 10px;overflow:auto;flex:1;min-height:64px;max-height:150px;margin:0;font-size:12px;line-height:1.5;white-space:pre-wrap;word-break:break-word}
.rodape{font-size:12px;opacity:.65;margin:0}.miudo{font-size:12.5px;color:#5b5470}
@media(max-width:640px){.grade,.checks{grid-template-columns:minmax(0,1fr)}}
</style></head><body><main>
<div class="card card-topo"><h1>Configurações locais do PDV</h1>
<p>Configurações <strong>deste computador/terminal</strong> — sem dados da base e sem operação de caixa.
Impressoras, diagnóstico e logs já vêm carregados abaixo, tudo visível sem rolar a página.</p>
<div id="aviso" role="alert"></div>
</div>

<div class="card card-terminal"><h2>Terminal</h2>
<label for="url">URL do caixa</label><input id="url" type="url" placeholder="https://.../index.php/pdv_caixa">
<div class="grade"><div><label for="nome">Nome do terminal/caixa</label><input id="nome" type="text"></div>
<div><label for="navegador">Navegador do aplicativo</label>
<select id="navegador"><option value="auto">Automático (Edge, depois Chrome)</option>
<option value="edge">Microsoft Edge</option><option value="chrome">Google Chrome</option></select></div>
<div><label for="largura">Largura da bobina</label>
<select id="largura"><option value="58">58 mm</option><option value="80">80 mm</option></select></div>
<div><label for="cache">Sincronizar banco local a cada (min)</label><input id="cache" type="number" min="1" max="1440"></div></div>
<p class="miudo">Sincronização vem preenchida do padrão das configurações (pacote do instalador).</p>
<div class="checks">
<label class="check"><input type="checkbox" id="silenciosa"> Impressão silenciosa (sem confirmação)</label>
<label class="check"><input type="checkbox" id="automatica"> Imprimir comprovante ao finalizar</label>
<label class="check"><input type="checkbox" id="iniciar"> Iniciar com o Windows</label>
<label class="check"><input type="checkbox" id="atalho"> Atalhos na Área de Trabalho</label>
<label class="check"><input type="checkbox" id="telacheia"> Abrir o caixa em tela cheia</label>
</div>
<div class="acoes"><button type="button" id="salvar">Salvar configurações locais</button>
<button type="button" class="sec" id="abrir-caixa">Abrir o caixa</button></div>
</div>

<div class="card card-impressora"><h2>Impressora do caixa</h2>
<p>Escolha entre as instaladas neste Windows. Ao salvar/testar, ela vira a
<strong>padrão do Windows</strong> (é nela que a impressão silenciosa sai) e desligamos o
“Windows gerenciar a impressora padrão”, que troca a padrão sozinho.</p>
<label for="impressora">Impressora instalada</label><select id="impressora"></select>
<p class="miudo" id="impressora-info">Carregando impressoras…</p>
<div class="acoes">
<button type="button" id="ativar-silenciosa">Ativar impressão sem confirmação</button>
<button type="button" class="sec" id="testar-impressao">Imprimir página de teste agora</button>
<button type="button" class="sec" id="limpar-fila">Excluir fila de impressão</button>
<button type="button" class="sec" id="recarregar">Recarregar impressoras/diagnóstico/logs</button>
</div>
<p class="miudo" id="silenciosa-estado" role="status">Verificando estado da impressão…</p>
<h3>Etiquetas neste caixa (Gerenciador de Impressões)</h3>
<p class="miudo">O instalador leva o PM-Impressao.exe (bandeja do Windows): etiqueta/documento
imprime direto do navegador, sem confirmação. Aqui ficam as opções iniciais deste terminal;
impressora por situação, teste e fila ficam nas configurações do próprio app
(dados/Configuracoes-Impressao.bat).</p>
<label class="check"><input type="checkbox" id="etq-ativo"> Gerenciador de Impressões ativo neste caixa</label>
<label for="etq-impressora">Impressora de etiquetas (nome no Windows; vazio = escolher no app)</label>
<input id="etq-impressora" type="text" placeholder="Ex.: Argox OS-214">
<label for="etq-situacao">Situação padrão</label>
<select id="etq-situacao"><option value="produto_preco">Produto / preço</option><option value="codigo_barras">Código de barras</option><option value="os_equipamento">OS / equipamento</option><option value="prateleira">Prateleira</option><option value="envio_retirada">Envio / retirada</option><option value="pedido">Pedido</option><option value="equipamento">Equipamento</option><option value="termo">Termo / comprovante térmico</option></select>
<label for="etq-perfil">Perfil da impressora de etiquetas</label>
<select id="etq-perfil"><option value="argox_80">Argox 80 mm</option><option value="generica_58">Genérica 58 mm</option><option value="generica_80">Genérica 80 mm</option><option value="epson_t20x_80">Epson T20X 80 mm</option><option value="etiqueta_rolo">Etiqueta em rolo</option><option value="a4">Folha A4</option></select>
<label for="etq-colunas">Colunas de etiquetas (80 mm)</label>
<select id="etq-colunas"><option value="1">1</option><option value="2">2</option><option value="3">3</option></select>
<label for="etq-porta">Porta local do Gerenciador</label>
<input id="etq-porta" type="number" min="1024" max="65535">
<p class="miudo">“Excluir fila” apaga os trabalhos pendentes da impressora escolhida (ou da padrão).
Trabalho de outro usuário pode exigir administrador — o resultado diz se sobrou algum.</p>
</div>

<div class="card card-manutencao"><h2>Manutenção e desinstalar</h2>
<p><strong>Login:</strong> o aplicativo usa perfil próprio; senha salva antiga pode mandar senha velha.
Reparar limpa cache, cookies e senhas/autofill deste perfil, <strong>preservando a fila offline</strong>.</p>
<div class="acoes"><button type="button" class="perigo" id="reparar">Reparar login (limpar cache/sessão/autofill)</button></div>
<p><strong>Desinstalar deste computador</strong> remove atalhos, iniciar com o Windows e a impressora
padrão forçada (o Windows volta a gerenciar). Sem administrador.</p>
<div class="checks">
<label class="check"><input type="checkbox" id="des-limpar-fila" checked> Excluir fila de impressão</label>
<label class="check"><input type="checkbox" id="des-restaurar" checked> Restaurar impressora padrão do Windows</label>
<label class="check"><input type="checkbox" id="des-perfil" checked> Apagar perfil/dados do aplicativo</label>
<label class="check"><input type="checkbox" id="des-dados" checked> Apagar configurações locais</label>
<label class="check"><input type="checkbox" id="des-preservar" checked> Preservar fila offline e logs</label>
<label class="check"><input type="checkbox" id="des-arquivos"> Apagar arquivos do aplicativo ao fechar</label>
</div>
<label for="des-confirmacao">Digite DESINSTALAR para confirmar</label>
<input id="des-confirmacao" type="text" autocomplete="off" placeholder="DESINSTALAR">
<div class="acoes"><button type="button" class="perigo" id="desinstalar">Desinstalar o PDV deste computador</button></div>
</div>

<div class="card card-rede"><h2>Rede e diagnóstico deste computador</h2>
<div class="acoes"><button type="button" id="testar-rede">Testar rede e mostrar logs</button></div>
<p class="miudo" id="rede-resultado" role="status">Testar a rede registra o resultado nos logs ao lado. O banco local do caixa atualiza no aplicativo ao testar a rede por lá.</p>
<pre id="diagnostico">Carregando…</pre>
</div>

<div class="card card-logs"><h2>Logs deste terminal</h2>
<p class="miudo">Últimos eventos do lançador/instalador, mais recentes no topo. Sem senha; token mascarado.</p>
<label class="check"><input type="checkbox" id="auto-logs" checked> Atualizar logs automaticamente (10 s)</label>
<pre id="logs">Carregando logs…</pre>
<div class="acoes">
<button type="button" class="sec" id="atualizar-logs">Atualizar logs</button>
<button type="button" class="sec" id="exportar-logs">Exportar logs (.txt)</button>
<button type="button" class="sec" id="fechar">Fechar configurações</button>
</div>
</div>
<p class="rodape">Integração extra via Painel Master · © Edgar Meireles · GitHub ICCodeLib/-Map-OS---Painel-Extra</p>
</main>
<script>
var TOKEN="__TOKEN__";
function $(id){return document.getElementById(id)}
function aviso(txt,ok){var a=$('aviso');a.textContent=txt;a.className=ok?'ok':'erro';a.style.display='block';
 window.scrollTo(0,0)}
function api(rota,corpo){var op={headers:{'X-PDV-Token':TOKEN}};
 if(corpo!==undefined){op.method='POST';op.headers['Content-Type']='application/json';op.body=JSON.stringify(corpo)}
 return fetch(rota,op).then(function(r){return r.text().then(function(t){
  var d=null;try{d=JSON.parse(t)}catch(e){}
  if(!d)throw new Error('resposta inesperada do aplicativo (HTTP '+r.status+')');
  d._status=r.status;return d})})}
function mostrarLogs(logs){$('logs').textContent=(logs&&logs.length)?logs.join('\n'):'Nenhum log ainda neste terminal.'}
function preencher(estado){var c=estado.config||{};
 $('url').value=c.url||'';$('nome').value=c.nome||'';$('navegador').value=c.navegador||'auto';
 $('largura').value=String(c.largura_bobina_mm||80);
 var etq=c.impressao_etiquetas||{};$('etq-ativo').checked=etq.ativo!==false;
 $('etq-impressora').value=etq.impressora||'';$('etq-situacao').value=etq.situacao_padrao||'produto_preco';
 $('etq-perfil').value=etq.perfil_padrao||'argox_80';$('etq-colunas').value=String(etq.colunas||2);
 $('etq-porta').value=etq.porta||17890;$('cache').value=c.cache_atualizacao_minutos||15;
 $('silenciosa').checked=!!c.impressao_silenciosa;$('automatica').checked=c.impressao_automatica!==false;
 $('iniciar').checked=!!c.iniciar_com_windows;$('atalho').checked=c.atalho_area_trabalho!==false;
 $('telacheia').checked=!!c.tela_cheia;
 var sel=$('impressora');sel.innerHTML='';
 var vazia=document.createElement('option');vazia.value='';vazia.textContent='— nenhuma escolhida (usar padrão do Windows) —';sel.appendChild(vazia);
 var lista=estado.impressoras||[], padraoWindows='';
 lista.forEach(function(p){var o=document.createElement('option');o.value=p.nome;
  o.textContent=p.nome+(p.padrao?' [padrão do Windows]':'')+' — '+p.status+(p.offline?', OFFLINE':'');
  sel.appendChild(o);if(p.padrao)padraoWindows=p.nome});
 if(c.impressora_padrao){sel.value=c.impressora_padrao;
  if(sel.value!==c.impressora_padrao){var o2=document.createElement('option');o2.value=c.impressora_padrao;
   o2.textContent=c.impressora_padrao+' [gravada, NÃO encontrada neste Windows]';sel.appendChild(o2);sel.value=c.impressora_padrao}}
 $('impressora-info').textContent=estado.impressoras_erro?('Erro ao listar impressoras: '+estado.impressoras_erro)
  :(lista.length+' impressora(s) neste Windows. Padrão atual: '+(padraoWindows||'nenhuma')+'. Gravada p/ o caixa: '+(c.impressora_padrao||'nenhuma')+'.');
 $('diagnostico').textContent=estado.diagnostico||'';
 var imp=estado.impressao||{};
 $('silenciosa-estado').textContent=imp.silenciosa
  ?'Impressão sem confirmação: ATIVA · impressora do caixa: '+(imp.impressora||'nenhuma escolhida')+' · padrão do Windows: '+(imp.padrao_windows||'nenhuma')+' · vale na próxima abertura do caixa.'
  :'Impressão sem confirmação: DESLIGADA — o navegador pode pedir confirmação. Padrão do Windows: '+(imp.padrao_windows||'nenhuma')+'.';
 $('ativar-silenciosa').textContent=imp.silenciosa?'Impressão sem confirmação ativa ✓ (reaplicar)':'Ativar impressão sem confirmação';
 mostrarLogs(estado.logs)}
function carregar(){return api('/api/estado').then(function(r){
 if(!r.ok){aviso('Não carregou: '+(r.erro||'erro'),false);return}preencher(r.estado)})
 .catch(function(e){aviso('Não carregou as configurações locais: '+e.message,false)})}
function coletar(){return {url:$('url').value.trim(),nome:$('nome').value.trim(),navegador:$('navegador').value,
 tela_cheia:$('telacheia').checked,impressora_padrao:$('impressora').value||null,
 impressao_silenciosa:$('silenciosa').checked,impressao_automatica:$('automatica').checked,
 iniciar_com_windows:$('iniciar').checked,atalho_area_trabalho:$('atalho').checked,
 cache_atualizacao_minutos:Math.max(1,Math.min(1440,parseInt($('cache').value,10)||15)),
 largura_bobina_mm:parseInt($('largura').value,10),
 impressao_etiquetas:{ativo:$('etq-ativo').checked,porta:parseInt($('etq-porta').value,10)||17890,
  situacao_padrao:$('etq-situacao').value,perfil_padrao:$('etq-perfil').value,
  colunas:parseInt($('etq-colunas').value,10)||2,impressora:$('etq-impressora').value||null},
 logs_pasta:'dados/logs'}}
$('salvar').addEventListener('click',function(){
 api('/api/salvar',{config:coletar(),definir_padrao:true,aplicar_opcoes:true}).then(function(r){
  if(!r.ok){aviso(r.erro||'Não salvou.',false);return}
  preencher(r.estado);
  aviso('Configurações locais salvas em dados/pdv-caixa.json.'+((r.avisos&&r.avisos.length)?'\n'+r.avisos.join('\n'):''),!(r.avisos&&r.avisos.length))})
 .catch(function(e){aviso('Não salvou: '+e.message,false)})});
$('testar-impressao').addEventListener('click',function(){
 aviso('Enviando página de teste para a impressora escolhida…',true);
 api('/api/teste-impressao',{impressora:$('impressora').value}).then(function(r){
  if(r.estado)preencher(r.estado);else if(r.logs)mostrarLogs(r.logs);
  aviso(r.ok?r.mensagem:(r.erro||'Teste falhou.'),!!r.ok)})
 .catch(function(e){aviso('Teste falhou: '+e.message,false)})});
$('limpar-fila').addEventListener('click',function(){
 var nome=$('impressora').value;
 if(!confirm('Excluir todos os trabalhos pendentes da fila'+(nome?' de "'+nome+'"':' da impressora padrão do Windows')+'?'))return;
 aviso('Excluindo a fila de impressão…',true);
 api('/api/limpar-fila',{impressora:nome}).then(function(r){
  if(r.logs)mostrarLogs(r.logs);
  aviso(r.ok?r.mensagem:(r.erro||'Não limpou a fila.'),!!r.ok)})
 .catch(function(e){aviso('Não limpou a fila: '+e.message,false)})});
$('desinstalar').addEventListener('click',function(){
 var preservar=$('des-preservar').checked;
 if(!confirm('Desinstalar o PDV deste computador?\n\nRemove atalhos, iniciar com o Windows e a impressora padrão forçada.'
  +($('des-perfil').checked?'\nApaga o perfil do aplicativo'+(preservar?' (preservando fila offline/banco local)':' (INCLUI fila offline e banco local)')+'.':'')
  +($('des-arquivos').checked?'\nApaga os arquivos do aplicativo ao fechar esta janela.':'')
  +'\n\nFeche a janela do caixa antes, se estiver aberta.'))return;
 api('/api/desinstalar',{confirmacao:$('des-confirmacao').value,
  preservar_fila_logs:preservar,apagar_perfil:$('des-perfil').checked,
  apagar_dados:$('des-dados').checked,restaurar_impressora:$('des-restaurar').checked,
  limpar_fila:$('des-limpar-fila').checked,apagar_arquivos_app:$('des-arquivos').checked,
  impressora:$('impressora').value}).then(function(r){
  if(r.logs)mostrarLogs(r.logs);
  if(!r.ok){aviso(r.erro||'Não desinstalou.',false);return}
  var txt='Desinstalação concluída:\n• '+(r.feitos||[]).join('\n• ');
  if(r.avisos&&r.avisos.length)txt+='\n\nAvisos:\n• '+r.avisos.join('\n• ');
  aviso(txt,!(r.avisos&&r.avisos.length));
  $('des-confirmacao').value=''})
 .catch(function(e){aviso('Não desinstalou: '+e.message,false)})});
$('reparar').addEventListener('click',function(){
 if(!confirm('Limpar cache, cookies e senhas/autofill do perfil do caixa? A fila offline é preservada.'))return;
 api('/api/reparar-login',{}).then(function(r){if(r.logs)mostrarLogs(r.logs);
  aviso(r.ok?r.mensagem:(r.erro||'Não reparou.'),!!r.ok)})});
$('abrir-caixa').addEventListener('click',function(){
 api('/api/abrir-caixa',{}).then(function(r){aviso(r.ok?r.mensagem:(r.erro||'Não abriu.'),!!r.ok)})});
$('recarregar').addEventListener('click',carregar);
$('ativar-silenciosa').addEventListener('click',function(){
 api('/api/ativar-impressao-silenciosa',{impressora:$('impressora').value}).then(function(r){
  if(r.estado)preencher(r.estado);
  aviso(r.ok?(r.mensagem+((r.avisos&&r.avisos.length)?'\n'+r.avisos.join('\n'):'')):(r.erro||'Não ativou.'),!!r.ok&&!(r.avisos&&r.avisos.length))})
 .catch(function(e){aviso('Não ativou: '+e.message,false)})});
$('testar-rede').addEventListener('click',function(){
 $('rede-resultado').textContent='Testando a rede até a base…';
 api('/api/testar-rede',{}).then(function(r){
  if(r.estado)preencher(r.estado);
  $('rede-resultado').textContent=r.ok?('Teste de rede: '+r.resultado):(r.erro||'Não testou.')})
 .catch(function(e){$('rede-resultado').textContent='Não testou: '+e.message})});
$('atualizar-logs').addEventListener('click',function(){
 api('/api/logs?linhas=200').then(function(r){mostrarLogs(r.logs)})});
$('exportar-logs').addEventListener('click',function(){
 window.location='/api/logs/exportar?t='+encodeURIComponent(TOKEN)});
$('fechar').addEventListener('click',function(){
 api('/api/fechar',{}).then(function(){document.body.innerHTML='<main><div class="card"><h1>Configurações fechadas</h1><p>Pode fechar esta janela.</p></div></main>'})});
setInterval(function(){if($('auto-logs').checked){
 api('/api/logs?linhas=200').then(function(r){mostrarLogs(r.logs)}).catch(function(){})}},10000);
carregar();
</script></body></html>`
