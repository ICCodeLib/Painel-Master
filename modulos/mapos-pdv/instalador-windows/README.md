# PDV-Caixa.exe — lançador Windows do caixa

Autor/Criador: **Edgar Meireles** · Licença MIT

Executável Windows 64 bits (Go, sem dependências; fontes nesta pasta)
que abre o **caixa direto** em janela de aplicativo do Microsoft Edge
ou Google Chrome (`--app=URL`), com perfil próprio do terminal
(`%LOCALAPPDATA%\PDV-Caixa\perfil`). A tela inicial é o login do PDV:
**ID do usuário ou leitura do crachá com leitor de código de barras**
(Enter avança para a senha) ou e-mail, + senha.

**Segurança**: o .exe **não pede, guarda nem transmite senha** e não
contém credencial — quem autentica é a base, pelo fluxo existente.
Configuração em `dados/pdv-caixa.json` (só o .exe fica solto; pacote
antigo com json ao lado continua abrindo), gerada pelo **Baixar
instalador do caixa** na Retaguarda do PDV. Logs legíveis em
`dados/logs/pdv-caixa.log` (rotação 1 MB, mantém 5; **sem senha**,
token de terminal mascarado).

## Modos de uso

```text
PDV-Caixa.exe                      abre o caixa (padrão)
PDV-Caixa.exe --configuracoes      configurações locais + impressora
                                   + diagnóstico + LOGS carregados
                                   automaticamente
PDV-Caixa.exe --teste-impressao    página de teste REAL na impressora
                                   escolhida, com sucesso/erro visível
PDV-Caixa.exe --diagnostico        grava dados/logs/diagnostico.txt
PDV-Caixa.exe --listar-impressoras
PDV-Caixa.exe --reparar-login      limpa cache/cookies/autofill do
                                   perfil (preserva a fila offline)
PDV-Caixa.exe --limpar-fila        exclui a fila de impressão
                                   pendente (impressora do caixa/padrão)
PDV-Caixa.exe --desinstalar        abre Manutenção/desinstalar nas
                                   configurações locais (confirmação
                                   digitada; preservar fila/logs opcional)
PDV-Caixa.exe --ajuda
```

## Configurações locais, impressora e logs

`--configuracoes` serve uma página **local do próprio .exe**
(`127.0.0.1`, porta livre, token aleatório, fecha após 30 min sem
uso) em janela de aplicativo com perfil separado
(`perfil-config`). Por que não só o arquivo
`dados/configuracoes-locais.html` via `file://`? Porque `file://`
não lista impressoras do Windows, não define a padrão, não lê
`dados/logs/` automaticamente e o teste via `window.print()` sai
silencioso na impressora padrão errada (ou em PDF) sem avisar —
exatamente as queixas "quero selecionar impressora" e "teste de
impressão não funciona". O HTML em `dados/` virou reserva de
instrução apontando para o modo `--configuracoes`.

A página abre em **grade compacta sem rolagem no PC** (janela
1280×820; só diagnóstico/logs rolam por dentro), já com:
configuração atual (tempo de sincronização autopreenchido do
pacote/padrão), **impressoras instaladas neste Windows** (nome,
padrão atual, status/offline), diagnóstico e
**últimos logs** (mais recentes no topo, atualização automática
opcional de 10 s, botão atualizar e **exportar .txt** com
diagnóstico + logs cronológicos). Salvar grava
`dados/pdv-caixa.json` preservando campos desconhecidos (com
`.bak`), define a impressora escolhida como **padrão do Windows**
(o `--kiosk-printing` do navegador só imprime na padrão) e desliga
o "deixar o Windows gerenciar a impressora padrão"
(`LegacyDefaultPrinterMode=1`), que troca a padrão sozinho. A cada
abertura do caixa com impressão silenciosa, a padrão escolhida é
reconfirmada. O **teste de impressão** imprime de verdade pelo
spool do Windows (`System.Drawing.Printing`, largura 58/80 mm) na
impressora escolhida — não é `window.print()` — e mostra sucesso
ou o erro (impressora inexistente/offline/fila) na tela e no log.
**Ativar impressão sem confirmação** (um clique,
`/api/ativar-impressao-silenciosa`): grava `impressao_silenciosa`,
define a escolhida como padrão do Windows e mostra o estado
(ativa/desligada, impressora do caixa × padrão atual);
`--kiosk-printing` vale na próxima abertura do caixa.
**Testar rede e mostrar logs** (`/api/testar-rede`): alcança a base
a partir deste PC, registra no log e devolve logs/diagnóstico na
própria tela — o banco local (cache offline) vive no perfil do
navegador do caixa e atualiza no aplicativo ao testar a rede por
lá, não por esta página.

## Login só funciona na web, não no app — causa provável

Investigação do lançador (a parte do servidor é de outro agente):

1. **Perfil separado** (`%LOCALAPPDATA%\PDV-Caixa\perfil`): a senha
   salva no navegador comum **não existe** neste perfil; se um dia
   foi salva aqui uma senha antiga, o autofill a preenche e o login
   falha "com a senha certa" (a que o operador vê mascarada não é a
   atual). É a causa mais provável quando a mesma pessoa entra na
   web sem digitar e no app não.
