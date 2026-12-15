# PDV / Frente de Caixa — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → Frente de Caixa** (grupo com subitens **Retaguarda** e **PDV** — caixa isolado em nova janela) da base (MapOS, rota
`pdv`). Versão **3.2.13**, PHP 8.2+, Painel Master 1.8.0m+.

**Módulo independente, sem `requiresModules`**: o PDV vende direto no
balcão (busca o produto, recebe e finaliza) e **não depende do módulo
Pedidos** — Pedidos é encomenda/troca com aprovação, outro fluxo.
Instalar/desinstalar o PDV não exige Pedidos nem Bancada, e vice-versa.

## O que faz

### Tela do caixa (sempre isolada: `pdv` → `pdv/caixa` standalone)
- **Abertura de caixa** quando não há turno aberto: nome do caixa +
  **fundo de troco**. Com turno aberto, a tela mostra turno, caixa e fundo.
- **Visual de PDV comercial colorido**: faixa de status do
  caixa/operador, itens grandes, **TOTAL gigante**, ações grandes
  coloridas por função (finalizar verde, cancelar vermelho, desconto
  laranja, sangria/suprimento azul), formas de pagamento como cartões
  coloridos e grade de produtos rápidos clicáveis.
- **Importar Pedido / Importar OS** (v1.6.39, sem botões na tela):
  bipar/digitar na pesquisa de produtos o QR/código de OS/pedido
  (`PMOS1:…`, `PMPEDIDO1:…`, `OS 123`, `PEDIDO 45`) + Enter importa;
  **F3** abre o modal de busca (número/cliente, setas + Enter) com
  prévia (cliente, itens, total,
  crédito). Confirmando, os itens entram na grade identificados com a
  origem, o cliente é selecionado e o crédito de troca do pedido vira
  o desconto geral (sem duplicar). Ao finalizar: pedido é marcado
  faturado/importado com vínculo à venda; OS é **faturada na própria
  base** com anotação de pagamento (não cria venda duplicada — produto
  da OS já baixou estoque ao entrar nela). Importar pedido exige o
  módulo Pedidos instalado na base (sem ele, mensagem clara; o PDV
  continua instalável sozinho).
- **Busca de produto por código, nome ou EAN**, com o campo focado:
  cada resultado tem botão **“Inserir”** visível, a linha é clicável,
  **setas ↑/↓ + Enter** inserem sem mouse e **Enter adiciona**
  (leitor de código de barras — código/EAN exato vence), com o foco
  voltando à busca. Produto repetido soma quantidade na mesma linha.
- **Grade de itens**: quantidade editável, preço editável, **desconto
  por item**, **cancelar item com motivo** (registrado na tela da
  venda) e **desconto no total** (com o percentual e o máximo
  configurado exibidos).
- **Cliente oculto por padrão (v1.3.0)**: na venda comum ele nem
  aparece e o espaço fica para os **itens** (grade maior). Só surge
  ao chamar (**F7** ou botão discreto “Cliente (F7)” no pagamento —
  busca por nome/documento/telefone, **cadastro rápido em modal**
  via Painel e termômetro discreto do crediário) ou quando
  necessário: **fiado/crediário com valor** (exige cliente
  identificado), configuração `exigir_cliente`, **cliente padrão**
  configurado ou cliente já identificado. Sem identificação, a venda é
  lançada no **cliente padrão configurável** (seleção por busca/id no
  admin, id na central) ou, sem padrão, no genérico “Consumidor
  Final” automático — online e offline. Vendedor é o usuário logado.
