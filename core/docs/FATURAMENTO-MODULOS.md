# Faturamento de módulos e créditos

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Cobrança por módulo (base e extras) dentro do Financeiro do Painel,
respeitando o **controle financeiro desligável**
(`financial_control_enabled`, em Administração): desligado, o menu
Financeiro some, as telas/ações de faturamento e créditos ficam
inacessíveis, as rotas `billing/*` e `credits/*` da API de conexão
respondem `FINANCIAL_DISABLED` e nada é cobrado, debitado ou
bloqueado. Valores sempre em **centavos** (inteiro).

> **Inadimplência e saldo insuficiente nunca bloqueiam módulo.**
> Geram só aviso no Painel (dashboard, Financeiro e API `status`).
> As configurações `billing_block_on_overdue` e
> `credit_block_on_insufficient` existem desligadas por padrão e
> **não são aplicadas em nenhum caminho** — bloquear é decisão
> pendente do Edgar. (A suspensão manual de assinatura SaaS já
> existente é outro mecanismo, anterior, e não foi alterada.)

## Preço por módulo

Tabela `ext_module_prices` (banco do Painel):

- `module_slug`: slug do módulo extra/integrador, ou `base` (módulo
  base, qualquer tipo) / `base:<tipo>` (ex.: `base:mapos`).
- `installation_id`: `0` = preço padrão do catálogo; `> 0` =
  sobrescrita daquela instalação/empresa (vence o padrão).
  Sobrescrita **inativa** = isenção naquela instalação.
- `price_cents`, `period_type` (`diario` | `mensal` | `anual` |
  `unico`), `active`, `notes`.
- Sem preço (ou inativo, ou zero) = módulo não é cobrado.
- Expansões do Painel não entram na fatura da instalação (são do
  Painel, não da empresa); preço para expansão fica reservado.

Tela: Financeiro → **Preços por módulo** (só admin; auditoria
`billing.price.save/delete`). Funções: `billingSavePrice()`,
`billingDeletePrice()`, `billingPriceFor()`.

## Fatura de módulos

Tabelas `ext_billing_invoices`, `ext_billing_invoice_items`,
`ext_billing_payments`.

- Itens discriminados: módulo base + módulos **instalados e ativos**
  na instalação com preço efetivo, nome/versão congelados no item.
  Preço `diario` **não** entra na fatura (é consumido em créditos).
  `anual` só repete após 12 meses da última cobrança não cancelada;
  `unico` só cobra uma vez.
- Geração manual por instalação ou **"Gerar faturas do período"**
  (todas as instalações). Não duplica: fatura não cancelada do mesmo
  período/instalação é ignorada (`dedupe_key` única; cancelar libera
  o período para regerar). Sem itens com preço, não gera fatura.
- Vencimento: informado ou dia da assinatura SaaS da instalação
  (padrão 10). Status `aberta` → `vencida` (automático ao listar) →
  `paga`; `cancelada` exige motivo e não aceita pagamento; fatura
  paga não cancela.
- **Baixa manual** total ou parcial: valor, data, forma, observação
  e quem registrou (`ext_billing_payments` + auditoria
  `billing.invoice.payment`). Sem gateway nesta etapa.
- Funções: `billingGenerateInvoice()`, `billingGenerateForPeriod()`,
  `billingRegisterPayment()`, `billingCancelInvoice()`,
  `billingListInvoices()`, `billingRefreshOverdue()`.

## Créditos por empresa/instalação

**Unidade: 1 crédito = 1 centavo de real** (saldo em centavos,
inteiro). Comprar R$ 50,00 = 5.000 créditos. Tabelas
`ext_credit_balances` (saldo) e `ext_credit_ledger` (extrato
completo: `credito`, `debito_uso`, `ajuste`, `estorno`, com saldo
após cada lançamento, motivo, fonte e quem lançou).

- **Inclusão manual** pelo admin (valor + motivo, auditoria
  `credit.add`), **ajuste** assinado com motivo e **estorno** de
  lançamento (cria o inverso; estornar 2x não duplica).
- **Débito automático do uso**: módulos base/extras ativos com preço
  `diario` consomem o preço do dia em créditos.
  `creditProcessDay($db, $date, $actor)` é **idempotente por
  dia/instalação/módulo** (`dedupe_key = uso:<inst>:<slug>:<data>`):
  rodar 2x não debita 2x. Gatilhos: botão manual "Processar dia"
  (qualquer data, p/ retroativo) e, ao abrir o Financeiro como
  admin, o dia corrente (configurável `credit_daily_auto_process`,
  ligado por padrão). **Sem cron garantido** — se ninguém abrir o
  Financeiro nem processar, o dia fica pendente até o processamento
  manual retroativo (o débito usa os módulos ativos no momento do
  processamento, limitação conhecida).
- Saldo pode ficar **negativo** (consumo registrado integralmente) —
  só aviso. **Saldo baixo**: limite configurável
  (`credit_low_balance_cents`, padrão R$ 10,00) com aviso no
  dashboard, no Financeiro e na API (`status`).
- Funções: `creditAdd()`, `creditAdjust()`, `creditReverse()`,
  `creditProcessDay()`, `creditStatement()`, `creditReports()`,
  `creditLowBalanceWarning()`.

## Relatórios

Tela própria no Financeiro + funções reutilizáveis + API de conexão
(`billing/reports`, `credits/reports`). Registro pronto para a área
de relatórios centralizados em `billingReportRegistry()` (id, título,
descrição, fonte, rota):

- `faturamento-modulos-por-modulo`, `faturamento-modulos-por-empresa`,
  `faturamento-modulos-inadimplencia` (vencidas, dias, total) —
  `billingReports($db, $fromPeriod, $toPeriod)`.
- `creditos-saldo-por-empresa`, `creditos-consumo-modulo-dia`,
  `creditos-recargas` — `creditReports($db, $fromDate, $toDate)`.

## Gateway futuro (ponto de extensão, não implementado)

Gateways serão **módulos criados depois**, para o Painel e para a
base. O caminho já está pronto:

1. **Expansão do Painel tipo gateway** (`"target": "painel"`, ver
   `EXPANSOES-PAINEL.md`) com tela de compra/recarga, ou serviço
   externo do gateway, chama a API de conexão com chave de escopo
   **`write:credits`**:
   `POST index.php?api=conexao&route=credits/credit` com
   `{installation_id, amount_cents, reason, source: "gateway",
   external_key: "<id do pagamento no gateway>"}`.
   A `external_key` é a **idempotência**: webhook repetido devolve
   `duplicate: true` sem creditar de novo. Testável manualmente hoje
   com uma chave criada em Administração → API de conexão.
2. **Baixa automática de fatura**: o mesmo módulo, ao confirmar
   pagamento, registra a baixa chamando no servidor do Painel
   `billingRegisterPayment()` (hoje só tela manual; rota de escrita
   de faturamento na API é decisão futura — não abrir sem escopo
   próprio `write:billing` e idempotência por `external_key`,
   espelhando créditos).
3. Módulo de gateway **na base** (MapOS) não credita direto: pede ao
   Painel pela API de conexão, como todo dado que transita pelo Core.
4. Webhook do gateway deve validar assinatura do provedor no módulo
   do gateway antes de creditar; o Painel confia na chave escopada +
   `external_key`, e tudo fica no extrato/auditoria com a fonte.
