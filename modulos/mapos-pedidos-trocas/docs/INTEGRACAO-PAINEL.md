# Pedidos, Insumos & Trocas — Integração via Painel Master

> Documento de integração do módulo, aprovado por Edgar em 2026-12-09:
> **híbrido com API primeiro, sempre através do Painel Master.**
> Este documento é a referência para a migração do módulo; alterações de
> caminho de dados devem ser registradas aqui antes da programação.

## 1. Regras que este desenho segue

- O módulo **nunca** transita dados diretamente com o MapOS. Quem fala com
  o MapOS é o Painel Master (APIv2, banco e arquivos).
- A edição de arquivos do MapOS (menu Extras, tela, assets, rota no mapa
  de permissões) é feita **pelo Painel**, ao importar ou atualizar o
  módulo, com backup prévio e restauração possível.
- A tela do módulo dentro do MapOS é **somente apresentação**: ela pede os
  dados ao Painel e exibe. Nenhuma regra de dados mora no fonte do MapOS.
- Toda geração de arquivo é documentada, e o projeto só é atualizado como
  definitivo após confirmação de sucesso em teste real no ambiente de
  teste (`~/workspace/ambiente-teste/`).

## 2. Os três caminhos de dados

| Caminho | Quando usar | Quem executa |
|---|---|---|
| **APIv2 do MapOS** | Dados nativos do MapOS (clientes, produtos, usuários, OS, vendas, estoque, desconto, faturamento), porque a API aplica as regras de negócio | Painel, com a credencial da instalação guardada nele |
| **Tabelas próprias `app_`** | Dados que são conceito do módulo (pedidos, itens, trocas) | Painel lê e grava; o módulo nunca acessa o banco |
| **Leitura controlada de banco** | Somente consulta que a API não cobre (ex.: junção para exibição), nunca escrita em tabela nativa | Painel, apenas leitura |

Escrita direta em tabela nativa do MapOS (`vendas`, `produtos`,
`clientes`, `os`, `estoque`) fica proibida: é o comportamento atual do
módulo v2.0.1 e o principal risco de inconsistência e de quebra em
atualização do MapOS.

## 3. Mapa de operações do módulo

Operações atuais do controller/modelo e o caminho aprovado para cada uma.
Rotas da APIv2 conferidas no OpenAPI do MapOS 6.0.0-rc.1 do ambiente de
teste em 2026-12-09 (prefixo `/api/v2`).

| Operação do módulo | Hoje (v2.0.1) | Caminho aprovado |
|---|---|---|
| Listar pedidos e itens | SQL em `app_pedidos`/`app_pedidos_itens` com join em `clientes`/`usuarios` | Tabelas `app_` via Painel; nomes de cliente/usuário enriquecidos pelo Painel (API ou leitura controlada) |
| Criar pedido, atualizar status, excluir pedido | SQL direto nas tabelas `app_` | Tabelas `app_` via Painel |
| Listar clientes (seleção) | SQL em `clientes` | API `GET /clientes` (ou `GET /busca/clientes`) via Painel |
| Listar produtos (seleção, com estoque e preços) | SQL em `produtos` | API `GET /produtos` (ou `GET /busca/produtos`) via Painel |
| Listar usuários e permissões (cadastro rápido) | SQL em `usuarios`/`permissoes` | API `GET /usuarios` e `GET /permissoes` via Painel |
| Listar OS e vendas recentes (importação) | SQL em `os`/`vendas` com join | API `GET /os` e `GET /vendas` via Painel |
| Detalhes de OS/venda para importar itens | SQL em `produtos_os`/`itens_de_vendas` | API `GET /os/{id}` e `GET /vendas/{id}` via Painel |
| Converter pedido em venda | Insert direto em `vendas` e `itens_de_vendas` | API `POST /vendas` + `POST /vendas/{id}/produtos` por item + `PUT /vendas/{id}/desconto` para o abatimento, via Painel |
| Item avulso sem produto cadastrado na conversão | Insert direto em `produtos` | API `POST /produtos` via Painel, depois adicionar à venda |
| Registrar troca | SQL em `app_pedidos_trocas` | Tabela `app_` via Painel |
| Retorno do item trocado ao estoque | `UPDATE produtos SET estoque = estoque + 1` | API `POST /produtos/{id}/estoque` (ajuste de estoque) via Painel |
| Aplicar crédito da troca em venda/OS | `UPDATE` de desconto e observações em `vendas`/`os` | API `PUT /vendas/{id}/desconto` ou `PUT /os/{id}/desconto`; registro da nota por `POST /os/{id}/anotacoes` (OS) e campo de observações da venda a validar |
| Cadastro rápido de cliente | Insert direto em `clientes` | API `POST /clientes` via Painel |
| Cadastro rápido de usuário | Insert direto em `usuarios` | API `POST /usuarios` via Painel |
| Cadastro rápido de produto | Insert direto em `produtos` | API `POST /produtos` via Painel |
| Listar trocas | SQL em `app_pedidos_trocas` com join | Tabela `app_` via Painel, nomes enriquecidos pelo Painel |