- **Campos de valor só com números (v1.4.1)**: nenhum campo de
  valor/quantidade do caixa (pagamentos por forma, recebido/troco,
  desconto no total e por item, preço, quantidade, fundo de troco,
  sangria/suprimento, conferência do fechamento) nem do admin
  (desconto máximo %, prazo do fiado, id do cliente padrão, minutos
  do protetor, operador do terminal, ajustes de conflito) aceita
  texto: letras/símbolos são bloqueados ao digitar, a moeda usa
  **máscara em centavos pt-BR** (`12345` → `123,45`), quantidade é
  inteira (só dígitos) e **colar é sanitizado** — só os dígitos do
  texto colado entram (`abc123,45xyz` → `123,45`, sem sinal
  negativo). No celular abre teclado numérico
  (`inputmode`/`pattern`, sem autocomplete). Valor inválido,
  negativo ou acima do permitido (ex.: desconto maior que o
  subtotal, recebido menor que o dinheiro) **não finaliza**: mensagem
  clara e foco no campo. A busca de produto/cliente não é campo de
  valor e segue livre (leitor de código de barras intacto).
- **Cobrança em modal amplo (v1.5.0)**: `F4`/botão Cobrar abre o
  modal de pagamento (formas, valores, recebido/troco, cliente se
  necessário, fiado/crediário) com fluxo sem mouse — **Enter avança**
  forma → recebido → Finalizar, `Alt+1`…`Alt+5` preenche o restante,
  `F7` cliente no modal, foco preso e `Esc` volta sem perder a
  venda/valores. Na coluna fica só o resumo (total/restante/cliente).
  Caixa **sem cortes** em 1366×768, 1280×720 e celular, sem rolar a
  página (só a grade de itens rola por dentro).
- **Avisos só na barra de status/mensagens (v1.5.0)**: cache,
  atualização, sincronização e offline nunca aparecem sobre
  pagamento/itens nem roubam foco.
- **Preparado p/ gateways futuros (v1.3.0)**: registro declarativo
  de formas/provedor, estados pendente/aprovado/recusado/expirado,
  referência externa única, conciliação e relatório — sem gateway
  implementado ainda; formas manuais seguem iguais. Contrato:
  [`docs/GATEWAYS-PAGAMENTO.md`](docs/GATEWAYS-PAGAMENTO.md).
- **Sangria e suprimento** com valor e motivo (sangria pode exigir
  administrador, conforme a configuração).
- **Fechamento com conferência por forma**: esperado × contado,
  diferença (sobra/falta) mostrada ao digitar e registrada no
  fechamento pelo Painel.
- **Últimas vendas do turno**, com **reimpressão do comprovante 80mm**
  e **cancelamento de venda com motivo** (via Painel).
- **Comprovante imprimível** (58/80 mm) ao finalizar e na reimpressão,
  com **layout editável na central de configurações** (v1.6.6, editor movido p/ a central na v1.6.10): empresa/logo,
  cabeçalho, campos exibidos, rodapé, fonte, vias, QR venda/OS e
  chave Pix — com **prévia ao vivo** em bobina. Ver
  [`docs/COMPROVANTE.md`](docs/COMPROVANTE.md).
- **Atalhos (sem mouse)**: `F2` buscar produto · `F4`
  abrir cobrança/finalizar no modal · `F6` desconto no total · `F7` mostrar/
  identificar cliente · `F8` cancelar venda · `F9` tela cheia do
  caixa · `F5` ler código · `F12` linha de atalhos (Fxx executa; F12 de novo = emergência) · `F10` chamar cliente · `F11` supervisor · `Alt+M` minimizar · `Alt+C`/`Alt+R`/`Alt+X`
  confirmar/recusar/fechar mensagem do administrador · `Esc` fechar
  resultados/modal/voltar à busca · setas +
  `Enter` nos resultados · `Enter` no pagamento avança até o
  Finalizar (em tela cheia, `Esc`
  sai dela) · `Enter` na busca adiciona o item.
- **Chamada e mensagens (v1.4.0)**: botão discreto **🔔 Solicitar (F11)** na barra de status (painel compacto acima dela, sem modal — v1.6.3)
  do caixa (normal, direto e tela cheia) com motivos rápidos ou
  motivo livre opcional (`Enter` envia, `Esc` cancela), identificando
  caixa/terminal/operador, sem travar a venda (anti-spam de 10s com
  aviso). Mensagem do administrador aparece como **banner abaixo da
  faixa** (polling ~10s silencioso, não cobre itens/pagamento nem
  rouba o foco, fila uma por vez com contador, some ao expirar) com
  **Confirmar/Recusar/Fechar** (`Alt+C`/`Alt+R`/`Alt+X`), ação
  registrada com o usuário logado. Offline não chama nem mostra
  banner. Destino/som configurados no módulo **TV Corporativa**;
  permissão é a do caixa (`pmPdvCaixa`). Contrato e limites:
  [`docs/COMUNICACAO.md`](docs/COMUNICACAO.md).
