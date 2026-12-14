# Central de configurações dos módulos

Configurações dos módulos dentro da base, em **Extras → Config. do
Painel** (rótulo curto no menu — o nome completo cortava; o título da
tela mantém "Configurações do Painel"; `/index.php/painel_configuracoes`), no padrão das
Configurações do sistema do MapOS, numa **tela única agrupada por
módulo** (Edgar, 2026-12-12; substitui a grade de cards/botões +
chips de 2026-12-10): todos os módulos listados de uma vez, cada
um um **grupo recolhível** (`<details>`, funciona sem JS) com as
seções também recolhíveis dentro (Relatórios sempre por último),
campos alinhados em grade, ações da central e prévias na seção
declarada; **Permissões** é um grupo recolhível próprio na mesma
tela (matriz grupo×permissão, módulos recolhíveis pela
linha-cabeçalho) e Sobre fecha a lista. **Busca única no topo**
filtra módulos/seções/campos/ações/permissões e abre os grupos que
casam (campo escondido continua no formulário); **Expandir tudo /
Recolher tudo**; **Salvar por seção/permissões** + **Salvar tudo**
fixo no rodapé (só formulários alterados — marca "alterado" no
grupo/seção — em sequência pela fila única, mensagem final
resumida). Menu Extras (`?modulo=slug`, `?aba=permissoes|sobre` ou
`?modulo=slug&aba=Seção`) abre a tela já com o grupo certo aberto
e rolando até ele; sem pedido, abre o primeiro módulo com
configurações. IDs de campo levam o slug do módulo (chave igual em
dois módulos não duplica id). A tela é do **Core** (não é
um módulo do catálogo): controller `Painel_configuracoes.php`, view
`painel_configuracoes/index.php` e o JS de busca
`assets/js/pm_painel_configuracoes.js` ficam embutidos como strings
no `lib.php` (`painelConfigCentralControllerSource()` /
`painelConfigCentralViewSource()` / `painelConfigCentralJsSource()`) e são (re)instalados na base a cada
deploy, atualização automática ou reativação de qualquer módulo
(`installPainelConfigCentral()`, chamado por
`deployModuleToInstallation()`, `autoUpdateModuleDeployments()` e
`reactivateModuleOnBase()`), sempre com backup prévio dos arquivos
substituídos em `application/backups/modules/painel-configuracoes_*`.

Na instalação o Core também:

- registra o item de menu Extras **"Config. do Painel"**
  (`registerMaposExtrasMenuItem`, slug `painel-configuracoes`, rota
  `painel_configuracoes`; item já implantado com o nome longo é
  renomeado no lugar, sem duplicar — o registro remove o bloco do
  mesmo slug e reinsere);
- registra as rotas `Painel_configuracoes/index|salvar` no
  `application/config/permissions_map.php` pelo mesmo patch
  `php_config` dos módulos (backup + checagem de sintaxe, âncora
  `$config['permissions_map'] = [`; em base sem esse arquivo o patch
  é opcional e ignorado);
- grava a chave própria da central com
  `writeModulePainelConfig(..., 'painel-configuracoes')` em
  `application/cache/pm_painel-configuracoes_painel.json` (URL do
  Painel + chave; a chave antiga é revogada a cada reinstalação, como
  nos módulos).

**Remoção/desativação:** desinstalar ou desativar um módulo **não**
remove a central nem revoga a chave dela — a central permanece
enquanto houver módulo na base (e, mesmo sem nenhum, abre mostrando a
lista vazia). Só a chave do módulo removido é revogada, como antes.
A central só deixa de existir se o Core parar de implantá-la.

## Como um módulo declara configurações (`configSchema`)

No manifesto `mapos-module.json`, lista de campos:

```json
"configSchema": [
  {"key": "desconto_max_pct", "label": "Desconto máximo (%)",
   "type": "number", "defaultValue": 10, "section": "Caixa",
   "help": "Teto de desconto que o operador pode conceder.", "min": 0, "max": 100},
  {"key": "exigir_cliente", "label": "Exigir cliente na venda",
   "type": "boolean", "defaultValue": false, "section": "Caixa",
   "help": "Impede finalizar sem cliente identificado."}
]
```

- `key` (obrigatória, `[A-Za-z][A-Za-z0-9_.-]*`, única no módulo),
  `label`, `type` ∈ `text|number|boolean|select|textarea|secret`,
  `defaultValue`, `options` (só `select`, lista de `{value,label}`),
  `section` (agrupa os cards; padrão `Geral`), `help` (texto de ajuda
  sob o campo). `number` aceita `min`/`max` opcionais.
