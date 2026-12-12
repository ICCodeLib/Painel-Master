# Compras — fluxos, dados e tratativas

## Fluxos

1. **XML (upload ou colar texto)** → `compras/nfe_previa` lê no Painel
   (NF-e/NFC-e estrito; CT-e e genérico tolerante), sugere fornecedor
   (vínculo lembrado → documento) e produto por item (vínculo → EAN →
   código → descrição exata), avisa se a nota já foi importada e se há
   crédito do fornecedor. → prévia editável → `compras/confirmar`
   re-lê o XML no Painel (dado da nota não vem da tela).
2. **Texto de comprovante/OCR** → `compras/texto_previa` extrai itens
   (heurística por linha, total declarado p/ conferência) → prévia
   editável → confirma como compra manual com uuid.
3. **Manual** → prévia vazia editável → `compras/manual` (uuid).
4. **Confirmar**: resolve fornecedor (vincular/cadastrar/sem, conforme
   configuração), resolve cada item (vincular/cadastrar/ignorar),
   grava `app_compras` + `app_compras_itens`, abate crédito FIFO se
   marcado, entra no estoque item a item (flag por item), gera conta
   a pagar (lançamento despesa, parcelas/entrada/vencimento/forma ou
   pago à vista). Status: `confirmada` ou `pendente_estoque`;
   financeiro: `gerado`/`pendente`/`desligado`/`sem_lancamento`.
5. **Devolução**: `devolucoes/criar` (aberta, sem baixar) →
   `devolucoes/confirmar` baixa estoque (flag por item) e gera o
   destino uma vez: crédito/abatimento (`app_compras_creditos`) ou
   conta a receber (lançamento receita). `devolucoes/cancelar` só
   antes de confirmar.

## Tabelas (banco da base, só via Painel)

`app_compras`, `app_compras_itens`, `app_compras_vinculos`,
`app_compras_devolucoes`, `app_compras_devolucoes_itens`,
`app_compras_creditos`, `app_compras_creditos_usos`,
`app_compras_financeiro` (espelho dos lançamentos da base),
`app_compras_historico`. Prefixo configurável (`app_` padrão).

## Erros/tratativas

- XML inválido/XXE/maior que 2 MB: recusado com causa e próximo passo.
- Fornecedor já cadastrado com o documento: 409 orientando vincular.
- Estoque/financeiro falhou no meio: compra fica pendente, repetir
  retoma só o que falta (flags/linhas locais), sem duplicar.
- Quantidade fracionada: arredonda p/ o estoque inteiro com aviso.
- Sem OCR nativo: orienta colar o texto; nunca bloqueia o fluxo.

## Patches na base

Só `permissions_map.php` (rotas `Compras`, `pmCompras`/
`pmComprasAdmin` + `cSistema`), com backup pelo Painel; desativar
oculta, desinstalar remove. Nenhum arquivo nativo editado além disso.

## Essenciais 2026-12-12 (sem subir versão)

- Permissões por ação conferidas no backend do Painel (antes o
  backend não conferia): ver `pmCompras`, lançar
  `pmComprasLancar` (prévia/rascunho/anexo/cadastro rápido),
  confirmar `pmComprasConfirmar` (confirmar, estoque, financeiro,
  conferência, equipamentos), relatórios `pmComprasAdmin`,
  `pmComprasEstornar`, `pmComprasExportar`.
- Rascunho: payload da prévia + decisões, retomável na tela
  inicial; confirmar com `rascunho_uuid` vincula anexos e marca o
  rascunho confirmado. Anexos até 5 MB (XML/PDF/foto), idempotentes
  por conteúdo na compra.
- Conferência: `quantidade_recebida` por item; estoque entra pelo
  recebido e o valor da nota é mantido (divergência avisa). Depois
  de confirmar, ajustar o recebido aplica só o delta no estoque.
- Serializado: 1 Equipamento por serial/IMEI (empresa, em
  estoque, custo = unitário, vínculo com a compra), sem duplicar
  serial já existente.
- Estorno guiado: motivo obrigatório; conta já paga só exclui com
  confirmação; se algo falhar, a compra não conclui o estorno e a
  tela lista as pendências p/ repetir. Histórico preservado.
