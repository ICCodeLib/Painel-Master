# Inventário e Auditoria — backend (rotas `inventario/*`)

Módulo `mapos-inventario-auditoria` v1.0.4 (Core 1.6.19m). Contagem
física de **produtos** (EAN/ID) e **equipamentos** (IMEI/nº de
série/ID) — escopo `produtos|equipamentos|ambos` — em lista
fotografada ou livre (bipar, digitar ou câmera do celular),
verificação de divergências, ajuste só após aprovação de admin
(+ segunda aprovação de outro admin acima do limite), exportação
CSV/XLS/PDF/TXT/EDI, importação de contagem com prévia e auditoria
completa. Dados próprios em `app_inventario_*` (banco da base, só
pelo Painel); produtos/equipamentos lidos pelo Painel (leitura
controlada; equipamento = tabela nativa + `app_equipamentos_ext`
quando instalada); escrita de estoque sempre pela APIv2 via Painel
(`produtos/{id}/estoque`, delta).

## Rotas (API de módulos, chave do módulo Inventário e Auditoria)

| Rota | Método | O que faz |
|---|---|---|
| `inventario/listar` | GET | **Resumido**: últimos balanços (código, título, modo, status, contados, faltando/sobrando). `busca`, `status`, `limite`. Inclui `config` e `usuario{admin,pode_contar}` reconferidos na base |
| `inventario/detalhe?id=` | GET | Completo: itens com divergência, totais custo/venda, aprovações, histórico de auditoria |
| `inventario/produtos?busca=` | GET | Busca produto p/ contagem (EAN/ID exato ou nome/código parcial) |
| `inventario/criar` | POST | Novo balanço `modo: lista\|livre`, `titulo`, `uuid` idempotente. Lista fotografa todos os produtos |
| `inventario/contar` | POST | Registra contagem: `codigo` (EAN/ID) ou `produto_id`, `acao: somar\|definir`, `quantidade`. EAN duplicado devolve `candidatos` |
| `inventario/item_remover` | POST | Limpa a contagem do item (lista: volta a não contado; livre: remove) |
| `inventario/fechar_contagem` | POST | Verificação: divergências + limites congelados → `aguardando_aprovacao` |
| `inventario/reabrir` | POST | Admin: volta a `contando`, anula aprovações |
| `inventario/aprovar` | POST | Admin: 1ª aprovação (→ `aprovado` ou `aguardando_segunda_aprovacao`); 2ª exige outro admin |
| `inventario/recusar` | POST | Admin, `motivo` obrigatório → `recusado` (sem ajuste) |
| `inventario/cancelar` | POST | Admin ou criador, antes de aprovar → `cancelado` |
| `inventario/aplicar` | POST | Admin: aplica o ajuste aprovado, item a item, idempotente/retomável. **Sem aprovação: 409, estoque intacto** |
| `inventario/relatorios?inicio&fim` | GET | Admin: por status, aplicados (qtd/valor custo/venda), top divergentes, pendentes, auditoria |
| `inventario/exportar?id&formato` | GET | `pmInventarioExportar`: gera o arquivo (base64) — `csv`/`xls`/`pdf` completo; `txt`/`edi` só contados (formato do coletor) |
| `inventario/importar_previa` | POST | `pmInventarioImportar`: `balanco_id`, `nome_arquivo`, `conteudo_base64` (csv/txt/edi/xls/xlsx, máx. 2 MB/5000 linhas). Resolve linha a linha e devolve prévia de/para + divergências; **não grava contagem** |
| `inventario/importar_aplicar` | POST | `pmInventarioImportar`: `importacao_id`/`importacao_uuid` + `confirmar:true` grava a contagem da prévia (idempotente). Sem confirmar: 409, nada grava |
| `inventario/config` | GET | Configurações efetivas da central + usuário reconferido |

## Regras

- **Permissões reconferidas na base**: contar/criar/fechar exigem
  `pmInventario`; aprovar/recusar/reabrir/aplicar/relatórios exigem
  `pmInventarioAdmin`; exportar `pmInventarioExportar`; importar
  `pmInventarioImportar` (id 1, grupo 1 ou `cSistema` também
  passam). A flag `usuario_admin` do navegador nunca basta.
  `usuario{pode_exportar,pode_importar}` vem reconferido p/ a tela.
