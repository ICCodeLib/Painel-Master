package main

// Estado do aplicativo: configuração local, log, cache da última
// verificação e andamento da atualização em curso.
//
// Dados locais ficam em %LOCALAPPDATA%\PainelAtualizador (config.json,
// logs/, perfil da janela). O token do local fica no config.json —
// arquivo só do usuário do Windows (0600 onde o sistema permite);
// ele nunca aparece inteiro na tela nem no log (só os últimos 4).

import (
	"encoding/json"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"sync"
	"time"
)

const (
	nomeApp    = "Painel Atualizador"
	versaoApp  = "1.0.0"
	nomeExe    = "Painel-Atualizador.exe"
	pastaDados = "PainelAtualizador"
)

type configuracao struct {
	PainelURL            string `json:"painel_url"`
	Token                string `json:"token"`
	NomeLocal            string `json:"nome_local"`
	PastaExe             string `json:"pasta_exe"`
	IniciarComWindows    bool   `json:"iniciar_com_windows"`
	VerificarAoAbrir     bool   `json:"verificar_ao_abrir"`
	SenhaSalt            string `json:"senha_salt,omitempty"`
	SenhaHash            string `json:"senha_hash,omitempty"`
	SenhaIteracoes       int    `json:"senha_iteracoes,omitempty"`
	NaoPerguntarInstalar bool   `json:"nao_perguntar_instalar,omitempty"`
}

func (c configuracao) configurado() bool {
	return strings.TrimSpace(c.PainelURL) != "" && strings.TrimSpace(c.Token) != ""
}
func (c configuracao) temSenha() bool { return c.SenhaHash != "" }

// tokenMascarado: só os últimos 4 caracteres, p/ a tela reconhecer.
func tokenMascarado(token string) string {
	r := []rune(strings.TrimSpace(token))
	if len(r) == 0 {
		return ""
	}
	if len(r) <= 4 {
		return "••••"
	}
	return "••••" + string(r[len(r)-4:])
}

// pacoteInfo é um .exe que o Painel oferece p/ este local.
type pacoteInfo struct {
	ID      string `json:"id"`
	Nome    string `json:"nome"`
	Arquivo string `json:"arquivo"`
	Versao  string `json:"versao"`
	SHA256  string `json:"sha256"`
	Tamanho int64  `json:"tamanho"`
	// Estado local calculado: atualizado|atualizacao|nao_instalado
	Estado string `json:"estado,omitempty"`
}

type moduloInfo struct {
	Slug   string `json:"slug"`
	Nome   string `json:"nome"`
	Versao string `json:"versao"`
}

// verificacao é o cache da última resposta do Painel (sem token).
type verificacao struct {
	NomeLocal    string       `json:"nome_local"`
	PainelVersao string       `json:"painel_versao"`
	Modulos      []moduloInfo `json:"modulos"`
	Pacotes      []pacoteInfo `json:"pacotes"`
	AtualizadoEm string       `json:"atualizado_em"`
	VerificadoEm string       `json:"verificado_em"`
}

// trabalho é o andamento de uma atualização (segue mesmo se a
// janela fechar: roda no processo, não na página).
type trabalho struct {
	Rodando    bool   `json:"rodando"`
	Titulo     string `json:"titulo,omitempty"`
	Etapa      string `json:"etapa,omitempty"`
	Percentual int    `json:"percentual"`
	Resultado  string `json:"resultado,omitempty"` // curto, p/ tela
	Erro       bool   `json:"erro,omitempty"`
	Inicio     string `json:"inicio,omitempty"`
	Fim        string `json:"fim,omitempty"`
}

type app struct {
	dirDados string // %LOCALAPPDATA%\PainelAtualizador
	dirExe   string // pasta onde este .exe está
	cliente  *http.Client

	mu          sync.Mutex
	cfg         configuracao
	ultima      *verificacao
	trab        trabalho
	sessoes     map[string]time.Time // sessão de configuração -> expira
	chaveAcesso string               // segredo da URL local (cookie)
	encerrar    func()               // fecha o processo (botão na tela)
}