- **Tela cheia e caixa direto (v1.0.4)**: botão **⛶ Tela cheia** na
  faixa do caixa põe só o PDV em tela cheia (sem sidebar/menus da
  base) e alterna entrar/sair; botão **Caixa direto** abre a rota
  **`pdv/caixa`** — a mesma tela e o fluxo completo do caixa, **sem
  o layout da base** (sem sidebar, topbar e menus), para abrir por
  URL própria/atalho sem o MapOS todo junto. Mantém login/sessão da
  base e dados só pelo Painel. Como criar o atalho na área de
  trabalho/tela inicial (manifest do caixa em `pdv/manifest`):
  [`docs/ACESSO-DIRETO.md`](docs/ACESSO-DIRETO.md).
- Layout **responsivo PC + celular** (no celular: busca/itens primeiro,
  pagamento depois), tema da base (`--mapos-*`).
- **Fundo amigável + protetor de tela / TV corporativa (v1.0.9)**:
  fundo atrás dos cards (padrão no tema, cor, gradiente ou imagem por
  URL, com véu de contraste) no caixa normal, direto e tela cheia;
  protetor por inatividade **só em tela cheia ou no caixa direto**
  (imagem/vídeo por URL ou playlist da TV corporativa via Painel,
  relógio + nome da empresa opcionais, volta com qualquer
  tecla/clique/toque sem perder a venda, adiado com venda em
  andamento). Configuração na central (com prévia do fundo); upload de mídia fica no módulo TV Corporativa. Contrato,
  CSP e limites: [`docs/FUNDO-PROTETOR-TV.md`](docs/FUNDO-PROTETOR-TV.md).

- **PDV OFFLINE (v1.1.0)**: cache local em IndexedDB (produtos,
  clientes, configuração, formas, caixa/terminal e operador,
  baixado online via Painel e renovado periodicamente) e **fila
  persistente** de operações (abertura, vendas, sangria/suprimento,
  cancelamentos, fechamento) com UUID — sem conexão o caixa vende
  pelo cache, imprime comprovante 80mm marcado **OFFLINE** e
  sincroniza sozinho ao reconectar (evento online, polling ou botão
  **Sincronizar agora**), idempotente, sem duplicar. **Fiado/Pagar
  Depois é bloqueado offline** (limite do cache pode estar
  desatualizado). Divergência na sincronização (preço/estoque
  mudado, cliente/produto excluído, turno fechado) vira **conflito**
  registrado para o administrador aceitar/ajustar/descartar na
  Retaguarda — a venda não some nem trava a fila. Barra de status
  mostra online/offline, pendências, última sincronização e erro;
  o caixa direto (`pdv/caixa`) tem service worker para abrir offline
  após o primeiro acesso online. Contrato e limites:
  [`docs/OFFLINE.md`](docs/OFFLINE.md).

### Retaguarda do PDV (`pdv/admin`, tela separada do caixa) — uso diário
Permissão própria (`pmPdvAdmin`). Desde a v1.6.10 (pedido do Edgar) a
Retaguarda é **só o uso diário**, em abas, abrindo em **Turnos e
caixas abertos**: turnos/fechamentos do período (esperado × contado,
divergências destacadas), **fechar caixa offline** (v1.6.5, motivo
obrigatório + auditoria; fila posterior vira ajuste pós-fechamento),
**sincronização offline** (relatório + conflitos: aceitar, ajustar ou
descartar com motivo), **relatórios do período** (quando não estão só
na área central) e **mensagens e chamadas** (pendentes p/ você com
confirmação de ciência, emergência em destaque no topo e explicação
do fluxo F10 cliente/F11 supervisor/F12+F12 emergência). Atalho discreto p/
**Extras → Configurações do Painel → PDV**, onde mora o uso único.

