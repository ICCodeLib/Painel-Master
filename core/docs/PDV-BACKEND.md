# PDV / Frente de Caixa — backend no Core (rotas `pdv/*`)

Backend das rotas `pdv/*` da API de módulos (`moduleApiPdv()` em
`lib.php`, despachado em `api/modulos.php` antes de Pedidos/Bancada —
a função `moduleApiPedidosBancada()` não foi alterada). A tela do
módulo PDV é só apresentação: chama `index.php?api=modulos&route=pdv/...`
com a chave da instalação; dados nativos (produtos, clientes, venda,
estoque, financeiro) transitam pela APIv2 da base via Painel
(`maposApiRequest`), e os dados próprios ficam nas tabelas `app_pdv_*`
(prefixo configurável) acessadas só pelo Painel. **Todos os valores
monetários são centavos (inteiro)** nas rotas e nas tabelas.

## Tabelas próprias (criadas por `ensurePdvSchema()`)

| Tabela | Conteúdo |
|---|---|
| `app_pdv_config` | chave/valor (JSON) da configuração |
| `app_pdv_turnos` | uuid, operador, caixa, fundo de troco, abertura/fechamento, status, conferência JSON, diferença |
| `app_pdv_vendas` | uuid UNIQUE (idempotência), turno, venda na base, cliente/vendedor/operador, subtotal/desconto/total, status `finalizada`/`cancelada`, `origem_tipo`/`origem_id` (pedido/OS importados), motivo de cancelamento, dispositivo, `criado_em_local` |
| `app_pdv_venda_itens` | itens da venda (produto, descrição, quantidade, preço/desconto/subtotal em centavos) |
| `app_pdv_pagamentos` | forma, valor aplicado, recebido, troco (centavos) + provedor/estado/referência externa/conciliação (gateways futuros, v1.3.0) |
| `app_pdv_movimentacoes` | uuid, turno, `sangria`/`suprimento`, valor, motivo, usuário |
| `app_pdv_auditoria` | ação, usuário, turno/venda, motivo, detalhes JSON |
| `app_pdv_caixas` | caixas/PDVs da empresa (nome, número, loja/setor, ativo) |
| `app_pdv_terminais` | terminais vinculados ao caixa (nome, identificação, hash do token, operador permitido, ativo, último acesso) |
| `app_pdv_operador_senhas` | senha de acesso do PDV por operador (v1.6.26): `usuario_id` PK, **só o hash** (`password_hash`), definida por/em, último uso |
| `app_pdv_sync_queue` | uuid, tipo, payload JSON, estado, tentativas, último erro; operações offline usam tipo `sync:<tipo>` com estado `aplicado`/`conflito`/`erro`/`descartado`, resultado JSON, dispositivo, caixa/terminal/operador, `criado_em_local` e resolução do admin (`resolvido_por/em`, `resolucao`) |

## Rotas

Todas exigem chave de módulo válida e deployment ativo/conectado
(mesma guarda das demais rotas). `usuario_id`/`usuario_admin` vêm no
body (POST) ou na query (GET), como em Pedidos/Bancada.

- `GET pdv/estado?usuario_id=` → `{config, turno_aberto|null, formas_pagamento:[{id,label,ativo}]}`
- `POST pdv/caixa/abrir {usuario_id, caixa_nome, fundo_troco_centavos, uuid?}`
  → turno. Um turno aberto por operador: se já houver, retorna o
  existente com `ja_aberto` e aviso. `uuid` repetido retorna o mesmo
  turno (`ja_existia`).
- `POST pdv/caixa/fechar {turno_id, usuario_id, contado:{forma:centavos}}`
  → conferência esperado × contado por forma + `diferenca_centavos`;
  fecha o turno. Esperado = fundo (dinheiro) + pagamentos aplicados das
  vendas finalizadas + suprimentos − sangrias. Fechar de novo retorna a
  conferência original (`ja_fechado`).
- `POST pdv/movimentacao {turno_id, usuario_id, usuario_admin, tipo, valor_centavos, motivo, uuid}`
  → sangria/suprimento em dinheiro; sangria exige admin se
  `sangria_exige_admin`. Idempotente por `uuid`.
- `GET pdv/produtos?busca=&limite=` → `[{id,descricao,codigo,ean,preco_venda_centavos,estoque}]`
  via APIv2 (descrição/código de barras; busca numérica sem resultado
  tenta o id). `codigo`/`ean` vêm do código de barras da base.
- `GET pdv/clientes?busca=&limite=` → `[{id,nome,documento}]` via APIv2.
- `POST pdv/venda/finalizar {uuid, turno_id, usuario_id, cliente_id?, vendedor_id?, itens:[{produto_id,descricao,quantidade,preco_unitario_centavos,desconto_centavos}], desconto_total_centavos, pagamentos:[{forma,valor_centavos,recebido_centavos?}], dispositivo?, criado_em_local?}`
  → `{venda_pdv_id, uuid, venda_base_id, total_centavos, troco_centavos, ...}`.
  **Idempotente por `uuid`**: repetir retorna a mesma venda sem duplicar
  (e tenta concluir um faturamento pendente na base).
- `POST pdv/venda/cancelar {venda_pdv_id|uuid, usuario_id, usuario_admin, motivo}`
- `GET|POST pdv/importar_pedido` e `GET|POST pdv/importar_os` →
  lista de importáveis (GET) e prévia para a grade (POST); ver seção
  "Importação de Pedido e OS no PDV" abaixo. `pdv/venda/finalizar`
  aceita `origem_tipo`/`origem_id` opcionais.
- `GET pdv/vendas?turno_id=&limite=` → últimas vendas (com itens e
  pagamentos, para reimpressão); sem `turno_id`, as últimas em geral.
- `GET pdv/admin/resumo?inicio=&fim=` → vendas por forma e por operador,
  ticket médio, cancelamentos, sangrias/suprimentos, turnos e
  divergências de fechamento (período padrão: últimos 30 dias).
- `GET pdv/relatorios` → mesmo resumo + `por_caixa`, `por_terminal`, `por_dia`.
- `GET pdv/admin/terminais` → caixas + terminais (sem token/hash).
- `POST pdv/admin/caixas {id?, nome, numero, loja_setor, ativo}` → cria/atualiza caixa.
- `POST pdv/admin/terminais/salvar {id?, caixa_id, nome, identificacao, operador_id?, ativo}`
  → vincula terminal; na criação devolve `terminal_token` UMA vez (só o hash fica gravado).
- `POST pdv/admin/terminais/token {id}` → token novo (revoga o anterior), devolvido uma vez.
- `GET|POST pdv/admin/config` → ler/salvar configuração (POST aceita os
  campos soltos ou dentro de `config`).
- `GET pdv/cache?usuario_id=&terminal_token=&limite_produtos=&limite_clientes=`
  → cache offline do caixa (ver seção abaixo).