2. **Janela antiga reaproveitada**: com o caixa já aberto neste
   perfil, abrir de novo só foca a janela existente (processo único
   do navegador) — página aberta há horas com sessão/CSRF
   expirados, e flags novas (`--kiosk-printing`) ignoradas. O
   lançador agora registra isso no log.
3. **URL `http://` de host público** (ou troca de host): o servidor
   redireciona para `https://`/outro host e o cookie de
   sessão/CSRF (muitas vezes `Secure`) não acompanha — o login
   "volta" sem entrar. O lançador converte http de host público
   para https (http local/rede interna fica) e o diagnóstico
   denuncia redirecionamento e troca de host.
4. **Relógio do PC errado**: cookie de sessão/CSRF expira na hora;
   o diagnóstico compara o relógio com o `Date` do servidor.
5. **Token de terminal rotacionado** num pacote antigo: a URL
   gravada identifica um terminal que não vale mais (não é senha,
   mas o servidor pode recusar o contexto) — baixar o instalador
   de novo resolve; o log mascara o token.

Mitigações no lançador: **nenhuma flag que quebre cookies/sessão**
(saiu até o `--disable-features=Translate`, desnecessário; nada de
incógnito/`--disable-cookies`), normalização https + `pm_app=1`,
log detalhado sem senha, diagnóstico de rede/relógio/impressoras e
**`--reparar-login`** (também botão nas configurações): limpa só
cache, cookies e senhas/autofill do perfil, **preservando
IndexedDB/Local Storage (fila offline e banco local)**; se o caixa
estiver aberto, agenda para a próxima abertura
(`dados/.reparar-login-pendente`).

## Contrato de arquivos em `dados/` (pacote do instalador)

Modelos versionados em `instalador-windows/dados/` — quem gera o
ZIP do instalador (`Pdv.php::instalador()`, outro agente) deve
embarcar **estes** arquivos em `dados/`, sem gerar cópias
divergentes embutidas no PHP:

| Arquivo | Papel |
|---|---|
| `pdv-caixa.json` | configuração do terminal (gerada pela Retaguarda; campos: `url`, `nome`, `navegador`, `tela_cheia`, `impressora_padrao`, `impressao_silenciosa`, `impressao_automatica`, `iniciar_com_windows`, `atalho_area_trabalho`, `cache_atualizacao_minutos`, `largura_bobina_mm`, `logs_pasta`) |
| `instalar.ps1` | aplica atalhos (caixa + configurações), iniciar com Windows e impressora padrão; log em `logs/instalador.log`; marcador `.instalado` |
| `Instalar-PDV.bat` | roda o `instalar.ps1` na mão |
| `Configuracoes-Locais.bat` | `PDV-Caixa.exe --configuracoes` |
| `Teste-Impressao.bat` | `PDV-Caixa.exe --teste-impressao` |
| `Diagnostico.bat` | `PDV-Caixa.exe --diagnostico` |
| `Limpar-Fila-Impressao.bat` | `PDV-Caixa.exe --limpar-fila` |
| `Desinstalar-PDV.bat` | `PDV-Caixa.exe --desinstalar` (atalhos, iniciar com Windows, impressora padrão forçada, perfil/dados; sem admin) |
| `PDV-Caixa.bat` | reserva: delega ao .exe (não duplicar flags) |
| `configuracoes-locais.html` | reserva de instrução (aponta p/ `--configuracoes`) |
| `pdv-caixa.ico` | ícone dos atalhos |
| `logs/` | `pdv-caixa.log` (+ rotação), `instalador.log`, `diagnostico.txt`, `teste-impressao.txt` |

Marcadores internos em `dados/`: `.instalado`,
`.reparar-login-pendente`, `pdv-caixa.json.bak`.

## Gerar de novo

```sh
./build.sh   # requer Go (https://go.dev/dl/) ou GO=/caminho/go
```

Roda testes + `go vet` (Linux e Windows) e gera
`files/assets/instalador/PDV-Caixa.exe` com ícone embutido
(`rsrc_windows_amd64.syso` versionado, de `pdv-caixa.ico`; se
`rsrc` estiver no PATH, regenera — sem download não fixado).

## Limites honestos

- Compilado e conferido como binário Windows (PE32+ GUI x86-64, com
  seção de recursos/ícone) e testado por testes unitários/de
  servidor local em Linux; **não foi executado num Windows real**
  nesta leva — validar no PC do balcão: login após reparo,
  seleção de impressora, teste de impressão na térmica e logs
  automáticos nas configurações.
- Impressora precisa estar instalada no Windows; corte automático
  depende do driver. Sem Edge/Chrome, o .exe avisa e mostra o
  endereço. Assinatura digital (SmartScreen) não incluída.
- O .exe cresceu (~6,3 MB) por servir a página local de
  configurações/diagnóstico/logs.