## 4. Autenticação e credenciais

- O Painel guarda, por instalação, a credencial de acesso à APIv2 do
  MapOS. Ela nunca vai para o navegador nem para o código do módulo.
- A tela do módulo chama rotas do Painel próprias para módulos,
  autenticadas por uma chave da instalação emitida e revogável pelo
  Painel (gestão de versão, instalação, backup e estado
  conectado/desconectado continua sendo do Painel).
- Segredos são mascarados em tela e log, conforme as regras de ouro da
  definição do produto.

## 5. Validação na API do ambiente de teste (2026-12-09)

Validado com chamadas reais à APIv2 do MapOS 6.0.0-rc.1 do ambiente de
teste, com dados de teste criados e removidos ao final:

1. **Desconto substitui, não soma.** `PUT /vendas/{id}/desconto` com
   `{"tipo":"real","valor":"10.00"}` e depois `"5.00"` deixou o desconto
   em 5,00. Para aplicar o crédito da troca, o Painel lê o desconto atual
   (`totais.desconto_geral`), soma o crédito e envia o novo total. Mesmo
   comportamento em `PUT /os/{id}/desconto`.
2. **Ajuste de estoque funciona como entrada/saída.** `POST
   /produtos/{id}/estoque` com `{"quantidade":1}` somou 1 unidade.
   Atenção: adicionar produto a uma venda **já baixa o estoque na hora**
   (10 → 8 ao adicionar 2 unidades), antes do faturamento.
3. **Nota da troca**: na OS, `POST /os/{id}/anotacoes` com `{"texto":...}`
   registra a anotação com autor e data. Na venda,
   `PATCH /vendas/{id}` aceita `observacoes`.
4. **Desconto após faturar é aceito pela API** (venda faturada teve o
   desconto alterado e o total recalculado). O Painel deve decidir a
   regra do negócio: aplicar troca em venda faturada afeta o lançamento
   financeiro já gerado — recomenda-se bloquear ou exigir confirmação.
5. **Paginação e busca existem** nas listagens: `pagina`, `por_pagina` e
   `busca`, com `meta` de total/páginas. Substituem os limites fixos.
6. **Usuário pela API exige CPF válido e `grupo_id`.** Os grupos vêm de
   `GET /grupos` (não de `/permissoes`, que é o catálogo de permissões).
   Cadastro rápido de usuário precisa coletar CPF e grupo.
7. **Conversão pedido → venda é viável por chamadas encadeadas**:
   `POST /vendas` (só `cliente_id` é obrigatório), `POST
   /vendas/{id}/produtos` por item (preço pode ser informado) e desconto
   ao final. Se uma chamada falhar no meio, a venda parcial existe — o
   Painel deve registrar a pendência e permitir retomar ou excluir a
   venda parcial (`DELETE /vendas/{id}` funciona).
