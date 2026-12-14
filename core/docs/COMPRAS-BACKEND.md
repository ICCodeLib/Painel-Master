# Compras — backend (rotas `compras/*`, Core 1.6.7m)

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
| `compras/foto_ia_previa` | POST | Foto da notinha (1–4 JPG/PNG/WebP ≤5 MB) -> IA server-side -> mesma prévia do XML + `pagamento` sugerido; foto guardada como anexo do `rascunho_uuid` |
| `compras/ia_testar` | POST | Testa chave+modelo da IA (só admin), sem enviar foto |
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

## Foto da notinha com IA (1.8.9m)

- Configuração na central (Extras → Configurações do Painel →
  Compras → IA (leitura da notinha)): `ia_ativa`, `ia_provedor`
  (Gemini primeiro, extensível em `comprasIaProvedores()`),
  `ia_modelo` (padrão `gemini-2.5-flash`) e `ia_chave_api` do tipo
  `secret` da central — cifrada com a `app_key`, mascarada em toda
  leitura/tela, auditoria só `[configurado]/[removido]`, só admin
  altera. Botão "Testar conexão da IA" na mesma seção
  (`centralActions` -> `compras/ajax_ia_testar`).
- `compras/foto_ia_previa` exige `pmComprasLancar`. O Painel chama
  o provedor server-side (chave só no cabeçalho `x-goog-api-key`,
  timeout 45 s, TLS verificado) pedindo JSON estruturado
  (`responseSchema`): fornecedor/documento, número, data, itens
  (descrição/código/EAN/unidade/qtd/unitário/total), total,
  desconto/frete, forma/vencimento/parcelas. Campo ilegível volta
  vazio/0 p/ preencher — nunca inventado. Soma dos itens × total
  da nota divergindo vira aviso na prévia.
- A resposta cai na **mesma prévia editável do XML** (vínculo de
  fornecedor/item lembrado — item também pela descrição do mesmo
  fornecedor —, crédito, conferir/editar). Nada importa direto:
  confirmar é `compras/manual` com `origem: foto_ia`, `uuid`
  idempotente, `numero/serie/data_compra/valor_total_nota/
  valor_desconto/valor_frete` editados na prévia e
  `rascunho_uuid` ligando a(s) foto(s) original(is) como anexo da
  compra. Mesma foto já confirmada avisa na prévia (hash do anexo).
- Erros curtos pt-BR com próximo passo: `IA_DESLIGADA`,
  `IA_SEM_CHAVE`, `IA_CHAVE_INVALIDA` (400/401/403/404 do
  provedor), `IA_LIMITE` (429), `IA_SEM_INTERNET`
  (transporte/timeout), `IA_ILEGIVEL` (sem itens), `IA_PROVEDOR`.
  Manual/XML continuam funcionando em todos.
- Uso em `ext_ia_uso` no banco do Painel (instalação, usuário,
  provedor, modelo, ação, ok/erro, nº de fotos — sem chave, sem
  imagem). A tela avisa que a foto é enviada ao provedor
  configurado; custo/limite são da conta do provedor do dono.
- Prova sem chave real: `tests/compras-ia.php` (mock do provedor
  -> prévia, erros, segredo, uso). Chamada real só com a chave do
  dono no servidor dele.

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
