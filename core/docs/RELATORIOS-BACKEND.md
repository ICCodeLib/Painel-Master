# Relatórios Avançado — backend no Core (rotas `relatorios/*`)

Backend das rotas `relatorios/*` da API de módulos
(`moduleApiRelatorios()` em `lib.php`, despachado em
`api/modulos.php` junto a PDV/Equipamentos/Importar-Exportar, sem
alterá-los). A tela do módulo `mapos-relatorios` é só apresentação:
chama `index.php?api=modulos&route=relatorios/...` com a chave da
instalação. **Valores monetários são centavos (inteiro)** nas
respostas; percentuais com 1 casa decimal. Só a chave do módulo
`mapos-relatorios` acessa (relatório é dado gerencial sensível):
outra chave recebe `403 FORBIDDEN`.

## Exceção documentada: leitura agregada direta no banco da base

A regra do projeto é dado nativo só pela APIv2 da base, via Painel.
**A APIv2 não expõe agregações**: só listagens paginadas
(clientes/produtos/os/vendas), sem itens agregados por produto, sem
forma de pagamento (`lancamentos.forma_pgto`) e sem histórico de
status da OS (`os_historico`). Agregar paginando a API e detalhando
registro a registro seria inviável e ainda incompleto (forma de
pagamento não existe na API). Por isso, no mesmo espírito da exceção
de Equipamentos (`docs/EQUIPAMENTOS-BACKEND.md`), o **Painel (nunca o
módulo)** lê de forma **agregada e somente-leitura** as tabelas
nativas `vendas`, `itens_de_vendas`, `produtos`, `clientes`,
`usuarios`, `lancamentos`, `os`, `os_status` e `os_historico`:

- colunas conferidas via `INFORMATION_SCHEMA` antes de montar o SQL
  (`relExigeColunas()`/`equipColunas()`); tabela/coluna ausente nesta
  base vira erro claro `502 RELATORIOS_SCHEMA`, não SQL quebrado;
- valores sempre por bind (prepared statements), nunca interpolados
  (o `LIMIT` vem de inteiro validado/clampado no PHP);
- **nenhuma escrita** em tabela nativa e nenhuma tabela própria;
- agregação no banco, com limite de linhas configurável
  (`limite_linhas`, padrão 100, teto 1000) — não há paginação de
  listagem da API envolvida.

Se a APIv2 ganhar agregações (produtos mais vendidos, vendas por
forma, OS por status/tempo, estoque parado, clientes), esta leitura
direta deve ser removida e as rotas passam a usar a API.

## Registro declarativo de relatórios

`relatoriosRegistro()` declara cada relatório com `id`, `titulo`,
`descricao`, `fonte`, `filtros` (`periodo|select|number`, select com
`options_source` operadores/tecnicos/formas/status_os/agrupamento) e
`colunas` (`key`/`label`/`type` texto|numero|moeda|pct|data|dias). A
tela monta abas, filtros, tabela, gráfico (barras CSS, sem biblioteca
externa), CSV e impressão só a partir dessa definição. **Relatório
novo = uma entrada no registro + uma função
`relatoriosGerar<Nome>()`** devolvendo
`resumo[]/linhas[]/grafico/extras[]/avisos[]` — sem reescrever a tela.

## Rotas

Todas GET, chave do módulo + deployment ativo/conectado (mesma guarda
das demais rotas). Erros no padrão `[status, {code, message}]`.

- `GET relatorios/catalogo` → `{relatorios:[...registro sem handler],
  modulos:[{slug, nome, versao, relatorios:[{id, titulo, descricao,
  rota, fonte, modulo_slug, modulo_nome}]}], modulos_erro,
  opcoes:{operadores, tecnicos, formas, status_os, agrupamento},
  config, periodo_padrao:{inicio,fim}}`.
- `GET relatorios/gerar?id=&inicio=&fim=&operador_id=&tecnico_id=
  &status_id=&forma=&agrupamento=dia|semana|mes&dias_parado=
  &dias_inativo=&limite=` → `{relatorio, periodo, filtros_aplicados,
  resumo:[{label,valor,tipo,delta_pct?}], linhas, grafico:{titulo,
  formato,itens:[{label,valor}]}, extras:[{titulo,colunas,linhas}],
  avisos, gerado_em}`. Período máximo de 5 anos; datas inválidas caem
  no período padrão da configuração.
- `GET relatorios/config` → `{config, modulo_versao}` (valores da
  central Extras → Configurações do Painel).
