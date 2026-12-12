# Relatórios Avançado — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → Relatórios** da base (MapOS, rota
`relatorios_avancado`, sem prefixo — `relatorios` é a tela nativa da base, ícone Lucide `chart-column`). Versão
**1.0.1**, PHP 8.2+, Painel Master 1.0.1+.

**Módulo independente, sem `requiresModules`.** Tela só de
apresentação: todos os dados transitam pelo Painel Master
(`relatorios/catalogo|gerar|config|layout`), nunca SQL nem credencial da
base no módulo. Valores monetários em centavos nas respostas.

## Relatórios

A tela é **declarativa**: abas, filtros, colunas, gráfico (barras
CSS, sem biblioteca externa), CSV e impressão são montados do
registro de relatórios que o Painel devolve — relatório novo declarado
no Core aparece sem reescrever a tela. Contrato completo:
`docs/RELATORIOS.md` (módulo) e `docs/RELATORIOS-BACKEND.md` (Core).

1. **Produtos mais vendidos** — quantidade, receita, margem (quando
   há custo) e participação % no período. Filtros: período, operador.
2. **Vendas por período e forma de pagamento** — dia/semana/mês,
   ticket médio, divisão por forma e comparativo com o período
   anterior. Filtros: período, agrupamento, operador, forma.
3. **OS por status e tempo médio de reparo** — abertas, finalizadas,
   atrasadas, por status e por técnico. Filtros: período, técnico,
   status.
4. **Estoque parado e giro** — sem venda há X dias, valor
   imobilizado e sugestão de reposição dos que mais giram. Filtros:
   período (giro), dias parado.
5. **Clientes que mais compram / inativos** — ranking por valor,
   última compra e inativos há X dias para reativação. Filtros:
   período, dias inativo, operador.

Recursos: **exportar CSV** (separador `;`, decimal com vírgula, BOM
UTF-8), **exportar XLS** (SpreadsheetML sem biblioteca externa,
células numéricas tipadas, paginação de impressão `&P/&N`) e
**imprimir/PDF pelo navegador** (só o relatório, paginação
“Página X de Y” na margem). **Sem duplicação**: o resumo (cards) é a
fonte dos totais — o gráfico não repete os valores da tabela,
título/período saem só no cabeçalho do layout e, usando `{{resumo}}`
no layout, os cards somem (tela, impressão, CSV e XLS).

## Editor de layout (v1.1.4, só administrador)

Botão **Editar layout** visível **só para administrador** da base
(não-admin não vê o botão e a rota `ajax_layout`/backend recusam com
403). Edição avançada de cabeçalho e rodapé com **campos clicáveis**
(placeholders): empresa, CNPJ/documento, inscrição estadual,
endereço completo e partes, telefone, e-mail, logo, nome/descrição
do relatório, período/início/fim, filtros, total de linhas, resumo,
data/hora de geração, usuário, página/total de páginas, base e
versões — mais alinhamento, tamanho de fonte, mostrar/posição do
logo e linha separadora na cor do tema, com prévia ao vivo. Dados da
empresa (emitente) vêm **pelo Painel**, nunca direto pelo módulo.
Layout salvo no Painel (config do módulo + auditoria) e aplicado na
tela, impressão, CSV e XLS. No CSV/XLS o logo entra como URL.

## Área centralizada (v1.1.0)

Além dos 5 relatórios próprios, a tela reúne os relatórios dos outros
módulos instalados e ativos na base: cada módulo declara `"reports"`
(`id`/`titulo`/`descricao`/`rota`/`fonte`) no manifesto e o Painel
agrega em `relatorios/catalogo` (`modulos`, agrupado por módulo). A
tela mostra uma seção por módulo com cards (origem visível) que abrem
a rota do relatório no próprio módulo. Módulo com
`relatorios_ativos=false` na central de configurações some desta área
(e continua no próprio módulo). Sem este módulo instalado, nada muda
nos outros: o relatório de cada um continua na tela dele.

## Permissão e configuração

- Permissões **por grupo**, padrão **só admin/gerente**:
  `pmRelatorios` libera todos; `pmRelatoriosVendas`/`Os`/`Estoque`/
  `Clientes`/`Financeiro` liberam só o grupo; `pmRelatoriosCusto`
  mostra custo/margem/valor imobilizado (sem ela, somem da tela e da
  exportação); `pmRelatoriosExportar` libera CSV/XLS/PDF — toda
  exportação fica registrada em auditoria no Painel (quem, qual
  relatório, formato, período e linhas; admin consulta). Sem
  nenhuma, o item some do Extras e a rota responde acesso negado. O
  admin libera outros grupos em Extras → Configurações do Painel →
  Permissões dos módulos.
- Na tela: buscar no resultado, ordenar clicando no cabeçalho,
  clicar na linha abre o produto/cliente, e no celular a tabela
  vira cards.
- Configurações em **Extras → Configurações do Painel** (período
  padrão, limite de linhas, dias de estoque parado/cliente inativo,
  incluir vendas canceladas, tema) — sem tela paralela.

## Instalação

Importar pelo botão único **Importar / Atualizar** do Painel Master e
instalar/atualizar na base pelo modal (backup preventivo). Requer o
Core com as rotas `relatorios/*` (backend em `lib.php` +
`api/modulos.php`).

## v1.1.1 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel na tela principal.
