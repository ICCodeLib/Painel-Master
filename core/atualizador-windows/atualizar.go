package main

// Verificação e atualização dos pacotes (.exe locais):
// baixar -> conferir SHA-256 -> backup do atual -> trocar o arquivo.
// Se o hash não bater, nada é trocado. Se o arquivo estiver em uso
// (programa aberto), o antigo é renomeado p/ .old e o novo entra no
// lugar (o Windows permite renomear .exe em execução).

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strings"
	"time"
)

// hashArquivo calcula o SHA-256 de um arquivo local.
func hashArquivo(caminho string) (string, error) {
	f, err := os.Open(caminho)
	if err != nil {
		return "", err
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return "", err
	}
	return hex.EncodeToString(h.Sum(nil)), nil
}

// gravarComHash grava o fluxo em destino calculando o SHA-256.
func gravarComHash(destino string, origem io.Reader, progresso func(int64)) (string, error) {
	if err := os.MkdirAll(filepath.Dir(destino), 0o755); err != nil {
		return "", err
	}
	f, err := os.OpenFile(destino, os.O_CREATE|os.O_TRUNC|os.O_WRONLY, 0o644)
	if err != nil {
		return "", err
	}
	h := sha256.New()
	var total int64
	buf := make([]byte, 64*1024)
	for {
		n, errLeitura := origem.Read(buf)
		if n > 0 {
			if _, err := f.Write(buf[:n]); err != nil {
				f.Close()
				return "", err
			}
			h.Write(buf[:n])
			total += int64(n)
			if progresso != nil {
				progresso(total)
			}
		}
		if errLeitura == io.EOF {
			break
		}
		if errLeitura != nil {
			f.Close()
			return "", errLeitura
		}
	}
	if err := f.Close(); err != nil {
		return "", err
	}
	return hex.EncodeToString(h.Sum(nil)), nil
}

// estadoLocal compara o arquivo local com o pacote do Painel.
func estadoLocal(pasta string, p pacoteInfo) string {
	caminho := filepath.Join(pasta, filepath.Base(p.Arquivo))
	if _, err := os.Stat(caminho); err != nil {
		return "nao_instalado"
	}
	if p.SHA256 == "" {
		return "atualizacao"
	}
	hash, err := hashArquivo(caminho)
	if err == nil && strings.EqualFold(hash, p.SHA256) {
		return "atualizado"
	}
	return "atualizacao"
}

// verificar busca a config no Painel, calcula o estado de cada
// pacote e guarda o cache (sem token). Devolve a verificação.
func (a *app) verificar(ctx context.Context) (*verificacao, error) {
	cfg := a.config()
	if !cfg.configurado() {
		return nil, fmt.Errorf("configure o endereço do Painel e o token do local primeiro")
	}
	rc, err := a.buscarConfig(ctx, cfg)
	if err != nil {
		a.log("ERRO", "verificação falhou: "+err.Error())
		return nil, err
	}
	pasta := a.pastaExeEfetiva(cfg)
	limparOld(pasta)
	v := &verificacao{
		NomeLocal:    rc.Local.Nome,
		PainelVersao: rc.Painel.Versao,
		Modulos:      rc.Modulos,
		AtualizadoEm: rc.AtualizadoEm,
		VerificadoEm: time.Now().Format("2006-01-02 15:04:05"),
	}
	for _, p := range rc.Pacotes {
		p.Estado = estadoLocal(pasta, p)
		v.Pacotes = append(v.Pacotes, p)
	}
	if v.Modulos == nil {
		v.Modulos = []moduloInfo{}
	}
	if v.Pacotes == nil {
		v.Pacotes = []pacoteInfo{}
	}
	a.mu.Lock()
	a.ultima = v
	if v.NomeLocal != "" {
		a.cfg.NomeLocal = v.NomeLocal
	}
	a.mu.Unlock()
	_ = a.salvarConfig()
	a.gravarJSON("ultima-verificacao.json", v)
	pendentes := 0
	for _, p := range v.Pacotes {
		if p.Estado != "atualizado" {
			pendentes++
		}
	}
	a.log("INFO", fmt.Sprintf("verificação ok: Painel v%s, %d pacote(s), %d pendente(s)", v.PainelVersao, len(v.Pacotes), pendentes))
	return v, nil
}

