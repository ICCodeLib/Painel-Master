# Inventário do lib.php antes da quebra por domínio (geração 1.6.25m)

Registro do estado **antes** da extração (Core 1.6.24, `lib.php` com
41.586 linhas), levantado por análise estática com o tokenizer do PHP
(`token_get_all`, sem executar o arquivo) — strings/heredocs com código
gerado para os módulos não contam como declaração. A quebra em si e o
mapa final estão em `docs/PAINEL-MASTER-V1.6.25M.md`; a prova de
equivalência é a suíte em `tests/` (snapshot antes/depois idêntico).

## Totais

- `lib.php`: 41.586 linhas; 642 declarações top-level = 624 funções
  (620 incondicionais + 4 polyfills condicionais), 6 classes, 12 constantes.
- `index.php`: 5.946 linhas; só 8 funções top-level — o resto é código
  procedural (rotas/ações/render). Não extraído nesta leva; mapa e plano
  em `docs/PAINEL-MASTER-V1.6.25M.md`.

## Código top-level executável e ordem de carga

O **único** código executado no carregamento do `lib.php` é o bootstrap
(linhas 1–59): constantes `PAINEL_MASTER_VERSION`/`PAINEL_MIN_PHP_VERSION`,
checagem de PHP mínimo (para com mensagem clara), `define(MYSQLI_ASSOC)`
condicional e os 4 polyfills condicionais (`str_starts_with`,
`str_ends_with`, `str_contains`, `array_is_list`). Nenhuma função do
próprio lib é chamada durante a carga. Todo o restante (linhas 60–41.586)
são declarações incondicionais de função/classe/constante + comentários:

- nenhuma classe usa `extends`/`implements` (6 classes autossuficientes);
- as 12 constantes são literais (nenhuma depende de outra constante);
- não há `__FILE__`/`__LINE__` reais; há 48 `__DIR__` reais (token),
  que na extração viram `dirname(__DIR__)` — mesmo caminho, pois o
  arquivo de domínio fica em `lib/`. `__DIR__` dentro de strings de
  código gerado para a base **não** é tocado (só tokens `T_DIR`);
- o único `require` interno é o do `config.php` do usuário, com caminho
  montado a partir de `__DIR__` (linha 705, domínio `core`).

Logo, a ordem de declaração entre domínios não afeta o comportamento
(funções/classes/constantes incondicionais são registradas na compilação
de cada arquivo; tipos e padrões que citam classes/constantes de outro
domínio só são resolvidos na chamada). Mesmo assim, os `require_once` no
novo `lib.php` seguem a ordem de primeira aparição de cada domínio no
arquivo original, e dentro de cada domínio os blocos mantêm a ordem
original. Cada bloco movido inclui os comentários/docblocks que o
precedem; a soma dos blocos particiona o arquivo inteiro (41.586 linhas,
sem sobra nem duplicação) — verificado por reconstrução no script de
extração.

## Domínios (faixas de linhas no lib.php original)

Faixa = bloco movido (declaração + comentários que a precedem).
"Decl." = funções+classes+constantes top-level do domínio.

| Domínio (arquivo) | Linhas movidas | Decl. | Faixas no original |
|---|---:|---:|---|
| `lib.php` | 144 | 13 | 1–144 |
| `lib/pwa.php` | 349 | 7 | 145–493 |
| `lib/core.php` | 622 | 25 | 494–792, 1179–1224, 1236–1274, 1584–1739, 1788–1796, 4844–4848, 5676–5679, 6141–6204 |
| `lib/modulos-menu.php` | 907 | 22 | 793–1178, 2365–2885 |
| `lib/base-mapos.php` | 896 | 27 | 1225–1235, 1275–1583, 1740–1787, 1797–1988, 5055–5093, 6205–6247, 6835–7048, 7155–7166, 14181–14208 |
| `lib/modulos-instalacao.php` | 2067 | 46 | 1989–2364, 2886–3143, 3709–4843, 4849–5054, 14209–14300 |
| `lib/modulos-seguranca.php` | 565 | 12 | 3144–3708 |
| `lib/base-restauracao.php` | 582 | 10 | 5094–5675 |
| `lib/central-tecnica.php` | 359 | 11 | 5680–6038 |
| `lib/modulos-deploy.php` | 705 | 14 | 6039–6140, 6248–6834, 36228–36243 |
| `lib/pedidos-bancada.php` | 1885 | 14 | 7049–7154, 7196–7253, 7404–7443, 12500–14180 |
| `lib/crediario.php` | 1091 | 21 | 7167–7195, 20171–21232 |
| `lib/compras.php` | 1553 | 14 | 7254–7403, 26952–28354 |
| `lib/pdv.php` | 2440 | 74 | 7444–9883 |
| `lib/pdv-api.php` | 2616 | 1 | 9884–12499 |
| `lib/equipamentos.php` | 1446 | 28 | 14301–15746 |
| `lib/importar-exportar.php` | 3048 | 45 | 15747–18794 |
| `lib/relatorios.php` | 1418 | 23 | 18795–20170, 37125–37166 |
| `lib/tv.php` | 3889 | 62 | 21233–25121 |
| `lib/comunicacao.php` | 1666 | 28 | 25122–26787 |
| `lib/configuracoes.php` | 3240 | 29 | 26788–26951, 36244–37124, 37167–39361 |
| `lib/faturamento.php` | 1760 | 4 | 28355–30114 |
| `lib/inventario.php` | 1538 | 9 | 30115–31652 |
| `lib/etiquetas-impressoes.php` | 1521 | 11 | 31653–33173 |
| `lib/entregas.php` | 3054 | 3 | 33174–36227 |
| `lib/financeiro-painel.php` | 939 | 34 | 39362–39984, 40659–40974 |
| `lib/expansoes.php` | 315 | 14 | 39985–40299 |
| `lib/api-conexao.php` | 359 | 10 | 40300–40658 |
| `lib/diagnostico.php` | 83 | 5 | 40975–41057 |
| `lib/telemetria.php` | 529 | 26 | 41058–41586 |