- `POST pdv/sync {operacoes:[{uuid,tipo,payload,criado_em_local,
  terminal_id?,caixa_id?}], dispositivo?, terminal_id?, caixa_id?}` →
  fila offline em lote, resultado por operação.
- `GET pdv/sync/conflitos?estado=conflito|erro|aplicado|descartado|todos`
  → operações registradas + resumo por estado (admin).
- `POST pdv/sync/resolver {id|uuid, acao:aceitar|ajustar|cancelar,
  ajustes?, motivo?}` → resolução de conflito pelo admin.
- `GET pdv/sync/relatorio?inicio=&fim=&terminal_id=` → enviadas,
  pendentes e conflitos por período/tipo/terminal (admin); o resumo
  também vai em `pdv/relatorios` na chave `sincronizacao`.

Formas: `dinheiro`, `pix`, `cartao_credito`, `cartao_debito`, `fiado`.
São **registro manual do operador, sem gateway**; fiado só com cliente
identificado e fatura na base como "Boleto" a receber
(`fiado_prazo_dias`, padrão 30).

## Gateways futuros de recebimento (preparado no PDV v1.3.0)

Ponto de extensão, **sem gateway implementado**: registro declarativo
em `pdvFormasPagamento($config)` (label, forma equivalente na base,
`provedor` = slug do módulo provedor ou `manual`, `tipo`
manual|gateway, `requer_cliente`, `permite_troco`). Módulo de gateway
futuro declara as formas em config `formas_gateway`
(`[{id,label,base,provedor,requer_cliente}]`, via `pdv/admin/config`,
validado sem colidir com forma manual) e ativa em `formas_ativas`;
`pdv/estado`/`pdv/cache` expõem os metadados e a tela mostra forma de
gateway sem provedor desabilitada. `app_pdv_pagamentos` ganhou
`provedor`/`estado` (`pendente`→`aprovado`|`recusado`|`expirado`;
manual sempre `aprovado`)/`referencia_externa` (única por provedor)/
`conciliado_em`/`conciliacao` (migração idempotente). Na finalização,
pagamento de gateway exige referência externa e estado
pendente/aprovado (recusado/expirado não paga; referência repetida =
409). Conciliação: `GET pdv/pagamentos` (filtros + resumo por
provedor/estado) e `POST pdv/pagamentos/estado` (transição guardada,
só aprovado concilia, com auditoria); `pdv/relatorios` inclui
`pagamentos_por_provedor_estado`. Contrato completo no módulo:
`docs/GATEWAYS-PAGAMENTO.md` (mapos-pdv).

## Como a venda é lançada na base

Mesmo caminho de `pedidos/converter_venda` + `pedidos/importar_para`,
completado com o faturamento, tudo pela APIv2 via Painel:

1. `POST vendas {cliente_id, vendedor_id, status:"Aberto", observacoes}`
   — a base exige cliente: sem `cliente_id` (cliente identificado só
   no pagamento, PDV v1.2.0; e sem `exigir_cliente`), usa o **cliente
   padrão configurado** quando houver (`consumidor_final_cliente_id`
   com `consumidor_final_explicito=true`, escolhido por busca/id no
   Retaguarda do PDV ou por id na central — a chave entrou no mapa de
   sincronização legada, sem o que o valor da central não chegava ao
   `app_pdv_config`); senão o genérico **"Consumidor Final"**,
   buscado pelo nome exato e criado se não existir, com o id em cache
   na mesma chave e `explicito=false` (excluído na base, a próxima
   venda busca/cria de novo). Cliente padrão explícito excluído gera
   erro claro (`CLIENTE_PADRAO_INVALIDO`), sem trocar a configuração
   em silêncio. O nome do padrão (`consumidor_final_cliente_nome`) é
   resolvido pela APIv2 em `pdv/estado`/`pdv/cache`/`pdv/admin/config`
   quando só o id foi informado, para a tela mostrar em quem a venda
   sem cliente será lançada. Fiado nunca usa padrão/genérico: exige
   cliente identificado. Offline idem: a fila guarda
   `cliente_id: null` e o sync aplica esta mesma rota.
2. `POST vendas/{id}/produtos {produto_id, quantidade, preco, desconto}`
   por item — adicionar item **baixa o estoque** na base e zera o
   desconto geral (por isso o geral vai depois). Quantidade de produto
   na base é inteira. Se um item for recusado, a venda criada é
   cancelada pela API (estoque devolvido) e nada é gravado no PDV —
   pode reenviar o mesmo `uuid`.
3. `PUT vendas/{id}/desconto {tipo:"real", valor}` com o desconto geral
   (a API substitui o desconto atual).
4. `POST vendas/{id}/faturar {descricao, vencimento, forma_pagamento,
   recebido, data_recebimento, observacoes}` — cria o lançamento
   financeiro e marca a venda como faturada. A base aceita **uma**
   forma por faturamento: usa-se a de maior valor aplicado; a divisão
   completa fica em `app_pdv_pagamentos` e resumida nas observações.
   Com fiado, `recebido=false` e vencimento pelo prazo do fiado.
   Se o faturamento falhar, a venda PDV fica gravada, a pendência vai
   para `app_pdv_sync_queue` (`erro`) e reenviar o mesmo `uuid` tenta
   faturar de novo sem duplicar.

Validações antes de tocar a base: turno aberto do operador, desconto
total (itens + geral) dentro de `desconto_max_pct` do subtotal, cliente
obrigatório se `exigir_cliente`, formas ativas, soma dos pagamentos ≥
total e **troco só em dinheiro**.

Semântica dos campos de desconto/pagamento (contrato com a tela):

- `itens[].desconto_centavos` = desconto da linha;
  `desconto_total_centavos` = desconto **geral** da venda, além dos
  itens (alias: `desconto_geral_centavos`). A resposta traz
  `desconto_itens_centavos`, `desconto_geral_centavos` e
  `desconto_centavos` (soma, que é o gravado).
- `pagamentos[].valor_centavos` = valor apresentado na forma;
  `recebido_centavos` = entregue pelo cliente (dinheiro). Troco =
  excesso sobre o total + (`recebido − valor`) em dinheiro; o excesso
  reduz o valor **aplicado** em dinheiro que fica gravado — é o
  aplicado que entra na conferência do caixa.

## Cancelamento

Só administrador cancela venda faturada (config `permissoes.cancelar`,
padrão `admin`), sempre com motivo. Marca a venda PDV como `cancelada`
+ auditoria e tenta `PATCH vendas/{id} {status:"Cancelado"}` na base
(devolve o estoque quando a base aceita). Venda faturada pode ser
recusada pela base (edição bloqueada) e o lançamento financeiro do
faturamento não é estornado pela API: nesses casos a resposta traz
`pendencia_base=true` com aviso, e a pendência fica registrada em
`app_pdv_auditoria` (`pendencia_estorno_base`) e na `app_pdv_sync_queue`
para estorno manual na base. Nenhuma escrita direta em tabela nativa.

## Configuração (`app_pdv_config`, padrões)

