// PM-Impressao.exe — Gerenciador de Impressões do Painel Master
// (módulo Etiquetas). Autor: Edgar Meireles · Licença MIT.
//
// Fica na bandeja do Windows (ao lado do relógio) e recebe do
// navegador, em http://127.0.0.1:17890, trabalhos de etiqueta e de
// documento SEM confirmação do usuário, imprimindo direto (spool
// RAW) na impressora configurada para a situação. Cada terminal
// configura a própria impressora por situação — o nome pode mudar
// no Windows, por isso há busca por trecho e aviso de "não
// encontrada" sem trocar a configuração sozinho.
//
// Sem senha nem chave da base/Painel neste programa: configurações
// e log de impressão sincronizam com o módulo pelo navegador já
// logado (relay): o JS do módulo lê /api/estado e
// /api/logs-pendentes daqui e posta no controller da base, que fala
// com o Painel com a chave da instalação (nunca neste .exe).
// Protocolo completo: docs/GERENCIADOR-IMPRESSOES.md do módulo.
//
// Modos: (sem argumento) bandeja+servidor · --configuracoes abre a
// página local · --teste-impressao [situacao] · --limpar-fila
// [situacao] · --listar-impressoras · --instalar-iniciar (iniciar
// com o Windows) · --ajuda
package main

import (
	"crypto/rand"
	"crypto/subtle"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"os"
	"path/filepath"
	"sort"
	"strings"
	"sync"
	"time"
)

const versaoApp = "1.0.0"
const portaPadrao = 17890

// Situações conhecidas (mesmas do módulo Etiquetas + documento).
// Mesmos tipos de impressão do Gerenciador (impressoesTipos no
// Core) + "documento" (apelido de termo) e "padrao" (fallback).
var situacoesConhecidas = []struct{ Chave, Rotulo string }{
	{"produto_preco", "Etiqueta de produto / preço"},
	{"codigo_barras", "Etiqueta de código de barras"},
	{"os_equipamento", "Etiqueta de OS (QR)"},
	{"prateleira", "Etiqueta de prateleira"},
	{"envio_retirada", "Etiqueta de envio / retirada"},
	{"lote_balanco", "Etiqueta de lote do balanço"},
	{"troca_devolucao", "Etiqueta de troca / devolução"},
	{"pedido", "Etiqueta de pedido"},
	{"equipamento", "Etiqueta de equipamento"},
	{"pdv_comprovante", "PDV — comprovante de venda"},
	{"pdv_reducao_z", "PDV — Redução Z / fechamento"},
	{"documento_a4", "Documento A4"},
	{"termo", "Termo / comprovante térmico avulso"},
	{"documento", "Documento (apelido de termo)"},
	{"padrao", "Padrão (situação sem configuração própria)"},
}

func situacaoValida(chave string) bool {
	for _, s := range situacoesConhecidas {
		if s.Chave == chave {
			return true
		}
	}
	return false
}

// SituacaoConfig: impressora e posicionamento deste terminal.
type SituacaoConfig struct {
	Impressora         string  `json:"impressora"`                    // nome exato no Windows
	ImpressoraBusca    string  `json:"impressora_busca,omitempty"`    // trecho p/ achar se o nome mudar
	Perfil             string  `json:"perfil"`                        // argox_80|generica_58|generica_80|epson_t20x_80
	Colunas            int     `json:"colunas,omitempty"`             // etiquetas lado a lado (1|2|3, 80 mm)
	LarguraEtiquetaMM  float64 `json:"largura_etiqueta_mm,omitempty"` // referência/ajuste
	AlturaEtiquetaMM   float64 `json:"altura_etiqueta_mm,omitempty"`
	MargemEsquerdaMM   float64 `json:"margem_esquerda_mm,omitempty"`
	MargemTopoMM       float64 `json:"margem_topo_mm,omitempty"`
	EspacamentoColunas int     `json:"espacamento_colunas,omitempty"` // espaços entre colunas
	AvancoMM           float64 `json:"avanco_mm,omitempty"`           // avanço ao fim do trabalho
	Cortar             *bool   `json:"cortar,omitempty"`              // nil = padrão do perfil
	Copias             int     `json:"copias,omitempty"`              // cópias do trabalho inteiro
}

