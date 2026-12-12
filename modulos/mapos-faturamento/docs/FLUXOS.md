# Faturamento — fluxos e contrato

Backend no Core: `moduleApiFaturamento()` (`faturamento/*`), contrato
em `docs/FATURAMENTO-BACKEND.md` do Painel Master. A tela é só
apresentação (controller `Faturamento`, `asset_js` + arquivo reserva,
CSS embutido com nonce idêntico ao externo, tema `--mapos-*`, zero
`style=`/JS inline, POSTs serializados com renovação de CSRF).

## Rotas do módulo (base) → Painel

| Base | Painel | Permissão |
|---|---|---|
| `faturamento` | `faturamento/config` + `listar` | pmFaturamento |
| `faturamento/parciais` | `faturamento/parciais` | pmFaturamento |
| `faturamento/financeiro` | `faturamento/financeiro_config` | admin (cSistema) |
| `faturamento/relatorios` | `faturamento/relatorios` | pmFaturamentoRelatorios |
| `ajax_faturar` | `faturamento/faturar` | pmFaturamentoFaturar |
| `ajax_parcial_criar/restante/baixar` | `faturamento/parcial_*` | pmFaturamentoFaturar |

## Regras

- Faturável: venda/OS não faturada, não cancelada e com valor; pedido
  de cliente/troca aberto/aprovado (ou importado com destino) sem
  `faturado_em`; registro com plano parcial ativo sai da lista.
- Total: `vendas|os/{id}/faturar` nativo via Painel; pedido pela
  conversão única existente. Parcial: lançamentos `POST lancamentos`
  (adiantamento baixado + parcelas pendentes), espelho em
  `app_faturamento_planos/parcelas`, status calculado do espelho
  sincronizado com a base.
- Idempotência: uuid do lote/plano, lock por registro, estado na base
  manda, resultado item a item; repetir só gera o que faltou.

## v1.1.0 — holerites e terceirizados (financeiro/admin)

- Permissão `pmFaturamentoFinanceiro` (ou `cSistema`): páginas
  `faturamento/holerites|terceirizados` e ajax correspondentes.
- Funcionário: cadastro simples do módulo (`usuarios_id` opcional,
  sem duplicar usuário). Holerite por competência com
  proventos/descontos, líquido, conta a pagar idempotente,
  imprimir/PDF, financeiro retomável e cancelamento auditado.
- Terceirizado: cadastro simples e pagamento com serviço/período/
  valor, conta a pagar c/ observações completas, idempotente,
  histórico e financeiro retomável.
- Relatórios incluem holerites e terceirizados.

## Essenciais 2026-12-12 (sem subir versão)

- Permissões por ação conferidas no backend do Painel:
  `pmFaturamentoBaixar` (baixar parcela), `pmFaturamentoCobrar`,
  `pmFaturamentoEstornar` (desfazer lote, cancelar plano, estornar
  baixa, cancelar vale/terceirizado) e `pmFaturamentoExportar`,
  além das existentes (ver/faturar/relatórios/financeiro). Quem só
  tinha `pmFaturamentoFaturar` não baixa mais parcela até ganhar a
  permissão nova (semeada p/ admin/caixa no deploy).
- Estorno guiado e retomável: desfazer lote exclui os lançamentos
  gerados, estorna uso de crediário e limpa o faturado do pedido;
  cancelar plano bloqueia se já há parcela paga (estorne a baixa
  antes). Repetir não duplica; histórico fica (desfeito/cancelado).
- Cobrança: vencidos/a vencer com multa % + juros %/mês pró-rata
  (config), promessa de pagamento e link `wa.me` pronto — nenhum
  envio automático. Pix da config entra na mensagem e no recibo.
- Conta destino/categoria: a base não tem esses campos no
  lançamento; ficam gravados no módulo e nas observações do
  lançamento. Exportação CSV (BOM/`;`) e XLS por período.
- Vale/adiantamento gera conta a pagar e desconta no holerite da
  competência; holerite de férias/13º calcula o provento quando os
  itens vêm vazios; itens recorrentes entram no mensal.
