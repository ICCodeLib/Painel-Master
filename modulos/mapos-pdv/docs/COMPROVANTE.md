# Comprovante do PDV — layout de impressão editável (v1.6.6)

Editor em **Extras → Configurações do Painel → PDV → Comprovante**
(desde a v1.6.10; antes na Retaguarda), com **prévia ao vivo** em formato de
bobina (venda de exemplo realista: itens com código, desconto,
Pix + dinheiro, troco, cliente, operador, caixa/terminal, venda/OS).
A prévia usa **o mesmo renderizador** (`htmlComprovante` em
`assets/js/pm_pdv.js`) da impressão real do caixa e da reimpressão —
o que se vê no exemplo é o que sai no papel, com os dados da venda.

## O que dá para editar

- **Empresa**: nome, CNPJ/documento, endereço (várias linhas),
  telefone, **logo por URL** (http(s) ou caminho da própria base;
  outra origem/esquema é recusado na tela e no Painel).
- **Cabeçalho livre** (linhas extras) e **título** do comprovante
  (vazio = `COMPROVANTE DE VENDA`).
- **Campos exibidos** (liga/desliga): cliente (nome + documento
  quando houver), operador, caixa/terminal, data/hora, nº da
  venda/OS/pedido, código do item, descontos (item e total), formas
  de pagamento (com recebido em dinheiro), troco.
- **Rodapé**: mensagem livre (várias linhas; vazio =
  “Obrigado pela preferência!”).
- **Papel**: largura **58 ou 80 mm**; **fonte** compacto/normal/
  grande; **vias**: 1 ou 2 (a segunda sai com linha de corte e
  “2ª via — cópia”, na mesma impressão).
- **QR da venda/OS** (opcional, desligado por padrão) e **chave Pix**
  impressa em texto (opcional; pagamento manual, sem QR dinâmico).

Texto livre é sempre impresso **como texto** (escape de HTML na tela
e limites de tamanho no Painel) — marcação digitada nunca é
interpretada no cupom.

## QR: formato e limites

- OS de origem: `PMOS1:os=<número>;base=<host da base>` — o mesmo
  formato oficial de leitura do caixa ([`QR-OS.md`](QR-OS.md)).
- Venda sem OS: `PMVENDA1:venda=<nº na base>;base=<host da base>`.
- Sem número de venda/OS (ex.: venda offline ainda não sincronizada),
  **não sai QR** — nunca inventa dado. Offline continua marcado
  “OFFLINE — aguardando sincronização” com o código local.
- O PNG é gerado **na base** (`pdv/ajax_qr_comprovante`,
  `mpdf/qrcode`, mesmo padrão da TV Corporativa), só para esses
  formatos com o host da própria base — não é gerador genérico.
  Sem a biblioteca ou com falha, o comprovante sai com o **código em
  texto** e a impressão nunca trava.

## Onde salva (central + legado sincronizados)

As chaves `comprovante_*` são declaradas no `configSchema` do
manifesto (seção **Comprovante**, com `centralPreview` p/ a prévia)
e são editadas em **Extras → Configurações do Painel → PDV →
Comprovante**. Salvar na central grava nos dois lugares:
valores da central no Painel e sincronização legada para
`app_pdv_config` (`moduleConfigLegacyMap()`), que é o que o caixa lê
via Painel (`pdv/estado`). Padrões = cupom anterior à v1.6.6 (tudo
visível, QR/chave Pix desligados, 80 mm, fonte normal, 1 via):
quem não mexer não vê mudança, além de caixa/terminal e código do
item passarem a sair quando o dado existe.

Reimpressão fiel: o código do item (`app_pdv_venda_itens.codigo`) e o
nome do cliente (`app_pdv_vendas.cliente_nome`) passaram a ser
gravados na venda; operador/caixa/terminal vêm dos cadastros do PDV.
Vendas antigas reimprimem sem código/nome se o dado não existia.

## Impressão

Continua sendo **impressão do navegador** (sem driver ESC/POS):
impressora padrão e **impressão silenciosa** pelo lançador
(`--kiosk-printing`) seguem como antes — o layout só muda o HTML do
cupom. Com QR ligado, o caixa busca o PNG antes de chamar a
impressão; no navegador comum a janela de impressão pode aparecer
(limite do navegador). Impressora física não é testada pelo projeto:
confira largura/fonte na sua bobina com uma venda de teste.
