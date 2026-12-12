// PDV-Caixa.exe — lançador Windows do caixa direto (Painel Master / PDV).
// Autor: Edgar Meireles · Licença MIT.
//
// Abre o caixa direto (pdv_caixa) em janela de aplicativo do
// Edge/Chrome (--app=URL), com perfil próprio do terminal
// (%LOCALAPPDATA%\PDV-Caixa\perfil). A tela de login é a do PDV
// (ID/crachá com leitor de código de barras ou e-mail + senha):
// este programa NÃO pede, guarda nem transmite senha e não contém
// credencial — a autenticação é a da base, pelo fluxo existente.
//
// Modos de uso:
//
//	PDV-Caixa.exe                     abre o caixa (padrão)
//	PDV-Caixa.exe --configuracoes     página LOCAL de configurações,
//	                                  impressora, diagnóstico e logs
//	                                  (carregados automaticamente)
//	PDV-Caixa.exe --teste-impressao   imprime página de teste REAL na
//	                                  impressora escolhida e avisa o
//	                                  resultado (sucesso/erro visível)
//	PDV-Caixa.exe --diagnostico       grava dados/logs/diagnostico.txt
//	                                  e mostra o resumo
//	PDV-Caixa.exe --listar-impressoras
//	PDV-Caixa.exe --reparar-login     limpa cache/cookies/autofill do
//	                                  perfil do caixa (sem apagar a
//	                                  fila offline) p/ login travado
//	PDV-Caixa.exe --ajuda
//
// Estrutura instalada: só o .exe solto; o resto em dados/
// (pdv-caixa.json, logs/, instalar.ps1, atalhos .bat). Pacote antigo
// (json ao lado do .exe) continua abrindo pelo fallback.
//
// Login só na web e não no app — causas prováveis tratadas aqui
// (detalhe no README): perfil separado (senha salva no navegador
// comum NÃO existe neste perfil; autofill antigo pode preencher
// senha velha), janela antiga reaproveitada pelo processo único do
// navegador (sessão/CSRF expirados na página aberta há horas),
// URL http:// de host público redirecionando p/ https:// ou outro
// host (cookie de sessão/CSRF não acompanha), relógio do PC errado
// (cookie expira) e token de terminal rotacionado no pacote velho.
// Mitigações: nenhuma flag que quebre cookies/sessão, normalização
// https de host público, log detalhado SEM senha e com token
// mascarado, diagnóstico com relógio/redirecionamento e o reparo
// de login acima.
package main

import (
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"
)

type config struct {
	URL                 string `json:"url"`
	Nome                string `json:"nome"`
	Navegador           string `json:"navegador,omitempty"` // auto|edge|chrome
	TelaCheia           bool   `json:"tela_cheia"`
	ImpressoraPadrao    string `json:"impressora_padrao"`
	ImpressaoSilenciosa bool   `json:"impressao_silenciosa"`
	ImpressaoAutomatica bool   `json:"impressao_automatica"`
	IniciarComWindows   bool   `json:"iniciar_com_windows"`
	AtalhoAreaTrabalho  bool   `json:"atalho_area_trabalho"`
	CacheMinutos        int    `json:"cache_atualizacao_minutos"`
	LarguraBobinaMM     int    `json:"largura_bobina_mm,omitempty"`
	// Impressão de etiquetas neste terminal (Gerenciador de
	// Impressões / PM-Impressao.exe que vai no instalador).
	ImpressaoEtiquetas impressaoEtiquetas `json:"impressao_etiquetas,omitempty"`
	LogsPasta          string             `json:"logs_pasta"`
}

// impressaoEtiquetas: opções iniciais do PM-Impressao.exe neste
// caixa (a configuração fina por situação mora no próprio app,
// dados/pm-impressao.json, editável na bandeja).
type impressaoEtiquetas struct {
	Ativo          bool   `json:"ativo"`
	Porta          int    `json:"porta,omitempty"`
	SituacaoPadrao string `json:"situacao_padrao,omitempty"`
	PerfilPadrao   string `json:"perfil_padrao,omitempty"`
	Colunas        int    `json:"colunas,omitempty"`
	Impressora     string `json:"impressora,omitempty"`
}

// ------------------------------------------------------------------
// Log local legível: dados/logs/pdv-caixa.log, rotação 1 MB mantendo
// 5 arquivos (pdv-caixa.1.log ... .5.log). Nunca registra senha;
// token de terminal é mascarado antes de gravar.
// ------------------------------------------------------------------

func pastaLogs(dir string) string { return filepath.Join(dir, "dados", "logs") }

func logLocal(dir, nivel, msg string) {
	pasta := pastaLogs(dir)
	_ = os.MkdirAll(pasta, 0o755)
	arquivo := filepath.Join(pasta, "pdv-caixa.log")
	if info, err := os.Stat(arquivo); err == nil && info.Size() > 1024*1024 {
		for i := 4; i >= 1; i-- {
			_ = os.Rename(filepath.Join(pasta, fmt.Sprintf("pdv-caixa.%d.log", i)),
				filepath.Join(pasta, fmt.Sprintf("pdv-caixa.%d.log", i+1)))
		}
		_ = os.Rename(arquivo, filepath.Join(pasta, "pdv-caixa.1.log"))
	}
	f, err := os.OpenFile(arquivo, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o644)
	if err == nil {
		defer f.Close()
		fmt.Fprintf(f, "%s [%s] %s\n", time.Now().Format("2006-01-02 15:04:05"), nivel, mascararSegredos(msg))
	}
}

var reSegredo = regexp.MustCompile(`(?i)(terminal|token|senha|password|chave|api_key)=[^&\s"']+`)

// mascararSegredos troca valor de terminal/token/senha/... por ***.
func mascararSegredos(s string) string {
	return reSegredo.ReplaceAllString(s, "$1=***")
}

