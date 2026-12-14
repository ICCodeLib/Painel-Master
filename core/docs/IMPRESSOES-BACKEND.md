# Gerenciador de Impressões — backend `etiquetas/*` + `impressoes/*`

Módulo `mapos-etiquetas` v2.0.1 (evolui Etiquetas v1.0.0; slug e tabelas
de modelos mantidos). **Tela própria grande** como subitem/aba dentro de Extras →
Config. do Painel (sem grupo/item próprio no menu Extras —
`"extraMenu": false` + `centralActions` `sectionFirst`; visível só
para quem tem acesso às configurações — `pmPainelConfiguracoes`);
nada de editor espremido na
central. Na central ficam só os ajustes declarativos (`configSchema`:
quando usar, formato/cópias, servidor ligado, retenção do log) e as
ações (abrir o Gerenciador, baixar o servidor de impressões, criar
modelo sem JS).

## Etiquetas pré-definidas (situações)

| Situação | Origem | Campos de partida |
|---|---|---|
| `os_equipamento` | OS (APIv2) | número destacado, cliente, descrição/defeito, equipamento, entrada — QR `PMOS1:os=<id>` |
| `produto_preco` / `codigo_barras` / `prateleira` | Produto (APIv2) | nome, preço, código — EAN ou código individual; sem código, o ID |
| `lote_balanco` | `app_inventario_balancos` | lote, título, conferente — QR `PMLOTE1:lote=<id>` |
| `troca_devolucao` | `app_pedidos_trocas` ou `app_compras_devolucoes` | número, cliente/fornecedor, item devolvido, crédito — QR `PMTROCA1:troca=<id>` |
| `pedido` | `app_pedidos` (+ itens) | número, cliente, itens, valor — QR `PMPEDIDO1:pedido=<id>` |
| `equipamento` | `equipamentos` + `app_equipamentos_ext` | equipamento, ID, proprietário, marca/modelo, IMEI/série (código individual; sem código, o ID) — QR `PMEQP1:equipamento=<id>` |
| `envio_retirada` | OS (APIv2) | cliente, telefone, endereço, OS |

Um modelo padrão é semeado por situação quando ela não tem nenhum.
Modelos são escolhidos em **lista suspensa (select)**, nunca num monte
de botões. Rota reutilizável de impressão: `etiquetas/imprimir`
(GET `tipo=produto|os|pedido|troca|lote|equipamento&ids=…` ou POST
payload com lote/quantidades) — os demais módulos chamam essa rota ou
`etiquetas/gerar` pelo Painel. Lote: 100 itens / 500 etiquetas.

## Impressoras, perfis e padrão por tipo

- `app_impressoes_impressoras` — nome, perfil, tipo
  (`termica|etiqueta|a4`), largura mm, **colunas** (80 mm aceita 2/3),
  **offset X/Y mm** (ajuste de posicionamento), nome no Windows, ativo.
  Perfis de partida: **Argox 80 mm** (etiqueta), **genérica 58 mm** e
  **Epson T20X 80 mm** (térmicas), etiqueta em rolo e folha A4 —
  semeados uma vez (tabela vazia) com padrões por tipo.
- `app_impressoes_padrao` — por **tipo de impressão** (todas as
  situações acima + `pdv_comprovante`, `pdv_reducao_z`, `documento_a4`,
  `termo`): impressora padrão, **ícone do botão** e mostrar/ocultar.
  Botão de impressão nas telas é **só ícone**, mostrando só o que vai
  imprimir conforme a configuração (`impressoes/botoes?tipos=…`):
  térmica+etiqueta = 2 ícones; A4+térmica = 2 impressoras; com código
  de barras, o ícone é o de etiqueta/código configurado.
- Prévia fiel no Gerenciador: etiqueta no tamanho do modelo (mm),
  colunas do perfil e offset aplicados — o mesmo desenho da página de
  impressão (`etiquetas/imprimir` respeita colunas/offset da impressora
  padrão da situação).

## Servidor de impressões (Windows) e log