type configApp struct {
	TerminalID        string   `json:"terminal_id"`
	TerminalNome      string   `json:"terminal_nome"`
	Porta             int      `json:"porta"`
	Token             string   `json:"token,omitempty"`              // se definido, navegador manda X-PM-Impressao-Token
	OrigensPermitidas []string `json:"origens_permitidas,omitempty"` // hosts da base; vazio = qualquer origem local
	PermitirRaw       bool     `json:"permitir_raw,omitempty"`       // aceitar bytes ESC/POS prontos (base64)
	// Sincronização direta opcional do log (mesmo contrato do
	// Servidor-Impressoes.ps1): painel_url + module_key +
	// servidor_token (gerado no Gerenciador). Vazio = só pelo
	// navegador logado (relay), sem chave neste PC.
	PainelURL     string                    `json:"painel_url,omitempty"`
	ModuleKey     string                    `json:"module_key,omitempty"`
	ServidorToken string                    `json:"servidor_token,omitempty"`
	Situacoes     map[string]SituacaoConfig `json:"situacoes"`
}

func configPadrao() configApp {
	situacoes := map[string]SituacaoConfig{}
	for _, s := range situacoesConhecidas {
		situacoes[s.Chave] = SituacaoConfig{Perfil: "generica_80", Colunas: 1, Copias: 1}
	}
	return configApp{Porta: portaPadrao, Situacoes: situacoes}
}

func novoTerminalID() string {
	b := make([]byte, 8)
	_, _ = rand.Read(b)
	return "term-" + hex.EncodeToString(b)
}

func pastaDados(dir string) string { return filepath.Join(dir, "dados") }
func caminhoConfig(dir string) string {
	return filepath.Join(pastaDados(dir), "pm-impressao.json")
}

func carregarConfig(dir string) configApp {
	cfg := configPadrao()
	if dados, err := os.ReadFile(caminhoConfig(dir)); err == nil {
		_ = json.Unmarshal(dados, &cfg)
	}
	if cfg.Porta < 1024 || cfg.Porta > 65535 {
		cfg.Porta = portaPadrao
	}
	if cfg.Situacoes == nil {
		cfg.Situacoes = map[string]SituacaoConfig{}
	}
	for _, s := range situacoesConhecidas {
		atual, ok := cfg.Situacoes[s.Chave]
		if !ok {
			atual = SituacaoConfig{Perfil: "generica_80", Colunas: 1, Copias: 1}
		}
		if _, ok := perfis[atual.Perfil]; !ok {
			atual.Perfil = "generica_80"
		}
		if atual.Colunas < 1 || atual.Colunas > 3 {
			atual.Colunas = 1
		}
		if atual.Copias < 1 || atual.Copias > 20 {
			atual.Copias = 1
		}
		cfg.Situacoes[s.Chave] = atual
	}
	if cfg.TerminalID == "" {
		cfg.TerminalID = novoTerminalID()
		_ = salvarConfig(dir, cfg)
	}
	return cfg
}

func salvarConfig(dir string, cfg configApp) error {
	if err := os.MkdirAll(pastaDados(dir), 0o755); err != nil {
		return err
	}
	dados, err := json.MarshalIndent(cfg, "", "  ")
	if err != nil {
		return err
	}
	destino := caminhoConfig(dir)
	if atual, err := os.ReadFile(destino); err == nil {
		_ = os.WriteFile(destino+".bak", atual, 0o644)
	}
	tmp := destino + ".tmp"
	if err := os.WriteFile(tmp, dados, 0o644); err != nil {
		return err
	}
	return os.Rename(tmp, destino)
}

// situacaoConfig resolve a situação pedida caindo p/ "padrao".
func (c configApp) situacaoConfig(chave string) (SituacaoConfig, string) {
	if cfg, ok := c.Situacoes[chave]; ok && cfg.Impressora != "" {
		return cfg, chave
	}
	if cfg, ok := c.Situacoes["padrao"]; ok && chave != "padrao" {
		return cfg, "padrao"
	}
	return c.Situacoes[chave], chave
}

// resolverImpressora acha o nome atual no Windows: exato → caixa
// alta/baixa → trecho configurado → trecho do nome gravado. Nome
// mudou e nada bate: devolve o gravado com encontrada=false (o erro
// de impressão diz o nome e lista as disponíveis; nunca imprime na
// impressora errada em silêncio).
func resolverImpressora(cfg SituacaoConfig, lista []impressoraInfo) (string, bool) {
	nome := strings.TrimSpace(cfg.Impressora)
	if nome == "" {
		for _, imp := range lista {
			if imp.Padrao {
				return imp.Nome, true
			}
		}
		return "", false
	}
	for _, imp := range lista {
		if imp.Nome == nome {
			return imp.Nome, true
		}
	}
	for _, imp := range lista {
		if strings.EqualFold(imp.Nome, nome) {
			return imp.Nome, true
		}
	}
	busca := strings.TrimSpace(cfg.ImpressoraBusca)
	if busca == "" {
		busca = nome
	}
	var achadas []string
	for _, imp := range lista {
		if strings.Contains(strings.ToLower(imp.Nome), strings.ToLower(busca)) {
			achadas = append(achadas, imp.Nome)
		}
	}
	if len(achadas) == 1 {
		return achadas[0], true
	}
	return nome, false
}