- Campo sem `key` válida ou com `type` desconhecido é descartado na
  normalização (`moduleConfigSchemaNormalize()`), sem quebrar a
  central. **Tipo `secret`** (chave de API etc., 1.8.9m): gravado
  cifrado com a `app_key` do Painel (contexto
  `config:<slug>:<chave>`), leitura/tela só devolvem a máscara
  `••••••••` (ou vazio), campo vazio ao salvar mantém o gravado,
  `REMOVER` apaga, auditoria registra só `[configurado]/[removido]`
  e o claro só sai por `moduleConfigSecretValue()` no servidor do
  Painel — nunca p/ navegador, base ou log. Módulo sem `configSchema` (ou vazio) aparece na central
  como **"sem configurações"**.
- Subir a versão do módulo ao mudar o schema (regra geral do guia).
- **Tema não é configuração** (Edgar, 2026-12-10): não declarar
  `themeMode`/"Tema visual" — a tela segue explicitamente a escolha
  do MapOS (variáveis `--mapos-*`). Campo `themeMode` de versão
  antiga é descartado na normalização e o valor salvo é ignorado
  (`moduleConfigEffective()` força `themeMode: "auto"`; backends de
  Importar/Exportar, Relatórios e Crediário idem). Exceções: PDV
  mantém o tema próprio da tela isolada; na TV, o que é exibido é
  escolha do usuário (não há `themeMode`).
- Rótulo curto (sem repetir o nome da seção) e ajuda de 1 frase:
  detalhe longo vai para a ajuda "?" do módulo, não para o campo.

## Armazenamento (decisão)

Os valores vivem **no banco do Painel**, por instalação + módulo —
o Painel é o dono do dado (regra "dados só pelo Painel"); a base só
recebe a tela de apresentação e, nas chaves legadas abaixo, a cópia
sincronizada onde o módulo já lê hoje. Tabelas criadas em
`ensurePainelSchema()` → `ensureModuleConfigSchema()` (SQLite e
MySQL):

- `ext_module_config_values` (`installation_id`, `module_slug`,
  `config_key`, `value_json`, `updated_by`, `updated_at`; único por
  instalação+módulo+chave);
- `ext_module_config_audit` (`installation_id`, `module_slug`,
  `config_key`, `old_value_json`, `new_value_json`, `usuario_id`,
  `usuario_nome`, `created_at`) — uma linha por chave cujo valor
  efetivo mudou ao salvar.

Valor efetivo de um campo = `defaultValue` do schema ← valor salvo no
Painel ← **valor legado atual, se existir** (migração transparente,
ver sincronização abaixo). Tudo convertido/valido contra o schema.

## Rotas (`api/modulos.php`, via `index.php?api=modulos&route=...`)

| Rota | Quem | O quê |
|---|---|---|
| `GET config` | módulo autenticado e ativo | `{module, schema (com value), values}` do próprio módulo |
| `GET config/central` | só chave core `painel-configuracoes` | módulos instalados/ativos na instalação: slug, nome, versão instalada, `has_config`, schema com valores, `values`; sem schema entra com listas vazias e `mensagem: "sem configurações"` |
| `POST config/central` | só chave core **e** `usuario_admin=true` no corpo (senão 403) | salva `{module_slug, section, values, usuario_id, usuario_nome, usuario_admin}` validando contra o schema (tipo, opções do select, número/min/max); chave desconhecida ou de outra seção → 422 com `erros` por campo e **nada** é gravado; sucesso devolve `saved`, `changed`, valores atuais e `avisos` (sincronização legada) |
| `GET ping` | qualquer chave | como antes; módulo com schema ganha `config` + `config_schema`; chave da central ganha `central: true` |

Autenticação: a chave da central **não** tem módulo/deployment no
catálogo e só acessa `health`, `ping` e `config/central*` — qualquer
outra rota cai no gate de deployment (403). Módulo comum chamando
`config/central` recebe 403; a chave da central chamando `config`
também. Salvar exige módulo instalado/ativo naquela instalação
(409 se não estiver).

## Permissão

A tela central só abre para **admin da base** — mesmo critério de
Pedidos/Bancada: usuário id 1 ou grupo de permissão 1
(`id_admin`/`permissao` da sessão). Não-admin vê a mensagem de acesso
restrito (sem listar módulos/valores) e o `salvar` dele é barrado na
tela **e** no Painel (POST sem `usuario_admin=true` → 403). A chave da
central nunca vai ao navegador: o controller chama o Painel
server-side, como os demais módulos.