// ultimasLinhas devolve as últimas n linhas de um arquivo de log.
func ultimasLinhas(caminho string, n int) []string {
	dados, err := os.ReadFile(caminho)
	if err != nil {
		return nil
	}
	// Só o fim do arquivo importa; evita carregar log gigante.
	if len(dados) > 512*1024 {
		dados = dados[len(dados)-512*1024:]
	}
	linhas := strings.Split(strings.ReplaceAll(string(dados), "\r\n", "\n"), "\n")
	saida := linhas[:0]
	for _, l := range linhas {
		if strings.TrimSpace(l) != "" {
			saida = append(saida, l)
		}
	}
	if len(saida) > n {
		saida = saida[len(saida)-n:]
	}
	return saida
}

// logsRecentes junta lançador + instalador (se houver), mais
// recentes primeiro (regra dos consoles do Painel), p/ a página de
// configurações abrir já mostrando os últimos eventos.
func logsRecentes(dir string, n int) []string {
	if n <= 0 || n > 1000 {
		n = 200
	}
	// Inverte a ordem do arquivo (não ordena por texto: eventos no
	// mesmo segundo manteriam a ordem errada).
	cronologicas := ultimasLinhas(filepath.Join(pastaLogs(dir), "pdv-caixa.log"), n)
	linhas := make([]string, 0, len(cronologicas)+50)
	for i := len(cronologicas) - 1; i >= 0; i-- {
		linhas = append(linhas, cronologicas[i])
	}
	inst := ultimasLinhas(filepath.Join(pastaLogs(dir), "instalador.log"), 50)
	for i := len(inst) - 1; i >= 0; i-- {
		linhas = append(linhas, "[instalador] "+inst[i])
	}
	if len(linhas) > n {
		linhas = linhas[:n]
	}
	return linhas
}

// ------------------------------------------------------------------
// Configuração dados/pdv-caixa.json (fallback: ao lado do .exe).
// Salvar preserva campos desconhecidos (outros agentes/versões).
// ------------------------------------------------------------------

func caminhoConfig(dir string) string {
	novo := filepath.Join(dir, "dados", "pdv-caixa.json")
	if _, err := os.Stat(novo); err == nil {
		return novo
	}
	antigo := filepath.Join(dir, "pdv-caixa.json")
	if _, err := os.Stat(antigo); err == nil {
		return antigo
	}
	return novo
}

func carregarConfig(dir string) (config, map[string]any, string) {
	cfg := config{ImpressaoAutomatica: true, AtalhoAreaTrabalho: true, CacheMinutos: 15, LarguraBobinaMM: 80, LogsPasta: "dados/logs"}
	bruto := map[string]any{}
	caminho := caminhoConfig(dir)
	if dados, err := os.ReadFile(caminho); err == nil {
		_ = json.Unmarshal(dados, &bruto)
		_ = json.Unmarshal(dados, &cfg)
	}
	if cfg.LarguraBobinaMM != 58 && cfg.LarguraBobinaMM != 80 {
		cfg.LarguraBobinaMM = 80
	}
	if cfg.CacheMinutos < 1 || cfg.CacheMinutos > 1440 {
		cfg.CacheMinutos = 15
	}
	if cfg.ImpressaoEtiquetas.Porta < 1024 || cfg.ImpressaoEtiquetas.Porta > 65535 {
		cfg.ImpressaoEtiquetas.Porta = 17890
	}
	if cfg.ImpressaoEtiquetas.Colunas < 1 || cfg.ImpressaoEtiquetas.Colunas > 3 {
		cfg.ImpressaoEtiquetas.Colunas = 2
	}
	if cfg.ImpressaoEtiquetas.SituacaoPadrao == "" {
		cfg.ImpressaoEtiquetas.SituacaoPadrao = "produto_preco"
	}
	if cfg.ImpressaoEtiquetas.PerfilPadrao == "" {
		cfg.ImpressaoEtiquetas.PerfilPadrao = "argox_80"
	}
	return cfg, bruto, caminho
}

func salvarConfig(dir string, cfg config, bruto map[string]any) error {
	if bruto == nil {
		bruto = map[string]any{}
	}
	// Mescla só os campos conhecidos; o resto do json fica intacto.
	novos, _ := json.Marshal(cfg)
	var mapa map[string]any
	_ = json.Unmarshal(novos, &mapa)
	for k, v := range mapa {
		bruto[k] = v
	}
	if cfg.ImpressoraPadrao == "" {
		bruto["impressora_padrao"] = nil
	}
	bruto["logs_pasta"] = "dados/logs"
	dados, err := json.MarshalIndent(bruto, "", "  ")
	if err != nil {
		return err
	}
	pasta := filepath.Join(dir, "dados")
	if err := os.MkdirAll(pasta, 0o755); err != nil {
		return err
	}
	destino := filepath.Join(pasta, "pdv-caixa.json")
	if atual, err := os.ReadFile(destino); err == nil {
		_ = os.WriteFile(destino+".bak", atual, 0o644)
	}
	tmp := destino + ".tmp"
	if err := os.WriteFile(tmp, append(dados, '\n'), 0o644); err != nil {
		return err
	}
	return os.Rename(tmp, destino)
}

// ------------------------------------------------------------------
// URL do caixa: normalização e diagnóstico de login.
// ------------------------------------------------------------------

func hostPublico(host string) bool {
	h := strings.ToLower(strings.TrimSpace(host))
	if h == "" || h == "localhost" || strings.HasSuffix(h, ".local") || strings.HasSuffix(h, ".lan") || strings.HasSuffix(h, ".internal") {
		return false
	}
	if ip := net.ParseIP(h); ip != nil {
		return !(ip.IsLoopback() || ip.IsPrivate() || ip.IsLinkLocalUnicast())
	}
	return strings.Contains(h, ".")
}

// normalizarURL: sem esquema assume https; http de host público
// vira https (servidor quase sempre redireciona e o cookie de
// sessão/CSRF, muitas vezes Secure, não acompanha o http — login
// "volta" sem entrar). http local/rede interna fica como está.
// Garante pm_app=1 na rota do caixa (marca do app instalado).
func normalizarURL(bruta string) (string, []string, error) {
	var avisos []string
	s := strings.TrimSpace(bruta)
	if s == "" {
		return "", avisos, fmt.Errorf("URL do caixa vazia")
	}
	if !strings.Contains(s, "://") {
		s = "https://" + s
		avisos = append(avisos, "URL sem esquema: assumido https://")
	}
	u, err := url.Parse(s)
	if err != nil || u.Host == "" {
		return "", avisos, fmt.Errorf("URL do caixa inválida: %q", bruta)
	}
	if u.Scheme == "http" && hostPublico(u.Hostname()) {
		u.Scheme = "https"
		avisos = append(avisos, "URL http de host público convertida para https (cookie de sessão/CSRF não acompanha redirecionamento http→https)")
	}
	if strings.Contains(u.Path, "pdv_caixa") {
		q := u.Query()
		if q.Get("pm_app") == "" {
			q.Set("pm_app", "1")
			u.RawQuery = q.Encode()
		}
	}
	return u.String(), avisos, nil
}