8. **Autenticação**: `POST /auth/login` com e-mail/senha devolve JWT com
   validade de 1 hora e refresh token. O Painel guarda a credencial da
   instalação e renova o token; o módulo nunca vê essa credencial.
9. **Cadastros rápidos**: cliente só exige `nome`; produto exige
   `descricao`, `unidade`, `preco_compra`, `preco_venda` e `estoque`.

## 6. Ordem de migração sugerida

1. ~~Rotas de módulo no Painel + autenticação por instalação.~~ **Feito e verificado em 2026-12-09**: `api/modulos.php` no Painel, chave por instalação/módulo (hash no banco, revogável), estado conectado/desconectado respeitado e leitura `mapos/clientes|produtos|usuarios|grupos|os|vendas` via APIv2 com renovação automática de token.
2. Leitura: listagens e importação de OS/venda pela API.
3. Dados próprios: pedidos e trocas nas tabelas `app_` via Painel.
4. Escrita nativa: conversão em venda, troca com estoque e desconto,
   cadastros rápidos — tudo pela API.
5. Tela do MapOS reduzida a apresentação, implantada pelo Painel.
6. Teste real completo no ambiente de teste; só então atualizar o
   projeto como definitivo e gerar o ZIP da nova versão do módulo.

## 7. Implementado na v2.2.6 (2026-12-09, geração 1.4.12m do Core)

- Rotas no Core (`api/modulos.php`): `pedidos/listar|criar|aprovar|
  status|excluir|importar_origem|importar_para|converter_venda|
  verificar_faturamento`, `trocas/listar|criar|confirmar_fornecedor|
  aplicar`, `cadastros/cliente|produto|usuario`, `bancada/*`.
- No deploy/atualização/reativação o Painel grava
  `application/cache/pm_<slug>_painel.json` (URL pública do Painel +
  chave nova do módulo; a anterior é revogada). Desativar/desinstalar
  apaga o arquivo e revoga a chave.
- Decisões de Edgar aplicadas: aprovação com opção de aprovar na
  criação; troca com fornecedor só lista produtos e a confirmação
  devolve ao estoque; importar troca/pedido registra valor, produto e
  pedido nas observações/anotações; após faturar, só admin edita o
  pedido de troca.
- **Desconto**: aplicado na importação para a venda/OS (somando ao
  desconto atual), para o valor já estar correto ao faturar; o
  faturamento é detectado por `pedidos/verificar_faturamento`, que
  trava a edição. Alternativa de aplicar só pós-faturamento foi
  descartada porque a API baixa o estoque ao adicionar o item e o
  desconto tardio alteraria o lançamento financeiro já gerado.

## 8. Cadastro rápido em modal (v2.2.7, 2026-12-09)

- Na aba Novo Pedido, "+ Novo cliente" e "+ Produto" (por item) abrem
  modal na própria tela; salvar chama as mesmas ações
  `cadastrar_cliente_rapido`/`cadastrar_produto_rapido` com `ajax=1`,
  que respondem JSON `{ok,id,nome,preco_venda,csrf_hash}` a partir das
  rotas `cadastros/cliente|produto` do Painel (nenhuma rota nova no
  Core, nenhum dado fora do Painel). Sem `ajax`, o fluxo da aba
  Cadastro Rápido (redirect + flash) segue igual.
- Ao salvar, o cliente fica selecionado no formulário; o produto entra
  em todos os selects de item (e no da troca), fica selecionado no item
  que abriu o modal e preenche descrição/preço se vazios. Erros
  aparecem dentro do modal, com o detalhe recusado pela base
  (`base_error` resumido pelo controller).