```json
{
  "exigir_cliente": false,
  "desconto_max_pct": 10,
  "sangria_exige_admin": true,
  "formas_ativas": ["dinheiro","pix","cartao_credito","cartao_debito","fiado"],
  "comprovante_largura_mm": 80,
  "comprovante_cabecalho": "",
  "comprovante_rodape": "",
  "fiado_prazo_dias": 30,
  "permissoes": {"desconto":"operador","cancelar":"admin","fechar":"operador"},
  "consumidor_final_cliente_id": null,
  "consumidor_final_cliente_nome": "",
  "consumidor_final_explicito": false,
  "offline_ativo": true
}
```

`permissoes.desconto=admin` exige admin para qualquer desconto;
`permissoes.fechar=admin` exige admin para fechar o caixa. As rotas
`pdv/admin/*` recusam `usuario_admin=false` explícito; a tela admin é
quem decide quem vê a área (mesmo padrão de confiança de
`usuario_admin` em Pedidos/Bancada).

## Importação de Pedido e OS no PDV

O PDV continua instalável sozinho (sem `requiresModules`): importar
pedido só funciona se o módulo Pedidos estiver instalado na base;
importar OS usa só a APIv2 da base via Painel. Valores em centavos,
como no resto do PDV. A prévia **não grava nada** — quem grava é a
finalização, com `origem_tipo`/`origem_id` (ou `origem:{tipo,id}`).

### `pdv/importar_pedido`

- `GET ?busca=&limite=&usuario_id=` → `{pedidos:[{id, numero (código),
  tipo, status, cliente:{id,nome}, subtotal_centavos,
  credito_troca_centavos, total_centavos}]}`. Só importáveis: tipo
  `cliente`/`troca_cliente`, status Aberto/Aprovado, sem `faturado_em`
  e sem destino vinculado. `busca` casa número/código, id numérico ou
  nome do cliente (nome resolvido pela APIv2; varredura dos 200
  importáveis mais recentes, `limite` padrão 30, máx. 50).
- Sem as tabelas `app_pedidos*` na base (Pedidos não instalado):
  HTTP 409 `{code:"PEDIDOS_NAO_INSTALADO", message:"Importar pedido
  exige o módulo Pedidos instalado nesta base. ..."}` — a tela mostra
  a mensagem e o PDV segue vendendo normalmente.
- `POST {pedido_id, usuario_id}` → `{previa:{...}}` (exemplo abaixo).
  Pedido não importável: HTTP 409 `PEDIDO_NAO_IMPORTAVEL` com o motivo.
  O crédito de troca (`valor_abatido`) vai em
  `credito_troca_centavos` **e** em `desconto_geral_centavos` (alias
  `desconto_total_centavos`): a tela lança esse valor no desconto
  geral da grade e a finalização **não aplica o crédito de novo**.
  Item sem `produto_id` entra como descrição livre (aviso na prévia) e
  fica só no registro do PDV — a venda da base só aceita produtos
  cadastrados, então o total da base pode diferir do PDV nesse caso.

```json
POST pdv/importar_pedido {"pedido_id": 12, "usuario_id": 1}
→ 200 {"previa": {
  "origem": {"tipo": "pedido", "id": 12, "codigo": "PED-261209-AB12C"},
  "pedido_id": 12, "numero": "PED-261209-AB12C",
  "tipo": "troca_cliente", "status": "Aprovado",
  "cliente": {"id": 5, "nome": "Cliente Exemplo"},
  "cliente_id": 5, "cliente_nome": "Cliente Exemplo",
  "itens": [{"produto_id": 7, "servico_id": null, "descricao": "Tela",
             "categoria": "produto", "quantidade": 1,
             "preco_unitario_centavos": 20000, "desconto_centavos": 0,
             "subtotal_centavos": 20000, "ja_na_base": false}],
  "subtotal_centavos": 20000, "desconto_itens_centavos": 0,
  "credito_troca_centavos": 5000, "desconto_geral_centavos": 5000,
  "desconto_total_centavos": 5000, "total_centavos": 15000,
  "observacoes": "", "avisos": ["Crédito de troca ... já vai como desconto geral ..."]
}}
```

### `pdv/importar_os`

- `GET ?busca=&limite=&usuario_id=` → `{ordens:[{id, numero,
  cliente:{id,nome}, status, etapa, faturado, total_centavos,
  descricao_produto, data_inicial, data_final}], os:[...mesma lista],
  avisos:[...]}` via APIv2 (`GET os`, busca da base; número sem
  resultado tenta `GET os/{id}`). Fora da lista: OS faturada ou com
  etapa `finalizada`/`faturada`/`cancelada` (mesma regra
  `bancadaOsEncerrada()` da Bancada, pela etapa de `os_status`); na
  busca, a excluída vira aviso em vez de sumir em silêncio.
- `POST {os_id, usuario_id}` → `{previa:{...}}`. OS encerrada/faturada:
  HTTP 409 `OS_NAO_IMPORTAVEL`. Produtos e serviços da OS viram itens
  da grade com `ja_na_base:true`; serviço vai como item de descrição
  livre (`produto_id:null`, `servico_id` preenchido, categoria
  `servico`) porque **a venda da base não aceita serviço** (a APIv2 de
  vendas só tem `vendas/{id}/produtos`). O desconto geral da OS vai em
  `desconto_geral_centavos`.

```json
POST pdv/importar_os {"os_id": 34, "usuario_id": 1}
→ 200 {"previa": {
  "origem": {"tipo": "os", "id": 34}, "os_id": 34, "numero": "#34",
  "status": "Em andamento", "etapa": "em_andamento",
  "cliente": {"id": 5, "nome": "Cliente Exemplo"},
  "cliente_id": 5, "cliente_nome": "Cliente Exemplo",
  "itens": [
    {"produto_id": 7, "servico_id": null, "descricao": "Tela",
     "categoria": "produto", "quantidade": 1,
     "preco_unitario_centavos": 20000, "desconto_centavos": 0,
     "subtotal_centavos": 20000, "ja_na_base": true},
    {"produto_id": null, "servico_id": 3, "descricao": "Troca de tela",
     "categoria": "servico", "quantidade": 1,
     "preco_unitario_centavos": 10000, "desconto_centavos": 0,
     "subtotal_centavos": 10000, "ja_na_base": true}],
  "subtotal_centavos": 30000, "desconto_itens_centavos": 0,
  "credito_troca_centavos": 0, "desconto_geral_centavos": 0,
  "desconto_total_centavos": 0, "total_centavos": 30000,
  "avisos": ["Ao finalizar, o PDV fatura a própria OS #34 ..."]
}}
```

### Finalização com origem (`pdv/venda/finalizar`)