func urlMascarada(s string) string { return mascararSegredos(s) }

// ------------------------------------------------------------------
// Navegador e perfil.
// ------------------------------------------------------------------

func navegador(preferencia string) (string, string) {
	type cand struct{ nome, caminho string }
	var lista []cand
	edge := []cand{
		{"Microsoft Edge", `C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe`},
		{"Microsoft Edge", `C:\Program Files\Microsoft\Edge\Application\msedge.exe`},
	}
	chrome := []cand{
		{"Google Chrome", `C:\Program Files\Google\Chrome\Application\chrome.exe`},
		{"Google Chrome", `C:\Program Files (x86)\Google\Chrome\Application\chrome.exe`},
	}
	if local := os.Getenv("LOCALAPPDATA"); local != "" {
		edge = append(edge, cand{"Microsoft Edge", filepath.Join(local, `Microsoft\Edge\Application\msedge.exe`)})
		chrome = append(chrome, cand{"Google Chrome", filepath.Join(local, `Google\Chrome\Application\chrome.exe`)})
	}
	switch strings.ToLower(preferencia) {
	case "chrome":
		lista = append(chrome, edge...)
	default: // auto/edge: Edge primeiro (vem no Windows)
		lista = append(edge, chrome...)
	}
	for _, c := range lista {
		if _, err := os.Stat(c.caminho); err == nil {
			return c.caminho, c.nome
		}
	}
	for _, nome := range []string{"msedge.exe", "chrome.exe"} {
		if p, err := exec.LookPath(nome); err == nil {
			return p, nome
		}
	}
	return "", ""
}

func pastaPerfil(nome string) string {
	base := os.Getenv("LOCALAPPDATA")
	if base == "" {
		base, _ = os.UserCacheDir()
	}
	return filepath.Join(base, "PDV-Caixa", nome)
}

// perfilEmUso: processo do navegador com este --user-data-dir já
// aberto reaproveita a janela antiga e IGNORA flags novas
// (--kiosk-printing) e pode mostrar página com sessão/CSRF
// expirados — causa clássica de "login só funciona na web".
func perfilEmUso(perfil string) bool {
	for _, nome := range []string{"SingletonLock", "lockfile", filepath.Join("Default", "lockfile")} {
		if _, err := os.Stat(filepath.Join(perfil, nome)); err == nil {
			// SingletonLock sobra após queda; confirma pelo processo.
			if processoComPerfil(perfil) {
				return true
			}
		}
	}
	return processoComPerfil(perfil)
}

func processoComPerfil(perfil string) bool {
	saida, err := rodarPowerShell(
		`Get-CimInstance Win32_Process -Filter "Name='msedge.exe' OR Name='chrome.exe'" | `+
			`Where-Object { $_.CommandLine -like ('*'+$env:PDV_PERFIL+'*') } | Select-Object -First 1 -ExpandProperty ProcessId`,
		map[string]string{"PDV_PERFIL": perfil}, 15*time.Second)
	return err == nil && strings.TrimSpace(saida) != ""
}

// repararLogin limpa SÓ cache, cookies e autofill/senhas salvas do
// perfil do caixa — preserva IndexedDB/Local Storage (fila offline
// e banco local do PDV). Se o caixa estiver aberto, agenda p/ a
// próxima abertura (marcador dados/.reparar-login-pendente).
var arquivosReparo = []string{
	filepath.Join("Default", "Cache"), filepath.Join("Default", "Code Cache"),
	filepath.Join("Default", "GPUCache"), filepath.Join("Default", "Service Worker", "CacheStorage"),
	filepath.Join("Default", "Network", "Cookies"), filepath.Join("Default", "Network", "Cookies-journal"),
	filepath.Join("Default", "Cookies"), filepath.Join("Default", "Cookies-journal"),
	filepath.Join("Default", "Login Data"), filepath.Join("Default", "Login Data-journal"),
	filepath.Join("Default", "Login Data For Account"), filepath.Join("Default", "Login Data For Account-journal"),
	filepath.Join("Default", "Web Data"), filepath.Join("Default", "Web Data-journal"),
	"ShaderCache", "GrShaderCache",
}

func repararLogin(dir string) (string, error) {
	perfil := pastaPerfil("perfil")
	marcador := filepath.Join(dir, "dados", ".reparar-login-pendente")
	if perfilEmUso(perfil) {
		_ = os.MkdirAll(filepath.Join(dir, "dados"), 0o755)
		_ = os.WriteFile(marcador, []byte(time.Now().Format(time.RFC3339)+"\n"), 0o644)
		logLocal(dir, "AVISO", "reparo de login agendado: caixa aberto, limpa na proxima abertura")
		return "O caixa está aberto agora. Feche a janela do caixa e abra de novo: na próxima abertura o lançador limpa cache, cookies e senhas/autofill antigos deste perfil (a fila offline é preservada) e o login volta limpo.", nil
	}
	removidos := 0
	for _, rel := range arquivosReparo {
		alvo := filepath.Join(perfil, rel)
		if _, err := os.Stat(alvo); err == nil {
			if err := os.RemoveAll(alvo); err == nil {
				removidos++
			} else {
				logLocal(dir, "ERRO", "reparo de login: nao removeu "+rel+": "+err.Error())
			}
		}
	}
	_ = os.Remove(marcador)
	logLocal(dir, "INFO", fmt.Sprintf("reparo de login aplicado: %d itens de cache/cookies/autofill removidos do perfil (IndexedDB/fila offline preservados)", removidos))
	return fmt.Sprintf("Reparo aplicado: %d itens de cache, cookies e senhas/autofill antigos removidos do perfil do caixa. A fila offline foi preservada. Abra o caixa e entre de novo (digite a senha atual; ela não é a salva no navegador comum).", removidos), nil
}