- JS no arquivo externo versionado (`pm_pedidos.js?v=227`): a CSP da
  base é `script-src 'self'`, script inline é bloqueado mesmo com
  nonce (o nonce libera só o CSS embutido). Como a base regenera o
  token CSRF a cada POST, a resposta JSON traz o `csrf_hash` novo e o
  JS atualiza os campos ocultos da tela — sem isso, salvar o pedido
  depois do modal levaria 403.

## 9. Importar pedido por NF-e (v2.2.8, 2026-12-09) — MOVIDO p/ Compras na v3.0.1

> **v3.0.1 (2026-12-11)**: a UI de NF-e/XML saiu de Pedidos (aba,
> upload, chave e conferência removidos; nota na lista/ajuda aponta
> para o módulo **Compras**). O controller mantém
> `importar_nfe_preview|confirmar` e `aba/nfe` só como
> redirecionamento amigável para a lista. As rotas do Core abaixo
> ficam **dormentes** (Core não alterado) para o Compras
> reaproveitar. O texto abaixo é o histórico do contrato.

- Rotas novas no Core: `pedidos/importar_nfe_preview` e
  `pedidos/importar_nfe_confirmar`. O XML é parseado **no Painel**
  (máx. 2 MB, raiz `nfeProc`/`NFe`, `LIBXML_NONET` sem entidades
  externas e DOCTYPE com ENTITY recusado — XXE desligado); a tela só
  envia o arquivo em base64 e exibe a prévia. A confirmação re-lê o
  XML no Painel, então número/itens/total não podem ser adulterados
  pela tela; dela vêm só a decisão do fornecedor e a seleção manual
  de produto por item.
- Pedido criado: tipo `estoque`, `clientes_id` = fornecedor resolvido,
  `origem_tipo='nfe'`, `origem_id` = número da nota, status `Aberto`
  (aguardando aprovação; `aprovar_agora` opcional como nos demais),
  itens com `preco_custo` = `preco_unitario` = valor unitário da nota
  e descrição `[código] descrição`. Número/série/data/chave/fornecedor/
  total vão nas observações para rastreio.
- Fornecedor: busca na APIv2 `GET /clientes?busca=<documento>`
  (cadastro "Cliente / Fornecedor" da base, campo `documento` +
  flag `fornecedor`). Cadastro novo via `POST /clientes` com
  `fornecedor=true` e endereço do emitente, somente com escolha
  explícita; se o documento já existir, a rota responde 409 com o
  cadastro existente em vez de duplicar. Associar a outro cadastro ou
  seguir sem fornecedor também são escolhas explícitas da tela.
- Produtos: casamento por `codigo_barras` = EAN, `codigo_barras` =
  código do item ou descrição exata (busca `GET /produtos?busca=`).
  Sem casamento, item entra como descrição livre
  (`produtos_id` nulo); nenhum produto é criado automaticamente.
- Chave de acesso: validação de formato e DV (módulo 11) e extração
  de UF, AAMM, CNPJ do emitente, modelo, série e número no Painel
  (`nfeChaveParse`). **Limite**: baixar o XML da SEFAZ só com a chave
  exige certificado digital do destinatário e manifestação — não é
  feito; a prévia só com chave pré-preenche e pede o XML. A estrutura
  (prévia separada da confirmação) fica pronta para uma consulta
  futura com certificado.


## v2.2.18 — busca, cadastro rápido e venda de origem da troca

- `pedidos/clientes` / `pedidos/produtos`: busca rápida via APIv2
  pelo Painel (cliente normalizado com documento, telefone/WhatsApp,
  endereço resumido e termômetro do crediário quando instalado).
- `cadastros/cliente`: nome, documento, telefone, celular, e-mail e
  endereço resumido via APIv2; observações não existem no cadastro
  nativo do cliente e voltam como aviso (a tela anexa ao pedido).
- `trocas/ultimas_vendas`: últimas vendas do produto com data, forma
  de pagamento (`lancamentos.forma_pgto`) e cliente. A APIv2 não
  expõe itens nem forma de pagamento da venda, então é leitura
  agregada **somente-leitura** do Painel nas tabelas nativas
  (`itens_de_vendas`, `vendas`, `clientes`, `lancamentos`), mesma
  exceção documentada dos Relatórios. Sem escrita, sem credencial
  no módulo.
