# Compras — v1.0.1

Processo de compras **separado dos Pedidos**, via Painel Master
(Core 1.0.1 ou superior). Autor: Edgar Meireles · Licença MIT.

## O que faz

- **Importar XML**: upload do arquivo **ou colar o XML em texto**.
  Layouts: NF-e, NFC-e (parser estrito, XXE desligado), CT-e
  (componentes da prestação como itens) e XML genérico de fornecedor
  (itens `produto`/`item` com descrição, quantidade e valores em nomes
  variados). Só a chave de acesso valida o dígito e pré-preenche —
  baixar XML da SEFAZ exige certificado/manifesto e não é prometido.
- **Texto de comprovante/foto**: cole o texto/OCR; foto usa OCR nativo
  do navegador quando houver (`TextDetector`), sem biblioteca externa
  (CSP da base). Sem OCR, cola-se o texto — nunca quebra. Itens,
  quantidades e valores são extraídos para **prévia editável**.
- **Compra manual** sem nota (fornecedor + itens).
- **De/para item a item**: fornecedor (vincular existente buscando na
  base ou cadastrar) e **cada item** (vincular produto existente,
  cadastrar novo ou ignorar). Vínculos são lembrados
  (`app_compras_vinculos`): próxima nota do mesmo fornecedor já sugere.
- **Confirmar** dá **entrada no estoque** (APIv2 via Painel), atualiza
  o custo do produto vinculado (configurável), abate **crédito do
  fornecedor** se marcado e gera **conta a pagar** (parcelas,
  vencimento, forma, pago à vista) como lançamento de despesa na base.
- **Idempotência**: mesma NF-e (chave) ou mesmo uuid manual não
  duplica compra, estoque nem conta a pagar. Falha parcial fica
  pendente e é retomável sem duplicar.
- **Troca/devolução ao fornecedor** (saiu dos Pedidos): nasce aberta,
  confirmar **baixa o estoque** e gera **crédito** p/ compra futura,
  **abatimento** na próxima compra ou **conta a receber** do
  fornecedor, com status e histórico.
- **Lista resumida**: só últimos registros (fornecedor, número, data,
  total, status); detalhe completo só ao abrir um registro.
- **Relatórios** (tela própria + área central): compras por
  fornecedor/período, devoluções, contas a pagar/receber, vencimentos
  e créditos disponíveis. Configurações em Extras → Configurações do
  Painel (`configSchema`).

## Arquitetura

Tela é só apresentação: chama `index.php?api=modulos&route=compras/...`
do Painel com a chave da instalação
(`application/cache/pm_mapos-compras_painel.json`). Dados próprios em
`app_compras_*` (só o Painel acessa); fornecedor, produto, estoque e
lançamentos pela APIv2 da base, sempre via Painel. Contrato completo:
`docs/COMPRAS-BACKEND.md` do Core e `docs/FLUXOS.md` deste módulo.
Padrão financeiro p/ todos os módulos:
`docs/PADRAO-FINANCEIRO-MODULOS.md` do Core.

## Limites honestos

- Estoque da base é inteiro: quantidade fracionada da nota arredonda
  na entrada (aviso na prévia/confirmação; original gravado).
- Compra confirmada se desfaz pelo estorno guiado no detalhe
  (estoque/financeiro/crédito/equipamentos); devolução ao
  fornecedor continua sendo o fluxo de troca/crédito.
- CT-e/genérico: heurística de leitura — confira a prévia editável.

## Instalação

Importe o ZIP pelo Painel Master e instale na base pelo modal
(backup prévio, menu Extras → Compras, permissões `pmCompras` /
`pmComprasAdmin`). Requer Painel 1.0.1+ (rotas `compras/*`).

## Essenciais 2026-12-12 (v1.0.1)

Rascunho retomável, anexos (XML guardado ao confirmar),
conferência recebido × nota, item serializado gerando
Equipamento, estorno guiado de compra confirmada, exportar
CSV/XLS e permissões por ação (`pmComprasLancar/Confirmar/
Estornar/Exportar`). Detalhe em `docs/FLUXOS.md`.
