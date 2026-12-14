# Faturamento em lote e parcial — backend no Core (rotas `faturamento/*`)

Backend do módulo **Faturamento v1.0.0** (Core 1.6.19m):
`moduleApiFaturamento()` em `lib.php`, despachado em
`moduleApiDispatchInterno()`. Só a chave do módulo `mapos-faturamento`
acessa. A tela é só apresentação e chama
`index.php?api=modulos&route=faturamento/...` com a chave da
instalação. Permissões reconferidas no banco da base:
`pmFaturamento` (ver), `pmFaturamentoFaturar` (faturar/parcial),
`pmFaturamentoRelatorios` (relatórios) e admin da base
(`cSistema`) p/ configurações financeiras.

## Lote total

- `GET faturamento/config` → config efetiva, formas do faturamento
  nativo, crediário/pedidos disponíveis, status por tipo e permissões
  do usuário.
- `GET faturamento/listar?tipo=venda|os|pedido&busca=&cliente_id=&status=&de=&ate=&limite=`
  → só faturáveis (não faturado, não cancelado, com valor, sem plano
  parcial ativo), resumidos, `tem_mais` p/ Mostrar mais. Venda/OS pela
  APIv2 paginando; pedido em `app_pedidos` (cliente/troca, aberto/
  aprovado ou importado com destino, sem `faturado_em`).
- `GET faturamento/clientes?busca=` → autocompletar (máx. 10,
  termômetro do crediário quando instalado).
- `POST faturamento/faturar` `{lote_uuid, modo: total|parcial,
  forma_pagamento, recebido, vencimento, data_recebimento?,
  confirmado_crediario?, parcial?{adiantamento_pct, forma_restante,
  parcelas, vencimento_inicial, intervalo_dias}, itens:[{tipo,id}]}`
  → resultado item a item (`sucesso|ja_faturado|erro`), resumo e
  `cliente_misto`. Total reaproveita `POST vendas|os/{id}/faturar`
  nativo via Painel (um lançamento, forma/vencimento/recebido; a base
  não parcela o faturar) e a conversão única do Pedidos
  (`pedidos/converter_venda`; já convertido fatura só o destino).
  Forma Crediário (módulo instalado): valida limite antes, fatura
  Boleto a receber e registra uso idempotente
  `nativo-uso-<tipo>-<id>`; falha de registro reconcilia na repetição
  sem refaturar. Cliente misto desligado na config bloqueia antes de
  faturar qualquer item.
- Idempotência: mesmo `lote_uuid` devolve o resultado gravado; lock
  por registro; estado na base manda (já faturado nunca refatura);
  falha parcial não desfaz faturados nem duplica conta a receber;
  repetir só tenta os falhos. Espelho/auditoria em
  `app_faturamento_lotes/itens` (quem faturou o quê).
- `GET faturamento/historico` → últimos lotes.

## Fatura parcial (adiantamento + restante parcelado)

O faturamento nativo é total/único, então o parcial gera os
lançamentos pelo padrão financeiro (`POST lancamentos` via Painel, um
por adiantamento/parcela com forma própria) e o módulo controla
saldo/status no espelho `app_faturamento_planos/parcelas`:

- `POST faturamento/parcial_criar` `{uuid, origem_tipo:
  venda|os|pedido|despesa, origem_id?, descricao?/cliente_nome?/total?
  (despesa), adiantamento, forma_adiantamento, data_adiantamento,
  forma_restante, parcelas (0 = só adiantamento), vencimento_inicial,
  intervalo_dias}` → plano com parcelas, saldo e status
  (`aberto|parcial|faturado|quitado`). Nunca acima do total; centavos
  ajustados na última parcela; mesmo uuid/mesma origem devolve o
  plano existente e só gera lançamento que faltou. Pedido converte
  pela conversão única antes do plano. Despesa é conta a pagar nova.
- `GET faturamento/parciais?status=&limite=` e
  `GET faturamento/parcial_detalhe?id=` → planos sincronizados com a
  base (baixa feita lá reflete no status/saldo).
