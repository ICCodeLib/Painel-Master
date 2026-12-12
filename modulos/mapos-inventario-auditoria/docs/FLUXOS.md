# Fluxos — Inventário e Auditoria v1.0.4

## Estados do balanço

`contando` → (fechar contagem/verificação) → `aguardando_aprovacao`
→ [acima do limite: 1ª aprovação → `aguardando_segunda_aprovacao`
→ 2ª aprovação de outro admin] → `aprovado` → (aplicar) →
`aplicado` (ou `pendente_ajuste` se algum item for recusado pela
base, retomável). Saídas: `recusado` (admin, com motivo, só
aguardando aprovação), `cancelado` (admin ou criador, antes de
aprovar) e reabrir contagem (admin, só aguardando aprovação; anula
aprovações anteriores).

## Contagem

- **Livre**: `inventario/contar` com `codigo` (EAN exato, depois ID
  numérico) ou `produto_id`, `acao: somar|definir`, `quantidade`.
  Primeira contagem fotografa estoque/custo/venda do produto. EAN
  duplicado devolve `candidatos` para escolha. Não contado = fora.
- **Lista**: criação fotografa todos os produtos; contar preenche
  `quantidade_contada`; limpar volta a "não contado" (nunca apaga o
  item). Produto fora da fotografia é recusado com orientação.
- Correção: editar a quantidade na tabela (`definir`) ou limpar.
  Toda contagem grava quem contou e quando, por item.

## Verificação e limites

Fechar recalcula totais e congela os limites vigentes no balanço
(`limite_valor_usado`, `limite_qtd_usado`). Exige segunda aprovação
se `faltando+sobrando` (valor a custo) > limite de valor **ou**
(unidades) > limite de quantidade; limite 0 desliga aquele critério.
Modo lista com `exigir_contagem_completa` ligado não fecha com itens
sem contagem (informa quantos faltam).

## Aprovação e ajuste

- Aprovar/recusar/reabrir/aplicar/relatórios: `pmInventarioAdmin`
  reconferido pelo Painel no banco da base (id 1, grupo 1, cSistema
  ou o código), nunca pela flag do navegador.
- Segunda aprovação pelo mesmo admin da primeira é recusada (403).
- `inventario/aplicar` fora de `aprovado|pendente_ajuste` é recusado
  (409) sem tocar no estoque — inclusive em `contando` e
  `aguardando_*`.
- Aplicar: delta = contado − estoque fotografado, via APIv2
  `produtos/{id}/estoque`; grava antes/depois/delta/quem/quando por
  item; repetir não duplica (flag por item); recusa da base (estoque
  ficaria negativo, produto excluído) deixa o item pendente com o
  motivo e o balanço em `pendente_ajuste`.

## Dados

Tabelas `app_inventario_balancos`, `app_inventario_itens`,
`app_inventario_historico` (banco da base, só pelo Painel). Criação
idempotente por `uuid`. Contrato completo das rotas:
`docs/INVENTARIO-BACKEND.md` no Painel Master.

## Equipamentos, câmera e arquivo (v1.0.4)

- Escopo do balanço: `produtos`, `equipamentos` ou `ambos`. Produto
  por EAN/ID; equipamento por IMEI (só dígitos), nº de série ou ID.
  Equipamento é presença: sistema = 1, contado 1 (conferido) ou 0
  (não encontrado); bipar de novo avisa sem somar. Lista fotografa
  equipamentos fora de vendido/entregue/inativo. Aplicar registra a
  conferência na auditoria e não muda o status do equipamento.
- Câmera: botão na contagem, BarcodeDetector contínuo; tela libera
  `camera=(self)`. Sem detector/permissão: mensagem curta + campo.
- Exportar (`pmInventarioExportar`): CSV/XLS/PDF completo; TXT/EDI só
  contados (formato do coletor). Importar (`pmInventarioImportar`):
  prévia resolve linha a linha (ok/erro/ambígua/repetida somada,
  divergência vs. sistema) sem gravar; confirmar grava a contagem
  (idempotente por importação) e o fluxo fechar→aprovar→aplicar
  continua valendo p/ o estoque.