- **Equipamento é presença**: sistema = 1; contado 1 = conferido,
  0 = não encontrado; bipar de novo avisa sem somar. Lista fotografa
  equipamentos fora de `vendido/entregue/inativo`. Aplicar registra
  conferido/não encontrado na auditoria e **não** muda o status do
  equipamento sozinho. Código que casa com produto e equipamento
  (ou repetido) devolve `candidatos` mistos p/ escolha.
- **Câmera no celular**: botão sempre visível na contagem
  (BarcodeDetector contínuo: EAN/UPC/Code128/QR); a tela do detalhe
  libera `camera=(self)` na Permissions-Policy + `media-src blob:`
  na CSP (a base bloqueava a câmera e não havia botão — causa do
  "leitor não abriu"). Sem detector/permissão/HTTPS: mensagem curta
  e campo p/ digitar/bipar com leitor externo.
- **Importação**: prévia grava só o registro em
  `app_inventario_importacoes` (hash, linhas resolvidas, resumo) +
  auditoria; aplicar exige confirmação, balanço em contagem e só
  grava a contagem — fechar/aprovar/(2ª aprovação)/aplicar continuam
  valendo p/ o estoque. Linha repetida soma (produto) ou confere
  (equipamento); ambígua/erro/fora da lista fotografada não entra e
  aparece na prévia. Reaplicar a mesma importação não duplica.

## Formato do coletor (TXT) e EDI

Preparado p/ coletor Windows CE/APK externo gerar o arquivo fora do
sistema (app do coletor **não** faz parte desta entrega):

```text
# comentário (linha começando com # é ignorada)
7891234567890;3
356789012345678;1
```

Uma linha por item: `identificador;quantidade`, CRLF ou LF, UTF-8
ou ISO-8859-1. Identificador = EAN ou ID do produto, IMEI, nº de
série ou ID do equipamento. Quantidade inteira ≥ 0 (equipamento:
1 = conferido, 0 = não encontrado). Item repetido soma. CSV com
cabeçalho (`tipo;identificador;...;contado;...`, o exportado daqui)
e planilha XLS (SpreadsheetML exportado) / XLSX também importam,
mapeando as colunas pelo cabeçalho.

EDI é largura fixa, 79 colunas, só itens contados na exportação:
tipo `P`/`E` (1), identificador (20, espaços à direita), quantidade
(6, zeros à esquerda), descrição (40), sistema (6), divergência com
sinal (6). Na importação valem tipo/identificador/quantidade.
- **Segunda aprovação**: divergência total (faltando + sobrando)
  acima de `limite_valor_segunda_aprovacao` (R$ a custo, padrão 500)
  **ou** de `limite_qtd_segunda_aprovacao` (un., padrão 50) exige
  segunda aprovação de **outro** admin; limite 0 desliga o critério.
  Limites vigentes são congelados no balanço ao fechar a contagem.
- **Fotografia**: modo lista fotografa estoque/custo/venda de todos
  os produtos na criação; modo livre, na primeira contagem do item.
  O ajuste é o **delta** (contado − fotografado) sobre o estoque
  atual, preservando movimentos durante a contagem; estoque nunca
  fica negativo (recusa da APIv2 deixa item pendente com motivo,
  balanço em `pendente_ajuste`, reaplicável sem duplicar).
- **Contagem completa** (config, padrão ligada): lista não fecha com
  itens sem contagem; desligada, não contados ficam fora do ajuste.
- **Auditoria**: `app_inventario_historico` (criado, item removido,
  contagem fechada, reaberta, aprovação 1/2, recusado, cancelado,
  ajuste parcial/aplicado) + campos de quem/quando no balanço e
  antes/depois/delta por item.
- Configurações na central: limites da segunda aprovação,
  `exigir_contagem_completa`, `limite_lista`, `relatorios_ativos`.
  Relatório declarado no manifesto (`inventario/relatorios`).
