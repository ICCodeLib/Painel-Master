# Pagamentos do site (carrinho) — Painel Master 1.10.8m

Pix, cartão, boleto e link de pagamento usados por site, Painel e
MapOS, com o gateway configurado **uma vez** na base vinculada:
Extras → Config. do Painel → Integrações Externas → **Pagamentos do
site** (Mercado Pago ou Asaas; segredos mascarados e cifrados, só
admin). Cartão só no checkout hospedado do gateway — nenhum dado de
cartão passa ou fica gravado no Painel/site.

## Contrato site → Painel (autenticado pelo token do vínculo)

```
POST {painel}/index.php?api=site&route=pagamento_criar
X-Painel-Token: <token do vínculo>
{ "chave_idempotencia": "<uuid do pedido>", "numero": "FD-...",
  "valor_centavos": 14990, "forma": "pix|cartao|boleto|link",
  "cliente": {"nome": "...", "email": "...", "documento": "..."} }
→ { "ok": true, "data": { "pagamento": { "id": 1, "status": "pendente",
    "pix_copia_cola": "...", "pix_qr_base64": "...",
    "link_pagamento": "https://...", "boleto_url": "...",
    "boleto_linha_digitavel": "...", "vencimento_em": "..." } } }
```

Repetir com a mesma chave devolve a mesma cobrança (idempotente).
Reserva/polling: `GET ...&route=pagamento_status&chave_idempotencia=`
(confirma no provedor e retoma a baixa sem duplicar).

## Confirmação (webhook pelo Painel)

Gateway → `POST {painel}/index.php?api=modulos&route=integracoes/pagamentos/webhook&provedor=mercadopago|asaas&instalacao=<id da base>`
(assinatura/token validados; status sempre reconfirmado no provedor;
valor divergente nunca marca pago). Ao pagar, o Painel:

1. garante o pedido nos **Pedidos do MapOS** vinculado
   (`chave_idempotencia`, fila offline do site retomada);
2. gera **lançamento receita pago** no financeiro da base e marca o
   pedido faturado — repetir webhook não duplica;
3. empurra o status ao site:
   `POST {site}/api/painel.php?acao=pagamento_status`
   `{chave_idempotencia, numero, pagamento_id, txid, status,
   pago_em, valor_centavos, forma, provedor}` — o site atualiza o
   pedido e responde `{ok:true}` (idempotente por chave+status).

Sem gateway configurado/ativo, `pagamento_criar` recusa com erro
curto e o pedido segue na fila normal (pagamento manual/WhatsApp).

## Campanhas promocionais no site

Campanha se faz no módulo **TV Corporativa** marcando "Mostrar
também no site", com produto, de/por, cupom, banner e link no
formulário; vigência da campanha manda. Sem preço gravado, usa o
preço promocional vigente de Preços e Estoque ou o preço do produto.
O site público recebe em `campanhas[]` (`promocao{...}`,
`preco_de/por_centavos`, `desconto_pct`, `cupom`, `banner`, `link`)
e a seção Promoções mostra de/por, selo de desconto e cupom.