### Instalação e configurações (Extras → Configurações do Painel → PDV)
- **Instalador do caixa**: baixar **genérico, por caixa e por
  terminal** (gera token e baixa; token novo invalida o antigo),
  **criar caixa** e **vincular terminal**, junto das opções do
  terminal (iniciar com o Windows, atalho, tela cheia, impressora
  padrão, impressão silenciosa e automática) — salve a seção antes de
  baixar. Ações declaradas como `centralActions` no manifesto.
- **Todas as configurações**: venda (exigir cliente, desconto máximo,
  cliente padrão por id, fiado), **formas de pagamento ativas**,
  **permissões do caixa** (desconto/cancelar/fechar + sangria exige
  admin), **comprovante com editor e prévia ao vivo** (bobina, mesmo
  renderizador da impressão; QR com informações ao lado — venda/OS,
  número, data, valor, empresa e instrução; 58 mm empilha),
  comunicação (tecla de chamada), aparência (fundo com prévia),
  protetor de tela, offline e relatórios centralizados.

## Configurações

Tudo em **Extras → Configurações do Painel → PDV** (central, padrão
das Configurações do MapOS), declarado no manifesto
(`configSchema` + `centralActions` + `centralPreview`): Geral;
Vendas; Formas de pagamento; Permissões do caixa; Comprovante (com
prévia ao vivo); Instalador do caixa (download por caixa/terminal,
caixas/terminais e opções do terminal/impressora); Comunicação;
Aparência (com prévia do fundo); Protetor de tela; Offline;
Relatórios. Ao salvar, o Painel sincroniza a configuração legada do
PDV (`app_pdv_config`, incl. `formas_ativas`/`permissoes`), que o
caixa continua lendo via Painel. A Retaguarda não tem mais formulário
de configuração nem instalador — só o uso diário e o atalho p/ cá.
Cliente padrão é pelo id na base (sem busca nesta tela; o id aparece
na lista/ficha de clientes).

## Arquitetura (regras do projeto)
Tela somente apresentação: nenhum dado é lido/gravado direto na base
pelo módulo (nunca SQL, nunca credencial da API da base). Tudo transita
pelo **Painel Master** (`index.php?api=modulos&route=pdv/...`) com a
chave da instalação gravada pelo Painel no deploy em
`application/cache/pm_mapos-pdv_painel.json` (a chave nunca vai ao
navegador; erro de comunicação mostra a URL chamada, sem a chave).
Valores monetários sempre em **centavos** (inteiros). O usuário vai da
sessão da base — o navegador não forja `usuario_id`/`usuario_admin`.
Dados nativos (produto, cliente, venda) pela APIv2 via Painel; dados
próprios do PDV (turnos, movimentações, vendas do PDV) em tabelas
`app_pdv_*`, lidas/gravadas só pelo Painel. Edição de arquivos da base
só pelo Painel, com backup.

Cada venda/movimentação leva um **UUID gerado no cliente**
(`crypto.randomUUID`, com fallback) — chave de idempotência online e
na fila offline: repetir o envio (retry, sincronização duplicada)
reusa o mesmo UUID e não duplica venda, estoque nem financeiro.
Offline, cache e fila vivem em IndexedDB no navegador e sincronizam
pela API do Painel (`pdv/cache`, `pdv/sync`, `pdv/sync/conflitos`,
`pdv/sync/resolver`, `pdv/sync/relatorio`) via proxy do controller.

## Limites honestos
- **Cartão e PIX são registro manual** do recebimento: sem TEF, sem
  gateway, sem QR dinâmico. Confira o comprovante da maquininha/PIX
  antes de finalizar. **Fiado** registra a forma; a cobrança/conta a
  receber segue a regra do Painel/base.
- **Impressora = impressão do navegador** em papel 58/80 mm:
  sem driver ESC/POS, sem gaveta automática nesta versão. O layout do
  comprovante é editável (Retaguarda/central), mas impressora física
  não é testada pelo projeto — confira na sua bobina.