// ------------------------------------------------------------------
// Log de impressão: arquivo local + fila p/ sincronizar com o módulo
// (relay do navegador). Cada registro tem uuid: o Painel grava
// idempotente e o navegador confirma aqui p/ sair da fila.
// ------------------------------------------------------------------

// Nomes de campo do contrato impressoes/log do Painel
// (app_impressoes_log): o relay do navegador e a sincronização
// direta mandam este objeto como item, sem tradução.
type registroLog struct {
	UUID           string `json:"uuid"`
	ImpressoEm     string `json:"impresso_em"`
	TerminalID     string `json:"terminal_id"`
	TipoImpressao  string `json:"tipo_impressao"`
	Tipo           string `json:"tipo"` // etiqueta|documento|teste (local)
	ImpressoraNome string `json:"impressora_nome"`
	Perfil         string `json:"perfil"`
	Quantidade     int    `json:"quantidade"`
	Status         string `json:"status"` // ok|erro
	Detalhe        string `json:"detalhe,omitempty"`
	Origem         string `json:"origem,omitempty"`
	DocumentoTipo  string `json:"documento_tipo,omitempty"`
	DocumentoRef   string `json:"documento_ref,omitempty"`
	ModeloNome     string `json:"modelo_nome,omitempty"`
	UsuarioNome    string `json:"usuario_nome,omitempty"`
}

type filaLogs struct {
	mu        sync.Mutex
	dir       string
	pendentes []registroLog
}

func caminhoFila(dir string) string {
	return filepath.Join(pastaDados(dir), "logs-impressao-pendentes.json")
}

func abrirFila(dir string) *filaLogs {
	f := &filaLogs{dir: dir}
	if dados, err := os.ReadFile(caminhoFila(dir)); err == nil {
		_ = json.Unmarshal(dados, &f.pendentes)
	}
	return f
}

func (f *filaLogs) gravar() {
	_ = os.MkdirAll(pastaDados(f.dir), 0o755)
	dados, _ := json.MarshalIndent(f.pendentes, "", "  ")
	tmp := caminhoFila(f.dir) + ".tmp"
	if os.WriteFile(tmp, dados, 0o644) == nil {
		_ = os.Rename(tmp, caminhoFila(f.dir))
	}
}

func (f *filaLogs) adicionar(r registroLog) {
	f.mu.Lock()
	defer f.mu.Unlock()
	f.pendentes = append(f.pendentes, r)
	if len(f.pendentes) > 1000 { // teto: descarta os mais antigos
		f.pendentes = f.pendentes[len(f.pendentes)-1000:]
	}
	f.gravar()
	// Log legível local (rotação simples em 1 MB).
	pasta := filepath.Join(pastaDados(f.dir), "logs")
	_ = os.MkdirAll(pasta, 0o755)
	arquivo := filepath.Join(pasta, "pm-impressao.log")
	if info, err := os.Stat(arquivo); err == nil && info.Size() > 1024*1024 {
		_ = os.Rename(arquivo, arquivo+".1")
	}
	if arq, err := os.OpenFile(arquivo, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o644); err == nil {
		fmt.Fprintf(arq, "%s [%s] %s %s impressora=%q qtd=%d %s\n",
			r.ImpressoEm, r.Status, r.Tipo, r.TipoImpressao, r.ImpressoraNome, r.Quantidade, r.Detalhe)
		arq.Close()
	}
}

func (f *filaLogs) listar() []registroLog {
	f.mu.Lock()
	defer f.mu.Unlock()
	saida := make([]registroLog, len(f.pendentes))
	copy(saida, f.pendentes)
	return saida
}

func (f *filaLogs) confirmar(uuids []string) int {
	f.mu.Lock()
	defer f.mu.Unlock()
	conjunto := map[string]bool{}
	for _, u := range uuids {
		conjunto[u] = true
	}
	antes := len(f.pendentes)
	restantes := f.pendentes[:0]
	for _, r := range f.pendentes {
		if !conjunto[r.UUID] {
			restantes = append(restantes, r)
		}
	}
	f.pendentes = restantes
	f.gravar()
	return antes - len(restantes)
}