// limparOld apaga restos .old de trocas anteriores (best effort:
// se o programa ainda estiver aberto, fica p/ a próxima vez).
func limparOld(pasta string) {
	entradas, err := os.ReadDir(pasta)
	if err != nil {
		return
	}
	for _, e := range entradas {
		if strings.HasSuffix(strings.ToLower(e.Name()), ".old") {
			_ = os.Remove(filepath.Join(pasta, e.Name()))
		}
	}
}

// backupArquivo copia o arquivo atual p/ backup/<data-hora>/.
func backupArquivo(pasta, arquivo string, agora time.Time) (string, error) {
	origem := filepath.Join(pasta, arquivo)
	if _, err := os.Stat(origem); err != nil {
		return "", nil // não instalado: nada p/ guardar
	}
	destinoDir := filepath.Join(pasta, "backup", agora.Format("2006-01-02_15-04-05"))
	if err := os.MkdirAll(destinoDir, 0o755); err != nil {
		return "", err
	}
	origemF, err := os.Open(origem)
	if err != nil {
		return "", err
	}
	defer origemF.Close()
	destino := filepath.Join(destinoDir, arquivo)
	destinoF, err := os.OpenFile(destino, os.O_CREATE|os.O_TRUNC|os.O_WRONLY, 0o644)
	if err != nil {
		return "", err
	}
	if _, err := io.Copy(destinoF, origemF); err != nil {
		destinoF.Close()
		return "", err
	}
	if err := destinoF.Close(); err != nil {
		return "", err
	}
	return destino, nil
}

// trocarArquivo coloca o temporário no lugar do destino. Se o
// destino existir e não puder ser substituído direto (em uso),
// renomeia o antigo p/ .old antes. Em falha, tenta restaurar.
func trocarArquivo(temporario, destino string) error {
	if err := os.Rename(temporario, destino); err == nil {
		return nil
	}
	if _, err := os.Stat(destino); err != nil {
		// Destino não existe e o rename falhou (ex.: outro disco):
		// copia.
		return copiarArquivo(temporario, destino)
	}
	old := destino + ".old"
	_ = os.Remove(old)
	if err := os.Rename(destino, old); err != nil {
		// .old em uso: nome com carimbo.
		old = fmt.Sprintf("%s.%s.old", destino, time.Now().Format("20060102-150405"))
		if err := os.Rename(destino, old); err != nil {
			return fmt.Errorf("não consegui trocar o arquivo (ele está em uso?): %v", err)
		}
	}
	if err := os.Rename(temporario, destino); err != nil {
		if errCopia := copiarArquivo(temporario, destino); errCopia != nil {
			_ = os.Rename(old, destino) // restaura o antigo
			return fmt.Errorf("não consegui gravar o arquivo novo: %v", errCopia)
		}
	}
	_ = os.Remove(old) // se estiver em uso, sai na próxima verificação
	return nil
}

func copiarArquivo(origem, destino string) error {
	origemF, err := os.Open(origem)
	if err != nil {
		return err
	}
	defer origemF.Close()
	destinoF, err := os.OpenFile(destino, os.O_CREATE|os.O_TRUNC|os.O_WRONLY, 0o644)
	if err != nil {
		return err
	}
	if _, err := io.Copy(destinoF, origemF); err != nil {
		destinoF.Close()
		return err
	}
	return destinoF.Close()
}