// ------------------------------------------------------------------
// PowerShell (impressoras, atalhos). Valores sempre por variável de
// ambiente — nunca interpolados no script (sem injeção por nome de
// impressora/URL).
// ------------------------------------------------------------------

func rodarPowerShell(script string, env map[string]string, limite time.Duration) (string, error) {
	ctx, cancel := context.WithTimeout(context.Background(), limite)
	defer cancel()
	cmd := exec.CommandContext(ctx, "powershell.exe", "-NoProfile", "-NonInteractive",
		"-ExecutionPolicy", "Bypass", "-Command", script)
	cmd.Env = os.Environ()
	for k, v := range env {
		cmd.Env = append(cmd.Env, k+"="+v)
	}
	esconderJanela(cmd)
	saida, err := cmd.CombinedOutput()
	texto := strings.TrimSpace(string(saida))
	if ctx.Err() == context.DeadlineExceeded {
		return texto, fmt.Errorf("PowerShell demorou mais de %s", limite)
	}
	if err != nil {
		if texto == "" {
			texto = err.Error()
		}
		return texto, fmt.Errorf("%s", texto)
	}
	return texto, nil
}

type impressora struct {
	Nome    string `json:"nome"`
	Padrao  bool   `json:"padrao"`
	Status  string `json:"status"`
	Offline bool   `json:"offline"`
	Driver  string `json:"driver"`
	Porta   string `json:"porta"`
}

func statusImpressora(codigo int) string {
	switch codigo {
	case 1:
		return "outro"
	case 2:
		return "desconhecido"
	case 3:
		return "pronta"
	case 4:
		return "imprimindo"
	case 5:
		return "aquecendo"
	case 6:
		return "parada"
	case 7:
		return "offline"
	default:
		return "código " + strconv.Itoa(codigo)
	}
}

func listarImpressoras() ([]impressora, error) {
	saida, err := rodarPowerShell(
		`$ErrorActionPreference='Stop'; Get-CimInstance Win32_Printer | `+
			`Select-Object Name,Default,PrinterStatus,WorkOffline,DriverName,PortName | ConvertTo-Json -Compress`,
		nil, 30*time.Second)
	if err != nil {
		return nil, err
	}
	type bruta struct {
		Name          string
		Default       bool
		PrinterStatus int
		WorkOffline   bool
		DriverName    string
		PortName      string
	}
	var lista []bruta
	if err := json.Unmarshal([]byte(saida), &lista); err != nil {
		var uma bruta // uma só impressora: ConvertTo-Json devolve objeto
		if err2 := json.Unmarshal([]byte(saida), &uma); err2 != nil || uma.Name == "" {
			return nil, fmt.Errorf("resposta inesperada ao listar impressoras: %s", saida)
		}
		lista = []bruta{uma}
	}
	saidaLista := make([]impressora, 0, len(lista))
	for _, p := range lista {
		saidaLista = append(saidaLista, impressora{
			Nome: p.Name, Padrao: p.Default, Status: statusImpressora(p.PrinterStatus),
			Offline: p.WorkOffline || p.PrinterStatus == 7, Driver: p.DriverName, Porta: p.PortName,
		})
	}
	sort.Slice(saidaLista, func(i, j int) bool { return saidaLista[i].Nome < saidaLista[j].Nome })
	return saidaLista, nil
}

// definirImpressoraPadrao: o --kiosk-printing do navegador imprime
// SEMPRE na padrão do Windows (não aceita escolher outra), então a
// impressora do caixa precisa ser a padrão. LegacyDefaultPrinterMode
// desliga o "deixar o Windows gerenciar a impressora padrão", que
// troca a padrão sozinho (por rede/local) e manda o comprovante
// para a impressora errada/PDF.
func definirImpressoraPadrao(nome string) error {
	if strings.TrimSpace(nome) == "" {
		return fmt.Errorf("nenhuma impressora escolhida")
	}
	_, err := rodarPowerShell(
		`$ErrorActionPreference='Stop'; `+
			`$p=Get-CimInstance Win32_Printer -Filter ("Name='"+($env:PDV_IMPRESSORA -replace "'","''")+"'"); `+
			`if(-not $p){ throw "Impressora nao encontrada no Windows: $env:PDV_IMPRESSORA" }; `+
			`$r=Invoke-CimMethod -InputObject $p -MethodName SetDefaultPrinter; `+
			`if($r.ReturnValue -ne 0){ throw "SetDefaultPrinter retornou $($r.ReturnValue)" }; `+
			`Set-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows NT\CurrentVersion\Windows' -Name LegacyDefaultPrinterMode -Value 1 -ErrorAction SilentlyContinue; `+
			`Write-Output 'OK'`,
		map[string]string{"PDV_IMPRESSORA": nome}, 30*time.Second)
	return err
}

// linhasTeste: página de teste em texto, largura da bobina.
func linhasTeste(nomeTerminal, impressoraNome string, larguraMM int) []string {
	cols := 42
	if larguraMM == 58 {
		cols = 30
	}
	centro := func(s string) string {
		if len(s) >= cols {
			return s[:cols]
		}
		return strings.Repeat(" ", (cols-len(s))/2) + s
	}
	linha := strings.Repeat("-", cols)
	agora := time.Now().Format("02/01/2006 15:04:05")
	return []string{
		centro("TESTE DE IMPRESSAO"), centro("PDV Caixa - Painel Master"),
		centro(nomeTerminal), centro(agora),
		centro(fmt.Sprintf("Bobina %d mm", larguraMM)),
		linha,
		"Impressora: " + impressoraNome,
		itemTeste("1x Produto de teste", "R$ 10,00", cols),
		itemTeste("2x Item de exemplo", "R$ 5,00", cols),
		linha,
		itemTeste("TOTAL", "R$ 20,00", cols),
		linha,
		centro("Se leu ate aqui sem corte nas"),
		centro("bordas, a impressora esta OK."),
		"", centro("*** TESTE - SEM VALOR FISCAL ***"), "", "", "",
	}
}

