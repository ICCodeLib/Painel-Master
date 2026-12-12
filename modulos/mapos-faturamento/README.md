# Faturamento — Módulo do Painel Master (v1.0.1)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Fatura **várias vendas, OS e pedidos** de uma vez e controla **fatura de
pagamento parcial** (adiantamento + restante em cartão/boleto parcelado)
para receitas e despesas, gera **holerites de funcionários** e paga
**terceirizados** (só financeiro/admin). Menu **Extras → Faturamento**; configurações
financeiras dos módulos em **Extras → Financeiro** (só administrador,
fora da central de configurações). Requer Painel Master **1.0.1** ou
mais novo (backend `faturamento/*` no Core) e PHP 8.2+.

## Como funciona

- **Lote total**: filtro Vendas/OS/Pedidos, busca, cliente com
  autocompletar (2 letras, até 10 sugestões), status e período; lista
  resumida só de faturáveis (10 + Mostrar mais), checkbox/selecionar
  visíveis, total sempre visível e confirmação resumida (qtd. por tipo,
  total, forma de pagamento, já recebido/vencimento, aviso de cliente
  misto). Reaproveita o faturamento nativo da base via Painel
  (`vendas|os/{id}/faturar`, um lançamento por registro) e a conversão
  única do Pedidos (pedido vira venda pelo fluxo existente e a venda
  fatura; pedido já convertido fatura só o destino).
- **Lote parcial**: na confirmação, modo Parcial — adiantamento em %
  na forma escolhida e restante parcelado (forma, nº de parcelas,
  1º vencimento e intervalo em dias, centavos ajustados na última).
- **Parciais (aba)**: plano por venda/OS/pedido (receita) ou despesa/
  conta a pagar nova: adiantamento (valor, forma, data), restante em
  parcelas, lançamentos a receber/pagar gerados pelo Painel (um por
  adiantamento/parcela, forma própria de cada um), saldo restante,
  status **aberto → parcial → faturado → quitado**, histórico das
  parcelas, **Programar restante** depois e **Baixar parcelas
  pendentes**. Nunca acima do total.
- **Idempotência**: já faturado nunca refatura; repetir lote/plano não
  duplica lançamento nem conta a receber; falha parcial não desfaz os
  faturados e o resultado é item a item, retomável só nos falhos.
  Auditoria de quem faturou o quê (lotes/itens/planos).
- **Crediário do Cliente** como forma só com o módulo instalado:
  limite validado antes, fatura como Boleto a receber e registra o
  uso idempotente (mesmo uuid do faturamento nativo).
- **Financeiro**: configurações financeiras dos módulos (seção
  Financeiro do `configSchema`) saem da central e vivem em
  Extras → Financeiro, mesmos valores/auditoria, só admin altera.
  Sem o Faturamento ativo, a central volta a mostrá-las.
- **Relatórios**: lotes por período/operador/tipo/forma, parciais por
  status, adiantamentos e parcelas a vencer (30 dias), CSV/XLS;
  declarados p/ a área central de Relatórios (`relatorios_ativos`).

## Instalação

Importe o ZIP pelo botão único do Painel e aplique nas bases marcadas
(modal de instalação, com backup preventivo). Permissões:
`pmFaturamento` (ver), `pmFaturamentoFaturar` (faturar/parcial) e
`pmFaturamentoRelatorios` (relatórios); Financeiro é só admin da base.
Sem permissão, o item não aparece no Extras e a rota nega.

## Configuração

Extras → Config. do Painel → Faturamento: cliente misto e relatórios
centralizados. O financeiro (forma/vencimento padrão, já recebido,
parcelas/intervalo padrão, limite do lote) fica em Extras → Financeiro.

## Dados e tabelas

Só pelo Painel, no banco da base: `app_faturamento_lotes` e
`app_faturamento_itens` (espelho/auditoria do lote),
`app_faturamento_planos` e `app_faturamento_parcelas` (plano parcial e
parcelas, com `lancamento_id` da base). Dados nativos só pela APIv2 via
Painel; a tela nunca fala direto com a base nem recebe credencial.
Patches: só o registro de rotas no `permissions_map.php` (reversível).

## Limites honestos

- O faturamento nativo venda/OS é **total e único** (a base não
  parcela o faturar nem fatura parcial): o parcial gera os lançamentos
  a receber/pagar pelo Painel e o módulo controla saldo/status; a
  venda/OS com plano parcial **não é marcada faturada na base** e sai
  da lista de faturáveis do módulo — faturar o total dela pela tela
  nativa duplicaria os lançamentos (não faça; baixe pelo plano).
- Pedido de estoque/troca com fornecedor não fatura (reposição
  interna). Saldo a favor do crediário não é consumido automaticamente
  no lote (use o faturamento nativo/PDV para isso).
- Despesa parcial é conta a pagar nova com plano; lançamento despesa
  já existente na base continua sendo baixado no Financeiro nativo.

Detalhe de fluxos/contrato: `docs/FLUXOS.md` e, no Core,
`docs/FATURAMENTO-BACKEND.md`. Histórico: `CHANGELOG.md`.

## Essenciais 2026-12-12 (v1.0.1)

Baixar/prorrogar/renegociar/cancelar plano parcial, cobrança de
vencidos no WhatsApp com multa/juros e promessa, recibos, desfazer
lote, conta destino/categoria, busca/agrupamento por cliente,
holerite p/ todos + férias/13º + recorrentes + vales, recibo de
terceirizado, exportar CSV/XLS e permissões por ação
(`pmFaturamentoBaixar/Cobrar/Estornar/Exportar`). Detalhe em
`docs/FLUXOS.md`.