- **Offline exige primeiro acesso online** (login + cache) e o mesmo
  navegador/perfil: limpar dados do site apaga cache e fila não
  sincronizada. Preço/estoque/cliente do cache podem divergir da
  base — a divergência vira conflito para o administrador, e
  **fiado é bloqueado offline**. Abrir sem rede é pelo caixa direto
  (`pdv/caixa`, service worker); a entrada `pdv_caixa` e a tela
  normal reabertas sem rede dependem de aba já aberta. Detalhes em
  `docs/OFFLINE.md`.
- **Tela cheia depende do navegador/aparelho**: no iPhone (Safari) não
  há tela cheia de elemento — o botão fica desabilitado com aviso e o
  caminho é o **caixa direto** (`pdv/caixa`) adicionado à tela
  inicial. Sessão expirada pede login da base antes de abrir o caixa
  direto (não é acesso público).
- As permissões da configuração são respeitadas na tela; a conferência
  definitiva é do Painel (backend) ao receber cada operação.
- **Chamada/banner dependem do backend `comunicacao/*` do Core** e de
  conexão: sem ele, chamar mostra o erro tratado e o banner não
  aparece (a venda nunca é afetada); chamada não é enfileirada
  offline. Histórico na área central de relatórios (fonte
  `comunicacao/historico`) ou na TV Corporativa.

## Instalação/atualização/desinstalação
Pelo botão único **Importar / Atualizar** do Painel (aceita vários
arquivos); ao importar, o modal confirma em quais bases instalar.
Desativar oculta tudo na base e revoga a chave; desinstalar exclui os
arquivos (tabelas só se marcado). Confira a **URL pública do Painel**
configurada (Sistema) para a tela alcançar a API de módulos. Requer
Painel com as rotas `pdv/*` do Core; sem elas a tela abre e mostra o
erro de comunicação com a URL (degradação honesta, sem tela quebrada).

Licença MIT.

- **Instalador isolado + login próprio (v1.6.1)**: ZIP com URL base/caixa + Painel (sem chave/senha), `pdv-local.json` (impressora padrão, impressão silenciosa via `--kiosk-printing`, frequência do banco local, logs locais com rotação/exportação); login do caixa por ID/crachá (leitor) ou e-mail + senha validado server-side via Painel, sem exigir e-mail no campo e sem expor e-mail ao navegador; barra de status mostra banco local atualizado/desatualizado, última verificação e pendências.

- **Importar OS pelo QR code (v1.6.3)**: câmera (quando disponível), leitor de código ou digitar/colar o conteúdo em Importar OS; formato `PMOS1:os=<id>;base=<base>` documentado em `docs/QR-OS.md`, validado pelo Painel. Caixa sem botões de administração/sistema, barra de status fina, cobrança compacta sem rolagem e PDV pensado para horizontal no móvel (aviso de girar em retrato).

## v1.6.7 — Chamadas e autenticação de movimentação

F12: menu de chamada (F12 de novo = cliente na TV de chamada, tela
educada; 1–6 = supervisor discreto; E = emergência). Sangria/
suprimento exigem autenticação de `pmPdvAdmin` no ato (pontual, sem
trocar usuário/turno/venda; offline bloqueado). Caixa sem créditos
e sem "?"; barra de status fixa na viewport. Retaguarda com "?".
Ver `docs/COMUNICACAO.md` e `docs/OFFLINE.md`.

## v1.6.8 — Autenticação ao abrir

O PDV sempre autentica o usuário ao abrir (ID/leitor + senha), mesmo logado na base. Turno aberto entra direto; sem turno, o PDV local escolhe abrir ou só configurações (Retaguarda) e o navegador só confirma abrir o caixa.

## v1.6.9 — Instalador organizado

Ícone no `PDV-Caixa.exe`, só o `.exe` solto na pasta (resto em `dados/`), opções de iniciar com o Windows/atalho/tela cheia/impressora/impressão automática na Retaguarda e na central, e login do instalador corrigido (e-mail com números não vira ID; CPF também entra).