func itemTeste(descricao, valor string, cols int) string {
	espacos := cols - len(descricao) - len(valor)
	if espacos < 1 {
		espacos = 1
	}
	return descricao + strings.Repeat(" ", espacos) + valor
}

// testeImpressao imprime DE VERDADE (spool do Windows via
// System.Drawing.Printing) na impressora escolhida — não é
// window.print() da página, que no app com --kiosk-printing sai
// silencioso na padrão (podendo ser PDF/offline) e "não funciona"
// sem dizer nada. Retorna sucesso/erro para mostrar na tela.
func testeImpressao(dir string, cfg config, nomeImpressora string) (string, error) {
	if strings.TrimSpace(nomeImpressora) == "" {
		lista, err := listarImpressoras()
		if err == nil {
			for _, p := range lista {
				if p.Padrao {
					nomeImpressora = p.Nome
				}
			}
		}
	}
	if strings.TrimSpace(nomeImpressora) == "" {
		return "", fmt.Errorf("nenhuma impressora escolhida nem padrão no Windows. Abra --configuracoes e escolha a impressora do caixa")
	}
	// A escolhida vira a padrão: é nela que o caixa imprime depois.
	if err := definirImpressoraPadrao(nomeImpressora); err != nil {
		logLocal(dir, "ERRO", "teste de impressao: nao definiu padrao "+nomeImpressora+": "+err.Error())
		return "", err
	}
	arquivo := filepath.Join(pastaLogs(dir), "teste-impressao.txt")
	_ = os.MkdirAll(pastaLogs(dir), 0o755)
	_ = os.WriteFile(arquivo, []byte(strings.Join(linhasTeste(cfg.Nome, nomeImpressora, cfg.LarguraBobinaMM), "\r\n")), 0o644)
	larguraCentesimos := 315 // 80 mm em centésimos de polegada
	fonte := "8.5"
	if cfg.LarguraBobinaMM == 58 {
		larguraCentesimos = 228
		fonte = "8"
	}
	script := `$ErrorActionPreference='Stop'; Add-Type -AssemblyName System.Drawing; ` +
		`$doc=New-Object System.Drawing.Printing.PrintDocument; ` +
		`$doc.PrinterSettings.PrinterName=$env:PDV_IMPRESSORA; ` +
		`if(-not $doc.PrinterSettings.IsValid){ throw "Impressora invalida/indisponivel: $env:PDV_IMPRESSORA" }; ` +
		`$doc.DocumentName='PDV Caixa - Teste de impressao'; ` +
		`$doc.DefaultPageSettings.PaperSize=New-Object System.Drawing.Printing.PaperSize('Bobina',[int]$env:PDV_LARGURA,472); ` +
		`$doc.DefaultPageSettings.Margins=New-Object System.Drawing.Printing.Margins(8,8,8,8); ` +
		`$linhas=Get-Content -LiteralPath $env:PDV_ARQUIVO; ` +
		`$doc.add_PrintPage({ param($s,$e) $f=New-Object System.Drawing.Font('Consolas',[float]$env:PDV_FONTE); ` +
		`$y=[float]$e.MarginBounds.Top; foreach($l in $linhas){ $e.Graphics.DrawString([string]$l,$f,[System.Drawing.Brushes]::Black,[float]$e.MarginBounds.Left,$y); $y+=$f.GetHeight($e.Graphics) }; $e.HasMorePages=$false }); ` +
		`$doc.Print(); $doc.Dispose(); Write-Output 'OK'`
	saida, err := rodarPowerShell(script, map[string]string{
		"PDV_IMPRESSORA": nomeImpressora, "PDV_ARQUIVO": arquivo,
		"PDV_LARGURA": strconv.Itoa(larguraCentesimos), "PDV_FONTE": fonte,
	}, 60*time.Second)
	if err != nil {
		logLocal(dir, "ERRO", "teste de impressao FALHOU em "+nomeImpressora+": "+err.Error())
		return "", fmt.Errorf("não imprimiu em %q: %v\n\nConfira se ela está ligada, com papel, sem erro na fila (Configurações do Windows → Impressoras) e tente de novo.", nomeImpressora, err)
	}
	_ = saida
	logLocal(dir, "INFO", "teste de impressao enviado para "+nomeImpressora+" (bobina "+strconv.Itoa(cfg.LarguraBobinaMM)+" mm)")
	return fmt.Sprintf("Página de teste enviada para %q (bobina %d mm) e ela foi definida como impressora padrão do Windows — é nela que o caixa imprime.\n\nSe não sair papel, veja a fila da impressora no Windows (pode estar pausada/offline).", nomeImpressora, cfg.LarguraBobinaMM), nil
}

// ------------------------------------------------------------------
// Atalhos / iniciar com o Windows / impressora (opções do pacote).
// Roda dados/instalar.ps1 se existir; senão, o mesmo via script
// embutido. Falha aqui nunca impede abrir o caixa.
// ------------------------------------------------------------------

func aplicarOpcoes(dir string, cfg config, forcar bool) {
	marcador := filepath.Join(dir, "dados", ".instalado")
	if !forcar {
		if _, err := os.Stat(marcador); err == nil {
			return
		}
	}
	script := filepath.Join(dir, "dados", "instalar.ps1")
	var err error
	if _, e := os.Stat(script); e == nil {
		ctx, cancel := context.WithTimeout(context.Background(), 60*time.Second)
		cmd := exec.CommandContext(ctx, "powershell.exe", "-NoProfile", "-NonInteractive",
			"-ExecutionPolicy", "Bypass", "-File", script)
		esconderJanela(cmd)
		saida, e2 := cmd.CombinedOutput()
		cancel()
		if e2 != nil {
			err = fmt.Errorf("%s", strings.TrimSpace(string(saida)))
		}
	} else {
		err = aplicarOpcoesEmbutido(dir, cfg)
	}
	if err != nil {
		logLocal(dir, "ERRO", "opcoes do instalador nao aplicadas: "+err.Error())
		return
	}
	_ = os.MkdirAll(filepath.Join(dir, "dados"), 0o755)
	_ = os.WriteFile(marcador, []byte(time.Now().Format(time.RFC3339)+"\n"), 0o644)
	logLocal(dir, "INFO", "opcoes aplicadas (atalho/iniciar com Windows/impressora padrao)")
}