- `GET|POST relatorios/layout` → **somente administrador**
  (`usuario_admin`; não-admin recebe `403 FORBIDDEN` ao ver e ao
  salvar): `{layout, placeholders, empresa, salvo}`. POST
  `{layout:{cabecalho,rodape,alinhamento_cabecalho,
  alinhamento_rodape,fonte_tamanho,mostrar_logo,logo_posicao,
  mostrar_linha}}` grava nas chaves `layout_*` da config do módulo
  (`ext_module_config_values` + auditoria, `relatoriosSalvarLayout`).
  `catalogo` e `gerar` devolvem `layout` aplicado + `empresa`
  (emitente lido pelo Painel, `relatoriosEmpresa`: nome, documento,
  IE, telefone, e-mail, endereço/partes, `logo_url` absoluta;
  sem emitente, nome da instalação). Placeholders:
  `relatoriosLayoutPlaceholders()` (empresa…versões, incl.
  `{{pagina}}/{{paginas}}` = margem de impressão/`&P/&N` no XLS).
- **Sem duplicação** (`relatoriosSemDuplicacao`, v1.1.4 do módulo):
  resumo é a fonte dos totais; gráfico ganha `ocultar_valores`
  (valor já na tabela), linha de total já no resumo e extra
  idêntica à principal são ocultadas; `gerar` devolve
  `deduplicacao:{ocultos:[...]}`. Tela/CSV/XLS não repetem
  título/período fora do cabeçalho e `{{resumo}}` no layout
  esconde os cards. XLS é SpreadsheetML gerado no controller do
  módulo (sem biblioteca; logo como URL).

## Área centralizada: relatórios dos outros módulos (v1.1.0)

Regra do Edgar: a área de relatórios reúne também os relatórios dos
demais módulos. Contrato declarativo no manifesto de cada módulo com
relatórios:

```json
"reports": [{"id": "pedidos-trocas", "titulo": "Pedidos e trocas",
  "descricao": "…", "rota": "pedidos/relatorios",
  "fonte": "pedidos/relatorios"}]
```

`rota` = rota da tela do relatório na base (o card da área central
abre essa rota, no próprio módulo); `fonte` = rota da API de módulos
que gera os dados. Junto, o `configSchema` do módulo ganha
`relatorios_ativos` (boolean, padrão `true`, seção "Relatórios").

`relatoriosCatalogoModulos()` (em `lib.php`) lê
`ext_module_deployments` (status `active` nesta instalação) +
`manifest_json` de `ext_modules` e devolve os grupos por módulo
(nome de exibição via `moduleDisplayName()`, slug, versão instalada),
escondendo quem tem `relatorios_ativos=false` na central
(`moduleConfigEffective()`) e o próprio `mapos-relatorios` (os 5 dele
já vêm do registro; o manifesto dele só espelha a declaração). É
genérico: módulo novo que declare `reports` (ex.: TV Corporativa)
entra sozinho ao ser instalado e ativado — nada hardcoded por slug.
Entrada inválida (sem id/título, rota fora do padrão de caminho
relativo seguro) é ignorada; falha na agregação degrada para
`modulos: []` + `modulos_erro` (aviso amarelo na tela), sem derrubar
os 5 relatórios próprios.

Declarados hoje: Pedidos (`pedidos/relatorios`), Bancada
(`bancada/relatorios`), PDV (tela `pdv/admin`, fonte
`pdv/relatorios`), Equipamentos (`equipamentos/relatorios`),
Importar/Exportar (tela `importar_exportar/relatorios`, fonte
`transferir/relatorios`) e Pagar Depois (tela
`pagar_depois/relatorios`, fonte `crediario/relatorios`).

**Ocultar no módulo (regra do Edgar, 2026-12-10)**: com
`relatorios_ativos` ligado (rótulo "Relatórios centralizados" na
central) E o módulo Relatórios instalado/ativo na base, os
relatórios aparecem **só na área central**: cada módulo esconde
menu/abas/botões de relatório da própria tela. O Core expõe o estado
em `relatorios:{centralizados, modulo_relatorios_instalado,
ocultar_no_modulo}` nas rotas `config` e `ping` da API de módulos
(`relatoriosCentralizadosEstado()`); a tela só esconde com
`ocultar_no_modulo=true` — falha de comunicação nunca esconde.
Desligando a opção, os relatórios voltam ao módulo e somem da área
central. **Sem o módulo Relatórios instalado/ativo, nada some**: o
relatório de cada um continua na tela dele. A rota do relatório no
módulo continua existindo (o card da área central abre ela); o que
some é o ponto de entrada dentro do módulo. Vale p/ Pedidos,
Bancada, PDV (seção da administração + relatório de sincronização;
conflitos/turnos operacionais ficam), Equipamentos,
Importar/Exportar, Crediário e TV Corporativa (aba Relatórios).
Módulo novo com fluxo de dados já nasce com relatório + declaração
+ esse comportamento (item 35 do `docs/GUIA-NOVOS-MODULOS.md`).

