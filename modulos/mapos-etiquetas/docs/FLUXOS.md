# Fluxos — Gerenciador de Impressões v2.1.0

## Gerenciador (tela própria)

Extras → **Impressões → Gerenciador de Impressões** (também aba em
Extras → Config. do Painel; `pmEtiquetasAdmin`) e **Imprimir
avulso** (lote p/ remarcação, `pmEtiquetas`: buscar/bipar, lista
com quantidades, conferir app/impressora do terminal antes de
imprimir): aba **Etiquetas** (situação +
modelo em lista suspensa e **editor visual**: arrastar/redimensionar
campo, código, texto e imagem no palco na proporção real — o palco é
a prévia; layout em % salvo no modelo e impressão fiel às posições),
 **Impressora padrão** (por tipo/situação incl. PDV, com
ícone configurável; prévia do botão da OS), **Impressoras** (perfis
Argox 80/genérica 58/Epson T20X 80, 2/3 colunas, posição X/Y, nome no
Windows) e **Servidor e log** (baixar ZIP com exemplo, gerar token,
log web + sincronizado do Windows, com filtro por status/terminal, resumo por terminal e reimprimir por linha — `pmEtiquetasLog`). Etiquetas pré-definidas: OS com
QR, produto, lote do balanço, troca/devolução, pedido, equipamento.
Rota reutilizável aceita `tipo=produto|os|pedido|troca|lote|equipamento`.
Contrato do backend: `docs/IMPRESSOES-BACKEND.md` do Core.

## Onde fica cada coisa

| O quê | Onde |
|---|---|
| Editar etiqueta (editor visual: posições, texto, imagem) | Extras → Config. do Painel → **Gerenciador de Impressões** → aba Etiquetas |
| Editar modelos (campos, tamanho, fonte, código, padrão) | Extras → Configurações do Painel → Etiquetas → **Modelos de etiquetas** (editor com prévia; salvar aqui preserva o layout) |
| Quando usar (botões e situação padrão por contexto) | Extras → Configurações do Painel → Etiquetas → **Quando usar** |
| Formato/cópias padrão | Seção **Modelos de etiquetas** da central |
| Imprimir produto/preço, código, prateleira | Lista de **Produtos** → ícone na linha → modal |
| Imprimir OS (automático) | Ficha da OS: nativos intactos + 1 botão só-ícones (escolha/ordem na central → **Botão da OS**) |
| Imprimir do inventário | Rota reutilizável abaixo (o módulo de inventário chama) |
| Relatórios | Área central de Relatórios (ou rota `etiquetas/relatorios`) |

Não há item nem grupo de Etiquetas/Gerenciador no menu Extras
(`"extraMenu": false`; atualizar remove o grupo "Configurações"
de versões anteriores); `etiquetas` redireciona para o Gerenciador. Permissões: `pmEtiquetas` imprime dos contextos;
`pmEtiquetasAdmin` edita modelos e vê relatórios.

## Rota reutilizável de impressão (inventário e outros contextos)

Página standalone de impressão (folha A4 ou rolo), já com os dados
resolvidos pelo Painel e o modelo padrão da situação:

```
GET  etiquetas/imprimir?tipo=produto&ids=1,2,3&situacao=prateleira
     [&modelo_id=N][&copias=N][&formato=folha|rolo][&origem=inventario]
POST etiquetas/imprimir   (form, target _blank)
     payload={"situacao":"prateleira","modelo_id":null,"formato":"folha",
              "origem":"inventario",
              "itens":[{"tipo":"produto","id":1,"quantidade":2}]}
```

Situações: `produto_preco`, `codigo_barras`, `prateleira` (produto);
`os_equipamento`, `envio_retirada` (OS). Respeitar
`botoes_inventario`/`situacao_inventario` da configuração
(`etiquetas/ajax_config` devolve config + modelos + catálogo para
quem tem `pmEtiquetas`). Lote: até 100 itens diferentes e 500
etiquetas; item não encontrado sai do lote com aviso na página.

## Código na etiqueta

- Produto: EAN válido (13/8/12 dígitos com dígito verificador) sai
  como EAN-13/EAN-8/UPC-A; outro código do cadastro sai como código
  individual em Code 128; **sem código no cadastro, sai o ID do
  produto** em Code 128, com aviso. A fonte do código é do modelo
  (`auto`/`ean`/`individual`/`id`).
- OS: barras = número da OS (Code 128, texto "OS #N"); QR =
  `PMOS1:os=<id>` (formato que o PDV já lê para importar a OS).
- Desenho na base com `mpdf/mpdf` (Barcode) e `mpdf/qrcode`, sem
  CDN. Sem biblioteca: EAN é desenhado pelo próprio módulo;
  Code 128/QR degradam para código em texto com aviso.

## Dados

Só pelo Painel (`etiquetas/*`): modelos em `app_etiquetas_modelos`
(um padrão por situação; excluir o último faz o padrão semeado
voltar), histórico em `app_etiquetas_impressoes`, produto/OS/cliente
pela APIv2 da base. Contrato: `docs/ETIQUETAS-BACKEND.md` do Core.

## QR nos fluxos (v2.0.0)

- **Botão QR na barra de pesquisa** (todas as telas; desligável em
  Configurações → Etiquetas → Quando usar): lê a etiqueta da OS e abre
  direto `os/visualizar/<id>`; a do pedido abre
  `pedidos/aba/pedidos?pedido=<id>`; a do lote do balanço abre
  `inventario/detalhe/<id>`. Câmera quando o navegador permite na tela;
  senão leitor em tela cheia (`etiquetas/leitor_qr`, câmera liberada só
  nela), leitor de código ou digitar/colar (número puro = OS).
  Formatos: `PMOS1:os=<id>`, `PMPEDIDO1:pedido=<id>`,
  `PMLOTE1:lote=<id>` (+ `;base=` opcional). Resolução pelo Painel
  (`etiquetas/qr`).
- **Etiqueta de pedido no PDV** vira venda do caixa (conversão única);
  etiqueta de OS entra com valores e, após o pagamento, fatura a
  própria OS pelo processo do sistema.
- **Modal de etiqueta de produto** (ícone na linha da lista de
  produtos): produto + quantidade + impressora selecionada.
- **Botão da OS (v2.0.4)**: nativos Imprimir/Cupom intactos + 1
  botão sem texto, só os ícones das impressões automáticas da
  central (`os_automatica_*` + `os_automatica_ordem`); clique
  dispara todas na ordem (rotas nativas A4/térmica +
  `etiquetas/imprimir` com modelo/impressora padrão e cópias),
  falha de uma não impede as demais. Lista de OS sem bloco.
- Etiqueta de pedido: `etiquetas/imprimir?tipo=pedido&ids=N&situacao=pedido`;
  do lote: `?tipo=lote&ids=N&situacao=lote_balanco` (botão no detalhe
  do balanço do Inventário).