Visual: **mesma interface das Configurações do sistema da base**
(`views/mapos/configurar.php`): contêiner `max-w-4xl`, título
`text-heading-xl`, grupos recolhíveis por módulo/seção (sem
`component('tabs')`, sem faixa rolável para o lado e sem moldura
colorida — borda neutra do tema), grade
`sm:grid-cols-2` alinhada ao topo com os componentes nativos de
campo (`switch`/`input`/`select`/`textarea`; só textarea em
`sm:col-span-2` — switch em meia largura, 2 por linha no PC, senão
seção com muitos switches vira rolagem sem fim), `component('alert')`
nas mensagens (verde sucesso, amarelo com avisos, vermelho só
falha real), Salvar por seção à direita no fim da seção e Salvar
tudo fixo no rodapé da viewport, `component('button')` primário
com ícone `save` e
`data-rotulo-carregando`. Base sem a biblioteca de componentes
(`component()` ou arquivos em `views/components/` ausentes):
fallback com marcação própria e CSS escopado nas variáveis
`--mapos-*` do tema, nas mesmas métricas. Regra anti-rolagem
(guia, itens 48/74): busca única progressiva no topo — JS externo
`assets/js/pm_painel_configuracoes.js` implantado junto (CSP
`script-src 'self'`), filtrando só por esconder e abrindo os
grupos que casam, sem tirar campo do formulário (limpar a busca
restaura o abre/fecha anterior); **permissões de todos os módulos
na mesma tela** (grupo próprio, não dentro de cada módulo):
matriz compacta
**grupo × permissão** no padrão da tela nativa de permissões da
base (linhas = permissões agrupadas por módulo, colunas = grupos
com contador "x de y" e marcar/desmarcar tudo por coluna, tabela
fixa em 100% sem rolagem lateral no PC e no celular, grupo
administrador travado com tudo marcado; linha-cabeçalho de cada
módulo recolhe as permissões dele), **um Salvar só** para todos os
grupos (POST em lote `grupos[]`, validando todos antes de gravar;
formato antigo de um grupo continua aceito na API e no
controller). Salvar tudo fixo no rodapé (`position:sticky`) salva
só os formulários alterados (dirty por fotografia dos valores, sem
o CSRF) em sequência. No grupo do PDV há atalho para a
administração do PDV (instalador do caixa, `pdv/admin`). Módulo
sem `configSchema` aparece no grupo dele como "sem
configurações" (ajuda "?" continua).

## Salvar sem 403 de token velho

O CSRF da base regenera a cada POST: salvar com token velho (outra
aba, outro salvar/ação antes) caía em **403 cru** (bug do Edgar).
Padrão dos itens 58/60/72 do guia, em **todas** as ações de salvar
da central (seções, permissões e `centralActions` POST): o JS
serializa os POSTs numa fila única, renova o token do cookie
(`csrf-cookie-name`) e da rota de estado (`painel_configuracoes/
ajax_estado`, só admin, devolve `csrf_hash`) ou da resposta, faz
parse seguro e, num **403 sem JSON, renova e repete uma vez**;
persistindo, mostra mensagem amigável com diagnóstico (rota +
sessão/permissão), nunca o 403 cru. `salvar`/`salvar_permissoes`
respondem JSON para ajax (`ok/tipo/mensagem/csrf_hash`, erro de
negócio em 422 com JSON) e mantêm flash + redirect no envio comum
(sem JS o POST clássico continua). Ações POST usam redirect manual
(3xx = sucesso, recarrega p/ flash/lista); ações GET (baixar
instalador) não têm CSRF e seguem normais.

## Sem entrar e sair

Não há navegação entre módulos/seções: tudo está na tela, abrir/
recolher é `<details>` nativo. Salvar é sem refresh (JSON acima);
ação POST com sucesso recarrega só o conteúdo de `#pm-config-app`
via fetch (conteúdo antigo fica visível, esmaecido, até o novo
chegar — sem piscar), mantendo busca e rolagem e religando o
conteúdo novo (scripts de prévia são reexecutados; ajuda "?" usa
delegação no documento). Falha de fetch cai para a navegação
clássica e, sem JS, details + POST clássico por seção funcionam
(progressivo).
Rodapé discreto de conexão/versão do Painel.

## Sincronização com configurações legadas

Para a central ser o lugar principal **sem quebrar as telas atuais**,
ao salvar na central as chaves conhecidas são escritas também onde o
módulo já lê hoje; e, na leitura, o valor legado atual tem
preferência (o que a tela antiga gravou aparece na central). Se a
sincronização falhar, o valor fica salvo no Painel e a resposta traz
`avisos` (mensagem amarela na tela).

