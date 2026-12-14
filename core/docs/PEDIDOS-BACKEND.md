# Pedidos & Trocas — backend no Core (rotas `pedidos/*` e `trocas/*`)

Backend em `moduleApiPedidosBancada()` (`lib.php`). Tela do módulo é só
apresentação e chama `index.php?api=modulos&route=...` com a chave da
instalação. Dados próprios em `app_pedidos`, `app_pedidos_itens` e
`app_pedidos_trocas` (prefixo configurável, só pelo Painel); dados
nativos (cliente, produto, venda, OS, estoque, desconto) só pela
APIv2 via Painel. Valores do pedido/troca em reais (decimal); no
crediário, centavos.

## Regras (definição aprovada pelo Edgar)

- **Pedido do cliente** (`tipo=cliente`) e **troca do cliente**
  (`tipo=troca_cliente` em `pedidos/criar`; `tipo=cliente` em
  `trocas/criar`) **exigem cliente sempre** — validado no servidor,
  erro 422 `CLIENTE_OBRIGATORIO` amigável (e `CLIENTE_NAO_ENCONTRADO`
  se o id não existe na base). Vale também na conversão de pedido
  legado criado sem cliente.
- **Origem venda/OS é opcional** em pedido e troca
  (`origem_tipo=venda|os` + `origem_id`, juntos ou nenhum; legado
  `venda_origem_id` continua). Com origem, a troca completa
  cliente/valor pago e registra rastreio; sem origem, gera normal.
  `trocas/ultimas_vendas` ajuda a localizar a venda de origem.
- **Pedido de estoque** (`tipo=estoque`) é reposição interna, sem
  cliente ( `clientes_id` só como fornecedor associado, ex.: NF-e) e
  **não converte** para venda/OS.
- **Troca com fornecedor** é básica: `pedidos/produtos?busca=` lista
  produtos, a troca guarda produto/quantidade e
  `trocas/confirmar_fornecedor` devolve a quantidade ao estoque.
  Idempotente (confirmar de novo não devolve de novo); se o retorno
  ao estoque falhar na base, responde 502 `ESTOQUE_NAO_RETORNADO` e a
  troca continua pendente para confirmar de novo. Sem produto
  vinculado, conclui com aviso honesto.
- **Troca simples (Pedidos v3.0.7)**: cliente + valor base bastam
  (`item_devolvido` opcional). Com venda/OS conhecida, o modal lê
  `GET trocas/origem_itens?origem_tipo=&origem_id=` (itens e
  serviços da origem; qtd/valor editáveis somam o valor base,
  `itens_origem[]` no rastreio). Finalizar em `trocas/criar` com
  `finalizar=saldo` (saldo de troca, separado do limite — ver
  `PAGAR-DEPOIS-BACKEND.md`) ou `converter_venda|converter_os` +
  `novo_item{produto|serviço}`: cria pedido de troca com o item
  novo e converte pela conversão única existente (item lançado na
  venda/OS aberta, crédito abatido, excesso vira saldo de troca,
  devolvido volta ao estoque uma vez); a tela abre a venda/OS
  gerada. `uuid` no corpo torna repetir a mesma finalização
  idempotente (saldo e conversão). Serviço novo só em OS
  (`pedidos/servicos?busca=`; item de serviço lança em
  `os/{id}/servicos` na conversão).
- **Crédito da troca do cliente** tem dois destinos
  (`credito_destino`):
  - `conversao` (padrão): abate no desconto ao converter o pedido
    (`pedidos/importar_para|converter_venda|converter_os`) ou ao
    aplicar a troca (`trocas/aplicar`).
  - `crediario`: fica **saldo a favor** no Crediário do Cliente
    (movimentação `credito_troca`, efeito negativo, idempotente por
    `troca-credito-<id>`; troca vira `creditada_crediario` e **não**
    abate de novo na conversão/aplicação — 409 `ALREADY_CREDITED`).
    Exige o módulo Crediário implantado na base (senão 422
    `CREDIARIO_NAO_INSTALADO` orientando instalar ou abater na
    conversão). Troca já existente: `POST trocas/creditar_crediario`
    `{troca_id}` (idempotente; já aplicada/convertida = 409).
- **Conversão única venda/OS**: `pedidos/converter_venda` e
  `pedidos/converter_os` criam o destino e importam itens + crédito;
  `pedidos/importar_para` importa para venda/OS existente. Já
  convertido = 409 `ALREADY_CONVERTED` com destino/data/usuário.
  Falha parcial (item ou desconto) não marca convertido: registra
  `conversao_pendencia`, itens lançados ficam marcados (`lancado_*`)
  e retomar no **mesmo** destino não duplica; outro destino = 409
  `CONVERSION_PENDING`. Lock por pedido/troca contra clique duplo.
