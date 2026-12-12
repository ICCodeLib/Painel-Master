package main

// Cliente da API do Painel (contrato fixo):
//   Base: {painel}/index.php?api=atualizador&route=...
//   Auth: Authorization: Bearer <token do local>
//   GET  route=config          -> dados do local, Painel, módulos, pacotes
//   GET  route=baixar&id=<id>  -> binário do .exe
//   POST route=atualizar_painel (JSON {}) -> {ok, resumo}
//   Erro: {ok:false, erro:"mensagem curta"}

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
	"time"
)

// urlAPI monta a URL da rota a partir do endereço informado.
// Aceita "https://site/painel", ".../painel/" ou ".../index.php".
func urlAPI(painelURL, rota string, params url.Values) (string, error) {
	base := strings.TrimSpace(painelURL)
	if base == "" {
		return "", fmt.Errorf("endereço do Painel não configurado")
	}
	if !strings.Contains(base, "://") {
		base = "https://" + base
	}
	u, err := url.Parse(base)
	if err != nil || u.Host == "" {
		return "", fmt.Errorf("endereço do Painel inválido")
	}
	caminho := strings.TrimSuffix(u.Path, "/")
	if !strings.HasSuffix(caminho, "/index.php") && caminho != "index.php" {
		caminho += "/index.php"
	}
	u.Path = caminho
	q := url.Values{"api": {"atualizador"}, "route": {rota}}
	for k, vs := range params {
		for _, v := range vs {
			q.Add(k, v)
		}
	}
	u.RawQuery = q.Encode()
	u.Fragment = ""
	return u.String(), nil
}

type respostaConfig struct {
	OK    bool   `json:"ok"`
	Erro  string `json:"erro"`
	Local struct {
		Nome string `json:"nome"`
	} `json:"local"`
	Painel struct {
		Versao string `json:"versao"`
	} `json:"painel"`
	Modulos      []moduloInfo `json:"modulos"`
	Pacotes      []pacoteInfo `json:"pacotes"`
	AtualizadoEm string       `json:"atualizado_em"`
}

// erroAmigavel traduz falha de rede/HTTP p/ frase curta em português.
func erroAmigavel(err error, status int, erroAPI string) error {
	if strings.TrimSpace(erroAPI) != "" {
		return fmt.Errorf("%s", erroAPI)
	}
	switch status {
	case http.StatusUnauthorized, http.StatusForbidden:
		return fmt.Errorf("o Painel recusou o token deste local — confira o token nas configurações")
	case http.StatusNotFound:
		return fmt.Errorf("não achei o atualizador neste endereço — confira o endereço do Painel")
	}
	if status >= 500 {
		return fmt.Errorf("o Painel respondeu com erro (%d) — tente de novo em instantes", status)
	}
	if err != nil {
		return fmt.Errorf("não consegui falar com o Painel — confira a internet e o endereço")
	}
	return fmt.Errorf("resposta inesperada do Painel")
}

func (a *app) requisicao(ctx context.Context, cfg configuracao, metodo, rota string, params url.Values, corpo io.Reader) (*http.Response, error) {
	endereco, err := urlAPI(cfg.PainelURL, rota, params)
	if err != nil {
		return nil, err
	}
	req, err := http.NewRequestWithContext(ctx, metodo, endereco, corpo)
	if err != nil {
		return nil, err
	}
	req.Header.Set("Authorization", "Bearer "+strings.TrimSpace(cfg.Token))
	req.Header.Set("User-Agent", "Painel-Atualizador/"+versaoApp)
	if corpo != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	return a.cliente.Do(req)
}

// buscarConfig: GET route=config.
func (a *app) buscarConfig(ctx context.Context, cfg configuracao) (*respostaConfig, error) {
	ctx, cancel := context.WithTimeout(ctx, 60*time.Second)
	defer cancel()
	resp, err := a.requisicao(ctx, cfg, http.MethodGet, "config", nil, nil)
	if err != nil {
		return nil, erroAmigavel(err, 0, "")
	}
	defer resp.Body.Close()
	var rc respostaConfig
	dados, _ := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
	_ = json.Unmarshal(dados, &rc)
	if resp.StatusCode != http.StatusOK || !rc.OK {
		return nil, erroAmigavel(nil, resp.StatusCode, rc.Erro)
	}
	return &rc, nil
}

// baixarPacote: GET route=baixar&id=... gravando em destino (arquivo
// temporário) e chamando progresso(bytesBaixados) a cada bloco.
// Devolve o SHA-256 calculado do que foi baixado.
func (a *app) baixarPacote(ctx context.Context, cfg configuracao, id, destino string, progresso func(int64)) (string, error) {
	resp, err := a.requisicao(ctx, cfg, http.MethodGet, "baixar", url.Values{"id": {id}}, nil)
	if err != nil {
		return "", erroAmigavel(err, 0, "")
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		var rc struct {
			Erro string `json:"erro"`
		}
		dados, _ := io.ReadAll(io.LimitReader(resp.Body, 64<<10))
		_ = json.Unmarshal(dados, &rc)
		return "", erroAmigavel(nil, resp.StatusCode, rc.Erro)
	}
	return gravarComHash(destino, resp.Body, progresso)
}

// atualizarPainelRemoto: POST route=atualizar_painel {} -> resumo.
func (a *app) atualizarPainelRemoto(ctx context.Context, cfg configuracao) (string, error) {
	ctx, cancel := context.WithTimeout(ctx, 10*time.Minute)
	defer cancel()
	resp, err := a.requisicao(ctx, cfg, http.MethodPost, "atualizar_painel", nil, bytes.NewReader([]byte("{}")))
	if err != nil {
		return "", erroAmigavel(err, 0, "")
	}
	defer resp.Body.Close()
	var rc struct {
		OK     bool   `json:"ok"`
		Erro   string `json:"erro"`
		Resumo string `json:"resumo"`
	}
	dados, _ := io.ReadAll(io.LimitReader(resp.Body, 1<<20))
	_ = json.Unmarshal(dados, &rc)
	if resp.StatusCode != http.StatusOK || !rc.OK {
		return "", erroAmigavel(nil, resp.StatusCode, rc.Erro)
	}
	if strings.TrimSpace(rc.Resumo) == "" {
		rc.Resumo = "Painel e módulos atualizados."
	}
	return rc.Resumo, nil
}