- Baixar pelas configurações (ação da central ou aba Servidor do
  Gerenciador): ZIP gerado pelo módulo com o **app Windows
  `PM-Impressao.exe`** (Go, bandeja ao lado do relógio; fonte em
  `servidor-impressao-windows/` do módulo, binário em
  `assets/impressao/`), `exemplo.html`/`exemplo-payload.json`,
  `Servidor-Impressoes.ps1` (exemplo), `config.exemplo.json` e
  LEIA-ME. O app recebe etiqueta/documento do navegador em
  `http://127.0.0.1:17890` **sem confirmação** e imprime no spool
  (RAW/ESC-POS) na impressora configurada **por situação neste
  terminal** (nome pode mudar: busca por trecho; perfis Argox
  80 mm/genérica 58 mm/Epson T20X 80 mm, colunas 2/3 no 80 mm,
  posicionamento, teste e limpeza de fila por impressora).
  Protocolo: `docs/GERENCIADOR-IMPRESSOES.md` do módulo; relay do
  navegador em `assets/js/pm_impressao_local.js`. Sem credencial
  embutida: o log sincroniza pelo navegador logado
  (`etiquetas/ajax_impressao_local_sincronizar` →
  `impressoes/log/registrar`); a sincronização direta é opcional
  com o token gerado no Gerenciador (mostrado uma vez, só o hash
  fica em `app_impressoes_servidor`; gerar outro revoga o
  anterior) + `module_key` no config local do app. O instalador
  do PDV também leva o app + `dados/pm-impressao.json` inicial
  (opções `etiquetas_*` da central do PDV).
- `app_impressoes_log` — log de impressões da web (gerar etiqueta,
  `impressoes/log/registrar` de qualquer módulo) e **sincronizado do
  app Windows** (`impressoes/log/sincronizar`, lote idempotente por
  `uuid`, token do servidor + chave do módulo, último contato visível
  no Gerenciador). Relatórios incluem o log por impressora/origem.

## Rotas (chave do módulo; slug conferido)

| Rota | Método | O quê |
|---|---|---|
| `etiquetas/config` / `etiquetas/modelos` | GET | Config + catálogo + modelos + impressoras + padrões |
| `etiquetas/modelos/salvar\|excluir\|padrao` | POST | Modelos (só `usuario_admin`) |
| `etiquetas/produtos` / `etiquetas/os` | GET | Busca via APIv2 |
| `etiquetas/gerar` | POST | Resolve o lote (tipos `produto\|os\|pedido\|troca\|lote\|equipamento\|manual`), registra histórico + log, devolve impressora padrão e botões |
| `etiquetas/relatorios` | GET | Etiquetas + log de impressões por impressora/origem |
| `impressoes/estado` | GET | Tudo do Gerenciador (modelos, impressoras, padrões, servidor) |
| `impressoes/impressoras/salvar\|excluir` | POST | Perfis/impressoras (só admin) |
| `impressoes/padroes/salvar` | POST | Padrão + ícone por tipo (só admin) |
| `impressoes/padrao` / `impressoes/botoes` | GET | **Compartilhado**: qualquer módulo lê o padrão/botões (PDV incluído) |
| `impressoes/log` | GET | Últimas impressões + último contato do servidor |
| `impressoes/log/registrar` | POST | **Compartilhado**: módulo registra a própria impressão |
| `impressoes/log/sincronizar` | POST | Lote do servidor Windows (token próprio) |
| `impressoes/servidor/token` | POST | Gera token do servidor (só admin, uma vez) |

## Layout visual da etiqueta (Core 1.6.17m)

`modelo.layout = {versao:1, elementos:[{id, tipo:'campo'|'codigo'|
'imagem'|'texto', campo?, texto?, src?, x, y, largura, altura,
alinhamento:'left'|'center'|'right', fonte_pt, negrito, ordem}]}` —
posições/tamanhos em percentuais (0–100) da etiqueta, p/ o editor
arrastável da tela. Gravado em `app_etiquetas_modelos.layout_json`
(LONGTEXT NULL; ALTER idempotente em base existente).

- `etiquetas/modelos/salvar` aceita `layout` opcional: o Painel
  normaliza/valida (máx. 30 elementos; percentuais limitados e dentro
  da etiqueta; `campo` só dos permitidos da situação; `texto` até 120
  caracteres; `imagem.src` só `data:image/(png|jpeg|webp|gif);base64`
  de até ~400 KB ou URL `https://` curta; `fonte_pt` 5–72; um único
  elemento `codigo`). Elemento inválido é descartado sem derrubar o
  salvar; imagem grande demais devolve erro curto pedindo imagem
  menor. Com layout, `campos` do modelo derivam dos elementos
  `campo`; `codigo_tipo` continua mandando no elemento `codigo`.
- Toda leitura de modelo (`etiquetas/modelos`, `etiquetas/config`,
  `impressoes/estado`, `etiquetas/gerar` — inclusive modelo inline da
  prévia) devolve `layout`. Modelo legado sem `layout_json` recebe
  layout padrão gerado dos campos + `codigo_tipo` (empresa pequena no
  topo, nome, preço grande/negrito, demais campos, código embaixo sem
  duplicar o texto do código; produto/preço/código centralizados).

Limites honestos: o navegador não enumera impressoras do Windows nem
imprime silencioso sozinho — quem faz isso é o servidor local; sem ele,
a página de impressão usa a impressora escolhida no diálogo do
navegador (a padrão configurada aparece como orientação/prévia fiel).
