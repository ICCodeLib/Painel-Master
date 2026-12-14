# Crediário do Cliente — backend no Core (rotas `crediario/*`)

Backend das rotas `crediario/*` da API de módulos
(`moduleApiCrediario()` em `lib.php`, despachado em `api/modulos.php`
junto a PDV/Equipamentos/Importar-Exportar/Relatórios). A tela do
módulo `mapos-pagar-depois` (nome de exibição **Crediário do
Cliente** desde a v1.0.3; slug/rotas/tabelas/chaves mantidos) é
só apresentação. **Valores em
centavos (inteiro)**. Só a chave do módulo acessa, exceto
`crediario/cliente` (resumo/termômetro), também liberada aos módulos
nossos com seletor de cliente (`crediarioSlugsComTermometro()`).

## Tabelas próprias (banco da base, prefixo configurável, só pelo Painel)

- `app_crediario_clientes`: `cliente_id` (PK), nome em cache,
  `limite_centavos` (NULL = usa o padrão da central), `termometro`
  (verde/amarelo/vermelho), observação, quem atualizou.
- `app_crediario_movimentacoes`: histórico/auditoria — `tipo`
  (uso|uso_saldo|credito_troca|pagamento|pagamento_no_ato|ajuste|
  estorno), `valor_centavos`,
  `efeito_saldo_centavos` (uso/uso_saldo +, pagamento/estorno/
  credito_troca −, ajuste com sinal, pagamento_no_ato 0), forma,
  origem (os|venda|pedido|troca|manual
  + id), descrição/observação, vencimento, `estorno_de_id`,
  acima_limite/confirmado, usuário, `uuid` único (idempotência).
- Cliente/OS/venda nativos só pela APIv2 (`maposApiRequest`); nenhuma
  escrita em tabela nativa.

**Dois saldos separados** (regra do Edgar, 1.6.19m;
`crediarioBuckets()`): o **limite** (pagar depois —
`uso`/`pagamento`/`ajuste`; `utilizado_centavos` = dívida,
`disponivel_centavos` = limite − dívida) e o **saldo de troca**
(`credito_troca` entra, `uso_saldo` sai;
`saldo_troca_centavos`). Um não consome nem libera o outro:
crédito de troca não abate dívida nem aumenta o disponível, uso
do saldo não consome limite e, no faturamento com diferença no
crediário, o limite valida só a diferença. Estorno segue o bucket
da movimentação original. Pagamento maior que a dívida vira saldo
a favor excedente: `saldo_a_favor_centavos` = saldo de troca +
excedente (é o total que paga primeiro no faturamento). Vencidos
por FIFO só do limite (`crediarioResumoCliente()`); baixa de
lançamento idem. Telas exibem limite/devendo/disponível e saldo
de troca em KPIs separados; histórico nomeia `credito_troca`
(Saldo de troca) e `uso_saldo` (Uso do saldo de troca).

## Configuração (central)

`crediarioConfig()`: padrão + valores efetivos da central
(`moduleConfigEffective`, slug `mapos-pagar-depois`):
`limite_padrao` (R$ → centavos), `exigir_admin_acima_limite`
(padrão true), `permitir_estourar_confirmacao` (padrão false),
`prazo_padrao_dias` (30). Tema segue o MapOS (sem `themeMode`;
valor antigo ignorado, forçado `auto`).

Validação de uso (`crediarioValidarUso()`): dentro do disponível,
passa; acima, 403 `CREDIARIO_LIMITE` se exige admin e não é admin,
409 `CREDIARIO_LIMITE` se não permite estourar, 409
`CREDIARIO_CONFIRMAR` se permite mas não confirmou.

## Rotas

- `GET crediario/estado|config` — config + totais / config.
- `GET crediario/clientes?busca=` — busca nativa via APIv2 com resumo
  de cada um; sem busca, quem tem cadastro/saldo.
- `GET crediario/resumos?ids=1,2,3` — resumos em lote (máx. 100)
  p/ lista de clientes e cabeçalho venda/OS (v1.0.2 do módulo).
- `GET crediario/cliente?cliente_id=` — resumo (limite, utilizado,
  disponível, termômetro, vencido, próximo vencimento).
- `POST crediario/cliente/salvar` — limite/termômetro/observação,
  **só admin** (`usuario_admin` da sessão via controller).
- `POST crediario/uso` — uso vinculado (origem os/venda/pedido/
  manual), valida limite, vencimento pelo prazo.
