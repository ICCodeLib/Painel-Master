# Compras — backend (rotas `compras/*`, Core 1.0.1)

Módulo `mapos-compras` v1.0.0. Separa dos Pedidos o processo de
compras e a troca/devolução ao fornecedor. Dados próprios em
`app_compras_*` (banco da base, só pelo Painel); fornecedor, produto,
estoque e lançamentos pela APIv2 via Painel. Padrão financeiro:
`docs/PADRAO-FINANCEIRO-MODULOS.md`.

## Rotas (API de módulos, chave do módulo Compras)

| Rota | Método | O que faz |
|---|---|---|
| `compras/listar` | GET | **Resumido**: últimos registros (fornecedor, número, data, total, status). `busca`, `status`, `limite` |
| `compras/detalhe?id=` | GET | Completo: itens, financeiro sincronizado, histórico |
| `compras/nfe_previa` | POST | Prévia de XML (`xml_base64`, `xml_texto` colado ou `chave_acesso`): NF-e/NFC-e/CT-e/genérico, sugestões de vínculo, `ja_importada`, crédito disponível |
| `compras/texto_previa` | POST | Extrai itens de texto de comprovante/OCR p/ prévia editável |
| `compras/confirmar` | POST | Confirma NF-e (re-lê XML no Painel): fornecedor + item a item, estoque, crédito, conta a pagar |
| `compras/manual` | POST | Compra manual/texto com `uuid` idempotente |
| `compras/aplicar_estoque` | POST | Retoma entrada de estoque pendente sem duplicar |
| `compras/financeiro_gerar` | POST | (Re)gera conta a pagar se pendente/desligada |
| `compras/financeiro` | GET | Contas a pagar/receber do módulo + totais por status |
| `compras/creditos` | GET | Créditos de fornecedor (saldo/status) |
| `compras/fornecedores?busca=` | GET | Busca fornecedor/cliente na base |
| `compras/produtos?busca=` | GET | Busca produto na base |
| `compras/fornecedor_cadastrar` / `compras/produto_cadastrar` | POST | Cadastro rápido via APIv2 |
| `compras/devolucoes/listar` / `detalhe` | GET | Resumo / detalhe com itens, financeiro, crédito, histórico |
| `compras/devolucoes/criar` | POST | Troca/devolução aberta (uuid idempotente) |
| `compras/devolucoes/confirmar` | POST | Baixa estoque + crédito/abatimento/conta a receber (uma vez) |
| `compras/devolucoes/cancelar` | POST | Só antes de confirmar |
| `compras/relatorios?inicio&fim` | GET | Por fornecedor/dia/status, top produtos, devoluções, financeiro, vencendo, créditos |
| `compras/config` | GET | Configurações efetivas da central |

## Confirmação (`compras/confirmar` / `compras/manual`)

Corpo: `xml_base64`|`xml_texto` (NF-e) ou itens manuais + `uuid`;
`fornecedor_acao` (`existente`|`cadastrar`|`sem_fornecedor`) +
`fornecedor_id`/`fornecedor{nome,documento,...}`; `itens[]` na ordem
da nota com `{indice, acao: vincular|cadastrar|ignorar, produto_id,
produto{descricao,preco_venda,unidade,ean}, quantidade?,
valor_unitario?}` (editáveis na prévia); `financeiro{gerar, parcelas,
vencimento|vencimento_dias, forma_pagamento, entrada, pago_avista,
usar_credito}`; `observacoes`.

- Idempotente por chave da NF-e (UNIQUE) ou uuid; repetir devolve a
  compra existente com `ja_importada: true`, sem duplicar estoque/
  conta. Lock por nota/uuid contra confirmação simultânea.
- Vínculos lembrados em `app_compras_vinculos` (fornecedor por
  documento; produto por EAN ou código+fornecedor).
- Estoque inteiro na base: quantidade fracionada arredonda com aviso.
- Conta a pagar: lançamento `despesa` com parcelas nativas; crédito
  abatido (FIFO) reduz o valor; líquido zero não gera lançamento.
- Falha parcial: status `pendente_estoque`/`financeiro_status:
  pendente`, retomável pelas rotas próprias.

## Parsers

- `nfeParseXml` (existente): NF-e/NFC-e estrito, XXE desligado.
- `comprasParseXml`: tenta o estrito; CT-e (`infCte`, componentes como
  itens) e genérico (nós `item`/`produto`/`det`, campos variados).
- `comprasParseTextoComprovante`: linhas "2 x DESC valor",
  "DESC qtd unit total", "DESC valor"; ignora total/troco/pagamento,
  devolve total declarado e avisos de divergência. Só prévia: gravar
  exige confirmação manual com vínculo item a item.

## Configuração (central)

`gerar_conta_pagar`, `parcelas_padrao`, `vencimento_dias`,
`forma_pagamento_padrao`, `atualizar_custo`, `margem_venda_pct`,
`exigir_fornecedor`, `limite_lista`, `relatorios_ativos`.