func aplicarOpcoesEmbutido(dir string, cfg config) error {
	exe, _ := os.Executable()
	atalho := "0"
	if cfg.AtalhoAreaTrabalho {
		atalho = "1"
	}
	iniciar := "0"
	if cfg.IniciarComWindows {
		iniciar = "1"
	}
	_, err := rodarPowerShell(
		`$ErrorActionPreference='SilentlyContinue'; `+
			`function Atalho($destino,$args){ $s=(New-Object -ComObject WScript.Shell).CreateShortcut($destino); `+
			`$s.TargetPath=$env:PDV_EXE; $s.Arguments=$args; $s.WorkingDirectory=$env:PDV_DIR; `+
			`$ico=Join-Path $env:PDV_DIR 'dados\pdv-caixa.ico'; if(Test-Path $ico){$s.IconLocation=$ico}; $s.Save() }; `+
			`if($env:PDV_ATALHO -eq '1'){ Atalho (Join-Path ([Environment]::GetFolderPath('Desktop')) 'PDV Caixa.lnk') ''; `+
			`Atalho (Join-Path ([Environment]::GetFolderPath('Desktop')) 'PDV Caixa - Configuracoes.lnk') '--configuracoes' }; `+
			`$startup=Join-Path ([Environment]::GetFolderPath('Startup')) 'PDV Caixa.lnk'; `+
			`if($env:PDV_INICIAR -eq '1'){ Atalho $startup '' } elseif(Test-Path $startup){ Remove-Item $startup -Force }; `+
			`Write-Output 'OK'`,
		map[string]string{"PDV_EXE": exe, "PDV_DIR": dir, "PDV_ATALHO": atalho, "PDV_INICIAR": iniciar},
		60*time.Second)
	if err == nil && cfg.ImpressoraPadrao != "" {
		err = definirImpressoraPadrao(cfg.ImpressoraPadrao)
	}
	return err
}

// ------------------------------------------------------------------
// Diagnóstico (sem senha): config, navegador, perfil, rede/HTTPS,
// relógio x servidor, impressoras e logs recentes.
// ------------------------------------------------------------------

func diagnostico(dir string, cfg config) string {
	var b strings.Builder
	linha := func(f string, a ...any) { fmt.Fprintf(&b, f+"\n", a...) }
	linha("PDV Caixa — diagnóstico local (%s)", time.Now().Format("02/01/2006 15:04:05"))
	linha("Pasta: %s", dir)
	linha("Configuração: %s", caminhoConfig(dir))
	urlNorm, avisos, errURL := normalizarURL(cfg.URL)
	linha("URL do caixa: %s", urlMascarada(cfg.URL))
	if errURL != nil {
		linha("  ERRO: %v", errURL)
	} else if urlNorm != cfg.URL {
		linha("  Será aberta como: %s", urlMascarada(urlNorm))
	}
	for _, a := range avisos {
		linha("  AVISO: %s", a)
	}
	nav, nomeNav := navegador(cfg.Navegador)
	if nav == "" {
		linha("Navegador: NÃO ENCONTRADO (instale Edge ou Chrome)")
	} else {
		versao, _ := rodarPowerShell(`(Get-Item -LiteralPath $env:PDV_NAV).VersionInfo.ProductVersion`,
			map[string]string{"PDV_NAV": nav}, 15*time.Second)
		linha("Navegador: %s %s (%s)", nomeNav, strings.TrimSpace(versao), nav)
	}
	perfil := pastaPerfil("perfil")
	linha("Perfil do caixa: %s (em uso agora: %v)", perfil, perfilEmUso(perfil))
	linha("  Perfil separado: senha salva no navegador comum não vale aqui; autofill antigo pode preencher senha velha (use Reparar login).")
	if errURL == nil {
		linha("Rede/servidor:")
		for _, l := range testarServidor(urlNorm) {
			linha("  %s", l)
		}
	}
	linha("Impressora escolhida: %s (silenciosa=%v, bobina %d mm)", valorOu(cfg.ImpressoraPadrao, "(nenhuma)"), cfg.ImpressaoSilenciosa, cfg.LarguraBobinaMM)
	if lista, err := listarImpressoras(); err != nil {
		linha("Impressoras: erro ao listar: %v", err)
	} else if len(lista) == 0 {
		linha("Impressoras: nenhuma instalada no Windows")
	} else {
		for _, p := range lista {
			padrao := ""
			if p.Padrao {
				padrao = " [PADRÃO do Windows]"
			}
			linha("  - %s%s status=%s offline=%v porta=%s", p.Nome, padrao, p.Status, p.Offline, p.Porta)
		}
		if cfg.ImpressoraPadrao != "" {
			achou, ehPadrao := false, false
			for _, p := range lista {
				if strings.EqualFold(p.Nome, cfg.ImpressoraPadrao) {
					achou, ehPadrao = true, p.Padrao
				}
			}
			if !achou {
				linha("  ERRO: impressora escolhida não existe neste Windows (nome mudou?) — escolha de novo em --configuracoes.")
			} else if !ehPadrao {
				linha("  AVISO: escolhida não é a padrão do Windows; o caixa imprime na padrão. Salve em --configuracoes p/ definir.")
			}
		}
	}
	linha("Logs: %s", filepath.Join(pastaLogs(dir), "pdv-caixa.log"))
	return b.String()
}

func valorOu(s, padrao string) string {
	if strings.TrimSpace(s) == "" {
		return padrao
	}
	return s
}