| Módulo | Chaves da central | Destino legado |
|---|---|---|
| `mapos-pdv` | `exigir_cliente`, `desconto_max_pct`, `sangria_exige_admin`, `comprovante_largura_mm`, `comprovante_cabecalho`, `comprovante_rodape`, `fiado_prazo_dias` | `app_pdv_config` na base (via `ensurePdvSchema` + `pdvSalvarConfigChave`) |
| `mapos-equipamentos` | `garantia_meses`, `exigir_imei_celular` (aliases `garantiaMesesPadrao`, `exigirImeiCelular`) | `app_equipamentos_config` (via `ensureEquipamentosSchema` + `equipSalvarConfigChave`) |
| `mapos-topbar-relogio` | `showSeconds`, `showDate`, `showWeather`, `timezone`, `weatherRefreshMinutes`, `syncServerTime` | `application/cache/pm_relogio_clima.json` na base (merge, preservando chaves que o snippet/controller do Relógio usa e a central não conhece, ex. `defaultCity`) |

O mapa vive em `moduleConfigLegacyMap()`; chave nova de módulo novo
não precisa de legado — nasce só no Painel e o módulo lê pela rota
`config` (ou pelo `ping`).

## Limites honestos

- A preferência pelo valor legado na leitura significa: se alguém
  mudar a configuração pela tela antiga do módulo depois de salvar na
  central, a central passa a mostrar o valor da tela antiga (é a
  migração transparente pedida; salvar na central regrava os dois).
- `usuario_admin` é declarado pelo controller da base (sessão do
  MapOS), como em Pedidos/Bancada — o Painel não tem como conferir a
  sessão da base; quem tem a chave da central + declara admin salva.
  Por isso a chave fica só no servidor da base (cache 0640).
- Auditoria registra mudança de valor efetivo; salvar o mesmo valor
  não gera linha de auditoria (mas regrava valor e sincroniza legado).

## Ajuda embutida ("?") do módulo

O manifesto pode declarar `ajuda: {objetivo, secoes:[{titulo,
itens[]}]}`. O Core normaliza (`moduleAjudaNormalizar`), acrescenta
Permissões/Relatórios das declarações do manifesto e serve em
`GET config` (próprio módulo) e `GET config/central` (por módulo,
botão "?" na central, inclusive módulo sem tela como o Relógio).
Os assets comuns `assets/css/pm_ajuda.css` e
`assets/js/pm_ajuda.js` são instalados na base junto da central;
a tela do módulo só inclui o botão com o JSON escapado. Exceções:
caixa do PDV e telas públicas/operacionais de exibição não têm "?".

## Ações e prévias da central (`centralActions` / `centralPreview`)

Instalação e configuração de uso único não ocupam a tela de uso
diário do módulo: o que não é campo (`configSchema`) declara-se como
**ação da central** no manifesto e aparece na seção declarada de
Extras → Configurações do Painel → módulo (ex.: PDV v1.6.10 —
baixar instalador genérico/por caixa/por terminal, gerar token,
criar caixa e vincular terminal na seção "Instalador do caixa",
junto das opções do terminal; a Retaguarda ficou só com o uso
diário). Seção só de ação também ganha aba.

```json
"centralActions": [
  {"id": "instalador", "label": "Baixar instalador", "section": "Instalador",
   "description": "…", "route": "pdv/instalador", "method": "GET", "primary": true},
  {"id": "por-terminal", "label": "Gerar token e baixar", "section": "Instalador",
   "route": "pdv/novo_token_terminal", "method": "POST",
   "csrfTokenRoute": "pdv/ajax_token", "confirm": "Invalida o antigo. Continuar?",
   "items": {"fonte": "pdv/admin/terminais", "lista": "terminais",
             "labelTemplate": "{nome} · caixa {caixa_nome} · {ativo}",
             "params": {"id": "id", "nome": "nome"}, "emptyLabel": "Nenhum terminal ainda."}},
  {"id": "criar-caixa", "label": "Criar caixa", "section": "Instalador",
   "route": "pdv/salvar_caixa", "method": "POST", "csrfTokenRoute": "pdv/ajax_token",
   "fields": [{"name": "nome", "label": "Nome", "type": "text", "required": true},
              {"name": "caixa_id", "label": "Caixa", "type": "select", "required": true,
               "optionsFrom": {"fonte": "pdv/admin/terminais", "lista": "caixas",
                               "valueField": "id", "labelTemplate": "{numero} — {nome}"}}]}
]
```

