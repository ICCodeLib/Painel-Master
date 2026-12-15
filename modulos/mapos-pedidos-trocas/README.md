# Pedidos, Insumos & Trocas — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Menu **Extras → Pedidos & Trocas** da base (MapOS). Versão **3.2.28**,
PHP 8.2+, Painel Master 1.10.5m+ (aba Do site).

## O que faz
- **Pedidos do site (aba Do site)**: o formulário do site (Sites Pro)
  cai aqui com contador de novos, contato, mensagem e **foto/arquivo
  anexado** (até 3, imagem/PDF — ver e baixar só logado; o arquivo
  fica no Painel, sem link público). **Virar pedido** (origem Site,
  na lista de Pedidos), **abrir OS** (anexo vai junto p/ a OS) ou
  **virar venda**, em **conversão única**; **cadastrar cliente** e
  **cadastrar produto** (da arte/foto) são idempotentes e **não
  fecham** o pedido do site — depois ele vira pedido/OS/venda já
  com o produto. Atender/arquivar sem converter também dá.
- **Três tipos separados** no Novo: **Pedido do cliente** e **Troca
  do cliente** (cliente obrigatório, com busca) e **Pedido de
  estoque** (sem cliente). **Origem venda/OS opcional** em todos.
  Troca com fornecedor saiu (ver Compras, abaixo); registro antigo
  continua visível na lista como legado, sem ação.
- **Troca simples** (aba Trocas): só **cliente + valor base**;
  sabendo a venda/OS, o modal **"Sei a venda/OS"** lista itens e
  serviços dela p/ selecionar a devolução (qtd/valor editáveis).
  Finalizar como **saldo de troca** (uso futuro, **separado do
  limite** do crediário) ou **converter já em venda/OS** com o
  produto/serviço novo informado — abre a venda/OS gerada com o
  item lançado e o crédito abatido (conversão única; repetir não
  duplica).
- **Converter em venda ou OS** (conversão única) ou importar para
  venda/OS existente; **imprimir o pedido** no padrão de documentos
  da base (cabeçalho da empresa, cliente, itens, totais e rodapé de
  integração). **Lista resumida**: cada registro mostra só código,
  tipo, cliente, data, total e status; itens, observações e ações
  (imprimir, aprovar, converter, excluir) só aparecem ao abrir o
  registro em **Detalhes**. Filtro por tipo e busca mantidos (a busca
  também encontra item/observação do detalhe recolhido).
- **Aprovação**: pedido nasce aguardando aprovação, com opção de
  **aprovar na hora** da criação; botão Aprovar na lista.
- **Importar pedido para venda/OS**: itens entram pela API, o
  crédito/desconto é aplicado e **valor, produto e pedido constam nas
  observações/anotações** para rastreio. Converter pedido em venda nova
  também é suportado. Importar itens de OS/venda para um pedido idem.
- **Após faturar** venda/OS com pedido de troca vinculado, só
  **administrador** edita o pedido de troca (botão "Verificar
  faturamento" detecta e trava; a trava também é conferida nas rotas).
- **Busca rápida de cliente** (nome, documento ou telefone) e de
  produto nos formulários, com resultados claros e teclado.
- Cadastros rápidos de cliente, produto e usuário (CPF + grupo) na aba
  Cadastro Rápido; cliente e produto também podem ser cadastrados
  **em modal, sem sair da tela** (cliente com documento,
  telefone/WhatsApp, endereço resumido e observações p/ o pedido), já
  ficando selecionados no formulário.
- **Troca com ou sem venda de origem**: sem venda para importar, gera
  normalmente; "Ver últimas vendas deste produto" mostra data, forma
  de pagamento e cliente para vincular a venda de origem.
- **NF-e/XML e troca com fornecedor não ficam mais em Pedidos**
  (v3.0.1): importação por XML/chave e troca/devolução com
  fornecedor saíram da tela (sem aba, formulário, tipo no Novo,
  seção de confirmação ou ação aqui) e passam para o módulo
  **Compras**. Link/rota antiga (`pedidos/aba/nfe`,
  `importar_nfe_*`, `confirmar_troca_fornecedor`, tipo
  `troca_fornecedor` postado) só redireciona avisando a mudança;
  as rotas do Core ficam dormentes para o Compras reaproveitar.
- **Financeiro do pedido** (detalhe do registro): líquido a faturar,
  crédito da troca e seu destino (**abater na conversão** = desconto
  na venda/OS; **crediário** = saldo a favor lançado no crediário
  na criação, sem abater de novo; excesso de crédito na conversão
  também vira saldo, pelo Painel), destino convertido e estado do
  faturamento. **Converter/importar cria a venda/OS aberta** com
  itens, desconto e rastreio — **lançamento/conta a receber só
  nasce ao faturar a venda/OS na base** (à vista, a prazo ou usando
  o crediário do cliente no faturamento); depois, **Verificar
  faturamento** marca o pedido como faturado. Pedido de estoque é
  reposição interna, sem conta a receber. Relatórios trazem
  bruto/abatido/líquido e faturados no período; o lançamento
  vinculado (forma/vencimento/uso do crediário) ainda não vem no
  relatório — depende de evolução no Painel (ver
  `docs/INTEGRACAO-PAINEL.md`).
- Layout **responsivo PC + celular**.

## Configurações

As configurações de Pedidos & Trocas ficam em **Extras → Configurações
do Painel** (central de configurações, padrão das Configurações do
MapOS), declaradas no `configSchema` do manifesto: status inicial de
novos pedidos (Pedidos), retorno automático ao estoque nas trocas
(Trocas). O tema segue a escolha do MapOS (sem campo de tema).
Não há tela de configuração própria
no módulo: cadastros e operações continuam nas abas de Pedidos & Trocas.

## Arquitetura (regras do projeto)
Tela somente apresentação — a v2.2.6 **removeu o acesso direto** ao
banco/tabelas nativas. Tudo transita pelo **Painel Master**
(`api/modulos.php`, rotas `pedidos/*`, `trocas/*`, `cadastros/*`) com a
chave da instalação gravada no deploy
(`application/cache/pm_mapos-pedidos-trocas_painel.json`). Dados
próprios em `app_pedidos`, `app_pedidos_itens`, `app_pedidos_trocas`
(só o Painel acessa); dados nativos pela APIv2 via Painel.
Escolha registrada: o desconto do crédito é aplicado **na importação**
(valor já correto ao faturar, pois a API baixa estoque ao adicionar o
item e desconto pós-faturamento mexeria no financeiro); o faturamento
é detectado depois para travar a edição da troca. Detalhes em
`docs/INTEGRACAO-PAINEL.md`.

## Instalação/atualização/desinstalação
Pelo botão único **Importar / Atualizar** do Painel; modal confirma as
bases. Desativar oculta tudo e revoga a chave; desinstalar exclui os
arquivos (tabelas só se marcado). Confira a URL pública do Painel.
Licença MIT.

## Conversão única (v2.2.15)

Pedido convertido para venda ou OS **não converte de novo**: o backend recusa com 409 indicando destino/número/data/usuário, a tela esconde converter/importar e mostra o vínculo, e vale também para pedido de troca e importação pelo PDV. Falha parcial não trava: itens já lançados ficam marcados, a pendência é registrada e a retomada é no mesmo destino, sem duplicar itens; só marca convertido após sucesso completo.

## v2.2.17 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel na tela principal.