Aceita `origem_tipo` (`pedido`|`os`) + `origem_id` opcionais, com os
itens importados já na grade (a tela devolve os itens da prévia,
inclusive `ja_na_base`/`servico_id`). Sem `cliente_id`, usa o cliente
da origem. O desconto que já veio da origem (crédito de troca /
desconto geral da OS) fica fora do `desconto_max_pct` e da exigência
de admin; só o desconto novo do operador conta. A origem é gravada em
`app_pdv_vendas.origem_tipo/origem_id` (migração idempotente em
`ensurePdvSchema()`), aparece em `venda.origem` e na auditoria, e a
resposta traz `origem`, `origem_marcada`, `pedido_status`,
`os_faturada` e `lancamento_id`. Idempotência por `uuid` mantida:
reenvio não duplica venda, não remarca pedido e não anota/fatura a OS
de novo; se o faturamento ficou pendente, o reenvio conclui.

**Origem pedido** — fluxo normal de venda (cria/fatura venda na base,
itens com `produto_id` baixam estoque; item avulso fica só no PDV,
com aviso; venda só com avulsos é recusada, pois não fatura na base).
Antes de criar a venda, o pedido é reservado (`status=Importado`,
condicional — dois caixas não importam o mesmo pedido; se a venda não
vingar, a reserva é revertida). Ao finalizar, o pedido é marcado com
`destino_tipo=venda`, `destino_id=<venda da base>` e
`status=Faturado` + `faturado_em` (ou `Importado` se o faturamento
ficou pendente; o reenvio do `uuid` conclui a marcação) — mesmo
desfecho de `pedidos/importar_para` + `pedidos/verificar_faturamento`,
sem reaplicar o crédito. Trocas vinculadas (`app_pedidos_trocas`) são
marcadas `aplicada` com o mesmo destino. A origem e o crédito vão nas
observações da venda da base (rastreio).

**Origem OS** — **não cria venda duplicada**: fatura a própria OS
(`POST os/{id}/faturar` via Painel, mesma forma principal/fiadas das
vendas) e anota antes de faturar (`POST os/{id}/anotacoes`:
"[PDV] Pago no PDV (venda <uuid>, turno #N): formas... Total R$...").
Motivo: produto da OS já baixou o estoque ao entrar na OS e serviço
não entra em venda da base — venda + faturar OS duplicaria estoque e
financeiro. Consequências para a tela: `venda_base_id` vem `null`,
`os_faturada=true` e `lancamento_id` é o lançamento da OS. Itens
`ja_na_base` precisam somar o bruto da OS (remover/alterar item da OS
pelo PDV é recusado com 409 — ajuste na OS e importe de novo); item
extra na grade com `produto_id`/`servico_id` é lançado na OS antes de
faturar (baixa estoque uma vez); item avulso extra sem cadastro é
recusado. O desconto geral da grade prevalece na OS
(`PUT os/{id}/desconto` quando difere ou houve item extra, pois
adicionar item zera o desconto geral da OS). Se o faturamento da OS
falhar, a venda PDV fica gravada, a pendência vai para
`app_pdv_sync_queue` (`os_faturar`) e reenviar o `uuid` tenta de novo
(sem repetir a anotação).

**Limites honestos**: cancelar venda PDV com origem não reabre
pedido/OS automaticamente (aviso + pendência de estorno manual na
base para OS); pedido de estoque/troca com fornecedor não é
importável no PDV; a lista de pedidos varre os 200 importáveis mais
recentes para casar a busca por cliente.

Turno e venda registram `caixa_id`/`terminal_id`: abertura aceita `caixa_id` ou `terminal_token` (terminal/caixa inativo ou operador permitido diferente = 403); a venda herda do turno. Instalador do terminal e entrada direta: docs do módulo PDV (`docs/ACESSO-DIRETO.md`).

## PDV offline: cache, fila e conflitos (v1.1.0)

Contrato completo da tela em `docs/OFFLINE.md` do módulo
`mapos-pdv`. Resumo do backend (`pdvSyncAplicarOp()` e afins em
`lib.php`, seção PDV):

- **`pdv/cache`** pagina produtos/clientes da APIv2 (100/página,
  teto padrão 2.000 de cada, máx. 5.000, flag `truncado`) e devolve
  config, formas, caixas ativas, terminal (por token), turno aberto
  do operador, `versao_cache=1`, `gerado_em`, `hash` e
  `regras_offline.fiado='bloqueado'`. Cliente ganha termômetro/
  limite do Pagar Depois quando implantado (foto do momento).
- **`pdv/sync`** aplica a fila **na ordem enviada** (abertura,
  vendas/movimentações, cancelamentos, fechamento; máx. 100/lote),
  cada operação pela **rota online equivalente** em recursão
  (`pdv/caixa/abrir`, `pdv/venda/finalizar`, `pdv/movimentacao`,
  `pdv/caixa/fechar`, `pdv/venda/cancelar`) — mesma validação,
  idempotência por UUID e lançamento na base. `turno_uuid`/
  `venda_uuid` resolvem para os ids do Painel (inclusive abertura
  que caiu em turno já aberto: vínculo pelo resultado gravado na
  fila). A abertura aceita `terminal_id` direto (a fila guarda o id
  do cache, **nunca o token**). Operador é o original da fila;
  `usuario_admin` é sempre o da sessão que sincroniza/resolve,
  nunca o declarado no payload. Resposta 200 com `resultados[]`
  (`uuid`, `tipo`, `estado`, `code`, `motivo`, `resultado`) e
  `resumo` — conflito/erro de uma operação não trava as demais.
- **Estados**: `aplicado`; `conflito` (recusa definitiva ou
  divergência pré-checada na venda: preço mudou, estoque
  insuficiente, cliente/produto excluído — 404 na APIv2 —, **fiado
  offline**, turno fechado/inexistente, desconto/limite/permissão);
  `erro` transitório (5xx/base indisponível/faturamento pendente —
  reenvio do UUID conclui sem duplicar); `descartado` (admin).
  Desfecho final gravado em `app_pdv_sync_queue` (`sync:<tipo>`):
  reenvio devolve o gravado (`ja_existia`) sem reaplicar; conflito
  reenviado sem ajuste devolve o conflito registrado. Com
  `offline_ativo=false`, operação nova vira conflito aguardando o
  admin (nada aplica sozinho). Fechamento com operação do turno em
  conflito/erro aguarda como conflito (`FECHAMENTO_AGUARDANDO`).
- **`pdv/sync/resolver`** (admin): `aceitar` reaplica pulando as
  pré-checagens de divergência (preço cobrado offline vale; estoque
  pode ficar negativo se a base aceitar; confirma Pagar Depois
  acima do limite) — se a rota online recusar, volta a conflito;
  `ajustar` mescla `ajustes` no payload (ex.: `cliente_id`,
  `turno_id`, `desconto_total_centavos`) e reaplica **com** as
  pré-checagens; `cancelar`/`descartar` marca `descartado` com
  quem/motivo. Tudo auditado em `app_pdv_auditoria` (`sync_*`).
