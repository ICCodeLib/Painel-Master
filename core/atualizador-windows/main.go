// Painel-Atualizador.exe — atualizador Windows do Painel Master.
// Autor: Edgar Meireles · Licença MIT.
//
// App pequeno p/ este computador: mostra o local, a versão do
// Painel e os programas (.exe) com atualização disponível, baixa e
// troca os arquivos com conferência de SHA-256 e cópia de segurança,
// e pede ao Painel p/ atualizar Painel/módulos. Janela própria via
// Edge/Chrome (--app, perfil próprio); sem eles, navegador padrão.
//
// Uso:
//
//	Painel-Atualizador.exe              abre a tela
//	Painel-Atualizador.exe --instalar   instala neste usuário (sem admin)
//	Painel-Atualizador.exe --desinstalar
//	Painel-Atualizador.exe --iniciar    início com o Windows: verifica
//	                                    em silêncio e só abre a tela se
//	                                    houver atualização
//	Painel-Atualizador.exe --ajuda
//
// O processo fica residente após fechar a janela: atualização em
// andamento não é cancelada e reabrir mostra o andamento/resultado.
// Encerra de vez em Configurações → "Fechar o atualizador".
// Instância única: abrir de novo só mostra a janela do mesmo processo.
package main

import (
	"context"
	"encoding/json"
	"fmt"
	"net"
	"net/http"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"time"
)

type instancia struct {
	Porta int    `json:"porta"`
	Chave string `json:"chave"`
	PID   int    `json:"pid"`
}

func main() {
	dirDados := pastaInstalacao()
	dirExe := filepath.Dir(caminhoExeAtual())
	a := novoApp(dirDados, dirExe)

	args := os.Args[1:]
	tem := func(flag string) bool {
		for _, arg := range args {
			if arg == flag {
				return true
			}
		}
		return false
	}

	switch {
	case tem("--ajuda") || tem("-h") || tem("--help"):
		messageBox(nomeApp, "Uso:\n"+
			"Painel-Atualizador.exe — abre a tela\n"+
			"--instalar — instala neste usuário (atalho + desinstalação, sem admin)\n"+
			"--desinstalar — remove atalho, registro e pasta (só os logs ficam)\n"+
			"--iniciar — início com o Windows (verifica em silêncio)\n"+
			"Configurações ficam atrás da senha local definida na primeira abertura.", false)
		return
	case tem("--instalar"):
		resumo, err := a.instalar()
		if err != nil {
			messageBox(nomeApp, "Não consegui instalar: "+err.Error(), true)
			os.Exit(1)
		}
		messageBox(nomeApp, resumo+"\n\nAbrindo o atualizador…", false)
		abrirInstalado()
		return
	case tem("--desinstalar"):
		if !confirmar(nomeApp, "Desinstalar o Painel Atualizador?\n\n"+
			"Remove o atalho, o iniciar com o Windows e a pasta do programa "+
			"(configuração e token vão junto). Só os registros (logs) ficam.") {
			return
		}
		resumo, err := a.desinstalar()
		if err != nil {
			messageBox(nomeApp, "Não consegui desinstalar: "+err.Error(), true)
			os.Exit(1)
		}
		messageBox(nomeApp, resumo, false)
		return
	}

	// Fora da pasta instalada: oferece instalar (uma vez; depois,
	// só pelo botão nas configurações ou --instalar).
	if !a.instalado() && !tem("--iniciar") && !a.config().NaoPerguntarInstalar {
		if confirmar(nomeApp, "Instalar o Painel Atualizador neste computador?\n\n"+
			"Ele fica na sua conta do Windows (sem administrador), com atalho "+
			"na Área de Trabalho. Se preferir, pode usar sem instalar.") {
			resumo, err := a.instalar()
			if err != nil {
				messageBox(nomeApp, "Não consegui instalar: "+err.Error()+"\n\nAbrindo sem instalar…", true)
			} else {
				messageBox(nomeApp, resumo+"\n\nAbrindo o atualizador…", false)
				abrirInstalado()
				return
			}
		} else {
			a.mu.Lock()
			a.cfg.NaoPerguntarInstalar = true
			a.mu.Unlock()
			_ = a.salvarConfig()
		}
	}

	// Instância já aberta? Só mostra a janela dela.
	if inst, ok := instanciaAberta(dirDados); ok {
		if !tem("--iniciar") {
			abrirJanela(a, fmt.Sprintf("http://127.0.0.1:%d/?k=%s", inst.Porta, inst.Chave))
		}
		return
	}

	// Servidor local em porta aleatória.
	ouvinte, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		messageBox(nomeApp, "Não consegui abrir a tela local: "+err.Error(), true)
		os.Exit(1)
	}
	porta := ouvinte.Addr().(*net.TCPAddr).Port
	a.chaveAcesso = tokenAleatorio(16)
	_ = os.MkdirAll(dirDados, 0o755)
	a.gravarJSON("instancia.json", instancia{Porta: porta, Chave: a.chaveAcesso, PID: os.Getpid()})
	servidor := &http.Server{Handler: a.handler()}
	a.encerrar = func() {
		_ = os.Remove(filepath.Join(dirDados, "instancia.json"))
		_ = servidor.Close()
		os.Exit(0)
	}
	go func() { _ = servidor.Serve(ouvinte) }()
	a.log("INFO", fmt.Sprintf("%s v%s aberto (porta local %d)", nomeApp, versaoApp, porta))

	endereco := fmt.Sprintf("http://127.0.0.1:%d/?k=%s", porta, a.chaveAcesso)
	if tem("--iniciar") {
		// Início com o Windows: verifica em silêncio; só abre a
		// tela se houver atualização pendente.
		go func() {
			if !a.config().configurado() {
				return
			}
			v, err := a.verificar(context.Background())
			if err != nil {
				return
			}
			for _, p := range v.Pacotes {
				if p.Estado != "atualizado" {
					abrirJanela(a, endereco)
					return
				}
			}
		}()
	} else {
		abrirJanela(a, endereco)
	}

	select {} // residente: fechar a janela não cancela atualização
}