func novoUUID() string {
	b := make([]byte, 16)
	_, _ = rand.Read(b)
	b[6] = (b[6] & 0x0F) | 0x40
	b[8] = (b[8] & 0x3F) | 0x80
	return fmt.Sprintf("%x-%x-%x-%x-%x", b[0:4], b[4:6], b[6:8], b[8:10], b[10:16])
}

// ------------------------------------------------------------------
// Servidor localhost
// ------------------------------------------------------------------

type servidor struct {
	dir  string
	fila *filaLogs
	mu   sync.Mutex // serializa impressão (uma por vez neste terminal)
}

type pedidoImpressao struct {
	Situacao      string          `json:"situacao"`
	Tipo          string          `json:"tipo"` // etiqueta|documento
	Itens         []ItemImpressao `json:"itens,omitempty"`
	Linhas        []Linha         `json:"linhas,omitempty"`
	Codigo        *Codigo         `json:"codigo,omitempty"`
	Copias        int             `json:"copias,omitempty"`
	Origem        string          `json:"origem,omitempty"`
	RawBase64     string          `json:"raw_base64,omitempty"`
	DocumentoTipo string          `json:"documento_tipo,omitempty"`
	DocumentoRef  string          `json:"documento_ref,omitempty"`
	ModeloNome    string          `json:"modelo_nome,omitempty"`
	UsuarioNome   string          `json:"usuario_nome,omitempty"`
}

// imprimirRaw é a costura com a plataforma (testes trocam).
var imprimirRaw = imprimirRawPlataforma
var listarImpressorasFn = listarImpressorasPlataforma
var limparFilaFn = limparFilaPlataforma

func (s *servidor) executar(pedido pedidoImpressao) (registroLog, error) {
	cfg := carregarConfig(s.dir)
	situacao := pedido.Situacao
	if situacao == "" {
		situacao = "padrao"
	}
	if !situacaoValida(situacao) {
		return registroLog{}, fmt.Errorf("situação desconhecida: %q (válidas: os tipos do Gerenciador de Impressões, documento ou padrao)", situacao)
	}
	sitCfg, _ := cfg.situacaoConfig(situacao)
	perfil := perfilPorChave(sitCfg.Perfil)
	lista, _ := listarImpressorasFn()
	nomeImpressora, encontrada := resolverImpressora(sitCfg, lista)
	registro := registroLog{
		UUID: novoUUID(), ImpressoEm: time.Now().Format("2006-01-02 15:04:05"),
		TerminalID: cfg.TerminalID, TipoImpressao: situacao, Tipo: pedido.Tipo,
		ImpressoraNome: nomeImpressora, Perfil: perfil.Chave, Origem: pedido.Origem,
		DocumentoTipo: pedido.DocumentoTipo, DocumentoRef: pedido.DocumentoRef,
		ModeloNome: pedido.ModeloNome, UsuarioNome: pedido.UsuarioNome,
	}
	erroFinal := func(err error) (registroLog, error) {
		registro.Status = "erro"
		registro.Detalhe = err.Error()
		s.fila.adicionar(registro)
		return registro, err
	}
	if nomeImpressora == "" {
		return erroFinal(fmt.Errorf("nenhuma impressora configurada para a situação %s nem padrão no Windows. Abra as configurações do Gerenciador de Impressões (ícone na bandeja) e escolha a impressora deste terminal.", situacao))
	}
	if !encontrada && len(lista) > 0 {
		nomes := make([]string, 0, len(lista))
		for _, imp := range lista {
			nomes = append(nomes, imp.Nome)
		}
		sort.Strings(nomes)
		return erroFinal(fmt.Errorf("impressora %q da situação %s não encontrada neste Windows (nome mudou?). Disponíveis: %s. Ajuste nas configurações do Gerenciador de Impressões.", nomeImpressora, situacao, strings.Join(nomes, "; ")))
	}
	var dados []byte
	quantidade := 1
	var err error
	switch {
	case pedido.RawBase64 != "":
		if !cfg.PermitirRaw {
			return erroFinal(fmt.Errorf("impressão de bytes prontos (raw) desligada neste terminal"))
		}
		dados, err = base64.StdEncoding.DecodeString(pedido.RawBase64)
		if err != nil {
			return erroFinal(fmt.Errorf("raw_base64 inválido"))
		}
	case pedido.Tipo == "etiqueta":
		dados, quantidade, err = renderizarEtiquetas(perfil, sitCfg, pedido.Itens)
		if err != nil {
			return erroFinal(err)
		}
	case pedido.Tipo == "documento" || pedido.Tipo == "teste":
		if len(pedido.Linhas) == 0 && pedido.Codigo == nil {
			return erroFinal(fmt.Errorf("documento sem linhas"))
		}
		dados = renderizarDocumento(perfil, sitCfg, pedido.Linhas, pedido.Codigo)
	default:
		return erroFinal(fmt.Errorf("tipo desconhecido: %q (use etiqueta ou documento)", pedido.Tipo))
	}
	copias := pedido.Copias
	if copias < 1 {
		copias = sitCfg.Copias
	}
	if copias > 20 {
		copias = 20
	}
	s.mu.Lock()
	defer s.mu.Unlock()
	for i := 0; i < copias; i++ {
		if err := imprimirRaw(s.dir, nomeImpressora, dados, "Painel Master — "+situacao); err != nil {
			return erroFinal(fmt.Errorf("não imprimiu em %q: %v", nomeImpressora, err))
		}
	}
	registro.Quantidade = quantidade * copias
	registro.Status = "ok"
	s.fila.adicionar(registro)
	if cfg.PainelURL != "" && cfg.ModuleKey != "" && cfg.ServidorToken != "" {
		go func() { _, _ = s.sincronizarDireto() }()
	}
	return registro, nil
}