- **`pdv/sync/relatorio`** agrega `sync:*` no período:
  `enviadas` (aplicadas), `pendentes` (conflito+erro), `por_estado`,
  `por_tipo`, `por_terminal` (com nome) e os conflitos/Erros
  recentes. Declarado no manifesto do módulo em `reports`
  (`pdv-sincronizacao`, fonte `pdv/sync/relatorio`).

**Regra do fiado offline: bloqueado** (tela desabilita; backend
transforma em conflito). Limite/termômetro do cache podem estar
desatualizados — fiado só online, com saldo real.

## Cliente no pagamento, cliente padrão e instalador (PDV v1.2.0)

- Tela do caixa só operação de venda; cliente identificado no card de
  pagamento (F7). Administração em tela/rota própria (`pdv/admin`,
  permissão `pmPdvAdmin`), com **“Baixar instalador do caixa”** em
  destaque (genérico, `pdv/instalador?caixa_id=` por caixa — nome
  resolvido via Painel — e por terminal com token novo).
- Fundo da TV: com `tv_corporativa_ativa`, `tv/terminal` resolve
  playlist/campanha por terminal > caixa > todos e o fundo publicado
  tem precedência sobre o fundo local do PDV, com polling de 60s na
  tela (sem recarregar). Passo a passo no módulo:
  `docs/FUNDO-PROTETOR-TV.md`.

## Chamada do caixa para a TV + mensagens do administrador

Rotas `comunicacao/*` no Core (`moduleApiComunicacao`; contrato
completo em `docs/TV-CORPORATIVA-BACKEND.md`, seção Comunicação).
Com a chave do PDV (`mapos-pdv`):

- `POST comunicacao/chamar` `{caixa_id?, terminal_id?, caixa_nome?,
  terminal_nome?, usuario_id?, usuario_nome?, motivo?}` cria a
  chamada `chamada_caixa` para o destino configurado na TV
  (todas as TVs/grupo/dispositivo, com som/volume/repetir/voz da
  config central da TV; destino inválido cai para todas as TVs com
  `aviso`). Nome/número reais de `app_pdv_caixas`/`app_pdv_terminais`
  vencem os do corpo. Anti-spam: mesma origem em <10s devolve a
  chamada ativa (`duplicada:true`), sem duplicar. → `201 {mensagem}`.
- `GET comunicacao/pendentes&contexto=pdv&caixa_id=&terminal_id=`
  lista as mensagens ativas para esse caixa/terminal (`todos`,
  `grupo_pdv` = grupo lógico de todos os caixas, `caixa`,
  `terminal`) sem ação final dele, registrando a exibição.
  Chamada para a TV (`todos_tv`) não aparece aqui.
- `POST comunicacao/acao` `{mensagem_id, acao:
  confirmada|recusada|fechada, contexto:'pdv', caixa_id?,
  terminal_id?, usuario_id?, usuario_nome?}` registra a ação final
  com hora, idempotente (a primeira vence).

A mensagem do administrador (`comunicacao/mensagem`, chave da TV +
`usuario_admin`) pode mirar `todos` (TVs + caixas), `grupo_pdv`,
`caixa` ou `terminal` e chega ao caixa pelo `pendentes` acima, no
mesmo formato (`id,tipo,titulo,texto,motivo,origem,destino_tipo,
destino_id,som,volume,repetir,voz:{ativa,velocidade,repetir,nome},
duracao_segundos,expira_em,criado_em,remetente_nome,status`).
Expirada sai dos pendentes e fica no histórico da TV
(`comunicacao/historico`, seção `comunicacao` do `tv/relatorios`).


## PDV v1.5.0 / TV v1.5.1 (2026-12-10)

- `chamada_tecla` (F12 padrão; F10/F11/nenhuma) em `pdvConfigPadrao`,
  validada em `pdv/admin/config` e sincronizada central↔admin pela
  chave legada `app_pdv_config` (`moduleConfigLegacyMap`).
- Chamada do caixa **sem confirmação na TV**: payload de
  `comunicacaoMensagemNormalizar` traz `exige_confirmacao:false` e
  `acoes:[]` para `tipo=chamada_caixa` (mensagem do administrador:
  `true` + `['confirmada','recusada','fechada']`);
  `comunicacao/acao` recusa ação sobre chamada. Som/voz/expiração
  inalterados: expira e a TV volta à programação.

- Solicitações do caixa: `comunicacao/chamar` com
  `categoria_solicitacao` (ajuda|troco|sangria|gerente|outro) grava
  tipo `solicitacao_caixa` + coluna `categoria`, destino próprio
  (`solicitacao_destino_tipo/id`: padrao|todos_tv|todos|grupo|
  dispositivo, grupo/dispositivo TV ou PDV) e som/volume/duração/
  expiração próprios (`solicitacao_*` na config da TV). Payload sem
  confirmação (`exige_confirmacao:false`, `acoes:[]`); histórico em
  `comunicacao/historico`.

## PDV v1.6.2: chamada sem 403 de CSRF

- Causa do "HTTP 403 sem JSON" ao chamar: CSRF da base regenera a
  cada POST e ajax em paralelo disputava o token. JS do caixa
  serializa POSTs, renova `csrf_hash` de toda resposta e, num 403
  sem JSON, renova via `ajax_estado` e repete uma vez; erro final
  com rota/diagnóstico. Rota `ajax_chamar` já estava no
  `permissions_map` (`pmPdvCaixa`/`cSistema`) e a permissão é
  concedida por padrão aos perfis caixa/admin no deploy.

## PDV v1.6.1: login do caixa robusto e sem JSON cru

- `pdv_caixa/entrar`: JSON só para ajax de verdade
  (`X-Requested-With`/`Accept: application/json`, que a tela manda);
  envio comum do formulário redireciona — erro volta ao login com
  mensagem amigável (flashdata, ID preservado, senha nunca) e
  sucesso entra direto no caixa (2FA vai à tela do código).
- Validação espelha o login nativo (senha aparada como o
  `form_validation trim` da base, `situacao=1`, `password_verify`) e
  tolera o mundo real: ID do leitor com prefixo/sufixo/zeros/
  separadores, e-mail sem diferenciar maiúsculas e hash legado
  md5/sha1/sha256/texto de base antiga/importada — conferido e
  promovido a `password_hash` no sucesso. Motivo da recusa vai ao
  log do Painel (`[pdv_login] motivo=... hash_formato=...`, sem
  senha/hash/e-mail) e como `diagnostico` server-server; ao
  operador, mensagem genérica. Painel desatualizado (rota 404) ou
  chave inválida NÃO vira "senha inválida": o caixa avisa
  indisponibilidade e registra HTTP/código no log da base.

## PDV v1.6.0: login próprio, instalador local e banco local

- `POST pdv/usuario_login {identificador, senha}`: ID/crachá (leitor)
  ou e-mail + senha validados server-side no Painel (hash da base,
  `password_verify`); erro genérico claro de ID/senha inválidos;
  perfil devolvido só server-server ao controller `Pdv_caixa`, que
  cria a sessão da base (limite de tentativas + 2FA). Navegador nunca
  recebe e-mail/hash. Substitui o repasse ao login nativo.