## v1.6.18 — Auditoria definitiva de layout

Zero `style=`, CSS embutido idêntico ao externo nas views do caixa
e da Retaguarda, bordas na cor dos botões do tema na Retaguarda/
entrada/diagnóstico (caixa com visual próprio intacto) e reforço
anti-reset da base com `!important` escopado. Assets `?v=1619`.

## v1.6.17 — Animação de abertura do PDV instalado

Ao abrir o PDV instalado no PC (terminal do instalador ou janela
standalone), a tela de entrada mostra um splash curto com a logo
PDV / Frente de Caixa e barra de carregamento (~1,1 s), com
transição suave para o login/escolha. Qualquer tecla ou clique
pula na hora (sem perder o primeiro caractere do ID/crachá),
não se repete ao recarregar a janela, não aparece no navegador
comum e respeita `prefers-reduced-motion` (sem animação, saída
quase imediata). O card de entrada também entra com fade suave.

## v1.6.16 — Redução Z + conferência de fechamentos na Retaguarda

- Fechar o caixa gera a **Redução Z numerada** (sequencial geral da
  base, snapshot congelado, idempotente) e pergunta **Imprimir/Não**
  em modal sem travar, no layout da bobina 58/80 mm. Fechamento
  remoto pela Retaguarda e fechamento offline sincronizado também
  geram a Z.
- Retaguarda abre em **Conferência de fechamentos**: pendentes em
  destaque, filtros período/caixa/operador/estado, detalhe com
  trilha de auditoria, **aprovar** ou **divergência com motivo**,
  reimprimir Z — só `pmPdvAdmin`, sem autoaprovação quando há outro
  admin (admin único: exceção auditada). Relatório
  `pdv-fechamentos` na área central. Contrato: `docs/REDUCAO-Z.md`.

## v1.6.15 — Login do app instalado sem senha salva antiga + caixa fechado só com opções dele

