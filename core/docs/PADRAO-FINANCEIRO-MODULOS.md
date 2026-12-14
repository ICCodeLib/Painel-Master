# Padrão financeiro dos módulos — faturamento, lançamentos, contas e relatórios

Regra do Edgar (2026-12-11): todo módulo com envolvimento financeiro
segue este padrão. Referência implementada: **Compras v1.0.0**
(Core 1.6.7m, `docs/COMPRAS-BACKEND.md`).

## Princípios

1. **Lançamento financeiro é da base, via Painel.** Conta a pagar =
   lançamento `despesa`; conta a receber = lançamento `receita`
   (`POST lancamentos` da APIv2 pelo Painel, nunca SQL em tabela
   nativa, nunca credencial da base no módulo). Parcelas, entrada,
   vencimento, forma de pagamento e baixa usam os campos nativos.
2. **Descrição humana, sempre pelo helper único do Core**
   (`pmDescricaoLancamento()` em `lib/financeiro-painel.php`;
   `pmDescricaoLimparChaves()` p/ texto livre/original). Formato:
   **origem • contexto (caixa) • número (venda/OS/pedido/compra/
   código) • forma • parcela/período/quantidade • Operador: nome •
   cliente/fornecedor** — ex.: "Venda PDV • Caixa 1 • Venda Nº 2123 •
   Crediário do Cliente • Operador: Edgar Meireles" (padrão da
   captura do Edgar, 2026-12-12; era "Venda PDV <uuid>"). UUID/chave
   de idempotência fica só na tabela própria (uuid UNIQUE) e na
   auditoria — nunca na descrição visível; o helper remove UUID/
   chave hex longa de qualquer campo (defesa em profundidade) e
   respeita os 255 caracteres da coluna `descricao` da base,
   cortando contraparte/detalhe antes de origem/número/forma.
   Rastreio (plano #, chave NF-e, divisão de pagamentos) vai nas
   observações. Módulo/backend novo NÃO monta descrição na mão:
   chama o helper com o contexto que tiver (campo ausente some).
3. **Idempotência sempre.** Confirmar de novo não duplica lançamento:
   o módulo guarda espelho local dos lançamentos gerados (tabela
   própria `app_<modulo>_financeiro` ou equivalente, com
   `lancamento_id`, tipo, parcela, valor, vencimento, status) e a
   geração confere o espelho antes de criar. Falha parcial fica
   `pendente` e é retomável por ação explícita ("Gerar financeiro").
4. **Configurável na central.** Gerar ou não, parcelas padrão,
   vencimento em dias e forma padrão são `configSchema` do módulo
   (seção "Financeiro"); a tela pode sobrescrever por operação.
   Desligado nunca é silêncio: a tela avisa e o detalhe oferece gerar.
5. **Status sincronizado, não presumido.** Baixa feita na base
   reflete no módulo: antes de listar/relatar, sincronizar os
   pendentes recentes (`GET lancamentos/{id}` → pendente/pago/
   vencido) e atualizar o espelho.
6. **Crédito/saldo é dado do módulo, abatimento é explícito.**
   Crédito de devolução/estorno vive em tabela própria com saldo e
   usos registrados (FIFO, uso ligado à operação que abateu). Abater
   reduz o valor do lançamento gerado; valor líquido zero não gera
   lançamento e avisa. Crediário do cliente continua no módulo
   Crediário (`docs/PAGAR-DEPOIS-BACKEND.md`) — módulo que vende a
   prazo registra uso lá, não cria crediário paralelo.
7. **Estorno não apaga história.** Cancelar antes de confirmar não
   movimenta nada; depois de confirmar, corrige-se com operação
   inversa registrada (devolução, crédito, novo lançamento), nunca
   apagando lançamento/estoque em silêncio.
8. **Relatórios financeiros obrigatórios.** Módulo com financeiro
   declara relatório no manifesto (`reports` + `relatorios_ativos`)
   com, no mínimo: totais do período, a pagar/a receber por status
   (pendente/vencido/pago), vencimentos próximos e saldos de
   crédito por contraparte — em tela própria e na área central.
9. **Permissão e auditoria.** Relatório/financeiro consolidado é
   permissão de administração do módulo (`pm<Modulo>Admin`); operação
   do dia a dia fica na permissão comum. Toda geração/abatimento/
   estorno entra no histórico da entidade com usuário e valor.
10. **Valores e datas.** Dinheiro em decimal com 2 casas na fronteira
    da API (centavos inteiros onde o módulo já usa, ex.: PDV);
    vencimento é data (`AAAA-MM-DD`), parcela mensal nativa da base.

## Como cada módulo se encaixa

- **Compras**: compra → conta a pagar; devolução → crédito/abatimento
  ou conta a receber. (Referência deste padrão.)
- **PDV/Pedidos**: venda faturada gera o lançamento pelo faturamento
  nativo da base; fiado registra uso no Crediário; troca do cliente
  abate no desconto ou vira saldo no Crediário.
- **Crediário do Cliente**: limite, uso, recebimento e estorno do
  fiado; termômetro discreto, nunca em documento do cliente.
- **Módulo novo com financeiro**: nasce já com espelho local,
  idempotência, config na central e relatório declarado — sem
  exceção silenciosa.

## Conferência dos módulos existentes (2026-12-11, geração 1.6.7m)

Auditoria de PDV, Crediário, Equipamentos, Importar/Exportar e
Relatórios contra este padrão (Compras/Pedidos fora do escopo, já
referência). Matriz resumida — detalhe e limites nos docs de cada
backend (`PDV-BACKEND.md`, `PAGAR-DEPOIS-BACKEND.md`,
`EQUIPAMENTOS-BACKEND.md`, `IMPORTAR-EXPORTAR-BACKEND.md`,
`RELATORIOS-BACKEND.md`):

| Módulo | Lançamento / conta | Crediário | Relatório declarado | Veredito |
|---|---|---|---|---|
| PDV v1.6.35 | Venda/OS faturada pelo faturamento nativo (`pdvFaturarNaBase`): descrição amigável sem UUID, fiado = a receber com vencimento do prazo configurado, recebido/baixa no ato; idempotência por UUID da venda; sangria/suprimento são caixa interno, sem lançamento | Fiado valida limite antes e registra uso idempotente; cancelar estorna o uso | `pdv-caixa`, `pdv-fechamentos`, `pdv-sincronizacao`, `pdv-comunicacao` + `relatorios_ativos`; admin `pmPdvAdmin` | Conforme. Limite: cancelar venda faturada não estorna o lançamento sozinho — avisa e registra pendência de estorno na auditoria (estorno manual na base) |
| Crediário v1.0.12 | Uso nasce do faturamento nativo/PDV (lançamento a receber da base); **recebimento agora baixa o lançamento** coberto (FIFO) via `PATCH lancamentos/{id}`, configurável (`baixar_lancamento_recebimento`, seção Financeiro, padrão ligado), idempotente e retomável no retry | É o próprio módulo: limite, uso, recebimento, saldo a favor, estorno só-admin com motivo | `pagar-depois-crediario` + `relatorios_ativos`; relatórios só `pmPagarDepoisRelatorios` | Lacuna corrigida nesta geração (antes o fiado pago seguia vencido no financeiro da base). Limites: uso manual/pedido sem venda/OS faturada não tem lançamento p/ baixar; estorno de recebimento não reabre lançamento baixado (avisa; reabrir manual) |
| Equipamentos v1.0.11 | Não fatura: cria/associa venda **aberta** na base (item baixa estoque); lançamento nasce no faturamento nativo posterior. Venda duplicada bloqueada por status; valor zero/sem produto vinculado avisa | Termômetro no seletor de cliente; não registra uso (quem fatura registra) | `equipamentos` + `relatorios_ativos` (inclui vendidos no período) | Conforme p/ o desenho (sem financeiro próprio). Limite conhecido: sem produto vinculado a venda fica sem total até lançar item |
| Importar/Exportar v1.1.4 | Financeiro original lido por `GET lancamentos/{id}` e refaturado no destino com vencimento/forma/baixa originais; config `importar_financeiro` (desligado avisa e guarda no histórico); reimportar idêntico não duplica | Não transfere saldo de crediário (dado do módulo no destino) | `importar-exportar` + `relatorios_ativos` (valores transferidos); só admin | Conforme. Limite: falha ao refaturar avisa p/ faturar manual (sem retomada automática, pois reimportar idêntico pula o objeto) |
| Relatórios v1.1.5 | Não movimenta: leitura agregada. **Novo relatório `financeiro-contas`**: a pagar/a receber × pendente/vencido/pago no período de vencimento, em aberto geral, recebido/pago no período e vencimentos de 30 dias | Agrega os relatórios declarados dos módulos (inclui Crediário) na área central | 6 relatórios próprios declarados; sem `relatorios_ativos` (é a área central); só `pmRelatorios` (admin) | Lacuna corrigida nesta geração (faltava o financeiro de contas do item 8) |

Prova das correções (ambiente de teste, harness contra MapOS real):
venda faturada a prazo → uso de crediário → recebimento parcial de
40% **não** baixa; recebimento do restante baixa o lançamento
(`pago`, forma Pix); repetir não duplica; config desligada avisa;
`financeiro-contas` lista a receita paga e os totais em aberto.
Sem confirmação ainda no servidor do Edgar.

## Descrição humana — auditoria e padronização (2026-12-12, geração 1.6.25m)

Origens auditadas (grep `POST lancamentos`, `vendas|os/{id}/faturar`,
`descricao` em todo o Core e nos módulos — módulo é tela, quem gera é
o backend do Core): PDV (venda/OS, Pix e fiado), Faturamento (lote,
parcial adiantamento/parcelas, despesa parcelada, holerite,
terceirizado), Compras (conta a pagar parcelada — a base sufixa
"- Parcela i/n" — e devolução conta a receber), Entregas (taxas e
diferença do acerto, pagamento do entregador), Crediário
(movimentações uso/recebimento/pagamento no ato/ajuste/estorno,
saldo de troca, uso via PDV/Faturamento/Entregas; recebimento baixa
o lançamento nativo sem reescrever a descrição), Pedidos/troca
(conversão não fatura sozinha: o lançamento nasce no PDV/
Faturamento/nativo e o saldo da troca é movimentação do Crediário)
e Importar/Exportar (refatura com a descrição original limpa de
UUID; sem descrição, monta pelo helper). Sangria/suprimento do PDV
e crédito de fornecedor são internos, sem lançamento na base.

Antes → depois (ambiente de teste, lançamentos reais gravados):
"Holerite HOL-000001 · Funcionário · 2026-12" → "Holerite •
HOL-000002 • Pix • Competência 2026-12 • Operador: Edgar Meireles •
Funcionário"; "Venda Nº 60 · Cliente - Parcela 1/2" → "Faturamento
parcial • Venda Nº 67 • Boleto • Parcela 1/2 • Operador: Edgar
Meireles • Cliente"; "Pagamento entregador · Entregador · 11/12/2026
a 11/12/2026" → "Pagamento entregador • PGE-000002 • Pix •
01/12/2026 a 12/12/2026 • 1 entrega • Operador: Edgar Meireles •
Entregador"; PDV fiado → "Venda PDV • Caixa 1 • Venda Nº 65 •
Crediário do Cliente • Operador: Edgar Meireles • Cliente" (tipo,
forma, vencimento, cliente/fornecedor, valor e situação conferidos
na tabela `lancamentos` da base). Repetir venda PDV/holerite/compra
com o mesmo UUID não duplicou lançamento (idempotência intacta).
Limites: lançamento antigo já gravado com UUID não é reescrito
(só os novos nascem legíveis); Importar/Exportar provado por
limpeza unitária da descrição, sem importar pacote .edg nesta
frente; conferência visual na tela financeira é no servidor do
Edgar.