func (s *servidor) autorizado(r *http.Request) bool {
	cfg := carregarConfig(s.dir)
	if cfg.Token != "" {
		recebido := r.Header.Get("X-PM-Impressao-Token")
		if subtle.ConstantTimeCompare([]byte(recebido), []byte(cfg.Token)) != 1 {
			return false
		}
	}
	if len(cfg.OrigensPermitidas) > 0 {
		origem := r.Header.Get("Origin")
		if origem == "" {
			return true // página local/curl neste PC
		}
		for _, permitida := range cfg.OrigensPermitidas {
			if strings.Contains(origem, permitida) {
				return true
			}
		}
		return false
	}
	return true
}

// cors: o navegador da base (https) chama 127.0.0.1 — precisa de
// CORS + Private Network Access liberados na resposta.
func cors(w http.ResponseWriter, r *http.Request) {
	origem := r.Header.Get("Origin")
	if origem == "" {
		origem = "*"
	}
	w.Header().Set("Access-Control-Allow-Origin", origem)
	w.Header().Set("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
	w.Header().Set("Access-Control-Allow-Headers", "Content-Type, X-PM-Impressao-Token")
	w.Header().Set("Access-Control-Allow-Private-Network", "true")
	w.Header().Set("Vary", "Origin")
}

func responderJSON(w http.ResponseWriter, status int, dados any) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.Header().Set("Cache-Control", "no-store")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(dados)
}