- Config novas: `cache_atualizacao_minutos` (padrão 15),
  `impressora_padrao`, `impressao_silenciosa` (central ↔ admin ↔
  instalador). Instalador ZIP: `pdv-local.json`, `PDV-Caixa.bat`
  (logs locais com rotação + `--kiosk-printing` quando silenciosa),
  `logs/`; `.exe` com fonte atualizada (recompilar com Go).

**QR code da OS (PDV v1.6.3):** `POST pdv/importar_os {"qr": "PMOS1:os=<id>;base=<base>"}` — conteúdo lido por câmera/leitor ou digitado, formato/base validados no Painel (`pdvQrOsParse`/`pdvQrOsBaseConfere`; 422 `QR_OS_INVALIDO`/`QR_OS_OUTRA_BASE`), mesma prévia do `os_id`. Formato completo em `mapos-pdv/docs/QR-OS.md`.


## v1.6.5 — Retaguarda, fechamento offline e descrição amigável

- A tela de administração do PDV chama-se **Retaguarda** (menu Extras
  → Frente de Caixa → Retaguarda + PDV; rota `pdv/admin` e permissão
  `pmPdvAdmin` mantidas).
- **Descrição do lançamento financeiro** (`pdvFaturarNaBase` /
  `pdvDescricaoLancamento`): “Venda PDV · Caixa X · Venda Nº N ·
  Operador: Nome” (OS: “OS Nº N paga no PDV · Caixa X · Operador:
  Nome”; fiado acrescenta “Crediário do Cliente”). O UUID da venda é
  só interno (idempotência/auditoria em `app_pdv_*`): nunca vai na
  descrição do lançamento, nas observações da venda/OS nem nas
  descrições do crediário. Sangria/suprimento são movimentações
  internas do caixa e não geram lançamento financeiro.
- **Fechar caixa offline pela Retaguarda**:
  `POST pdv/admin/turno/fechar_offline {turno_id, motivo, contado?}`
  — só admin (`pmPdvAdmin` na rota da base, que manda
  `retaguarda_admin`, ou admin da base), motivo obrigatório, esperado
  por forma (`pdvEsperadoPorForma`), contagem opcional (sem contagem
  a diferença fica nula), turno com
  `fechamento_tipo='retaguarda_offline'` + `fechamento_motivo` e
  auditoria `caixa_fechar_retaguarda_offline` (quem/quando/motivo/
  valores). `pdv/admin/resumo` devolve `turnos_abertos` (todos, com
  esperado por forma, operador/terminal e último acesso) e
  `ajustes_pos_fechamento`.
- **Reconciliação da fila após o fechamento administrativo**
  (`pdvSyncAplicarOp` marca `_sync_pos_fechamento`, flag interna que
  o payload não forja): venda/movimentação sincronizadas entram no
  turno fechado como ajuste pós-fechamento
  (`ajuste_pos_fechamento=1` em `app_pdv_vendas`/
  `app_pdv_movimentacoes`, auditoria própria com esperado
  recalculado × conferência original), sem duplicar (UUID) e sem
  reabrir; o fechamento da fila retorna `ja_fechado` preservando a
  conferência; divergências (preço/estoque/cliente/fiado) continuam
  conflito resolvível na Retaguarda. Venda/movimentação **online** em
  turno fechado continuam recusadas.
- **Barra de status do caixa em 2 partes** (módulo): fixa (caixa,
  online/offline, usuário, turno) + deslizante em looping se não
  couber (pausa em hover/toque/foco; `prefers-reduced-motion` sem
  deslize), uma linha fina no PC e no celular horizontal.

## v1.6.6 — Layout do comprovante editável

Chaves `comprovante_*` em `pdvConfigPadrao()`/`pdvLerConfig()` (com
normalização: largura 58/80, fonte compacto/normal/grande, vias 1/2,
booleanos de exibição, textos com limite, logo só http(s)/caminho da
base), aceitas em `POST pdv/admin/config` (só admin) e declaradas no
`configSchema` do módulo (seção Comprovante da central), sincronizadas
p/ `app_pdv_config` via `moduleConfigLegacyMap()`. Editor com prévia
ao vivo na Retaguarda; caixa/reimpressão usam o mesmo renderizador.
QR: `pdv/ajax_qr_comprovante` no controller do módulo (PNG
`mpdf/qrcode` na base, formatos `PMOS1`/`PMVENDA1` validados).
Persistência p/ reimpressão: `app_pdv_venda_itens.codigo` e
`app_pdv_vendas.cliente_nome` (colunas novas via `ensurePdvSchema`);
`pdvVendaNormalizar()` devolve `cliente_nome`, `usuario_nome`,
`caixa_nome`, `terminal_nome` e `codigo` por item. Contrato completo:
`docs/COMPROVANTE.md` do módulo PDV.

## v1.6.7 — Chamadas cliente/supervisor/emergência + autenticação de movimentação

`comunicacao/chamar` aceita `situacao=cliente|supervisor` (legado:
categoria de supervisor implica supervisor). Cliente: categoria
forçada `cliente`, motivo livre ignorado/gravado nulo, nome do
cliente filtrado contra termos internos, título/texto/`texto_voz`
educados gerados no Painel (`comunicacaoChamadaClienteTextos`) com
caixa/operador e `chamado{cliente_id,cliente_nome,os_id}`; som/voz
da seção "TV de chamada de cliente". Supervisor: categorias
troco/sangria/ajuda/gerente/cliente_situacao/emergencia/outro,
som/voz próprios (`solicitacao_*`, voz desligada por padrão); se o
destino sobrepõe a TV de cliente (`comunicacaoDestinosSobrepoem`),
`exibicao_neutra=1` e o payload de tela/voz é neutro. Emergência
cria também `emergencia_caixa` p/ `grupo_pdv` (banner caixas/
Retaguarda, confirmação de ciência). Anti-spam 10s por origem/tipo,
emergência com anti-spam próprio. Histórico/relatório distinguem
`situacao`.

Sangria/suprimento: `movimentacao_exige_autenticacao_admin`
(padrão ligado, central + legado `app_pdv_config`; `sangria_exige_admin`
mantida só p/ compatibilidade). `pdv/movimentacao` valida
`autorizador_identificador`+`autorizador_senha` no Painel
(`pdvValidarCredencialUsuario` + `pmPdvAdmin`/grupo 1), inclusive
operador admin; negações auditadas sem senha, limite 5/10min (429);
grava `autorizador_id/nome`+`autorizado_em` em
`app_pdv_movimentacoes` e audita operador/autorizador/valor/hora.
Autorização pontual: sessão/turno/venda do operador intactos;
senha removida de payload de sync/fila; operação sem autorização no
sync vira conflito e aceitar na Retaguarda registra o admin da
sessão como autorizador. Relatório traz `movimentacoes_detalhe`.

## v1.6.8 — PDV sempre autentica ao abrir

