# QR code da OS e do pedido — importar no PDV (v1.6.36)

O PDV importa uma OS pelo QR code **antes** de a geração do QR existir:
quando o QR for gerado (impressão/etiqueta da OS), ele só precisa seguir
este formato. A leitura no caixa (v1.6.39, sem botões de importar na
tela) é bipando/digitando o conteúdo na **pesquisa de produtos** +
Enter, ou pelo modal de importação (**F3**), onde também há **câmera**
do dispositivo (quando o aparelho/navegador tem `BarcodeDetector`),
leitor de código e digitar/colar. Na pesquisa, `OS 123`/`PEDIDO 45`
também importam; código de produto/EAN continua adicionando produto.
A prévia e a importação são as mesmas da busca de OS (itens/valores/
cliente para a grade, origem OS); com a prévia pronta, o foco vai ao
botão de confirmar (Enter importa, sem mouse).

## Formato oficial (geração futura)

```
PMOS1:os=<número da OS>;base=<identificador da base>
```

Exemplo: `PMOS1:os=1234;base=seu-sistema.exemplo.com.br`

- `os`: número/id da OS na base (inteiro, obrigatório).
- `base`: identificador da base de origem — host da URL da base
  (preferido), nome da instalação no Painel ou id da instalação.
  Opcional no conteúdo, mas **recomendado**: com ele, o Painel recusa
  QR de outra base com mensagem clara em vez de importar a OS errada.
- **Sem dados sensíveis**: nada de cliente, valores, token ou senha no
  QR — só o número da OS e a base. Quem busca os dados é o Painel,
  com a chave do módulo e a credencial da instalação (o QR sozinho
  não dá acesso a nada; a tela do caixa exige login e permissão).

## Formatos também aceitos na leitura

- JSON: `{"pm":"os","v":1,"os_id":1234,"base":"seu-sistema.exemplo.com.br"}`
- URL com `/os/<número>` ou `?os_id=<número>` (o host vira a base).
- Número puro da OS (leitor/digitação manual).

## Validação (Painel, `pdv/importar_os` com `qr`)

Formato inválido → 422 `QR_OS_INVALIDO`; base divergente → 422
`QR_OS_OUTRA_BASE`; OS faturada/encerrada → 409 como na busca.
A câmera exige HTTPS (ou localhost) e permissão do navegador; a tela
do caixa libera `camera=(self)` só nela. Sem câmera/`BarcodeDetector`,
o caminho é leitor de código ou digitar/colar.

## Etiqueta de pedido no PDV (v1.6.36)

`PMPEDIDO1:pedido=<id>;base=<base>` (etiqueta de pedido das Etiquetas
ou QR do documento impresso do pedido) lido em qualquer aba de
importar vira **venda do PDV** pela mesma prévia/conversão única da
busca de pedidos. QR de OS lido na aba de pedidos (e vice-versa)
também resolve. QR de lote do balanço (`PMLOTE1`) não entra no caixa:
a mensagem orienta usar o botão QR da barra de pesquisa do sistema.
Após o pagamento de uma OS importada por QR, a finalização fatura a
própria OS pelo processo do sistema (`os/{id}/faturar` via Painel:
lançamento financeiro + status de faturamento configurado na base).