// instanciaAberta lê instancia.json e confirma pelo /api/ping.
func instanciaAberta(dirDados string) (instancia, bool) {
	var inst instancia
	dados, err := os.ReadFile(filepath.Join(dirDados, "instancia.json"))
	if err != nil || json.Unmarshal(dados, &inst) != nil || inst.Porta == 0 {
		return inst, false
	}
	cliente := &http.Client{Timeout: 2 * time.Second}
	resp, err := cliente.Get(fmt.Sprintf("http://127.0.0.1:%d/api/ping?k=%s", inst.Porta, inst.Chave))
	if err != nil {
		return inst, false
	}
	defer resp.Body.Close()
	return inst, resp.StatusCode == http.StatusOK
}

// abrirInstalado roda a cópia instalada (após --instalar).
func abrirInstalado() {
	instalado := filepath.Join(pastaInstalacao(), nomeExe)
	if mesmoCaminho(caminhoExeAtual(), instalado) {
		return
	}
	cmd := exec.Command(instalado)
	esconderJanela(cmd)
	_ = cmd.Start()
}

// ------------------------------------------------------------------
// Janela --app do Edge/Chrome com perfil próprio; fallback:
// navegador padrão.
// ------------------------------------------------------------------

func navegador() string {
	var candidatos []string
	candidatos = append(candidatos,
		`C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe`,
		`C:\Program Files\Microsoft\Edge\Application\msedge.exe`,
		`C:\Program Files\Google\Chrome\Application\chrome.exe`,
		`C:\Program Files (x86)\Google\Chrome\Application\chrome.exe`)
	if local := os.Getenv("LOCALAPPDATA"); local != "" {
		candidatos = append(candidatos,
			filepath.Join(local, `Microsoft\Edge\Application\msedge.exe`),
			filepath.Join(local, `Google\Chrome\Application\chrome.exe`))
	}
	for _, c := range candidatos {
		if _, err := os.Stat(c); err == nil {
			return c
		}
	}
	for _, nome := range []string{"msedge.exe", "chrome.exe"} {
		if p, err := exec.LookPath(nome); err == nil {
			return p
		}
	}
	return ""
}

func abrirJanela(a *app, endereco string) {
	nav := navegador()
	if nav != "" {
		perfil := filepath.Join(a.dirDados, "perfil")
		_ = os.MkdirAll(perfil, 0o755)
		cmd := exec.Command(nav,
			"--app="+endereco,
			"--window-size=440,680",
			"--user-data-dir="+perfil,
			"--no-first-run",
			"--disable-extensions")
		esconderJanela(cmd)
		if err := cmd.Start(); err == nil {
			return
		}
		a.log("AVISO", "janela --app falhou, abrindo no navegador padrão")
	}
	if err := abrirNavegadorPadrao(endereco); err != nil {
		messageBox(nomeApp, "Abra este endereço no navegador:\n"+strings.Split(endereco, "?")[0], true)
	}
}