- `pdv/usuario_login` devolve também `pdv_caixa`, `pdv_admin` e
  `turno_aberto` (server-server). Controller `Pdv_caixa`: abertura
  sempre pede ID/leitor + senha (mesmo logado na base); turno aberto
  → caixa direto; sem turno → confirmação (`pdv_caixa/escolha`):
  PDV local abre o PDV ou só configurações (Retaguarda), navegador
  só confirma abrir o caixa. Guarda em `pdv/caixa` pela flag
  `pm_pdv_autenticado` (recarregar em operação não reautentica).

## v1.6.10 — Retaguarda de uso diário + central (instalador/configurações) + QR com informações

- Retaguarda (`pdv/admin`, `pmPdvAdmin`) só uso diário em abas
  (Turnos e caixas abertos — abertura padrão —, Sincronização
  offline, Relatórios quando não centralizados, Mensagens e
  chamadas com pendentes/confirmação e emergência em destaque).
- Instalador (genérico/por caixa/por terminal + gerar token), criar
  caixa, vincular terminal e todas as configurações moram em Extras
  → Configurações do Painel → PDV via `centralActions`/
  `centralPreview`/`configSchema` do manifesto (contrato genérico em
  `docs/CONFIGURACOES-MODULOS.md`). Formas (`forma_*`) e permissões
  do caixa (`permissao_*`) sincronizam com `formas_ativas`/
  `permissoes` do `app_pdv_config`; POSTs das ações renovam CSRF
  serializados (`pdv/ajax_token`), download GET sem 403.
- QR do comprovante com informações ao lado (venda/OS, número, data,
  valor, empresa, instrução e código) no mesmo renderizador da
  prévia (central), impressão, reimpressão e offline; 80 mm lado a
  lado, 58 mm empilhado.

## v1.6.11 — Destino da chamada de clientes nas Configurações do PDV

`chamada_cliente_destino` (`todos_tv|grupo:<id>|dispositivo:<id>`)
em Extras → Configurações do Painel → PDV → Comunicação: select
dinâmico (`optionsFrom` → `comunicacao/destinos_chamada_cliente`,
só grupos/dispositivos ativos do tipo TV, nomeados com local/grupo
e online/offline). Mesmo campo na TV Corporativa, sincronizado ao
salvar; `tvConfig()` resolve PDV salvo > TV salvo > legado
`chamada_destino_tipo/id`. Retaguarda sem nenhuma configuração.

## v1.6.12 — login duplicados, configurações locais, teste de impressão

`pdvValidarCredencialUsuario` é o validador único (login do caixa e
autorização de sangria): e-mail primeiro, todas as linhas do
e-mail/CPF (ativos primeiro), variantes aparada/como digitada/
latin1/windows-1252/NFC/NFD, bcrypt truncado = `hash_truncado`,
detalhe de diagnóstico (registros, formato/comprimento do hash,
banco, instalação) no log `[pdv_login]` e orientação na tela.
Pacote do instalador: `dados/configuracoes-locais.html` +
`dados/Configuracoes-Locais.bat` (sem login; lê/grava
`dados/pdv-caixa.json`, inclui `largura_bobina_mm` 58/80 e teste de
impressão `@page` na largura configurada).

## v1.6.16 — Redução Z + verificação dos fechamentos

Tabela nova `app_pdv_reducoes_z` (prefixo configurável): uma linha
por turno fechado (`UNIQUE turno_id`), `numero` sequencial **geral
da base** (`UNIQUE numero`), snapshot congelado em `dados` (JSON) e
estado da conferência (`conferencia_estado`
pendente|conferido|divergente, `conferido_por/em`,
`divergencia_motivo`, `autoaprovacao`).

- **Geração** (`pdvReducaoZGerar`, idempotente): chamada ao fechar
  pelo operador (`pdv/caixa/fechar`), no fechamento remoto
  (`pdv/admin/turno/fechar_offline`) e, por consequência, no
  fechamento offline sincronizado (`pdv/sync` → `pdv/caixa/fechar`
  ao reconciliar). Resposta do fechamento ganha `reducao_z` +
  `perguntar_imprimir` (modal Imprimir/Não na tela; `ja_fechado`
  devolve a mesma Z com `perguntar_imprimir=false`). Fechamentos
  antigos sem Z recebem a Z em ordem cronológica (backfill) antes
  de uma Z nova ser numerada e ao listar/relatar fechamentos.
- **Snapshot**: operador/caixa/terminal, abertura/fechamento,
  fechado_por/tipo/motivo, fundo, por forma (quantidade, vendas,
  esperado × contado × diferença), vendas/descontos,
  cancelamentos, sangrias/suprimentos, totais esperado/contado/
  diferença e ajustes pós-fechamento da geração. Ajuste posterior
  não altera o snapshot (`ajustes_apos_reducao_z` no detalhe).
- **Rotas** (só `pmPdvAdmin`, conferido contra a base em
  `pdvUsuarioEhAdminRetaguarda`, não só pela flag):
  `GET pdv/admin/fechamentos` (filtros inicio/fim/caixa_id/
  operador_id/estado + `pendentes` em destaque +
  `resumo_estados` + caixas/operadores + `config` p/ bobina),
  `GET pdv/admin/fechamentos/detalhe` e `GET pdv/admin/reducao_z`
  (snapshot + trilha de `app_pdv_auditoria` + ajustes atuais),
  `POST pdv/admin/fechamentos/conferir`
  (`acao=aprovar|divergencia`; divergência exige `motivo`).
- **Autoaprovação**: quem fechou não aprova o próprio fechamento se
  houver outro `pmPdvAdmin` ativo (`pdvAdminsRetaguarda`); admin
  único aprova com `autoaprovacao=1` e exceção na trilha
  (`fechamento_conferido`/`fechamento_divergente`/
  `reducao_z_gerada` em `app_pdv_auditoria`).
- **Relatório**: `pdv/admin/resumo`/`pdv/relatorios` ganham o bloco
  `fechamentos` (pendentes/conferidos/divergentes, Z do período,
  diferença total) e turnos fechados ganham
  `reducao_z_numero`/`conferencia_estado`; manifesto declara o
  relatório `pdv-fechamentos` p/ a área central.

## Comunicação: entrega na tela logada + diagnóstico (Core 1.6.0, TV v1.6.3, PDV v1.6.20)

- `tv/terminal` traz `comunicacao`: com `dispositivo_id` válido, a
  fila daquele dispositivo (+ presença/heartbeat); com
  `comunicacao=1` sem dispositivo, só `todos`/`todos_tv` (chave de
  entrega `tv:tela-logada`). O protetor do PDV não pede e não marca
  entrega. Antes, a tela logada nunca recebia chamada/mensagem.
- `comunicacao/acao` aceita `exibida` (confirmação visual da tela;
  não é ação final) e ciência do supervisor na Retaguarda
  (`solicitacao_caixa` + contexto `pdv` + `confirmada`).