- `trocas/criar` e a troca de `pedidos/criar` aceitam
  `venda_origem_id`/`valor_pago_origem` opcionais: sem venda, a
  troca gera normalmente (`origem_tipo='sem_venda'` na avulsa); com
  venda, valida a existência, completa cliente/valor pago e grava
  `app_pedidos_trocas.venda_origem_id` para rastreio.


## Refazer fluxo Pedidos — contrato frontend → backend (não lançado)

Frontend envia/espera (backend no Core, outro agente):

- `pedidos/criar`: `tipo` ∈ `cliente|troca_cliente|estoque|troca_fornecedor`;
  `clientes_id` obrigatório p/ `cliente`/`troca_cliente` (controller já
  barra; backend deve barrar igual); `origem_tipo` (`venda|os`) +
  `origem_id` opcionais; `credito_destino` ∈ `abater_conversao|crediario`
  no corpo e em `troca.credito_destino` (só `troca_cliente`; padrão
  `abater_conversao` = comportamento atual). Com `crediario`, o crédito
  entra no crediário do cliente e a conversão/importação **não** aplica
  desconto de novo.
- `trocas/criar`: idem `credito_destino`; cliente obrigatório se
  `tipo=cliente`. **Troca simples (v3.0.7)**: `item_devolvido`
  opcional; `finalizar=saldo|converter_venda|converter_os` +
  `novo_item`/`itens_origem[]`/`uuid` idempotente; modal de origem
  via `GET trocas/origem_itens`, serviço novo via
  `GET pedidos/servicos`. Saldo de troca é separado do limite
  (ver Crediário v1.0.18).
- `pedidos/listar` / `trocas/listar`: devolver `cliente:{id,nome}` (ou
  `cliente_nome`), `origem_tipo/origem_id` e `credito_destino` p/ a
  lista e a folha exibirem sem outra chamada.
- `pedidos/converter_os` (POST `{pedido_id}` → `{os_id}`): cria OS do
  cliente, lança itens, aplica crédito só se `abater_conversao`,
  conversão única/pendência igual a `converter_venda`. Frontend mostra
  aviso honesto se a rota responder 404/405.
- `pedidos/imprimir` (GET `?pedido_id=`): `{pedido:{...itens,cliente},
  empresa:{nome,cnpj,rua,numero,bairro,cidade,uf,cep,telefone,email,
  url_logo}, cliente:{nome,documento,telefone,celular,email,rua,numero,
  bairro,cidade,estado,cep}}` — empresa/emitente lida pelo Painel.
  Sem a rota, a folha usa `pedidos/listar` e avisa que falta o
  cabeçalho da empresa (não inventa dado).

## v3.0.1 — Lista resumida (2026-12-11)

- Sem rota nova e sem mudança de contrato: a lista usa os mesmos
  dados de `pedidos/listar`. Registro recolhido = código, tipo,
  cliente, data, total líquido e status; o restante (itens,
  observações, conversão, ações) renderiza no detalhe recolhido
  (`<details>`), então busca/filtro no cliente continuam enxergando
  item/observação sem recarregar.
- NF-e/XML: ver nota na seção 9 (UI removida, Core dormente,
  destino = módulo Compras).

## v3.0.1 complemento — troca com fornecedor fora + financeiro

### Troca com fornecedor → Compras
- UI/fluxo removidos: tipo `troca_fornecedor` fora do Novo e do
  filtro, aba Trocas só do cliente (sem radio fornecedor nem seção
  de confirmação/retorno ao estoque). Controller barra postagem
  antiga do tipo/`troca_tipo=fornecedor` e
  `confirmar_troca_fornecedor` redireciona avisando o módulo
  Compras (troca/devolução). Registro legado continua listado como
  "(legado)", sem ação. Rotas do Core (`trocas/confirmar_fornecedor`
  etc.) dormentes p/ o Compras; Core não alterado.