- `route` é rota **da base** (caminho simples, sem URL): continua
  protegida pela permissão do módulo no `permissions_map` — a central
  (só admin) apenas renderiza link/formulário. GET vira link (download
  sem CSRF); POST vira formulário com o CSRF da base.
- `items.fonte`/`optionsFrom.fonte` são rotas GET da API do próprio
  módulo, resolvidas pelo Core no `config/central`
  (`moduleCentralActionsResolver`, despacho interno
  `moduleApiDispatchInterno`, `usuario_admin=1`); só rótulo +
  `params` declarados voltam — nenhum token/segredo. Fonte que falha
  vira aviso amarelo na ação, sem derrubar a central.
- `csrfTokenRoute`: rota GET do módulo que devolve `{csrf_hash}`
  (ex.: `pdv/ajax_token`). O JS da central serializa os envios,
  renova o token antes do POST e atualiza todos os formulários da
  tela — padrão fila/renovação dos módulos (sem 403 por token velho
  após salvar seção ou gerar QR da prévia). `confirm` pede confirmação.
- `fields`: `text|number|select|checkbox` (+ `required`,
  `placeholder`, `checked`, `options`/`optionsFrom`).
- `sectionFirst: true` numa ação: a seção dela vira o primeiro chip
  e a aba padrão do módulo na central — é assim que tela
  administrativa grande entra como **subitem/aba dentro das
  configurações** (ex.: Gerenciador de Impressões, Etiquetas v2.0.1:
  `"extraMenu": false` + ação "Abrir o Gerenciador de Impressões").
  Nenhum módulo cria grupo/item "Configurações" no menu Extras:
  rótulo reservado do Core (único ponto de entrada é Extras →
  Config. do Painel); deploy com esse rótulo não cria, remove o
  bloco antigo inteiro com backup e avisa, e (re)instalar a central
  limpa duplicado legado em base já instalada.
- **Senha/credencial não é configuração**: ação com campo
  `password` ou rota/id de senha (ex.: definir/remover senha do
  operador do PDV) é descartada na normalização
  (`moduleCentralActionsNormalize`) e nunca aparece na central,
  mesmo se manifesto antigo ainda a declarar — dado administrativo
  fica na tela administrativa do módulo (senha do operador do PDV:
  só na Retaguarda/Frente de Caixa, sem duplicar na central).

**Select dinâmico no `configSchema`**: campo `select` pode declarar
`optionsFrom` (mesmo contrato acima) + `valuePattern` (regex do valor
combinado, ex. `todos_tv|grupo:[1-9][0-9]*|dispositivo:[1-9][0-9]*`).
O Core resolve a lista viva no `config/central`
(`moduleConfigSchemaResolverOpcoes`); valor atual fora da lista
continua visível como inativo/removido, fonte que falha avisa na
ajuda do campo e ao salvar vale o `valuePattern` (o backend
consumidor valida existência/ativo com fallback avisado). Exemplo:
destino da chamada de clientes do PDV/TV (`chamada_cliente_destino`),
listando dispositivo/grupo nomeados em vez de pedir id digitado.

**Prévia ao vivo** (`centralPreview`, objeto ou lista): editor com
exemplo na própria seção (ex.: bobina do comprovante e fundo do PDV).
A central renderiza o contêiner e carrega o asset do módulo já
implantado na base, versionado pela versão do módulo; o JS do módulo
lê os campos `cfg[...]` e desenha com o **mesmo renderizador** da
tela real. `data` vira `data-*` na raiz (chave `url-*` recebe
`site_url()`), incluindo `data-csrf-name/hash` para POSTs da prévia
(QR). Sem JS, a prévia some e os campos salvam normalmente.

```json
"centralPreview": [{"section": "Comprovante", "label": "Exemplo ao vivo",
  "assetJs": "assets/js/pm_pdv.js", "assetCss": "assets/css/pm_pdv.css",
  "containerId": "pm-pdv-comprovante-previa", "rootId": "pm-pdv-app",
  "rootClass": "pm-pdv-admin",
  "data": {"pagina": "central-previa", "url-qr-comprovante": "pdv/ajax_qr_comprovante",
           "url-token": "pdv/ajax_token"}}]
```

Chaves compostas do PDV: formas de pagamento (`forma_*` booleanos) e
permissões do caixa (`permissao_desconto|cancelar|fechar` select
operador/admin) são campos simples na central e sincronizam com
`formas_ativas`/`permissoes` do `app_pdv_config`
(`moduleConfigLegacyValues/SyncLegacy`); desligar todas as formas é
recusado no salvar (422, nada gravado).