- `comunicacao/pendentes?fila_supervisor=1`: solicitações ativas
  para a Retaguarda, mesmo com destino só-TV.
- `comunicacao/diagnostico` (chaves PDV/TV) e campo `diagnostico`
  em `comunicacao/destinos`: destino resolvido, alvo online/
  offline/vinculado, som/voz efetivos, últimas mensagens por
  situação com estado (`aguardando_entrega`, `entregue`,
  `exibida_na_tela`, `expirada_sem_entrega`, `acao_*`) e motivo.
- `comunicacao/chamar|mensagem` devolvem `entrega` + `aviso` quando
  nenhum dispositivo do destino está online/cadastrado.
- Voz de chamada/supervisor/mensagem nasce **ligada** no padrão do
  Core e do manifesto da TV (valor salvo na central continua
  valendo); supervisor na TV do cliente fala o texto neutro.

## Senha de acesso do PDV por operador (PDV v1.6.26)

Alternativa garantida ao login da base no caixa, p/ quando a senha
da base não confere (senha salva antiga do app instalado, hash
truncado/legado, duplicado): o admin define uma senha própria do
PDV por operador e ela entra no mesmo campo do login do caixa.

- **Tabela**: `app_pdv_operador_senhas` (prefixo configurável, banco
  da base via Painel, padrão `app_pdv_*`): `usuario_id` PK,
  `senha_hash` (`password_hash`, nunca texto), `definida_por/em`,
  `ultimo_uso_em`. Nenhuma rota devolve hash ou senha.
- **Rotas admin** (só `pmPdvAdmin`, permissão reconferida contra a
  base via `pdvUsuarioEhAdminRetaguarda()`; a lista também alimenta
  a central pela fonte interna `usuario_admin=1`, mas definir/
  remover exige `usuario_id` admin de verdade):
  - `GET pdv/admin/operadores` → operadores ativos com
    `pmPdvCaixa`/`pmPdvAdmin`, estado da senha (`tem_senha_pdv`,
    definida em/por, último uso), `operadores_com_senha` (p/ ação
    de remover da central) e `senha_minimo` (6).
  - `POST pdv/admin/operadores/senha {usuario_id, operador_id,
    senha_pdv, senha_pdv_confirmacao}` → define/troca (mín. 6,
    confirmação, teto 72 bytes do bcrypt; operador ativo e com
    permissão de caixa/Retaguarda). Auditoria
    `senha_pdv_definida|senha_pdv_trocada` (sem senha/hash).
  - `POST pdv/admin/operadores/senha/remover {usuario_id,
    operador_id}` → remove; auditoria `senha_pdv_removida`.
- **Login**: em `pdv/usuario_login`, se `pdvValidarCredencialUsuario()`
  não autenticar, `pdvSenhaAcessoConferir()` tenta a senha do PDV
  nas linhas **ativas** do identificador (ID/crachá/CPF/e-mail,
  duplicados incluídos). Conferindo: mesmo retorno do login normal
  + `metodo_login: "senha_pdv"` (base = `"senha_base"`), auditoria
  `login_senha_pdv` (método, tipo do identificador, cliente),
  `ultimo_uso_em` atualizado e log `[pdv_login] metodo=senha_pdv`.
  O hash da base **não** é promovido/tocado nesse caminho. Sessão,
  permissões, `situacao`, expiração, 2FA e limite de tentativas
  (`Limite_login` no controller `Pdv_caixa::entrar`) valem igual —
  tentativa com senha do PDV errada conta no mesmo limite. A
  recusa é a mesma genérica (com dica de que a senha do PDV entra
  no mesmo campo), sem vazar se o operador tem senha definida;
  sem hash p/ conferir, um `password_verify` de fachada iguala o
  tempo.
- **UI**: só Retaguarda → Operadores e senha do PDV (lista +
  definir/trocar/remover com confirmação). Senha de operador é dado
  administrativo, não configuração: **não aparece na central de
  configurações** — o Core descarta ação da central com campo
  `password`/rota de senha na normalização, mesmo com manifesto
  antigo declarando a seção Operadores (sem duplicar).
  Tela de escolha pós-login avisa quando entrou pela senha do PDV.

## Login do caixa — auto-recuperação (PDV v1.6.32)

`POST pdv/login_teste` (chave do módulo, sem credencial): prova chave +
deployment ativo/conectado + leitura de `app_pdv_operador_senhas`;
usado pelo diagnóstico do PDV instalado no lugar do ping. O caixa
chama o Painel com chave em `X-Module-Key` e Bearer; se a hospedagem
bloquear JSON/header (sem JSON válido ou 401), repete urlencoded com
`_module_key`/`_route` no corpo (aceito em `api/modulos.php`); URL
gravada errada é provada em variantes do próprio site com ping
autenticado e regravada. Erro de banco ao ler senhas de operador
retorna 502 `BASE_DB_UNREACHABLE`/`senha_pdv_banco_erro`, nunca
"senha não definida". Diagnóstico de recusa inclui instalação e banco.

## Login do caixa — limite próprio do PDV (PDV v1.6.35, Core 1.6.5m)

- `POST pdv/usuario_login {identificador, senha, ip, cliente_app,
  senha_automatica}`: resolve a identidade (ID/crachá/CPF/e-mail,
  duplicados, ativos primeiro) sem conferir a senha da base e
  confere SÓ a senha do operador. Erro de banco na identidade =
  502 `identidade_banco_erro`; CPF sem coluna = 401
  `cpf_sem_coluna`; só linha inativa = `usuario_inativo`.
- Limite próprio em `app_pdv_login_tentativas` (chave HMAC-SHA256
  com segredo em `ext_settings.pdv_login_limite_segredo`; sem
  identificador/IP puros): operador 10 falhas/15 min, IP
  100/15 min, pausa 60 s dobrando com teto de 300 s. Bloqueio =
  429 `LOGIN_BLOQUEADO` + `diagnostico pdv_bloqueio_operador|ip` +
  `retry_after_segundos`. Só `senha_pdv_nao_confere` e
  identificador desconhecido contam; configuração não conta.
  Sucesso zera operador/identificador (IP decai na janela);
  definir/remover a senha do operador também zera o contador dele.
  Falha do limite é fail-open logada (a senha segue conferida).
  NÃO usa o `Limite_login` nativo: pausa do caixa não afeta o
  login do sistema e vice-versa.
- Recusa 401 traz `diagnostico` (motivo), `diagnostico_detalhe`
  (operador_id, senha_definida, registros, restantes, instalação,
  banco), `tentativas_restantes` e mensagem curta com código +
  operador resolvido. Log `[pdv_login]` idem, sem senha/hash/e-mail.
- `pdv/login_teste` devolve também `limite_login` (config) e
  `bloqueios_ativos`.

## 1.8.6m — caixa automático, malote, senha de fechamento, OS/garantia

Ver `docs/PAINEL-MASTER-V1.8.6M.md` (contrato completo das rotas `pdv/estado`, `pdv/caixa/abrir|fechar` e importar OS).
