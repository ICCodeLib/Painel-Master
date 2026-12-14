# Etiquetas Personalizadas — backend `etiquetas/*`

Módulo `mapos-etiquetas` v1.0.0. **Sem item no menu Extras e sem tela
própria solta** (decisão do Edgar): modelos e "quando usar" vivem em
Extras → Configurações do Painel → Etiquetas (`configSchema` +
editor `centralPreview` + `centralActions` do manifesto); a impressão
é acionada dos contextos — lista de produtos, lista/ficha da OS
(patches leves do módulo) e, pela rota reutilizável
`etiquetas/imprimir`, do inventário e de outros contextos. A rota
`etiquetas` do módulo só redireciona para a central.

## Tabelas (base, prefixo `app_` configurável)

- `app_etiquetas_modelos` — modelo por situação (`produto_preco`,
  `codigo_barras`, `os_equipamento`, `prateleira`, `envio_retirada`):
  nome, largura/altura mm, fonte/tamanho, `codigo_tipo`
  (barras|qr|ambos|nenhum), `codigo_fonte` (auto|ean|individual|id),
  `mostrar_codigo_texto`, `campos_json` (campos do sistema na ordem),
  `texto_livre`, `padrao` (um por situação). Um modelo padrão é
  semeado por situação quando ela não tem nenhum — excluir o último
  faz o padrão voltar.
- `app_etiquetas_impressoes` — histórico de cada lote gerado
  (situação, modelo, origem, quantidade, itens resumidos, usuário),
  base dos relatórios.

## Rotas (chave do módulo; slug conferido)

| Rota | Método | O quê |
|---|---|---|
| `etiquetas/config` | GET | Config efetiva + catálogo (situações/campos/fontes) + modelos — contextos e editor |
| `etiquetas/modelos` | GET | Modelos + catálogo + config (editor e `items` das ações da central) |
| `etiquetas/modelos/salvar` | POST | Criar/editar modelo (só `usuario_admin`); `padrao` exclusivo por situação |
| `etiquetas/modelos/excluir` | POST | Excluir modelo (só admin); padrão é reposto |
| `etiquetas/modelos/padrao` | POST | Definir padrão da situação (só admin) |
| `etiquetas/produtos` | GET | Buscar produtos (`busca`) via APIv2 |
| `etiquetas/os` | GET | Buscar OS (`busca`; número = exata) via APIv2 |
| `etiquetas/gerar` | POST | Resolver o lote: `{situacao, modelo_id?|modelo?, origem?, itens:[{tipo:produto\|os\|manual,id,quantidade,campos?}], registrar?}` → modelo + etiquetas (campos formatados + código) + avisos; registra a impressão salvo `registrar:false` |
| `etiquetas/relatorios` | GET | Totais/por situação/por modelo/por origem/últimas (`inicio`/`fim`) — fonte do relatório declarado |

Limites do lote: 100 itens diferentes, 500 etiquetas. Item não
encontrado sai do lote com aviso (nunca em silêncio); lote vazio é
erro com o motivo.

## Código do produto e da OS

Produto: vale o `codigo_barras` do cadastro — EAN válido
(13/8/12 dígitos, dígito verificador conferido) sai como
`ean13`/`ean8`/`upca`; outro valor sai como código **individual** em
Code 128; **sem código no cadastro, sai o ID do produto** (Code 128,
`origem:"id"`, com aviso no lote). `codigo_fonte` do modelo:
`auto` (regra acima), `ean` (só EAN, senão ID), `individual`
(código do cadastro, senão ID), `id` (sempre o ID).

OS: barras = número da OS em Code 128 (texto `OS #N`); QR =
`PMOS1:os=<id>` (formato que o PDV já lê para importar a OS).

O desenho (SVG de barras / PNG de QR) é apresentação na base, com as
bibliotecas que ela já tem (`mpdf/mpdf` Barcode + `mpdf/qrcode`,
padrão do comprovante do PDV) — sem CDN (CSP). Sem biblioteca, EAN é
desenhado pelo módulo e Code 128/QR degradam para código em texto.

## Configuração (central)

Seções **Modelos de etiquetas** (editor + formato/cópias padrão),
**Quando usar** (`botoes_produtos|os|inventario`,
`situacao_produtos|os|inventario`) e **Relatórios**
(`relatorios_ativos`). O editor é `centralPreview` (asset do módulo
na seção, prévia com o mesmo desenho da impressão); as
`centralActions` (criar/tornar padrão/excluir) editam sem JS.
Observação: o contrato `centralPreview` carrega o asset de
`assets/js/` da base — onde a hospedagem não serve `assets/`, o
editor não abre e valem as ações (melhoria futura no Core: aceitar a
rota `asset_js` do módulo também na prévia da central).

## Impressão reutilizável (inventário)

Na base: `GET etiquetas/imprimir?tipo=produto&ids=1,2&situacao=prateleira[&modelo_id][&copias][&formato=folha|rolo][&origem=inventario]`
ou POST `payload` JSON com itens/quantidades. Quem chama respeita
`botoes_inventario`/`situacao_inventario` (via `etiquetas/ajax_config`
no controller do módulo, permissão `pmEtiquetas`).

## QR nos fluxos + impressora selecionada (Core 1.6.9m, Etiquetas v2.0.0)

- Parser único `pmQrParse()`/`pmQrRota()`: `PMOS1:os=<id>`,
  `PMPEDIDO1:pedido=<id>`, `PMLOTE1:lote=<id>` (alias `balanco=`),
  `PMVENDA1:venda=<id>`, todos com `;base=` opcional, JSON
  `{"pm":"os|pedido|lote|venda",...}`, URL da base e número puro (= OS).
  Sem dado sensível; base divergente é recusada (`QR_OUTRA_BASE`).
- `POST etiquetas/qr` `{qr}` → `{tipo,id,rota,rotulo}`: OS →
  `os/visualizar/<id>`, pedido → `pedidos/aba/pedidos?pedido=<id>`,
  lote → `inventario/detalhe/<id>`, venda → `vendas/visualizar/<id>`.
  É a rota do botão QR da barra de pesquisa e do leitor em tela cheia.
- `etiquetas/gerar` aceita itens `tipo: pedido|lote` (situações
  `pedido`/`lote_balanco`): lê `app_pedidos`/`app_inventario_balancos`
  pelo Painel (tabela ausente = aviso e item fora do lote) e gera QR
  `PMPEDIDO1`/`PMLOTE1`. Rota reutilizável:
  `etiquetas/imprimir?tipo=pedido|lote&ids=N&situacao=pedido|lote_balanco`.
- Config (central): `botoes_qr_busca` (botão QR na pesquisa),
  `impressora_padrao_tipo` (`todas|a4|termica|etiqueta|codigo_barras`,
  filtra os botões só-ícone junto do `mostrar_botao` por tipo) e
  `impressoras` (lista `Nome|tipo` por linha p/ o modal; vazia usa as
  cadastradas do Gerenciador). `etiquetas/config` devolve
  `config.impressoras_lista` + `impressoras` + `padroes`.
- PDV: `pdv/importar_os|importar_pedido` aceitam `qr` de OS ou de
  pedido em qualquer aba (prévia do tipo certo); lote/venda →
  422 `QR_TIPO_NAO_IMPORTAVEL` com orientação.
