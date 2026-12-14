# Área do cliente — pendências e comprovante Pix (rotas `cliente/*`)

Backend da área do cliente (mine da base) no Core 1.8.8m
(`moduleApiClientePagamentos()` em `lib/cliente-pagamentos.php`,
despachado em `api/modulos.php` e `moduleApiDispatchInterno()`,
gate de slug em `moduleRouteSlugGate()`). Só a chave do módulo
Crediário do Cliente (`mapos-pagar-depois`) acessa. A tela (mine +
fila da equipe) é do módulo; aqui é só o contrato. **Valores em
centavos (inteiro)**. Regra central: **enviar comprovante não baixa
nada** — a baixa só acontece quando a equipe aprova.

## Pendências (o que o cliente ainda precisa pagar)

Fontes, sem duplicar:

- **Lançamentos a receber em aberto** da base (`lancamentos`,
  leitura controlada com colunas conferidas): do cliente por
  `clientes_id`, pela venda (`vendas_id` → `vendas.clientes_id`) ou
  pela OS (`os.lancamento` → `os.clientes_id`); valor líquido
  (`valor_desconto` quando houver, senão `valor - desconto`);
  descrição legível (`pmDescricaoLimparChaves`, sem UUID).
- **Parcelas de planos do Faturamento** (`app_faturamento_*`, só se
  as tabelas existirem): plano receita do cliente, não cancelado,
  parcela `pendente|vencido`. A parcela **substitui** o lançamento
  dela na lista (mesmo `lancamento_id` não entra duas vezes).
- **Saldo devedor do crediário** (`crediarioResumoCliente`):
  item único com a dívida, vencido e próximo vencimento. Lançamento
  de uso de crediário (venda/OS faturada no fiado, sem estorno) sai
  da lista de lançamentos — a dívida já representa o que falta dele.

## Comprovante

Tabela própria `app_cliente_comprovantes` no banco da base (prefixo
configurável, criada idempotente só pelo Painel): cliente,
referência (tipo/id/descrição), valor enviado, valor da pendência
no envio, tipo (`imagem|link`), arquivo interno/mime/tamanho/hash,
link, observação, status (`pendente|aprovado|recusado`), motivo da
recusa, quem conferiu/quando, valor aprovado e detalhe da baixa.

- Imagem: JPG/PNG/WEBP até 5 MB em base64 (data URI aceita), MIME
  conferido pelo conteúdo. Arquivo em
  `storage/cliente-comprovantes/<instalação>/<sha256>.<ext>` do
  Painel (pasta 0750 com deny `.htaccess` + `index.php` 403, nome
  por hash); **nunca URL pública** — sai só por
  `cliente/comprovante/arquivo`, p/ equipe com permissão, em base64
  no JSON da ponte. Nome/caminho do arquivo e hash nunca vão na API.
- Link: só `https` com host, sem usuário/senha embutidos, até 500
  caracteres. O Painel nunca busca o link (sem SSRF); quem abre é a
  equipe na tela.
- Um dos dois (imagem XOR link). Anti-flood: 10 envios/cliente/dia
  (429) e dedupe por hash — mesma imagem/link pendente ou aprovado
  é 409 `COMPROVANTE_DUPLICADO`; recusado pode reenviar.
- Referência conferida contra as pendências **do próprio cliente**
  no envio (outro cliente/pendência inexistente = 404); `geral`
  exige total pendente > 0 (409 `SEM_PENDENCIAS`).

## Conferência e baixa (só após aprovar)

Equipe: `pmPagarDepoisReceber` ou `pmPagarDepoisCobrar`,
reconferidas no banco da base (`inventarioUsuarioTemPermissao`;
admin da base passa). Lock por comprovante contra conferência
paralela. Aprovar/recusar de novo no mesmo estado é idempotente
(`ja_conferido`, não baixa 2x); mudar estado já conferido é 409.
Recusar exige motivo (cliente vê no histórico e pode reenviar).
Falha de baixa mantém o comprovante pendente p/ tentar de novo.

Baixa pelos caminhos existentes, conforme a referência:

- `lancamento`: `GET lancamentos/{id}` (já pago = `ja_baixado`) +
  `PATCH lancamentos/{id}` com `pago/data_pagamento/forma_pagamento:
  Pix` (mesmo caminho de `crediarioBaixarLancamentosCobertos`).
- `parcela`: idem no lançamento da parcela + parcela marcada
  `pago`/Pix/`baixado_em` (padrão `faturamento/parcial_baixar`, sem
  acréscimo). Parcela sem lançamento baixa só no plano, com aviso.
- `crediario`/`geral`: pagamento no crediário
  (`crediarioRegistrarMov`, uuid idempotente
  `cliente-comprovante-<id>`, forma Pix) +
  `crediarioBaixarLancamentosCobertos` p/ os usos cobertos.