### Financeiro: o que já acontece (backend legado, conferido no Core)
1. Criar troca do cliente com crédito no **crediário**: Painel
   credita saldo a favor na criação (`crediarioCreditarTroca`,
   troca `creditada_crediario`, `valor_abatido=0` p/ não abater de
   novo); sem Crediário instalado, recusa orientando abater na
   conversão. Crédito **abater na conversão**: vira desconto na
   venda/OS ao converter/importar (uma vez; falha retoma no mesmo
   destino); excesso sobre o total vira saldo no crediário
   (idempotente por pedido) ou aviso honesto sem o módulo.
2. Converter/importar: cria venda/OS **aberta**, lança itens pelo
   preço do pedido, aplica desconto e grava rastreio nas
   observações/anotações. **Não gera lançamento/conta a receber**
   — isso nasce no **faturamento nativo** da venda/OS na base
   (forma/vencimento definidos lá; uso do crediário como pagamento
   é do módulo Crediário no modal Faturar/PDV, não de Pedidos).
3. `pedidos/verificar_faturamento`: só detecta o faturamento do
   destino e marca `faturado_em`/status `Faturado` (+ trava edição
   da troca p/ não-admin). Não lê nem vincula o lançamento.
4. Relatórios (`pedidos/relatorios`): bruto/abatido/líquido por
   tipo/status/dia, trocas por tipo/status, aprovações pendentes e
   faturados no período (quantidade + líquido). Sem lançamento,
   forma, vencimento, saldo/usado do crediário nem convertido
   aguardando faturamento.
5. UI v3.0.1 expõe isso sem inventar dado: bloco Financeiro no
   detalhe + mensagens com valor/crédito/próximo passo + nota de
   escopo no relatório.

### Necessidade de Core (NÃO feita nesta geração — não editar lib.php aqui)
Para faturamento financeiro **relatável e conciliável** de ponta a
ponta, o Core/Painel precisa evoluir (outro agente/geração):
- `pedidos/listar`/`pedidos/imprimir` devolverem o financeiro do
  destino: faturado (data/usuário), lançamento(s) vinculado(s)
  (id, forma, vencimento, valor, baixado/aberto/vencido) lidos da
  base pelo Painel, e uso do crediário no faturamento
  (movimentação id/valor) quando houver.
- `pedidos/verificar_faturamento` reconciliar e gravar esse
  vínculo (idempotente), em vez de só `faturado_em`; idealmente
  detecção automática/periódica, sem depender do botão.
- `pedidos/relatorios` ganhar: convertido aguardando faturamento
  (quantidade/valor/dias), faturado por forma de pagamento,
  contas a receber abertas/vencidas originadas de pedido, crédito
  de troca por destino (abatido × creditado no crediário × excesso
  × pendente) e uso de crediário vinculado a pedido — declarando
  as seções novas p/ a área central de Relatórios.
- Decisão do Edgar pendente se a conversão já deve faturar/gerar
  conta a receber direto (hoje: não; fatura na base) e com qual
  forma/vencimento padrão — sem essa decisão, não gerar lançamento
  por conta própria (risco de duplicar com o faturamento nativo).

## Pedidos do site (v3.2.28)

A aba **Do site** lê a fila do Site pelo Painel (`pedidos/site_listar`),
baixa anexo sob demanda (`pedidos/site_anexo`, conteúdo em base64 só
p/ usuário logado; arquivo guardado no Painel, sem URL pública) e
converte pela mesma regra do Site (`pedidos/site_converter`):
pedido/OS/venda em conversão única, cliente/produto como cadastro
idempotente. O módulo nunca fala com o site nem com a base direto:
formulário público → Painel → (APIv2/banco da base) só pelo Painel.
