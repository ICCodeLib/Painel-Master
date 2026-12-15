# PDV em tela cheia e caixa direto (acesso sem o MapOS todo)

Desde a **v1.0.4** o caixa tem dois jeitos de ocupar a tela toda, sem
sidebar, topbar e menus do sistema junto:

| Jeito | Como abrir | Quando usar |
|---|---|---|
| **Botão ⛶ Tela cheia** | Na tela do caixa (Extras → PDV, ou no caixa direto), botão na faixa superior — ou tecla `F9` | Já está no sistema e quer só o caixa na tela; `Esc` ou o mesmo botão sai |
| **Caixa direto** (`pdv/caixa`) | URL própria (abaixo), atalho na área de trabalho/tela inicial, ou botão **Caixa direto** na tela normal | Computador/celular do balcão: abre **só o caixa**, sem abrir o MapOS todo |

Os dois mostram **a mesma tela e o fluxo completo** (abrir caixa,
itens, pagamento, finalizar, sangria/suprimento, fechamento, últimas
vendas, importar Pedido/OS, comprovante). Não é uma tela reduzida.

## URL do caixa direto

É a rota `pdv/caixa` do sistema onde o módulo está instalado:

- Com URLs limpas: `https://SEU-SISTEMA/pdv/caixa`
- Sem URLs limpas: `https://SEU-SISTEMA/index.php/pdv/caixa`

Exemplo: se o sistema abre em `https://clientes.exemplo.com.br/`, o
caixa direto é `https://clientes.exemplo.com.br/pdv/caixa`.

**Login continua exigido**: é a mesma sessão do sistema. Use a entrada
direta `pdv_caixa` (atalho/instalador): sem sessão ela pede o login e
**volta direto ao caixa** depois de entrar (v1.0.5, ver seção abaixo).
Não é acesso público e não dispensa senha.

## Atalho no computador (Windows/macOS/Linux — Chrome/Edge)

1. Abra a URL do caixa direto e entre com seu usuário.
2. Menu **⋮** do navegador → **Salvar e compartilhar** →
   **Criar atalho…** (no Edge: **Aplicativos → Instalar este site
   como um aplicativo**, ou **Mais ferramentas → Fixar na barra de
   tarefas**).
3. Marque **Abrir como janela** (quando a opção aparecer) e confirme.
   O atalho abre só o caixa, em janela própria, sem as barras do
   navegador — graças ao manifest do caixa (`pdv/manifest`).
4. Opcional: arraste o atalho para a **área de trabalho** ou fixe na
   barra de tarefas. Dentro dele, o botão **⛶ Tela cheia** (ou `F9`)
   ocupa o monitor inteiro; `Esc` sai.

> Terminal dedicado (quiosque): um atalho do Chrome com
> `--kiosk https://SEU-SISTEMA/pdv/caixa` abre em tela cheia travada
> (sai com `Alt+F4`); `--app=https://SEU-SISTEMA/pdv/caixa` abre em
> janela de aplicativo. Use só em máquina do balcão.

## Atalho no Android (Chrome)

1. Abra a URL do caixa direto e entre com seu usuário.
2. Menu **⋮** → **Adicionar à tela inicial** (ou **Instalar app**,
   quando aparecer) → confirme o nome (ex.: "PDV Caixa").
3. O ícone abre direto no caixa, em tela própria (sem barra de
   endereço). O botão **⛶ Tela cheia** também funciona no Android.

## Atalho no iPhone/iPad (Safari)

1. Abra a URL do caixa direto e entre com seu usuário.
2. Botão **Compartilhar** → **Adicionar à Tela de Início** → confirme.
3. O ícone abre direto no caixa, sem as barras do Safari.

> No iPhone o Safari **não tem tela cheia de elemento**: o botão
> ⛶ Tela cheia aparece desabilitado, com a explicação no título.
> O atalho na tela inicial é o caminho equivalente (abre sem barras).

## Limites honestos

- **Tela cheia depende do navegador/aparelho** (Fullscreen API):
  funciona em Chrome/Edge/Firefox no PC e no Chrome do Android;
  no iPhone, use o atalho na tela inicial.
- **Sessão expirada pede login** antes do caixa (segurança da base);
  pela entrada `pdv_caixa` o retorno ao caixa é automático (com 2FA,
  reabra o atalho após o código).
- **Sem modo offline**: o caixa direto continua precisando de conexão
  com o sistema/Painel para vender (desenho futuro em `OFFLINE.md`).
- O ícone do atalho usa os ícones do próprio sistema
  (`assets/img/pwa/`); em base antiga sem esses arquivos, o atalho
  funciona igual, só com ícone genérico do navegador.
- Imprimir o comprovante **sai da tela cheia** antes de imprimir
  (o cupom fica fora do elemento em tela cheia); depois é só apertar
  ⛶/`F9` de novo.
- Para voltar ao sistema a partir do caixa direto: botão
  **← Sistema** na faixa superior. **Retaguarda** continua
  acessível e abre dentro do layout normal do sistema.