func (s *servidor) rotas() http.Handler {
	mux := http.NewServeMux()
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.URL.Path != "/" {
			responderJSON(w, 404, map[string]any{"ok": false, "erro": "rota não encontrada"})
			return
		}
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		_, _ = io.WriteString(w, paginaConfiguracoes)
	})
	mux.HandleFunc("/api/estado", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		cfg := carregarConfig(s.dir)
		lista, errImp := listarImpressorasFn()
		situacoes := map[string]any{}
		for chave, sit := range cfg.Situacoes {
			nome, encontrada := resolverImpressora(sit, lista)
			situacoes[chave] = map[string]any{
				"config": sit, "impressora_resolvida": nome, "encontrada": encontrada,
			}
		}
		estado := map[string]any{
			"ok": true, "app": "pm-impressao", "versao": versaoApp,
			"terminal_id": cfg.TerminalID, "terminal_nome": cfg.TerminalNome,
			"porta": cfg.Porta, "token_definido": cfg.Token != "",
			"permitir_raw": cfg.PermitirRaw, "origens_permitidas": cfg.OrigensPermitidas,
			"painel_url":              cfg.PainelURL,
			"sync_direta_configurada": cfg.PainelURL != "" && cfg.ModuleKey != "" && cfg.ServidorToken != "",
			"situacoes":               situacoes, "perfis": perfis,
			"impressoras": lista, "logs_pendentes": len(s.fila.listar()),
		}
		if errImp != nil {
			estado["impressoras_erro"] = errImp.Error()
		}
		if lista == nil {
			estado["impressoras"] = []impressoraInfo{}
		}
		responderJSON(w, 200, estado)
	})
	mux.HandleFunc("/api/imprimir", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		if r.Method != http.MethodPost {
			responderJSON(w, 405, map[string]any{"ok": false, "erro": "use POST"})
			return
		}
		if !s.autorizado(r) {
			responderJSON(w, 403, map[string]any{"ok": false, "erro": "origem ou token não autorizado neste terminal (configurações do Gerenciador de Impressões)"})
			return
		}
		var pedido pedidoImpressao
		if err := json.NewDecoder(io.LimitReader(r.Body, 2<<20)).Decode(&pedido); err != nil {
			responderJSON(w, 422, map[string]any{"ok": false, "erro": "JSON inválido: " + err.Error()})
			return
		}
		registro, err := s.executar(pedido)
		if err != nil {
			responderJSON(w, 422, map[string]any{"ok": false, "erro": err.Error(), "log": registro})
			return
		}
		responderJSON(w, 200, map[string]any{"ok": true, "log": registro,
			"mensagem": fmt.Sprintf("Impresso em %q (%d).", registro.ImpressoraNome, registro.Quantidade)})
	})
	mux.HandleFunc("/api/teste", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		var pedido struct {
			Situacao string `json:"situacao"`
		}
		_ = json.NewDecoder(io.LimitReader(r.Body, 64<<10)).Decode(&pedido)
		if pedido.Situacao == "" {
			pedido.Situacao = "padrao"
		}
		cfg := carregarConfig(s.dir)
		sitCfg, _ := cfg.situacaoConfig(pedido.Situacao)
		perfil := perfilPorChave(sitCfg.Perfil)
		registro, err := s.executar(pedidoImpressao{
			Situacao: pedido.Situacao, Tipo: "teste", Origem: "teste-local",
			Linhas: []Linha{
				{Texto: "Painel Master", Estilo: "titulo"},
				{Texto: "Teste do Gerenciador de Impressões", Estilo: "centro"},
				{Texto: "Situação: " + pedido.Situacao},
				{Texto: "Perfil: " + perfil.Rotulo},
				{Texto: "Colunas: " + fmt.Sprint(max(1, sitCfg.Colunas))},
				{Texto: "Terminal: " + cfg.TerminalNome + " (" + cfg.TerminalID + ")"},
				{Texto: time.Now().Format("02/01/2006 15:04:05")},
				{Texto: "Acentuação: çãõ é à ü º ª"},
				{Estilo: "separador"},
			},
			Codigo: &Codigo{Valor: "7890000000017", Tipo: "barras", Formato: "ean13", Texto: "7890000000017"},
		})
		if err != nil {
			responderJSON(w, 422, map[string]any{"ok": false, "erro": err.Error(), "log": registro})
			return
		}
		responderJSON(w, 200, map[string]any{"ok": true, "log": registro,
			"mensagem": "Página de teste enviada para " + registro.ImpressoraNome + "."})
	})
	mux.HandleFunc("/api/limpar-fila", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		var pedido struct {
			Situacao   string `json:"situacao"`
			Impressora string `json:"impressora"`
		}
		_ = json.NewDecoder(io.LimitReader(r.Body, 64<<10)).Decode(&pedido)
		nome := strings.TrimSpace(pedido.Impressora)
		if nome == "" {
			cfg := carregarConfig(s.dir)
			situacao := pedido.Situacao
			if situacao == "" {
				situacao = "padrao"
			}
			sitCfg, _ := cfg.situacaoConfig(situacao)
			lista, _ := listarImpressorasFn()
			nome, _ = resolverImpressora(sitCfg, lista)
		}
		msg, err := limparFilaFn(nome)
		if err != nil {
			responderJSON(w, 422, map[string]any{"ok": false, "erro": err.Error()})
			return
		}
		responderJSON(w, 200, map[string]any{"ok": true, "mensagem": msg})
	})
	mux.HandleFunc("/api/config", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		// Só a página local (sem Origin de outro site) salva config.
		if origem := r.Header.Get("Origin"); origem != "" &&
			!strings.Contains(origem, "127.0.0.1") && !strings.Contains(origem, "localhost") {
			responderJSON(w, 403, map[string]any{"ok": false, "erro": "configuração só pela página local deste computador"})
			return
		}
		var nova configApp
		if err := json.NewDecoder(io.LimitReader(r.Body, 256<<10)).Decode(&nova); err != nil {
			responderJSON(w, 422, map[string]any{"ok": false, "erro": "JSON inválido"})
			return
		}
		atual := carregarConfig(s.dir)
		nova.TerminalID = atual.TerminalID // identidade do terminal não troca pela tela
		// Token não volta no /api/estado (não vaza p/ outros sites):
		// vazio mantém o atual; "-" limpa.
		if nova.Token == "" {
			nova.Token = atual.Token
		} else if nova.Token == "-" {
			nova.Token = ""
		}
		if nova.ModuleKey == "" {
			nova.ModuleKey = atual.ModuleKey
		} else if nova.ModuleKey == "-" {
			nova.ModuleKey = ""
		}
		if nova.ServidorToken == "" {
			nova.ServidorToken = atual.ServidorToken
		} else if nova.ServidorToken == "-" {
			nova.ServidorToken = ""
		}
		if nova.Porta < 1024 || nova.Porta > 65535 {
			nova.Porta = atual.Porta
		}
		if err := salvarConfig(s.dir, nova); err != nil {
			responderJSON(w, 500, map[string]any{"ok": false, "erro": err.Error()})
			return
		}
		aviso := ""
		if nova.Porta != atual.Porta {
			aviso = " Porta nova vale ao fechar e abrir o Gerenciador de Impressões."
		}
		responderJSON(w, 200, map[string]any{"ok": true, "mensagem": "Configurações salvas neste terminal." + aviso})
	})
	mux.HandleFunc("/api/logs-pendentes", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		if !s.autorizado(r) {
			responderJSON(w, 403, map[string]any{"ok": false, "erro": "origem ou token não autorizado"})
			return
		}
		cfg := carregarConfig(s.dir)
		responderJSON(w, 200, map[string]any{"ok": true,
			"terminal_id": cfg.TerminalID, "terminal_nome": cfg.TerminalNome,
			"logs": s.fila.listar()})
	})
	mux.HandleFunc("/api/sincronizar-direto", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		msg, err := s.sincronizarDireto()
		if err != nil {
			responderJSON(w, 422, map[string]any{"ok": false, "erro": err.Error()})
			return
		}
		responderJSON(w, 200, map[string]any{"ok": true, "mensagem": msg,
			"pendentes": len(s.fila.listar())})
	})
	mux.HandleFunc("/api/logs-confirmar", func(w http.ResponseWriter, r *http.Request) {
		cors(w, r)
		if r.Method == http.MethodOptions {
			w.WriteHeader(204)
			return
		}
		if !s.autorizado(r) {
			responderJSON(w, 403, map[string]any{"ok": false, "erro": "origem ou token não autorizado"})
			return
		}
		var pedido struct {
			UUIDs []string `json:"uuids"`
		}
		_ = json.NewDecoder(io.LimitReader(r.Body, 256<<10)).Decode(&pedido)
		removidos := s.fila.confirmar(pedido.UUIDs)
		responderJSON(w, 200, map[string]any{"ok": true, "removidos": removidos,
			"pendentes": len(s.fila.listar())})
	})
	return mux
}

