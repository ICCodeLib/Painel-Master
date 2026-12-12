package main

// Desinstalar o PDV deste computador + excluir fila de impressão.
//
// O que a instalação/configuração mexeu fora da pasta do app, e que
// a desinstalação desfaz (tudo no perfil do usuário, SEM admin):
//   - atalhos "PDV Caixa" e "PDV Caixa - Configurações" (Área de
//     Trabalho) e o atalho de iniciar com o Windows (Startup);
//   - impressora padrão forçada: remove LegacyDefaultPrinterMode
//     do HKCU (o Windows volta a gerenciar a padrão, como antes);
//   - fila de impressão pendente da impressora do caixa/padrão
//     (trabalhos do próprio usuário; trabalho de outro usuário ou
//     do sistema pode exigir admin — limite dito no resultado);
//   - perfil do aplicativo (%LOCALAPPDATA%\PDV-Caixa: caixa +
//     configurações) e dados locais (dados/pdv-caixa.json,
//     marcadores e, se não preservar, dados/logs).
// Opção de PRESERVAR fila offline/logs: mantém IndexedDB/Local
// Storage do perfil (fila offline + banco local do caixa) e
// dados/logs, p/ reinstalar sem perder operação pendente.
// Arquivos do aplicativo (PDV-Caixa.exe + dados/*.bat etc.): o .exe
// em execução não apaga a si mesmo; agenda a remoção p/ logo após
// este processo fechar, só de arquivos conhecidos da pasta do app
// (nunca apaga a pasta inteira às cegas — ela pode ser, ex., a
// pasta Downloads do usuário).
// Os comandos Windows ficam em plataforma_windows.go (PowerShell,
// valores por variável de ambiente); fora do Windows devolvem erro
// honesto e o restante (arquivos locais) continua testável.

import (
	"fmt"
	"os"
	"path/filepath"
	"strings"
)

type opcoesDesinstalar struct {
	PreservarFilaLogs   bool   `json:"preservar_fila_logs"`
	ApagarPerfil        bool   `json:"apagar_perfil"`
	ApagarDados         bool   `json:"apagar_dados"`
	RestaurarImpressora bool   `json:"restaurar_impressora"`
	LimparFila          bool   `json:"limpar_fila"`
	ApagarArquivosApp   bool   `json:"apagar_arquivos_app"`
	Impressora          string `json:"impressora"`
}

// limparFilaImpressao exclui os trabalhos pendentes da impressora
// informada (vazia = padrão do Windows) e devolve resumo legível.
func limparFilaImpressao(nome string) (string, error) {
	return limparFilaImpressoraWindows(strings.TrimSpace(nome))
}

// desinstalar executa os passos pedidos e devolve o que foi feito e
// os avisos (passo que falhou não impede os demais). Não apaga nada
// fora de: atalhos/registro do usuário, perfil PDV-Caixa, dados/
// desta pasta e (agendado) arquivos conhecidos do app.
func desinstalar(dir string, op opcoesDesinstalar) (feitos []string, avisos []string) {
	// 1) Atalhos + iniciar com o Windows.
	if msg, err := removerAtalhosEIniciarWindows(); err != nil {
		avisos = append(avisos, "Atalhos/iniciar com o Windows não removidos: "+err.Error())
	} else {
		feitos = append(feitos, msg)
	}
	// 2) Fila de impressão (antes de mexer na padrão).
	if op.LimparFila {
		if msg, err := limparFilaImpressao(op.Impressora); err != nil {
			avisos = append(avisos, "Fila de impressão não limpa: "+err.Error())
		} else {
			feitos = append(feitos, msg)
		}
	}
	// 3) Impressora padrão forçada -> Windows volta a gerenciar.
	if op.RestaurarImpressora {
		if err := restaurarGerenciarImpressoraPadraoWindows(); err != nil {
			avisos = append(avisos, "Impressora padrão não restaurada: "+err.Error())
		} else {
			feitos = append(feitos, "Impressora padrão devolvida ao Windows (removido o LegacyDefaultPrinterMode que fixava a do caixa).")
		}
	}
	// 4) Perfil do aplicativo (caixa + configurações).
	if op.ApagarPerfil {
		feitosPerfil, avisosPerfil := apagarPerfilApp(op.PreservarFilaLogs)
		feitos = append(feitos, feitosPerfil...)
		avisos = append(avisos, avisosPerfil...)
	}
	// 5) Dados locais desta pasta (config/marcadores/logs).
	if op.ApagarDados {
		feitosDados, avisosDados := apagarDadosLocais(dir, op.PreservarFilaLogs)
		feitos = append(feitos, feitosDados...)
		avisos = append(avisos, avisosDados...)
	} else {
		// Sem apagar dados: ao menos desliga o que a desinstalação
		// desfez, p/ uma reabertura não recriar atalho/iniciar.
		cfg, bruto, _ := carregarConfig(dir)
		cfg.IniciarComWindows = false
		cfg.AtalhoAreaTrabalho = false
		cfg.ImpressaoSilenciosa = false
		if err := salvarConfig(dir, cfg, bruto); err == nil {
			feitos = append(feitos, "Configuração local mantida com iniciar-com-Windows, atalhos e impressão silenciosa desligados.")
		}
		_ = os.Remove(filepath.Join(dir, "dados", ".instalado"))
	}
	// 6) Arquivos do aplicativo (agendado p/ após fechar).
	if op.ApagarArquivosApp {
		if err := agendarRemocaoArquivosAppWindows(dir, op.PreservarFilaLogs); err != nil {
			avisos = append(avisos, "Arquivos do aplicativo não agendados p/ remoção: "+err.Error()+
				" Apague a pasta do PDV manualmente depois de fechar esta janela.")
		} else {
			feitos = append(feitos, "Arquivos do aplicativo (PDV-Caixa.exe e dados/) serão apagados ao fechar esta janela.")
		}
	}
	// Sem preservar logs, nao registrar: o logLocal recriaria
	// dados/logs logo depois de apaga-lo.
	if !(op.ApagarDados && !op.PreservarFilaLogs) {
		logLocal(dir, "INFO", fmt.Sprintf("desinstalar: feitos=%d avisos=%d preservar_fila_logs=%v",
			len(feitos), len(avisos), op.PreservarFilaLogs))
	}
	return feitos, avisos
}