## Os relatórios próprios

Venda válida = faturada e não cancelada (canceladas só com a
configuração `incluir_canceladas` ligada).

1. **produtos-mais-vendidos** — por produto no período: quantidade,
   receita (`itens_de_vendas.subTotal`), custo
   (qtd × `produtos.precoCompra`), margem e margem % (nulas, com
   aviso, quando o produto não tem custo cadastrado) e participação %
   na receita. Filtro: período, operador. Peças lançadas em OS
   (`produtos_os`) não entram — é venda de balcão; ver limites.
2. **vendas-periodo-pagamento** — série por dia/semana (segunda-feira)
/mês: vendas, receita (`vendas.valorTotal`) e ticket médio; extra
   por forma de pagamento (lançamentos ligados às vendas do período,
   `lancamentos.vendas_id`); resumo com comparativo (delta %) contra
   o período anterior de mesma duração. Filtros: período,
   agrupamento, operador, forma. Venda faturada sem lançamento não
   tem forma registrada (aviso na tela).
3. **os-status-tempo** — OS com `dataInicial` no período por status
   (nome/etapa/qtd/valor/participação), resumo abertas
   (etapas orcamento/aberta/em_andamento/aguardando),
   finalizadas/faturadas, atrasadas (`dataFinal` vencida e etapa não
   final) e tempo médio de reparo = 1ª transição para
   finalizada/faturada no `os_historico` − `dataInicial` (sem
   histórico, estima por `dataFinal − dataInicial` com aviso, pois
   `dataFinal` é prazo previsto). Extra por técnico. Filtros:
   período, técnico, status.
4. **estoque-parado-giro** — produtos com estoque > 0 e última venda
   válida há mais de X dias (ou nunca vendidos): estoque, última
   venda, dias sem venda e valor imobilizado a custo; extra de
   reposição dos que mais giram no período (giro médio projetado
   para 30 dias − estoque, nunca abaixo do estoque mínimo, com
   cobertura em dias). Leitura limitada aos 1000 produtos de maior
   valor em estoque (aviso quando atinge). Filtros: período (giro),
   dias parado.
5. **clientes-ranking-inativos** — ranking por total no período
   (compras, ticket médio, última compra geral, dias sem comprar,
   participação %); extra de inativos há X+ dias para reativação
   (fornecedores fora; quem nunca comprou só entra se cadastrado há
   mais que o limite). Filtros: período, dias inativo, operador.
6. **financeiro-contas** (v1.1.5, padrão financeiro dos módulos) —
   lançamentos da base por tipo (a receber/a pagar) × situação
   (pendente/vencido/pago, igual à APIv2) com vencimento no
   período, valor líquido (`valor_desconto` quando há, senão
   `valor − desconto`); resumo com em aberto geral (independe do
   período), vencido em aberto e recebido/pago com baixa no
   período; extra com vencimentos dos próximos 30 dias. Filtro:
   período.

## Configuração (central)

`configSchema` do manifesto: `periodo_padrao_dias` (30),
`limite_linhas` (100), `dias_estoque_parado` (60),
`dias_cliente_inativo` (90), `incluir_canceladas` (false) e os
`layout_*` do editor de cabeçalho/rodapé (só-admin). Tema
segue o MapOS (sem `themeMode`; valor antigo ignorado, forçado
`auto`). Valores no banco do Painel, só admin da base altera, com
auditoria — como os demais módulos.

## Permissão

`pmRelatorios`, padrão **só admin** (`defaultProfiles: ["admin"]` —
os perfis reconhecidos não têm "gerente"; o admin libera o grupo
gerente em Extras → Configurações do Painel → Permissões dos
módulos). Sem permissão: item some do Extras e a rota nega
(`['pmRelatorios','cSistema']` no `permissions_map.php`).

## Centralização de verdade (1.6.25m)

`centralizar_relatorios` (configuração deste módulo, padrão
ligado): ligado + Relatórios instalado/ativo = relatórios dos
demais módulos só aqui. O catálogo (`relatorios/catalogo` →
`modulos`) traz `permissao` por relatório (declarada em
`reports[]` do manifesto, filtrada pelo grupo do usuário) e o
card gera aqui via `relatorios/modulo?slug=&id=&inicio=&fim=`
(fonte declarada despachada internamente; permissão reconferida
no banco da base; layout/CSV/XLS do renderizador comum do Core,
`pm_relatorios_comum`). Desligado: catálogo sem módulos,
`relatorios/modulo` recusa `CENTRALIZACAO_DESLIGADA` e cada
módulo mostra os seus na casca fina. `relatorios_ativos=false`
num módulo tira ele da central. Sem Relatórios instalado, nada
some dos módulos. Guia item 35.