## Entrada direta com login e retorno ao caixa (v1.0.5)

A URL de entrada do balcão é **`pdv_caixa`** (ex.:
`https://SEU-SISTEMA/pdv_caixa`): sem sessão, ela mostra o login com os
dados do sistema e, depois de entrar, **volta direto ao caixa**
(`pdv/caixa`), sem passar pelo painel. O destino é fixo e interno (não
aceita parâmetro de retorno — sem open-redirect). Com sessão ativa,
`pdv_caixa` vai direto ao caixa. Limite: com 2FA ativo, a base leva à
tela do código e depois ao painel; reabra o atalho (já logado) e cai no
caixa.

## Caixas, terminais e instalador (v1.0.5)

Em **Extras → Configurações do Painel → PDV → Instalador do caixa** (v1.6.10): crie os caixas da
empresa (nome, número, loja/setor) e vincule terminais a cada caixa
(nome, identificação do dispositivo/navegador, operador permitido
opcional, ativo/inativo). Ao vincular (ou gerar token novo), baixe o
**instalador do terminal**: ZIP com `LEIA-ME.txt`, atalho `PDV-Caixa.url`
(Windows), `pdv-caixa.desktop` (Linux), `instalar.html` (instalar como
app/PWA) e `configuracao.json`. O instalador **não contém senha nem
credencial** — só o endereço `pdv_caixa?terminal=TOKEN`, em que o token
identifica o terminal/caixa (o operador continua fazendo login).
Turno e venda registram caixa+terminal; relatórios do PDV mostram
vendas por caixa e por terminal.

Instalar: **Windows** copie o `.url` para a Área de Trabalho ou crie
atalho do Chrome/Edge com "Abrir como janela"; **Linux** copie o
`.desktop` para `~/.local/share/applications/` com permissão de
execução; **Android** abra `instalar.html`/o endereço no Chrome e use
"Adicionar à tela inicial/Instalar app" (manifest próprio por terminal
em `pdv_caixa/manifest?terminal=TOKEN`). Token perdido/revogado: gere
um novo nas configurações e baixe outro instalador (o antigo para de
identificar).

## Onde baixar o instalador (v1.2.0)

**Extras → PDV / Frente de Caixa → Retaguarda do PDV** (link
discreto no caixa, só administrador): o card **“⬇ Baixar instalador
do caixa”** fica no topo da administração, com download genérico,
por caixa e por terminal; há botão também na seção Configuração da
administração. A central de configurações (Extras → Configurações
do Painel → PDV) orienta para esse caminho. Caixa e administração
são telas separadas: o instalador não fica na tela de venda.

## PDV-Caixa.exe e login por ID/crachá (v1.2.0)

O ZIP do instalador inclui **`PDV-Caixa.exe`** (Windows 64 bits, Go;
fonte e build em `instalador-windows/` do repositório): extrair o
ZIP inteiro numa pasta e abrir o .exe — ele lê `pdv-caixa.json` ao
lado (URL do caixa já configurada, com terminal quando gerado por
terminal) e abre o caixa direto em janela de aplicativo do
Edge/Chrome, com perfil próprio. O .exe não pede/guarda/transmite
senha nem contém credencial.

A tela de login do caixa direto aceita **ID numérico do usuário**
(leitor de código de barras lê o crachá, Enter avança para a senha;
Enter na senha entra) ou e-mail. Com ID, `pdv_caixa/entrar` resolve
o e-mail pelo Painel (`pdv/usuario_email`, chave do módulo,
server-side — e-mail nunca exposto ao navegador, sem enumeração) e
repassa o login à base com cookie/CSRF do navegador; senha nunca
guardada/registrada, trava por sessão + limite da base. Limite: o
.exe foi compilado/conferido (PE32+ GUI x86-64) em Linux, sem teste
num Windows real nesta leva; sem assinatura digital (SmartScreen
pode pedir confirmação na primeira abertura).

## Instalador isolado, configurações locais e logs (v1.6.1)

O ZIP já vem com acesso único configurado: URL da base/caixa, URL do Painel (sem chave nem senha), caixa/terminal, `pdv-local.json` com impressora padrão, impressão silenciosa, frequência do banco local e pasta `logs/` (rotação 1 MB). Pelo navegador, abre normalmente com o usuário autenticado; sem sessão, login próprio do PDV por ID/crachá (leitor) ou e-mail + senha, validado server-side via Painel sem expor e-mail. Impressão silenciosa: defina a impressora como padrão no Windows; o lançador usa `--kiosk-printing` (Edge/Chrome). Navegador comum pode pedir confirmação — limite do navegador. Logs do caixa ficam no aparelho e exportam pela barra de status → Logs.

## Instalador v1.6.9 + login corrigido