// apagarPerfilApp remove %LOCALAPPDATA%\PDV-Caixa. Preservando a
// fila offline, mantém só Default/IndexedDB + Default/Local
// Storage do perfil do caixa (reinstalar reaproveita a fila e o
// banco local); o resto (cache, cookies, senhas, perfil das
// configurações) sai. Caixa aberto trava os arquivos: avisa e não
// força.
func apagarPerfilApp(preservarFila bool) (feitos, avisos []string) {
	raiz := filepath.Dir(pastaPerfil("perfil")) // ...\PDV-Caixa
	if _, err := os.Stat(raiz); err != nil {
		return []string{"Perfil do aplicativo já não existia neste computador."}, nil
	}
	if perfilEmUso(pastaPerfil("perfil")) {
		return nil, []string{"Perfil do aplicativo NÃO apagado: o caixa está aberto. Feche a janela do caixa e desinstale de novo (a fila offline continua intacta)."}
	}
	if !preservarFila {
		if err := os.RemoveAll(raiz); err != nil {
			return nil, []string{"Perfil do aplicativo não apagado por completo: " + err.Error()}
		}
		return []string{"Perfil do aplicativo apagado (inclui fila offline e banco local do caixa)."}, nil
	}
	manter := map[string]bool{
		filepath.Join("perfil", "Default", "IndexedDB"):     true,
		filepath.Join("perfil", "Default", "Local Storage"): true,
	}
	entradas, _ := os.ReadDir(raiz)
	for _, e := range entradas {
		alvo := filepath.Join(raiz, e.Name())
		if e.Name() != "perfil" {
			_ = os.RemoveAll(alvo) // perfil-config e afins
			continue
		}
		// Dentro do perfil do caixa: só IndexedDB/Local Storage ficam.
		limparExceto(alvo, raiz, manter)
	}
	return []string{"Perfil do aplicativo apagado preservando a fila offline e o banco local (IndexedDB/Local Storage) p/ reinstalar sem perder operação pendente."}, nil
}

// limparExceto apaga recursivamente o que não estiver em manter
// (caminhos relativos a raiz) nem for ancestral de um mantido.
func limparExceto(atual, raiz string, manter map[string]bool) {
	rel, err := filepath.Rel(raiz, atual)
	if err != nil || manter[rel] {
		return
	}
	info, err := os.Stat(atual)
	if err != nil {
		return
	}
	if !info.IsDir() {
		_ = os.Remove(atual)
		return
	}
	// Ancestral de mantido? Desce; senão apaga a árvore toda.
	ancestral := false
	for m := range manter {
		if strings.HasPrefix(m, rel+string(filepath.Separator)) {
			ancestral = true
			break
		}
	}
	if !ancestral {
		_ = os.RemoveAll(atual)
		return
	}
	entradas, _ := os.ReadDir(atual)
	for _, e := range entradas {
		limparExceto(filepath.Join(atual, e.Name()), raiz, manter)
	}
}

// apagarDadosLocais remove config/marcadores de dados/ e, sem
// preservar, também dados/logs. Os .bat/.ps1/.ico são arquivos do
// app (passo ApagarArquivosApp), não "dados".
func apagarDadosLocais(dir string, preservarLogs bool) (feitos, avisos []string) {
	dados := filepath.Join(dir, "dados")
	for _, nome := range []string{"pdv-caixa.json", ".instalado", ".reparar-login-pendente"} {
		_ = os.Remove(filepath.Join(dados, nome))
	}
	feitos = append(feitos, "Configurações locais apagadas (dados/pdv-caixa.json e marcadores).")
	if preservarLogs {
		feitos = append(feitos, "Logs locais preservados em dados/logs.")
	} else if err := os.RemoveAll(pastaLogs(dir)); err != nil {
		avisos = append(avisos, "Logs locais não apagados: "+err.Error())
	} else {
		feitos = append(feitos, "Logs locais apagados (dados/logs).")
	}
	return feitos, avisos
}