- **Erro de login só no aplicativo instalado** (`senha_nao_confere`,
  navegador entrava): a tela de login usava
  `autocomplete="username"/"current-password"` e o Edge/Chrome da
  janela do aplicativo preenchia a **senha salva** — antiga, de
  antes da troca — sem o operador perceber. Caixa é terminal
  compartilhado com login por ID/crachá + senha digitada: agora os
  campos são `autocomplete="off"` (sem autocapitalize/correção) e,
  se o navegador preencher mesmo assim, a tela **detecta e avisa**
  ("senha preenchida automaticamente… a salva pode ser a antiga:
  confira em Mostrar ou apague e digite a atual — e
  atualize/remova a senha salva do Edge/Chrome neste aparelho").
  Botão **Mostrar/Ocultar** senha, aviso de **Caps Lock**, senha
  limpa após erro (nunca reaproveita a recusada), envio duplicado
  barrado e origem detectada (aplicativo instalado × terminal ×
  navegador) registrada só no log, junto de `senha_automatica`
  (o comprimento recebido já vai ao log do Painel como
  `senha_chars`, sem aparecer na tela). Assets versionados
  (`?v=1615`) p/ o perfil do aplicativo não segurar JS antigo.
- **Caixa fechado só com opções de caixa fechado**: sem turno
  aberto a tela mostra somente **Abrir caixa**, **Configurações
  locais** (só no app local/instalador ou aplicativo instalado —
  impressora, impressão silenciosa, cache e logs deste aparelho;
  opções do Windows seguem no `Configuracoes-Locais.bat`) e
  **Sair** (volta ao login do PDV, sem derrubar a sessão do
  sistema). Nada de operação/venda/itens/pagamento visível ou
  acessível antes de abrir o turno: botões da faixa
  (tela cheia/sangria/suprimento/fechar), Solicitar/Fila/Logs/
  Sincronizar da barra, modais de cobrança/importação/chamada,
  banner e protetor somem e os atalhos F2/F4/F6/F7/F8/chamada são
  barrados. A barra de status continua só informando
  (caixa/conexão/usuário/turno). A tela já nasce nesse estado no
  servidor (sem piscar a operação) e a tela de escolha pós-login
  também ganhou **Sair**.
- **Configurações locais e diagnóstico do PDV instalado**
  (`pdv_caixa/diagnostico`, v1.6.25): botão **somente no
  aplicativo/terminal** (na web comum não aparece e a rota barra),
  em grade compacta **sem rolagem no PC** com todas as
  configurações visíveis: **teste de rede/internet** (aparelho,
  base com latência, Painel a partir da base — só ok/HTTP/ms) que
  também **atualiza o banco local** e mostra logs/resultados na
  tela, terminal neste aparelho (impressora **em lista** com
  fallback honesto, **impressão sem confirmação em um clique** com
  estado, sincronização **autopreenchida do padrão da central**),
  teste de impressão 58/80 mm e logs locais com exportação. A
  página local do `.exe` lista as impressoras do Windows, ativa a
  silenciosa fixando a padrão e testa a rede mostrando logs.

## v1.6.26 — Senha de acesso do PDV por operador

Alternativa garantida ao login da base no caixa: em Retaguarda →
**Operadores e senha do PDV** (ou Configurações → PDV →
Operadores), o administrador define/troca/remove uma senha de
acesso do PDV por operador (mín. 6, com confirmação, só hash no
Painel). No login do caixa, se a senha da base não conferir, o
Painel tenta esta senha p/ o operador identificado
(ID/crachá/CPF/e-mail) e autentica igual ao fluxo normal, com
auditoria do método (`senha_pdv`) e aviso na tela de escolha.
Detalhes: `docs/ACESSO-DIRETO.md` e `docs/PDV-BACKEND.md` do Core.
Assets `?v=1626`.

## v1.6.20 — Fila do supervisor + diagnóstico na Retaguarda

Solicitações de supervisor aparecem na Retaguarda (confirmar
ciência) mesmo com destino só-TV, e Mensagens e chamadas mostra o
**diagnóstico de entrega** das chamadas (destino, TVs online,
última chamada com estado/motivo). Assets `?v=1620`.


Retaguarda: conferência de fechamentos (filtros no topo, aprovados ocultos por padrão, Redução Z, aprovar/divergência com motivo, autoaprovação auditada) e mensagens/chamadas com envio aos caixas, lista de ativas, histórico com entregas/confirmações e confirmação de ciência (só `pmPdvAdmin`).

## Executáveis Windows — hashes, fonte e assinatura

Conferido em 2026-12-12. São os únicos `.exe` de todos os módulos
(varredura por extensão e por assinatura `MZ` em
`repositorios-github/`): `PDV-Caixa.exe` (deste módulo) e
`PM-Impressao.exe` (do Gerenciador de Impressões, com cópia aqui —
ver "Duplicação" abaixo). Ambos PE32+ x86-64 (Windows 64 bits), GUI.

| Arquivo (no pacote) | Tamanho | SHA-256 | Versão do módulo |
|---|---|---|---|
| `files/assets/instalador/PDV-Caixa.exe` | 6.579.712 bytes | `11bac5085f0739bd72764861a181c9362ae9988382e8dfdeb7d9906acd972c4b` | PDV v3.1.3 |
| `files/assets/instalador/PM-Impressao.exe` (cópia) | 6.222.848 bytes | `5ee9c769281609bf0bc1f7ec6cdb0081e2f1dcedcae8bc0507ead3a02b1e754e` | PDV v3.1.3 (binário do Gerenciador v2.1.1, app v1.0.0) |

Conferir no Windows antes de executar:
`Get-FileHash .\PDV-Caixa.exe -Algorithm SHA256` (idem
`PM-Impressao.exe`) e comparar com a tabela. Hash diferente = não
execute; baixe o instalador de novo na Retaguarda/central.

**Fonte e correspondência com o binário.** Fonte Go em
`instalador-windows/` (módulo `pdvcaixa`, `go 1.23` no `go.mod`;
build por `instalador-windows/build.sh`: testes + `go vet` +
`GOOS=windows GOARCH=amd64 CGO_ENABLED=0 go build -trimpath
-ldflags "-s -w -H windowsgui"`, ícone do `rsrc_windows_amd64.syso`).
O que foi conferido em 2026-12-12: metadados de build embutidos no
`.exe` (`go1.23.4`, `-trimpath=true`, `CGO_ENABLED=0`,
`GOOS=windows`, `GOARCH=amd64`, `path pdvcaixa`, nomes dos arquivos
`.go` do fonte), os nomes das 66 funções do fonte presentes no
binário e as strings características (`--configuracoes`,
`--teste-impressao`, `--diagnostico`, `--listar-impressoras`,
`--reparar-login`, `--limpar-fila`, `--desinstalar`,
`pdv-caixa.json`, `impressao_etiquetas`); o `.exe` é posterior à
última edição do fonte no repositório. **Limite honesto:** não há
toolchain Go neste ambiente, então **não foi feito rebuild** e não
se afirma que o binário é bit a bit o resultado do fonte atual —
a conferência acima é de metadados/strings/data/tamanho. Com Go
1.23.4 no PATH, `./instalador-windows/build.sh` regenera o `.exe`;
se o SHA-256 mudar, atualize esta tabela na mesma geração.

**Duplicação do `PM-Impressao.exe` (mantida de propósito).** O
mesmo binário (SHA-256 idêntico, conferido) vive em dois pacotes:
`mapos-etiquetas/files/assets/impressao/PM-Impressao.exe` (dono;
fonte em `mapos-etiquetas/servidor-impressao-windows/`) e a cópia
`files/assets/instalador/PM-Impressao.exe` daqui. Não dá para
remover nenhuma das duas sem quebrar instalação avulsa: o PDV não
depende do Gerenciador (sem `requiresModules`) e o ZIP do
instalador do caixa é gerado a partir da cópia local
(`Pdv.php`, `assets/instalador/PM-Impressao.exe`); sem ela, caixa
instalado só com o PDV perderia o servidor de impressão de
etiquetas. Simetricamente, o ZIP do servidor de impressões do
Gerenciador sai da cópia dele. Baixar do outro módulo em tempo de
instalação exigiria os dois instalados (ou rede/URL pública, que
não é premissa do instalador). Ao recompilar o PM-Impressao,
`servidor-impressao-windows/build.sh` já copia o binário novo para
cá; confira os dois hashes iguais e atualize as duas tabelas.

**Assinatura digital: não há.** Conferido no cabeçalho PE dos dois
`.exe`: o diretório de segurança (Authenticode) está zerado —
nenhum dos dois é assinado, e não há recurso de versão
(FileVersion/CompanyName) embutido. Consequência prática: o
Windows SmartScreen pode avisar "editor desconhecido" na primeira
execução; a conferência disponível hoje é o SHA-256 da tabela
acima. Processo pronto para quando houver certificado de code
signing (OV/EV; chave privada fora do repositório — nenhum
certificado existe hoje, nada foi inventado):

```bat
:: Windows (SDK), depois do build e antes de empacotar:
signtool sign /fd SHA256 /tr <URL-de-timestamp-da-AC> /td SHA256 /a PDV-Caixa.exe
signtool sign /fd SHA256 /tr <URL-de-timestamp-da-AC> /td SHA256 /a PM-Impressao.exe
signtool verify /pa /v PDV-Caixa.exe
```

```sh
# Linux, alternativa com osslsigncode:
osslsigncode sign -pkcs12 <certificado.pfx> -pass <senha> -h sha256 \
  -t <URL-de-timestamp-da-AC> -in PDV-Caixa.exe -out PDV-Caixa-assinado.exe
osslsigncode verify PDV-Caixa-assinado.exe
```

Assinar muda o SHA-256: ao assinar, atualize a tabela (e a do
Gerenciador, para o PM-Impressao) na mesma geração e só então gere
os ZIPs. Reputação no SmartScreen se constrói com downloads do
binário assinado; assinatura nova ainda pode avisar no início.
