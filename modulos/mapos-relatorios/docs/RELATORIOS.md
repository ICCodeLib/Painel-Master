# Relatórios Avançado — documentação do módulo

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

## Funcionamento

- Rota `relatorios_avancado` (Extras → Relatórios, ícone
  `chart-column`; `relatorios` é o controller nativo da base e não
  pode ser reusado — sobrescreveria a tela nativa), controller
  `Relatorios_avancado extends MY_Controller`, render via
  `layout()`, rotas registradas no `permissions_map.php` pelo patch
  `php_config` do manifesto como `['pmRelatorios','cSistema']`.
- A tela pede o **catálogo declarativo** ao Painel
  (`relatorios/catalogo`): cada relatório vem com
  id/título/descrição/fonte/filtros/colunas, mais as opções de filtro
  (operadores, técnicos, formas, status de OS, agrupamento), a
  configuração efetiva e o período padrão. Abas, filtros, resumo
  (cards), gráfico de barras CSS, tabela principal, tabelas extras,
  CSV e impressão são montados dessa definição — **adicionar um
  relatório no registro do Core não exige mudar este módulo**.
- Gerar: `relatorios_avancado/ajax_gerar` → Painel `relatorios/gerar` (filtros
  na query; o Painel valida período/limites, deduplica resumo×detalhe
  e devolve `layout` + `empresa` do emitente). CSV
  (`relatorios_avancado/csv`, `;`, decimal com vírgula, BOM UTF-8) e
  XLS (`relatorios_avancado/xls`, SpreadsheetML sem biblioteca,
  células numéricas, `&P/&N`) formatam o mesmo relatório aqui, com
  cabeçalho/rodapé do layout e resumo uma única vez. Imprimir/PDF:
  `window.print()`, CSS `@media print` só o relatório + paginação
  “Página X de Y” na margem (`@page @bottom-center`).
- **Editor de layout (v1.1.4)**: `relatorios_avancado/ajax_layout`
  (GET/POST) → Painel `relatorios/layout`, **somente administrador**
  (botão só p/ admin; controller e Painel recusam não-admin com
  403). Placeholders `{{empresa}} {{documento}}
  {{inscricao_estadual}} {{endereco}} {{rua}} {{numero}} {{bairro}}
  {{cidade}} {{uf}} {{cep}} {{telefone}} {{email}} {{logo}}
  {{relatorio}} {{descricao}} {{periodo}} {{inicio}} {{fim}}
  {{filtros}} {{total_linhas}} {{resumo}} {{data}} {{hora}}
  {{data_hora}} {{usuario}} {{pagina}} {{paginas}} {{base}}
  {{painel_versao}} {{modulo_versao}}` + alinhamento/fonte/logo/
  linha, prévia ao vivo. Salvo no Painel (config do módulo +
  auditoria); aplicado em tela/impressão/CSV/XLS. Empresa lida do
  emitente **pelo Painel** (`relatoriosEmpresa`), nunca pelo módulo.
- CSS embutido na view com nonce da CSP + arquivo externo idêntico
  versionado (`?v=114`); tema da base via variáveis `--mapos-*`;
  responsivo PC + celular; rodapé padrão com versões e créditos.
- **Área centralizada (v1.1.0)**: o catálogo também traz `modulos`
  (relatórios declarados via `"reports"` no manifesto dos módulos
  instalados e ativos nesta base, agrupados por módulo, agregados
  pelo Painel). A view renderiza uma seção por módulo com cards
  (selo de origem = nome do módulo) ligando para `site_url(rota)` —
  o relatório abre na tela do próprio módulo. Módulo com
  `relatorios_ativos=false` na central não entra; o próprio
  Relatórios não se duplica. Falha na agregação vira aviso amarelo
  (`modulos_erro`), sem derrubar os 5 relatórios próprios.
- A chave do módulo fica só no servidor
  (`application/cache/pm_mapos-relatorios_painel.json`), nunca no
  navegador; erro de comunicação mostra a URL chamada sem a chave.

## Dados

Nenhum dado direto da base: agregação é feita pelo Painel (leitura
agregada somente-leitura documentada em
`docs/RELATORIOS-BACKEND.md` do Core, porque a APIv2 não expõe
agregações, forma de pagamento nem histórico de status da OS).
Valores monetários em **centavos**; percentuais com 1 casa. Venda
válida = faturada e não cancelada (configurável). Limite de linhas
por tabela configurável (padrão 100, teto 1000); estoque lê no máximo
os 1000 produtos de maior valor em estoque, com aviso.

Definições por relatório (fórmulas, fontes e limites): ver
`docs/RELATORIOS-BACKEND.md` no Core.

## Permissões e configuração

- Permissões por grupo, todas `defaultProfiles: ["admin"]`:
  `pmRelatorios` (todos os grupos + custo + exportar),
  `pmRelatoriosVendas`/`Os`/`Estoque`/`Clientes`/`Financeiro` (só o
  grupo), `pmRelatoriosCusto` (custo/margem/imobilizado; sem ela o
  Painel remove colunas, resumo e gráfico sensíveis) e
  `pmRelatoriosExportar` (CSV/XLS/PDF; cada exportação é registrada
  em `ext_relatorios_exportacoes` no Painel e CSV/XLS sem permissão
  nem baixa). O catálogo só lista os relatórios do grupo do usuário
  e gerar reconfere no banco da base. Sem nenhuma: sem item no
  Extras e rota negada.
- Linha com produto/cliente/OS/venda traz `_link` e clicar abre o
  registro; tela e renderizador comum têm busca no resultado,
  ordenação pelo cabeçalho, PDF e tabela em cards no celular.
- `configSchema`: `periodo_padrao_dias`, `limite_linhas`,
  `dias_estoque_parado`, `dias_cliente_inativo`,
  `incluir_canceladas` e os `layout_*` (seção “Layout do
  relatório”) — em Extras → Configurações do Painel, só admin da
  base altera, com auditoria; o editor avançado é o botão da tela.
  O tema segue a escolha do MapOS (sem campo de tema).

## Instalação/atualização

Pelo Painel Master (Importar / Atualizar → instalar na base, com
backup preventivo). Sem tabelas próprias (`dbMigrations: []`), sem
dependência de outro módulo. Desativar oculta menu/tela; desinstalar
remove arquivos/patch/menu (não há dado próprio para apagar).