- `POST crediario/pagamento` — recebimento parcial/total; maior que
  o saldo pede confirmação (409 `CREDIARIO_CONFIRMAR`). Após gravar,
  baixa na base o lançamento a receber de cada uso (venda/OS
  faturada) já coberto em FIFO (`crediarioBaixarLancamentosCobertos`,
  `PATCH lancamentos/{id}` com `pago/data_pagamento/forma_pagamento`;
  resposta ganha `baixas_lancamentos`/`avisos`). Parcial que não
  cobre o uso não baixa; já baixado é pulado; falha avisa e o retry
  com o mesmo `uuid` (ou próximo recebimento) tenta de novo. Config
  `baixar_lancamento_recebimento` (seção Financeiro da central,
  padrão ligado; desligado avisa). Uso manual/pedido sem lançamento
  na base não tem o que baixar; estorno de recebimento não reabre
  lançamento baixado (aviso na resposta, reabrir manual).
- `POST crediario/pagamento_no_ato` — histórico sem consumir limite.
- `POST crediario/faturamento` — faturamento de venda/OS pagando
  primeiro com o saldo a favor e só a diferença em outra forma
  (abaixo). Aceita também a chave do módulo Pedidos.
- `POST crediario/ajuste` / `POST crediario/estorno` — só admin,
  motivo obrigatório; estorno não duplica.
- `GET crediario/movimentacoes?cliente_id=&tipo=&limite=` — histórico
  (mais recentes no topo).
- `GET crediario/relatorios?inicio=&fim=` — devedores, vencidos,
  limite estourado, movimentações por tipo/período, por termômetro.

## Integrações (termômetro + PDV)

Com o módulo implantado e ativo na instalação
(`crediarioInstalado()`; sem ele, nada muda nos outros módulos):

- `pdv/clientes`, `equipamentos/clientes` e `mapos/clientes` (só
  slugs nossos) ganham `crediario{termometro,limite_centavos,
  utilizado_centavos,disponivel_centavos,vencido_centavos}` por
  cliente — ponto discreto nos seletores, nunca em comprovante.
- `pdv/venda/finalizar`: fiado valida o limite **antes** de criar a
  venda na base (corpo aceita `crediario_confirmado`); após gravar,
  `crediarioRegistrarVendaPdv()` registra uso idempotente
  (`pdv-uso-<uuid>`) ou, sem fiado e com cliente, pagamento no ato
  (`pdv-ato-<uuid>`, ex.: "Pagamento da OS #123 em dinheiro").
  Reenvio do mesmo uuid garante o registro sem duplicar. Resposta
  ganha `crediario{movimentacao,resumo}`.
- `pdv/venda/cancelar`: estorna o uso (`pdv-estorno-<uuid>`),
  liberando o limite.

Faturamento nativo de venda/OS (módulo v1.0.3): sem gancho na
APIv2 e com forma nativa de lista fixa (sem "crediário"), o bloco
no modal Faturar (patch reversível + asset) pré-valida o limite,
fatura pelo endpoint nativo (uso total = Boleto a receber) e
registra uso/pagamento no ato idempotentes
(`nativo-uso-<tipo>-<id>`/`nativo-ato-<tipo>-<id>`) por estas
rotas. Reenvio do mesmo `uuid` em uso/pagamento/ato devolve a
movimentação já gravada **sem revalidar limite** (retry seguro
após faturar). Limites: lançamento nativo único (parcial não
divide), cancelar/excluir na base não estorna sozinho. Contrato
completo no `docs/PAGAR-DEPOIS.md` do módulo. Editar cliente na
base também edita limite/termômetro (só admin, `cliente/salvar`).

## Faturamento com saldo a favor (`crediario/faturamento`)

Reaproveita o mecanismo do faturamento nativo (mesmos uuids
idempotentes da diferença, sem duplicar): corpo `cliente_id`,
`origem_tipo` venda|os, `origem_id`, `valor_total_centavos`,
`forma_diferenca` (dinheiro|pix|cartao_credito|cartao_debito|
boleto|transferencia|outra|`pagar_depois` = diferença no crediário,
validando o limite sobre o total), `usar_saldo` (padrão true),
`confirmado` (estourar limite) e `simular`.

- `simular=true`: só calcula e devolve a divisão
  (`saldo_usado_centavos`, `diferenca_centavos`, `forma_diferenca`,
  resumo) p/ o modal mostrar antes de faturar — não grava nada.
- Sem simular: grava `uso_saldo` (`nativo-saldo-<tipo>-<id>`, efeito
  +saldo usado) e a diferença como `uso`
  (`nativo-uso-<tipo>-<id>`, se no crediário) ou `pagamento_no_ato`
  (`nativo-ato-<tipo>-<id>`, outra forma). Total coberto pelo saldo
  = nenhuma diferença. Repetir devolve a divisão gravada
  (`ja_existia`) sem consumir saldo de novo; falha parcial completa
  só a diferença. Lock por faturamento contra clique duplo.
- Se o faturamento antigo já registrou uso/ato do total, a rota
  devolve esse registro e não consome saldo por cima (sem duplicar).