## O que é cada domínio

- `lib.php` (bootstrap, fica): cabeçalho/versão, checagem de PHP,
  polyfills e helpers mínimos (`h`, `formatBRL`, `safeWriteFile`,
  `logPainelError`, card de erro fatal, headers de segurança) +
  os `require_once` dos domínios.
- `lib/pwa.php` — PWA do Painel (manifest, service worker, offline, ícones, head HTML).
- `lib/core.php` — Núcleo: sessão/CSRF, banco local (LocalDb*), config, schema, settings, servidor, tokens, auditoria, HTTP/JSON.
- `lib/modulos-menu.php` — Menu Extras da base: rótulos, itens/subitens, permissões de módulo na base.
- `lib/base-mapos.php` — Integração com a base MapOS: API/token, prefixo de tabelas, plugin de integração, banco da base (PmBase*), config do módulo na base.
- `lib/modulos-instalacao.php` — Importação/instalação de módulos e do Core: ZIP, jobs em segundo plano, patches, backup, compatibilidade, guarda de versão.
- `lib/modulos-seguranca.php` — Análise de segurança de pacotes de módulos (riscos, HTML do relatório).
- `lib/base-restauracao.php` — Restauração de fábrica da base e arquivos originais via GitHub.
- `lib/central-tecnica.php` — Central Técnica: editor de arquivos do módulo, workbench de API, consultas ao banco do Painel.
- `lib/modulos-deploy.php` — Deploy de módulos nas bases: chaves de instalação, conexões, atualização automática, dispatch interno da API de módulos.
- `lib/pedidos-bancada.php` — Pedidos/Insumos & Trocas + Bancada (schema, conversão, crédito de troca, anexos de OS, API).
- `lib/crediario.php` — Crediário do Cliente (limite, termômetro, movimentos, API).
- `lib/compras.php` — Compras (NF-e/XML, comprovantes, API) — inclui o parser nfe*.
- `lib/pdv.php` — PDV/Frente de Caixa: schema, config, turnos, sync, login do operador, QR de OS/pedido.
- `lib/pdv-api.php` — PDV/Frente de Caixa: handler da API de módulos (moduleApiPdv).
- `lib/equipamentos.php` — Equipamentos (cadastro, vínculo com cliente/OS, API).
- `lib/importar-exportar.php` — Importar/Exportar registros entre bases (transferir*, API).
- `lib/relatorios.php` — Relatórios centralizados (catálogo, layouts, geradores, API).
- `lib/tv.php` — TV Corporativa (playlists, layouts, dispositivos, associação, clima, API pública e autenticada).
- `lib/comunicacao.php` — Comunicação/chamadas (mensagens p/ PDV, TV e telas, notificações do sistema, API).
- `lib/configuracoes.php` — Configurações centrais de módulos (schema, central na base, permissões, ajuda, controller/view/JS gerados).
- `lib/faturamento.php` — Faturamento (faturas de vendas/OS/pedidos, API).
- `lib/inventario.php` — Inventário e Auditoria (contagem, importação/exportação de arquivos, API).
- `lib/etiquetas-impressoes.php` — Etiquetas e Gerenciador de Impressões (modelos, layouts, API).
- `lib/entregas.php` — Entregas e Delivery (entregas, entregadores, pagamentos, API).
- `lib/financeiro-painel.php` — Financeiro do próprio Painel (cobrança SaaS billing*, créditos credit*, frenteC*).
- `lib/expansoes.php` — Expansões do Painel (módulos target=painel: telas, instalação, config).
- `lib/api-conexao.php` — API de conexão somente leitura (chaves escopadas, rate-limit, handler).
- `lib/diagnostico.php` — Diagnóstico: teste de velocidade (speedTest*).
- `lib/telemetria.php` — Telemetria anônima com consentimento (constantes, ping, receptor, dashboard).

Observações de classificação (nomes que moravam fora do bloco do dono):

- `nfe*` (parser de NF-e, linhas 7254–7403) → `compras`;
- `crediarioCreditarTroca` (7167–7195) → `crediario`;
- `maposApiUploadAnexoOs` (14181–14208) → `base-mapos` (upload via API
  da base, usado pela Bancada);
- `relatoriosCentralizadosEstado` (37125–37166) → `relatorios`;
- `moduleApiDispatchInterno` (36228–36243) → `modulos-deploy`;
- `financialControlEnabled` (4844–4848) → `core` (chave geral do
  controle financeiro exibida pelo núcleo);
- HTML/JS embutido (ex.: PWA, central de configurações, TV) foi junto
  com o domínio dono, sem alteração de conteúdo.