// testarServidor: GET sem credencial seguindo redirecionamentos;
// denuncia troca de host/esquema e relógio do PC fora do servidor
// (cookie de sessão/CSRF expira e o login "não entra").
func testarServidor(endereco string) []string {
	var saida []string
	var cadeia []string
	cliente := &http.Client{
		Timeout: 10 * time.Second,
		CheckRedirect: func(req *http.Request, via []*http.Request) error {
			cadeia = append(cadeia, urlMascarada(req.URL.String()))
			if len(via) >= 5 {
				return fmt.Errorf("redirecionamentos demais")
			}
			return nil
		},
	}
	inicio := time.Now()
	req, err := http.NewRequest(http.MethodGet, endereco, nil)
	if err != nil {
		return []string{"URL inválida: " + err.Error()}
	}
	req.Header.Set("User-Agent", "PDV-Caixa diagnostico (sem login)")
	resp, err := cliente.Do(req)
	if err != nil {
		return []string{"NÃO alcançou o servidor: " + mascararSegredos(err.Error())}
	}
	defer resp.Body.Close()
	_, _ = io.Copy(io.Discard, io.LimitReader(resp.Body, 64*1024))
	saida = append(saida, fmt.Sprintf("HTTP %d em %d ms; endereço final: %s",
		resp.StatusCode, time.Since(inicio).Milliseconds(), urlMascarada(resp.Request.URL.String())))
	if len(cadeia) > 0 {
		saida = append(saida, "Redirecionou por: "+strings.Join(cadeia, " -> ")+" (cookie pode não acompanhar troca de host/esquema)")
	}
	if dataServidor := resp.Header.Get("Date"); dataServidor != "" {
		if t, err := http.ParseTime(dataServidor); err == nil {
			diff := time.Since(t)
			if diff < 0 {
				diff = -diff
			}
			if diff > 5*time.Minute {
				saida = append(saida, fmt.Sprintf("AVISO: relógio deste PC difere %s do servidor — sessão/CSRF pode expirar e o login falhar. Acerte data/hora do Windows.", diff.Round(time.Second)))
			} else {
				saida = append(saida, "Relógio do PC confere com o servidor.")
			}
		}
	}
	return saida
}

// ------------------------------------------------------------------
// Abrir o caixa.
// ------------------------------------------------------------------

func abrirCaixa(dir string, cfg config) error {
	// Reparo de login agendado com o caixa aberto: aplica agora,
	// antes de o navegador subir e travar os arquivos do perfil.
	if _, err := os.Stat(filepath.Join(dir, "dados", ".reparar-login-pendente")); err == nil {
		if _, err := repararLogin(dir); err != nil {
			logLocal(dir, "ERRO", "reparo pendente falhou: "+err.Error())
		}
	}
	endereco, avisos, err := normalizarURL(cfg.URL)
	if err != nil {
		return fmt.Errorf("configuração sem URL válida do caixa (%s).\n\nAbra as configurações locais (PDV-Caixa.exe --configuracoes) e informe a URL, ou baixe o instalador de novo na Retaguarda do PDV mantendo a subpasta 'dados' junto do .exe", caminhoConfig(dir))
	}
	for _, a := range avisos {
		logLocal(dir, "AVISO", a)
	}
	nav, nomeNav := navegador(cfg.Navegador)
	if nav == "" {
		return fmt.Errorf("Microsoft Edge ou Google Chrome não encontrado neste computador.\n\nInstale um deles ou abra o endereço do caixa no navegador:\n%s", urlMascarada(endereco))
	}
	aplicarOpcoes(dir, cfg, false)
	// Impressão silenciosa sai na padrão do Windows: garante a
	// escolhida como padrão a cada abertura (o Windows pode ter
	// trocado sozinho). Falha não impede abrir; fica no log.
	if cfg.ImpressaoSilenciosa && cfg.ImpressoraPadrao != "" {
		if err := definirImpressoraPadrao(cfg.ImpressoraPadrao); err != nil {
			logLocal(dir, "ERRO", "nao definiu impressora padrao "+cfg.ImpressoraPadrao+": "+err.Error())
		} else {
			logLocal(dir, "INFO", "impressora padrao do Windows confirmada: "+cfg.ImpressoraPadrao)
		}
	}
	perfil := pastaPerfil("perfil")
	_ = os.MkdirAll(perfil, 0o755)
	if perfilEmUso(perfil) {
		logLocal(dir, "AVISO", "caixa ja aberto neste perfil: janela existente sera reaproveitada (flags novas ignoradas; se o login falhar, feche a janela do caixa e abra de novo, ou use Reparar login)")
	}
	// Flags que NÃO quebram cookies/sessão: nada de --incognito,
	// --disable-cookies nem --disable-features (a antiga
	// --disable-features=Translate saiu por desnecessária).
	args := []string{
		"--app=" + endereco,
		"--user-data-dir=" + perfil,
		"--no-first-run",
		"--no-default-browser-check",
		"--hide-crash-restore-bubble",
	}
	if cfg.TelaCheia {
		args = append(args, "--start-fullscreen")
	}
	if cfg.ImpressaoSilenciosa {
		args = append(args, "--kiosk-printing")
	}
	logLocal(dir, "INFO", fmt.Sprintf("abrindo caixa %q via %s url=%s impressora=%q silenciosa=%v tela_cheia=%v",
		cfg.Nome, nomeNav, urlMascarada(endereco), cfg.ImpressoraPadrao, cfg.ImpressaoSilenciosa, cfg.TelaCheia))
	cmd := exec.Command(nav, args...)
	if err := cmd.Start(); err != nil {
		logLocal(dir, "ERRO", "nao abriu o navegador: "+err.Error())
		return fmt.Errorf("não foi possível abrir o caixa: %v\n\nEndereço: %s", err, urlMascarada(endereco))
	}
	logLocal(dir, "INFO", fmt.Sprintf("navegador iniciado (pid %d)", cmd.Process.Pid))
	return nil
}

func ajuda() string {
	return "PDV Caixa — lançador Windows (Painel Master)\n\n" +
		"  PDV-Caixa.exe                      abre o caixa\n" +
		"  PDV-Caixa.exe --configuracoes      configurações locais, impressora,\n" +
		"                                     diagnóstico e logs (sem login)\n" +
		"  PDV-Caixa.exe --teste-impressao    imprime página de teste real\n" +
		"  PDV-Caixa.exe --diagnostico        diagnóstico em dados\\logs\n" +
		"  PDV-Caixa.exe --listar-impressoras\n" +
		"  PDV-Caixa.exe --reparar-login      limpa cache/cookies/autofill\n" +
		"                                     do perfil (preserva fila offline)\n" +
		"  PDV-Caixa.exe --limpar-fila        exclui a fila de impressão\n" +
		"                                     pendente (impressora do caixa/padrão)\n" +
		"  PDV-Caixa.exe --desinstalar        abre as configurações locais no\n" +
		"                                     card Manutenção/desinstalar\n" +
		"  PDV-Caixa.exe --ajuda\n\n" +
		"Configuração: dados\\pdv-caixa.json · Logs: dados\\logs\\pdv-caixa.log\n" +
		"O lançador não pede nem guarda senha; o login é o do PDV."
}