Valor divergente: lançamento/parcela não baixam parcial na base
(`pago` é total), então aprovar exige valor aprovado igual ao da
pendência atual; crediário/geral aceita parcial até a dívida. Fora
disso, 409 `VALOR_DIVERGENTE` orientando recusar com motivo (o
comprovante segue pendente). `geral` sem dívida de crediário é 409
`SEM_DIVIDA_CREDIARIO` orientando referenciar a pendência certa.

Auditoria (`recordAudit`): `cliente.comprovante.enviar|aprovar|
recusar` com ids/valores/quem. Contador p/ a tela da equipe:
`contador_pendentes` na fila e nas respostas de enviar/conferir —
sem canal de notificação novo.

Config `area_cliente_ativa` do módulo (central, padrão ligado,
lida via `crediarioConfig`): desligada, `cliente/pendencias` e
`cliente/comprovante/enviar` recusam com 403
`AREA_CLIENTE_DESATIVADA` (mensagem curta p/ a tela do mine);
histórico do cliente e fila/arquivo/conferir da equipe continuam,
p/ fechar o que já foi enviado (`clientePagamentosGateAreaCliente`).

Chave Pix exibida ao cliente: `pix_chave` do Crediário; fallback
`pix_chave` do Faturamento; fallback configuração `pix_key` da base
(tabela `configuracoes`, leitura guardada por colunas — não havia
helper anterior no Core). Nome da empresa via `pmEmpresaBase()`.

## Rotas (contrato p/ a tela)

Todas via ponte `api/modulos.php?route=...` com a chave do módulo.
Erro: `{code, message}` curto em pt-BR (a ponte embrulha em
`ok:false`); sucesso: payload abaixo (ponte embrulha em `ok:true`).

- `GET cliente/pendencias?cliente_id=` →
  `{cliente_id, pendencias:[{referencia_tipo: lancamento|parcela|
  crediario, referencia_id, descricao, valor_centavos, vencimento,
  vencido, vencido_centavos, origem_tipo, origem_id,
  lancamento_id}], total_centavos, vencido_centavos,
  proximo_vencimento, quantidade, por_tipo_centavos:{lancamento,
  parcela, crediario}, crediario:{utilizado_centavos,
  saldo_a_favor_centavos, vencido_centavos, proximo_vencimento},
  pix:{chave, configurada, origem, nome_empresa},
  comprovantes_pendentes, limites:{imagem_max_bytes, envios_dia,
  link_max, observacao_max}}`
- `POST cliente/comprovante/enviar` corpo `{cliente_id,
  referencia_tipo: lancamento|parcela|crediario|geral,
  referencia_id?, valor_centavos, imagem_base64? | link?,
  observacao?}` → 201 `{comprovante, message,
  comprovantes_pendentes_equipe}`. `comprovante`:
  `{id, cliente_id, cliente_nome, referencia_tipo, referencia_id,
  referencia_descricao, valor_centavos, valor_pendencia_centavos,
  tipo_envio, arquivo_disponivel, mime, tamanho, link, observacao,
  status, motivo_recusa, conferido_por, conferido_por_nome,
  conferido_em, valor_aprovado_centavos, baixa_detalhe, created_at}`
- `GET cliente/comprovantes?cliente_id=&limite=50` (histórico do
  cliente, mais recentes primeiro) → `{cliente_id, comprovantes:[],
  comprovantes_pendentes}`
- `GET cliente/comprovantes/fila?usuario_id=&usuario_nome=&
  status=pendente|aprovado|recusado|todos&limite=100` (equipe) →
  `{comprovantes:[], contador_pendentes}` (pendentes em ordem de
  chegada)
- `GET cliente/comprovante/arquivo?id=&usuario_id=` (equipe) →
  imagem: `{id, tipo_envio:'imagem', mime, imagem_base64}`; link:
  `{id, tipo_envio:'link', link}`
- `POST cliente/comprovante/conferir` corpo `{id, acao:
  aprovar|recusar, motivo? (obrigatório ao recusar),
  valor_aprovado_centavos? (padrão: valor enviado), usuario_id,
  usuario_nome}` → `{comprovante, contador_pendentes, avisos?,
  ja_conferido?, ja_baixado?}`

## Limites

- Cliente é identificado pelo `cliente_id` que o controller do
  módulo manda da sessão da área do cliente (mesmo modelo de
  confiança de `crediario/cliente`); a referência é conferida
  contra as pendências desse cliente, mas o Core não autentica o
  cliente final.
- Sem gateway Pix: a conferência é manual da equipe (imagem/link).
- Prova: `tests/cliente-pagamentos.php` (SQLite simulado + baixa de
  lançamento por callback; crediário real). DDL MySQL e PATCH na
  APIv2 só no teste real no servidor.