- **Faturamento com saldo**: venda/OS faturada paga primeiro com o
  saldo a favor do crediário e só a diferença em outra forma — rota
  `crediario/faturamento` (ver `PAGAR-DEPOIS-BACKEND.md`), que também
  aceita a chave do módulo Pedidos.

## Pedidos do site (aba Do site)

Mesma fila do Site/Orçamentos (`ext_site_orcamentos`, origem
`site`/`api`), vista e tratada da tela de Pedidos. Anexo do
visitante fica no Painel (`storage/site-anexos/`, sem URL pública);
a tela só recebe metadado na lista e o conteúdo sob demanda.

- `GET pedidos/site_listar?status=&busca=&com_anexo=1&limite=` —
  fila (novo/em atendimento primeiro) com `anexos[]` (metadado),
  `novos` e `total`. Permissão `pmPedidos`.
- `GET pedidos/site_anexo?anexo_id=` — `{anexo:{nome, mime,
  conteudo_base64}}`, só da própria instalação, com histórico de
  download. Permissão `pmPedidos`.
- `POST pedidos/site_converter` `{id, destino, produto?}` —
  `pedido|os|venda` conversão **única** entre si (repetir devolve o
  mesmo; outro destino = 409 `JA_CONVERTIDO`); `cliente|produto`
  cadastro idempotente que **não fecha** o pedido do site (produto
  da arte primeiro, OS/pedido depois já com ele). OS recebe os
  anexos via APIv2 (falha = aviso + repetir retoma); pedido nasce
  `origem_tipo=site, origem_id=<nº do site>` com contato/anexos no
  detalhe da lista. Permissão `pmPedidosConverter`.
- `POST pedidos/site_status` `{id, status}` — atender/arquivar sem
  converter (convertido não volta p/ `novo`). `pmPedidosEditar`.
- `pedidos/listar?origem=site` filtra os nascidos do site e traz
  `site{...anexos}`; `pedidos/relatorios` traz `site{recebidos,
  novos, com_anexo, viraram_pedido/os/venda, produto_cadastrado,
  arquivados}` e a exportação ganha origem/anexos.

## Rotas principais

- `GET pedidos/listar?tipo=&status=&os_id=` — pedidos com itens
  (mais recentes no topo).
- `POST pedidos/criar` — `{tipo, clientes_id, origem_tipo, origem_id,
  itens[], valor_abatido, aprovar_agora, observacoes, troca{...},
  credito_destino}`. Resposta traz `troca_id`, `troca_status`,
  `credito_destino`, `crediario{movimentacao,resumo}` quando o
  crédito foi para o crediário, e `avisos`.
- `POST pedidos/aprovar|status|excluir`, `POST pedidos/importar_origem`
  (OS/venda → pedido), `GET pedidos/verificar_faturamento`.
- `POST pedidos/importar_para` `{pedido_id, destino_tipo, destino_id}`,
  `POST pedidos/converter_venda|converter_os` `{pedido_id}` —
  resposta com `venda_id`/`os_id`, `credito_abatido`, `avisos` e
  `conversao_pendente` quando parcial.
- `GET pedidos/imprimir?pedido_id=` — dados p/ imprimir:
  `{pedido, empresa, cliente, avisos}`; pedido completo (itens,
  `troca`/`trocas`, `origem`, `destino`, `credito_destino`, quem
  criou/aprovou), empresa = emitente lido pelo Painel
  (`relatoriosEmpresa`), cliente pela APIv2 (falha vira aviso,
  sem travar; pedido de estoque pode vir `cliente: null`).
- `GET pedidos/clientes?busca=` (combobox + termômetro),
  `GET pedidos/produtos?busca=` (id, descrição, preço, estoque).
- `GET trocas/listar?tipo=`, `GET trocas/ultimas_vendas?produto_id=`.
- `POST trocas/criar` — `{tipo, clientes_id, item_devolvido,
  produtos_id, quantidade, retornar_estoque, valor_credito,
  credito_destino, origem_tipo, origem_id}`.
- `POST trocas/confirmar_fornecedor` `{troca_id}`,
  `POST trocas/aplicar` `{troca_id, destino_tipo, destino_id}`,
  `POST trocas/creditar_crediario` `{troca_id}`.
- NF-e: `pedidos/importar_nfe_preview|importar_nfe_confirmar`
  (pedido de estoque), cadastros rápidos `cadastros/cliente|produto`,
  `pedidos/relatorios` (por tipo/status/dia, trocas por tipo/status —
  inclui `creditada_crediario`).

## Limites honestos

- Desconto da conversão é o mecanismo da APIv2 (substitui o desconto
  geral; o Painel lê o atual e soma o crédito). Se a base aplicar o
  desconto mas a resposta se perder, retomar pode somar de novo —
  confira o desconto do destino antes de retomar nesse caso raro.
- Cancelar/excluir venda/OS na base não estorna crédito/saldo
  sozinho; ajuste é pelo crediário (estorno, só admin).