func main() {
	exe, _ := os.Executable()
	dir := filepath.Dir(exe)
	modo := "caixa"
	impressoraArg := ""
	args := os.Args[1:]
	for i := 0; i < len(args); i++ {
		a := strings.ToLower(strings.TrimSpace(args[i]))
		switch {
		case a == "--configuracoes" || a == "--config" || a == "configuracoes" || a == "--configurações":
			modo = "configuracoes"
		case a == "--teste-impressao" || a == "--teste-impressão" || a == "teste-impressao":
			modo = "teste-impressao"
		case a == "--diagnostico" || a == "--diagnóstico":
			modo = "diagnostico"
		case a == "--listar-impressoras":
			modo = "listar-impressoras"
		case a == "--reparar-login" || a == "--limpar-cache":
			modo = "reparar-login"
		case a == "--limpar-fila" || a == "--excluir-fila":
			modo = "limpar-fila"
		case a == "--desinstalar" || a == "desinstalar":
			modo = "desinstalar"
		case a == "--ajuda" || a == "--help" || a == "-h" || a == "/?":
			modo = "ajuda"
		case a == "--impressora" && i+1 < len(args):
			i++
			impressoraArg = args[i]
		case strings.HasPrefix(a, "--impressora="):
			impressoraArg = strings.TrimSpace(args[i][len("--impressora="):])
		case strings.HasPrefix(a, "http"):
			// Compatibilidade: URL posicional (pacotes antigos).
			modo = "caixa-url:" + args[i]
		}
	}
	cfg, _, _ := carregarConfig(dir)
	if strings.HasPrefix(modo, "caixa-url:") {
		cfg.URL = strings.TrimPrefix(modo, "caixa-url:")
		modo = "caixa"
	}

	switch modo {
	case "ajuda":
		messageBox("PDV Caixa", ajuda(), false)
	case "configuracoes":
		if err := abrirConfiguracoes(dir); err != nil {
			logLocal(dir, "ERRO", "configuracoes: "+err.Error())
			messageBox("PDV Caixa — Configurações", err.Error(), true)
			os.Exit(1)
		}
	case "teste-impressao":
		nome := impressoraArg
		if nome == "" {
			nome = cfg.ImpressoraPadrao
		}
		msg, err := testeImpressao(dir, cfg, nome)
		if err != nil {
			messageBox("PDV Caixa — Teste de impressão", err.Error(), true)
			os.Exit(1)
		}
		messageBox("PDV Caixa — Teste de impressão", msg, false)
	case "diagnostico":
		texto := diagnostico(dir, cfg)
		_ = os.MkdirAll(pastaLogs(dir), 0o755)
		arquivo := filepath.Join(pastaLogs(dir), "diagnostico.txt")
		_ = os.WriteFile(arquivo, []byte(texto+"\n\nÚltimos logs:\n"+strings.Join(logsRecentes(dir, 50), "\n")+"\n"), 0o644)
		logLocal(dir, "INFO", "diagnostico gravado em dados/logs/diagnostico.txt")
		messageBox("PDV Caixa — Diagnóstico", texto+"\nGravado em: "+arquivo, false)
	case "listar-impressoras":
		lista, err := listarImpressoras()
		if err != nil {
			messageBox("PDV Caixa — Impressoras", "Erro ao listar impressoras: "+err.Error(), true)
			os.Exit(1)
		}
		var linhas []string
		for _, p := range lista {
			extra := ""
			if p.Padrao {
				extra = " [padrão do Windows]"
			}
			linhas = append(linhas, fmt.Sprintf("- %s%s (%s%s)", p.Nome, extra, p.Status, map[bool]string{true: ", offline", false: ""}[p.Offline]))
		}
		if len(linhas) == 0 {
			linhas = []string{"Nenhuma impressora instalada no Windows."}
		}
		logLocal(dir, "INFO", "impressoras listadas: "+strconv.Itoa(len(lista)))
		messageBox("PDV Caixa — Impressoras", strings.Join(linhas, "\n")+"\n\nEscolha a do caixa em --configuracoes.", false)
	case "limpar-fila":
		nome := impressoraArg
		if nome == "" {
			nome = cfg.ImpressoraPadrao
		}
		msg, err := limparFilaImpressao(nome)
		if err != nil {
			logLocal(dir, "ERRO", "limpar fila: "+err.Error())
			messageBox("PDV Caixa — Fila de impressão", err.Error(), true)
			os.Exit(1)
		}
		logLocal(dir, "INFO", "fila de impressao: "+msg)
		messageBox("PDV Caixa — Fila de impressão", msg, false)
	case "desinstalar":
		// Desinstalar pede confirmação digitada e opções (preservar
		// fila offline/logs etc.): acontece na página local, card
		// "Manutenção e desinstalar" — nunca direto pela linha de
		// comando, p/ clique duplo errado não apagar o perfil.
		if err := abrirConfiguracoes(dir); err != nil {
			logLocal(dir, "ERRO", "desinstalar (configuracoes): "+err.Error())
			messageBox("PDV Caixa — Desinstalar", err.Error(), true)
			os.Exit(1)
		}
	case "reparar-login":
		msg, err := repararLogin(dir)
		if err != nil {
			messageBox("PDV Caixa — Reparar login", err.Error(), true)
			os.Exit(1)
		}
		messageBox("PDV Caixa — Reparar login", msg, false)
	default: // caixa
		if err := abrirCaixa(dir, cfg); err != nil {
			logLocal(dir, "ERRO", "abrir caixa: "+mascararSegredos(err.Error()))
			messageBox("PDV Caixa", err.Error(), true)
			os.Exit(1)
		}
	}
}