- `POST faturamento/parcial_restante` `{plano_id, parcelas, forma,
  vencimento_inicial, intervalo_dias, recebido?}` → programa/baixa o
  saldo ainda não programado (nunca acima do saldo; repetir sem saldo
  não duplica).
- `POST faturamento/parcial_baixar` `{plano_id, parcela_id?, forma?,
  data_pagamento?}` → baixa parcela(s) pendente(s) na base
  (`PATCH lancamentos/{id}`); repetir não baixa de novo.
- Limite: venda/OS com plano parcial não é marcada faturada na base
  (não há faturar parcial nativo) e sai dos faturáveis do módulo;
  faturar o total pela tela nativa duplicaria — documentado no módulo.

## Configurações financeiras fora da central

`GET|POST faturamento/financeiro_config` (só admin da base
reconferido): lista/salva os campos de seção **Financeiro** do
`configSchema` dos módulos ativos, nos mesmos
`ext_module_config_values`/`ext_module_config_audit` da central
(valores preservados, auditoria igual). Com o Faturamento ativo, a
central (`config/central`) não mostra a seção Financeiro — tela
própria **Extras → Financeiro**, sem duplicar; sem o Faturamento, a
central volta a mostrar.

## Relatórios

`GET faturamento/relatorios?inicio=&fim=` (pmFaturamentoRelatorios):
totais de lotes, por tipo/status, operador e forma, itens, parciais
por status/tipo, adiantamentos e parcelas a vencer em 30 dias.
Declarado no manifesto (`reports` + `relatorios_ativos`) p/ a área
central; CSV/XLS gerados na tela do módulo.

## v1.1.0 (Core 1.6.19m) — holerites e terceirizados

- Permissão nova **`pmFaturamentoFinanceiro`** (backend aceita ela ou
  `cSistema`); `faturamento/config` devolve `usuario.pode_financeiro`.
- Tabelas: `app_faturamento_funcionarios` (cadastro simples;
  `usuarios_id` opcional validado, sem duplicar usuário),
  `app_faturamento_holerites` + `_itens`,
  `app_faturamento_terceirizados` + `_pagamentos`.
- Holerite: competência `YYYY-MM`, proventos/descontos, líquido,
  idempotente por `uuid`, mesma competência ativa devolve o existente,
  conta a pagar `despesa` pelo líquido com observações completas,
  detalhe p/ imprimir/PDF, financeiro retomável, cancelar sem apagar
  história (avisa estorno na base).
- Terceirizado: cadastro simples (ou rápido por nome sem duplicar),
  pagamento com descrição/período/valor/forma/vencimento/observações,
  conta a pagar idempotente, listagem/histórico, financeiro retomável
  e status sincronizado com a baixa na base.
- Relatórios: `holerites` (totais + linhas) e `terceirizados`.
- Prova local 2026-12-11: holerite líquido R$ 2.800 com lançamento,
  sem duplicar competência; terceirizado com lançamento e
  observações; 403 sem permissão; telas HTTP 200 no ambiente.
  Impressão/PDF depende do navegador/impressora do Edgar.

## 3.2.0 (Core 1.8.0m) — funcionário vinculado ao usuário

- `faturamento/usuarios_vinculo` (GET, financeiro/admin): usuários da base + grupos p/ vincular, sem senha.
- Funcionário 1:1 com `usuarios_id` único (nome/CPF/contato/grupo vêm do login); `comissao_percentual` e `demissao` novos; admin troca grupo e ativa/desativa login pela ficha. Terceirizado com `usuarios_id` único; funcionário ativo e terceirizado ativo não dividem o mesmo usuário.
- `faturamento/funcionario_comissao` (GET): comissão do PDV na competência; `holerite_gerar` com `incluir_comissao` entra como provento sem duplicar. PDV usa a comissão % do funcionário do vendedor antes da geral.
- Exportar `tipo=funcionarios` (CSV/XLS, financeiro + exportar).