Só `PDV-Caixa.exe` (com ícone) na pasta; resto em `dados/`. Opções (iniciar com Windows, atalho, tela cheia, impressora padrão, impressão sem confirmação/automática) na central (Extras → Configurações do Painel → PDV → Instalador do caixa), aplicadas na primeira abertura. Login aceita ID/crachá, CPF ou e-mail — e-mail com números não é mais confundido com ID; erro traz diagnóstico e base, sem expor senha.

## Login no aplicativo x web — senha salva (v1.6.24)

Se a senha entra na web e o aplicativo instalado recusa com
`senha_nao_confere` (bcrypt, registros=1), a causa conhecida é a
**senha salva no perfil próprio do terminal** (Edge/Chrome do
instalador): ela era preenchida automaticamente — inclusive após
o erro limpar o campo — e a digitação por cima concatenava.
Desde a v1.6.24 a tela de entrada remove senha que aparece sem
digitação (com aviso), bloqueia envio de senha automática e o
diagnóstico mostra `cliente=`/`senha_automatica=`. Para limpar de
vez no aparelho: Configurações locais → Reparar login (ou remover
a senha salva do Edge/Chrome daquele perfil). O POST do login é
urlencoded UTF-8, igual ao login web; senha com acentos e
caracteres especiais é aceita nos dois.

## Senha de acesso do PDV (v1.6.27)

Alternativa garantida quando a senha da base não entra no caixa
(senha salva antiga do perfil do aplicativo, hash truncado/legado,
usuário duplicado com o mesmo e-mail/CPF):

- **Onde define**: Retaguarda → **Operadores e senha do PDV** ou
  Extras → Configurações do Painel → PDV → **Operadores**. Só
  administrador da Frente de Caixa (`pmPdvAdmin`, reconferido no
  Painel contra a base); mínimo de 6 caracteres, com confirmação;
  remover pede confirmação.
- **Onde fica**: só o hash (`password_hash`) na tabela própria do
  PDV (`app_pdv_operador_senhas`, banco da base via Painel). Nunca
  em texto, nunca no navegador, nunca exibida de novo; não altera
  a senha da base.
- **Como entra**: mesmo campo de senha da tela de entrada, com
  ID/crachá, CPF ou e-mail. O Painel tenta primeiro a senha da
  base; não conferindo, tenta a senha do PDV do operador ativo
  identificado. Conferindo, cria a sessão da base igual ao fluxo
  normal (permissão de caixa/Retaguarda, usuário ativo, 2FA e
  limite de tentativas valem igual).
- **Diagnóstico**: auditoria `login_senha_pdv` + `metodo=senha_pdv`
  no log do Painel e aviso na tela de escolha ("Você entrou com a
  senha de acesso do PDV"). A recusa continua genérica — não revela
  se o operador tem ou não senha do PDV.

## v1.6.27 — Login só pela senha do operador
Decisão do Edgar: o caixa autentica somente com ID/crachá/CPF/e-mail + senha de acesso do PDV definida pelo admin no cadastro de operadores (Retaguarda → Operadores e senha do PDV ou central → PDV → Operadores). Senha da base não entra no caixa. Sem senha definida, a tela orienta o primeiro acesso. O JS não remove nem bloqueia senha preenchida (regressão v1.6.24/25 que quebrava o login no navegador).

## v1.6.28 — "Login indisponível" com diagnóstico (comunicação caixa→Painel)
Se a senha do operador foi criada mas o login (e-mail ou ID) responde indisponível, o problema é a comunicação da base com o Painel — a tela agora mostra HTTP, código, causa provável, ação e a URL chamada (sem chave/senha): 401 `UNAUTHORIZED` = chave do módulo revogada/inválida na base (reimplantar o PDV pelo Painel regrava; criar a senha na central não testa essa chave); 403 = módulo desconectado; 404 = URL do Painel errada (ex.: sem `/app`) ou Core antigo sem `pdv/usuario_login`; 502 = Painel sem acesso ao banco da base; redirect p/ outro host e resposta não-JSON (WAF) também são nomeados. A chamada normaliza a URL (sem `/index.php` duplicado), segue redirect só no mesmo host, usa User-Agent próprio e tolera aviso PHP antes do JSON. O diagnóstico local testa `ping` autenticado (não só health público).

## v1.6.35 — Pausa curta própria do PDV (sem bloquear o teste nem o sistema)

O limite de tentativas do caixa saiu do `Limite_login` nativo da base (escopo compartilhado com o login do sistema, IP da loja somando tudo, bloqueio de até 1h antes de conferir a senha) e virou contador próprio do PDV no Painel: 10 falhas por operador / 100 por IP em 15 min, pausa de 60 s dobrando com teto de 5 min, segundos restantes na tela com contagem regressiva. Só senha errada e identificador desconhecido contam; sem senha definida/inativo/sem permissão/banco não contam. Sucesso zera o operador e definir a senha na Retaguarda/central desbloqueia na hora. A recusa mostra o código curto e o operador resolvido (`senha_pdv_nao_confere · operador #N`) para conferir se a senha foi definida para aquele operador. Requer Core 1.6.5m.