// atualizarUmPacote baixa, confere o hash, faz backup e troca.
// progresso(etapa, percentual) alimenta a barra da tela.
func (a *app) atualizarUmPacote(ctx context.Context, cfg configuracao, p pacoteInfo, progresso func(string, int)) error {
	pasta := a.pastaExeEfetiva(cfg)
	if err := os.MkdirAll(pasta, 0o755); err != nil {
		return fmt.Errorf("não consegui acessar a pasta dos programas: %v", err)
	}
	arquivo := filepath.Base(p.Arquivo)
	if arquivo == "." || arquivo == "/" || !strings.HasSuffix(strings.ToLower(arquivo), ".exe") {
		return fmt.Errorf("nome de arquivo inválido vindo do Painel: %q", p.Arquivo)
	}
	temporario := filepath.Join(pasta, ".atualizando-"+arquivo+".tmp")
	_ = os.Remove(temporario)

	progresso("Baixando "+p.Nome+"…", 0)
	hash, err := a.baixarPacote(ctx, cfg, p.ID, temporario, func(baixados int64) {
		if p.Tamanho > 0 {
			pct := int(baixados * 90 / p.Tamanho)
			if pct > 90 {
				pct = 90
			}
			progresso("Baixando "+p.Nome+"…", pct)
		}
	})
	if err != nil {
		_ = os.Remove(temporario)
		return err
	}
	progresso("Conferindo o arquivo…", 92)
	if p.SHA256 != "" && !strings.EqualFold(hash, p.SHA256) {
		_ = os.Remove(temporario)
		a.log("ERRO", fmt.Sprintf("hash não confere em %s (esperado %s, baixado %s) — nada foi trocado", arquivo, p.SHA256, hash))
		return fmt.Errorf("o arquivo baixado de %s não confere (pode ter vindo cortado) — nada foi trocado, tente de novo", p.Nome)
	}
	progresso("Guardando cópia do atual…", 95)
	backup, err := backupArquivo(pasta, arquivo, time.Now())
	if err != nil {
		_ = os.Remove(temporario)
		return fmt.Errorf("não consegui guardar a cópia de segurança: %v", err)
	}
	progresso("Instalando…", 98)
	if err := trocarArquivo(temporario, filepath.Join(pasta, arquivo)); err != nil {
		_ = os.Remove(temporario)
		return err
	}
	_ = os.Remove(temporario)
	if backup != "" {
		a.log("INFO", fmt.Sprintf("%s atualizado p/ v%s (cópia do anterior em %s)", arquivo, p.Versao, backup))
	} else {
		a.log("INFO", fmt.Sprintf("%s instalado v%s", arquivo, p.Versao))
	}
	progresso(p.Nome+" pronto.", 100)
	return nil
}

// ------------------------------------------------------------------
// Trabalho em segundo plano (um por vez). Fechar a janela não
// cancela: roda no processo e o resultado fica gravado.
// ------------------------------------------------------------------

func (a *app) iniciarTrabalho(titulo string, tarefa func(progresso func(string, int)) (string, error)) bool {
	a.mu.Lock()
	if a.trab.Rodando {
		a.mu.Unlock()
		return false
	}
	a.trab = trabalho{Rodando: true, Titulo: titulo, Etapa: "Começando…",
		Inicio: time.Now().Format("2006-01-02 15:04:05")}
	a.mu.Unlock()
	go func() {
		progresso := func(etapa string, pct int) {
			a.mu.Lock()
			a.trab.Etapa = etapa
			a.trab.Percentual = pct
			a.mu.Unlock()
		}
		resumo, err := tarefa(progresso)
		a.mu.Lock()
		a.trab.Rodando = false
		a.trab.Fim = time.Now().Format("2006-01-02 15:04:05")
		if err != nil {
			a.trab.Erro = true
			a.trab.Resultado = err.Error()
			a.trab.Etapa = "Não deu certo."
		} else {
			a.trab.Percentual = 100
			a.trab.Resultado = resumo
			a.trab.Etapa = "Pronto."
		}
		final := a.trab
		a.mu.Unlock()
		a.gravarJSON("ultimo-resultado.json", final)
		if err != nil {
			a.log("ERRO", titulo+": "+err.Error())
		} else {
			a.log("INFO", titulo+": "+resumo)
		}
	}()
	return true
}

func (a *app) trabalhoAtual() trabalho {
	a.mu.Lock()
	defer a.mu.Unlock()
	return a.trab
}