// sincronizarDireto envia o log pendente ao Painel pela rota
// impressoes/log/sincronizar (module_key + servidor_token), mesmo
// contrato do Servidor-Impressoes.ps1. Opcional: sem os três campos
// no config, quem sincroniza é o navegador logado (relay).
func (s *servidor) sincronizarDireto() (string, error) {
	cfg := carregarConfig(s.dir)
	if cfg.PainelURL == "" || cfg.ModuleKey == "" || cfg.ServidorToken == "" {
		return "", fmt.Errorf("sincronização direta não configurada (painel_url, module_key e servidor_token nas configurações locais); o log sincroniza pelo navegador logado na base")
	}
	pendentes := s.fila.listar()
	if len(pendentes) == 0 {
		return "Log já sincronizado.", nil
	}
	if len(pendentes) > 500 {
		pendentes = pendentes[:500]
	}
	corpo, _ := json.Marshal(map[string]any{
		"servidor_token": cfg.ServidorToken, "itens": pendentes})
	url := strings.TrimRight(cfg.PainelURL, "/") +
		"/index.php?api=modulos&route=impressoes/log/sincronizar"
	req, err := http.NewRequest(http.MethodPost, url, strings.NewReader(string(corpo)))
	if err != nil {
		return "", err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-Module-Key", cfg.ModuleKey)
	cliente := &http.Client{Timeout: 30 * time.Second}
	resp, err := cliente.Do(req)
	if err != nil {
		return "", fmt.Errorf("Painel inacessível p/ sincronizar o log: %v", err)
	}
	defer resp.Body.Close()
	var resposta struct {
		OK   bool `json:"ok"`
		Data struct {
			Aceitos  int    `json:"aceitos"`
			Mensagem string `json:"mensagem"`
		} `json:"data"`
		Error struct {
			Message string `json:"message"`
		} `json:"error"`
	}
	_ = json.NewDecoder(io.LimitReader(resp.Body, 256<<10)).Decode(&resposta)
	if !resposta.OK {
		msg := resposta.Error.Message
		if msg == "" {
			msg = fmt.Sprintf("Painel respondeu HTTP %d em %s", resp.StatusCode, url)
		}
		return "", fmt.Errorf("Painel recusou a sincronização do log: %s", msg)
	}
	uuids := make([]string, 0, len(pendentes))
	for _, item := range pendentes {
		uuids = append(uuids, item.UUID)
	}
	s.fila.confirmar(uuids)
	if resposta.Data.Mensagem != "" {
		return resposta.Data.Mensagem, nil
	}
	return fmt.Sprintf("%d impressão(ões) sincronizada(s).", resposta.Data.Aceitos), nil
}

func main() {
	exe, _ := os.Executable()
	dir := filepath.Dir(exe)
	if wd, err := os.Getwd(); err == nil && os.Getenv("PM_IMPRESSAO_DIR") != "" {
		dir = wd
	}
	if d := os.Getenv("PM_IMPRESSAO_DIR"); d != "" {
		dir = d
	}
	args := os.Args[1:]
	serv := &servidor{dir: dir, fila: abrirFila(dir)}
	if len(args) > 0 {
		switch args[0] {
		case "--ajuda", "-h", "--help":
			fmt.Println("PM-Impressao.exe — Gerenciador de Impressões do Painel Master v" + versaoApp)
			fmt.Println("Sem argumento: bandeja do Windows + servidor em http://127.0.0.1:17890")
			fmt.Println("--configuracoes | --teste-impressao [situacao] | --limpar-fila [situacao] | --listar-impressoras | --instalar-iniciar | --remover-iniciar")
			return
		case "--listar-impressoras":
			lista, err := listarImpressorasFn()
			if err != nil {
				fmt.Println("Erro:", err)
				os.Exit(1)
			}
			for _, imp := range lista {
				marca := ""
				if imp.Padrao {
					marca = " (padrão)"
				}
				fmt.Println(imp.Nome + marca)
			}
			return
		case "--teste-impressao", "--limpar-fila":
			situacao := "padrao"
			if len(args) > 1 {
				situacao = args[1]
			}
			if args[0] == "--limpar-fila" {
				cfg := carregarConfig(dir)
				sitCfg, _ := cfg.situacaoConfig(situacao)
				lista, _ := listarImpressorasFn()
				nome, _ := resolverImpressora(sitCfg, lista)
				msg, err := limparFilaFn(nome)
				fmt.Println(msg)
				if err != nil {
					fmt.Println("Erro:", err)
					os.Exit(1)
				}
				return
			}
			registro, err := serv.executar(pedidoImpressao{
				Situacao: situacao, Tipo: "teste", Origem: "linha-de-comando",
				Linhas: []Linha{{Texto: "Painel Master — teste", Estilo: "titulo"},
					{Texto: "Situação: " + situacao}, {Texto: time.Now().Format("02/01/2006 15:04:05")}},
			})
			if err != nil {
				fmt.Println("Erro:", err)
				os.Exit(1)
			}
			fmt.Println("Teste enviado para", registro.ImpressoraNome)
			return
		case "--instalar-iniciar", "--remover-iniciar":
			if err := definirIniciarComWindows(dir, args[0] == "--instalar-iniciar"); err != nil {
				fmt.Println("Erro:", err)
				os.Exit(1)
			}
			fmt.Println("OK")
			return
		case "--configuracoes":
			// Sobe o servidor (se já houver um, só abre a página dele).
			cfg := carregarConfig(dir)
			abrirNavegador(fmt.Sprintf("http://127.0.0.1:%d/", cfg.Porta))
			servir(dir, serv, false)
			return
		}
	}
	servir(dir, serv, true)
}

// servir sobe o HTTP em 127.0.0.1:porta e, no Windows, a bandeja.
// Se a porta já estiver ocupada por outra cópia, avisa e sai (uma
// instância por terminal).
func servir(dir string, serv *servidor, bandeja bool) {
	cfg := carregarConfig(dir)
	ouv, err := net.Listen("tcp", fmt.Sprintf("127.0.0.1:%d", cfg.Porta))
	if err != nil {
		msg := fmt.Sprintf("O Gerenciador de Impressões já está aberto neste computador (porta %d ocupada) ou a porta está em uso por outro programa. Veja o ícone ao lado do relógio.", cfg.Porta)
		fmt.Println(msg)
		avisoPlataforma("Gerenciador de Impressões", msg, false)
		return
	}
	httpServidor := &http.Server{Handler: serv.rotas(), ReadHeaderTimeout: 10 * time.Second}
	go func() { _ = httpServidor.Serve(ouv) }()
	if bandeja {
		rodarBandeja(dir, cfg.Porta, func() { _ = httpServidor.Close() })
		return
	}
	select {}
}