func novoApp(dirDados, dirExe string) *app {
	a := &app{
		dirDados: dirDados,
		dirExe:   dirExe,
		cliente:  &http.Client{Timeout: 10 * time.Minute},
		sessoes:  map[string]time.Time{},
	}
	a.cfg = a.carregarConfig()
	if dados, err := os.ReadFile(filepath.Join(dirDados, "ultima-verificacao.json")); err == nil {
		var v verificacao
		if json.Unmarshal(dados, &v) == nil {
			a.ultima = &v
		}
	}
	if dados, err := os.ReadFile(filepath.Join(dirDados, "ultimo-resultado.json")); err == nil {
		var t trabalho
		if json.Unmarshal(dados, &t) == nil && !t.Rodando {
			a.trab = t
		}
	}
	return a
}

func caminhoConfig(dirDados string) string {
	return filepath.Join(dirDados, "config.json")
}

func (a *app) carregarConfig() configuracao {
	cfg := configuracao{VerificarAoAbrir: true}
	if dados, err := os.ReadFile(caminhoConfig(a.dirDados)); err == nil {
		_ = json.Unmarshal(dados, &cfg)
	}
	return cfg
}

func (a *app) salvarConfig() error {
	if err := os.MkdirAll(a.dirDados, 0o755); err != nil {
		return err
	}
	dados, err := json.MarshalIndent(a.cfg, "", "  ")
	if err != nil {
		return err
	}
	tmp := caminhoConfig(a.dirDados) + ".tmp"
	if err := os.WriteFile(tmp, dados, 0o600); err != nil {
		return err
	}
	return os.Rename(tmp, caminhoConfig(a.dirDados))
}

func (a *app) config() configuracao {
	a.mu.Lock()
	defer a.mu.Unlock()
	return a.cfg
}

// ------------------------------------------------------------------
// Log local: logs/atualizador.log, rotação 1 MB (5 arquivos).
// Nunca registra token nem senha (mascarados por defesa).
// ------------------------------------------------------------------

var reSegredo = regexp.MustCompile(`(?i)(authorization\s*:\s*bearer\s+|bearer\s+|(?:token|senha|password)\s*[=:]\s*)[^\s"\']+`)

func mascararSegredos(s string) string {
	return reSegredo.ReplaceAllString(s, "${1}***")
}

func (a *app) log(nivel, msg string) {
	pasta := filepath.Join(a.dirDados, "logs")
	_ = os.MkdirAll(pasta, 0o755)
	arquivo := filepath.Join(pasta, "atualizador.log")
	if info, err := os.Stat(arquivo); err == nil && info.Size() > 1024*1024 {
		for i := 4; i >= 1; i-- {
			_ = os.Rename(filepath.Join(pasta, fmt.Sprintf("atualizador.%d.log", i)),
				filepath.Join(pasta, fmt.Sprintf("atualizador.%d.log", i+1)))
		}
		_ = os.Rename(arquivo, filepath.Join(pasta, "atualizador.1.log"))
	}
	f, err := os.OpenFile(arquivo, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o644)
	if err == nil {
		defer f.Close()
		fmt.Fprintf(f, "%s [%s] %s\n", time.Now().Format("2006-01-02 15:04:05"), nivel, mascararSegredos(msg))
	}
}

// ultimasLinhasLog devolve as últimas n linhas, mais recentes no topo.
func (a *app) ultimasLinhasLog(n int) []string {
	dados, err := os.ReadFile(filepath.Join(a.dirDados, "logs", "atualizador.log"))
	if err != nil {
		return nil
	}
	if len(dados) > 256*1024 {
		dados = dados[len(dados)-256*1024:]
	}
	linhas := strings.Split(strings.ReplaceAll(string(dados), "\r\n", "\n"), "\n")
	saida := []string{}
	for i := len(linhas) - 1; i >= 0 && len(saida) < n; i-- {
		if strings.TrimSpace(linhas[i]) != "" {
			saida = append(saida, linhas[i])
		}
	}
	return saida
}

// gravarJSON grava arquivo de estado (cache/resultado) na pasta de dados.
func (a *app) gravarJSON(nome string, v any) {
	_ = os.MkdirAll(a.dirDados, 0o755)
	if dados, err := json.MarshalIndent(v, "", "  "); err == nil {
		_ = os.WriteFile(filepath.Join(a.dirDados, nome), dados, 0o600)
	}
}

// pastaExeEfetiva: pasta configurada ou, vazia, a pasta do próprio .exe.
func (a *app) pastaExeEfetiva(cfg configuracao) string {
	if strings.TrimSpace(cfg.PastaExe) != "" {
		return cfg.PastaExe
	}
	return a.dirExe
}
