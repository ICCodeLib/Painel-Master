# Criar um módulo externo do zero — guia completo

**Autor/Criador do Painel Master e dos módulos:** Edgar Meireles ·
Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Este guia basta para um terceiro criar, importar, implantar e testar um
módulo de recurso extra que integra a um módulo base (hoje MapOS) pelo
**Painel Master (Módulo Core)**. Modelo pronto: módulo
`mapos-exemplo` (Exemplo Mínimo v1.0.0) no pacote de módulos.

## 1. Regras que não podem ser quebradas

1. **Dados só pelo Painel.** A tela do módulo é apresentação: nunca SQL
   em tabela nativa da base, nunca credencial da API da base no módulo,
   nunca chamada direta à base. Tudo via
   `<painel>/index.php?api=modulos&route=<rota>` com a chave da
   instalação (ver §5). Não use a pasta `api/` do Painel na URL (há
   hospedagem que não a serve).
2. **Edição de arquivos da base só pelo Painel**, ao importar/atualizar,
   com backup prévio e restauração — é o deploy que copia `files/` e
   aplica `codePatches`. O módulo nunca se auto-instala.
3. **Tema da base**: CSS com variáveis `--mapos-*` (com fallback),
   acompanhando claro/escuro; sem visual paralelo.
4. **CSS/JS embutidos com nonce CSP** (`segurancaNonceAtual()`), assets
   versionados (`?v=x.y.z`). Sem nonce o navegador bloqueia.
5. **Responsivo PC + celular** desde o desenho.
6. **Módulo de dados tem relatório** em tela própria, dados pelo Painel.
7. **Configuração na central** (Extras → Configurações do Painel) via
   `configSchema`; sem tela de configuração paralela.
8. **Rodapé padrão** em toda tela (ver §8) e **documentação própria**
   (README, CHANGELOG, docs) + versão sobe a cada geração.

## 2. Estrutura do pacote (ZIP importável)

```
meu-modulo/
  mapos-module.json          manifesto (obrigatório, na raiz do ZIP)
  README.md  CHANGELOG.md  LICENSE   (MIT, copyright do autor)
  docs/                      documentação do módulo
  files/                     espelho da base: o deploy copia daqui
    application/controllers/Meu_modulo.php
    application/views/meu_modulo/meu_modulo.php
    assets/css/pm_meu_modulo.css   (opcional; CSS crítico vai na view)
    assets/js/pm_meu_modulo.js     (opcional)
```

Importação: Painel → botão único **Importar / Atualizar** (aceita vários
arquivos; identifica Core/módulo/pacote). A **guarda de versão** lê só o
manifesto dentro do ZIP, sem extrair: versão mais antiga que a do
catálogo/instalada é bloqueada; mesma versão reimporta com aviso.
Depois de importar, o modal oferece instalar/atualizar nas bases
associadas (com backup preventivo) ou "Só no catálogo" — nesse caso,
instala depois por "Instalar / Associar" no card.

## 3. Manifesto `mapos-module.json` — todos os campos

| Campo | Obrigatório | Significado |
|---|---|---|
| `slug` | sim | Identificador único, kebab-case (`mapos-exemplo`). Define o arquivo de chave `application/cache/pm_<slug>_painel.json`. |
| `name` | sim | Nome exibido nos cards. |
| `version` | sim | Semver `x.y.z`; sobe a cada geração (guarda de versão). |
| `description` | sim | Resumo curto do card. |
| `author` / `license` | sim | Autor e licença (módulos oficiais: Edgar Meireles, MIT). |
| `minPhpVersion` | sim | `8.5.0` (padrão atual). |
| `minPanelVersion` | sim | Versão mínima do Core. |
| `minMaposVersion` / `maxMaposVersion` | recomendado | Faixa da base; `maxMaposVersion: null` = sem teto. |
| `maposRoute` | sim | Rota principal **sem prefixo** (`exemplo`, nunca `/index.php/exemplo`). |
| `extraMenu` | sim | Objeto `{group:"Extras",label,route,icon,permission}` cria item no menu Extras; `icon` é nome **Lucide** do sprite da base (`wrench`, `barcode`…; legado `bx-*` é traduzido) e `permission` é o código que esconde o item de quem não pode abrir; **`false`** = sem item (deploy remove item antigo com backup). Ausência ≠ opt-out (legado ganha item). |
| `permissions` | sim p/ tela | Lista de `{code,label,description,defaultProfiles}` (`code` `pm*`; perfis admin/caixa/tecnico/vendedor/todos). Deploy concede aos grupos da base; rotas usam `['pmCodigo','cSistema']`; admin ajusta na central. Ver `PERMISSOES-MODULOS.md`. |
| `requiresModules` | se depender | Lista de slugs que precisam estar ativos na mesma base (ex.: Bancada → `["mapos-pedidos-trocas"]`). Instalar/reativar sem a dependência e desinstalar/desativar a dependência com dependente ativo são bloqueados. |
| `configSchema` | se tiver config | Lista de `{key,label,type,defaultValue,section,help,options?}`; `type`: text/number/boolean/select/textarea. Aparece na central; só admin da base altera; auditoria no Painel. |
| `reports` | se tiver relatório | Lista de `{id,titulo,descricao,rota,fonte}`: `rota` = rota da tela do relatório na base (ex.: `exemplo/relatorios`), `fonte` = rota da API de módulos que gera os dados. Com o módulo Relatórios Avançado instalado, aparece na área centralizada de relatórios (card abre a rota no seu módulo). Exige também `relatorios_ativos` no `configSchema` (ver §6.1). |
| `files` | sim | Lista dos arquivos de `files/` que o deploy copia (caminhos relativos à raiz da base). |
| `codePatches` | sim p/ tela | Patches na base (ver §4). |
| `apiEndpoints` | recomendado | Documentação das rotas da tela `[{method,path,purpose}]`. |
| `dbMigrations` | se tiver tabela própria | Declaração das tabelas `app_*` (prefixo configurável). Quem cria é o **backend no Core**, não o módulo. |
| `schemaVersion`/`panelSpecVersion`/`moduleId`/`category`/`targetArea`/`requiredCapabilities` | recomendado | Metadados de catálogo/compatibilidade (copie do exemplo). |
| `aliases` | opcional | Slugs antigos aceitos na importação. |

## 4. Controller, rotas e patches

- Controller estende **`MY_Controller`**, renderiza com **`layout()`**
  (nunca carregar topo/rodape direto — gera HTTP 500 na base v6).
  Controller público (`CI_Controller`) é exceção declarada (ex.: entrada
  direta do caixa `Pdv_caixa`, site público) e precisa de justificativa.
- **Toda rota pública do controller** entra no `permissions_map.php` da
  base via patch `php_config` do manifesto, senão a base nega (404/home):

```json
"codePatches": [{
  "id": "patch_permissao_rota_v6",
  "patchType": "php_config",
  "targetFile": "application/config/permissions_map.php",
  "anchor": "$config['permissions_map'] = [",
  "insertedSnippet": "    'Exemplo' => ['index' => '*', 'relatorios' => '*'],",
  "optional": true,
  "description": "Registra as rotas do módulo no mapa de permissões."
}]
```

- Outros patches (sem `patchType`) inserem snippet marcado após uma
  âncora num arquivo da base (ex.: widget na topbar, aba numa tela
  nativa). Use o mínimo, sempre com marcador removível: desativar/
  desinstalar remove o snippet e restaura backup. Âncora não encontrada
  ou PHP inválido = patch ignorado com aviso amarelo, arquivo intacto.
- **Menu Extras**: quem injeta é o deploy a partir de `extraMenu`;
  `route` sem prefixo. `extraMenu:false` remove item antigo.
- **Câmera/microfone/tela cheia**: a base envia
  `Permissions-Policy: camera=(), microphone=(), ...`. Módulo que usa
  libera só o necessário na própria tela, no controller antes de
  renderizar, ex.:
  `header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(), payment=(), usb=(), accelerometer=(), gyroscope=(), magnetometer=()')`
  e, com preview de gravação, acrescenta `media-src 'self' blob:` à CSP
  existente. JS mostra o nome do erro (`NotAllowedError` etc.).

## 5. API de módulos (dados pelo Painel)

Endpoint: `POST|GET <painel>/index.php?api=modulos&route=<rota>`,
header `X-Module-Key: <chave>` (ou `Authorization: Bearer <chave>`).
A chave é por instalação+módulo, emitida pelo deploy e gravada só em
`application/cache/pm_<slug>_painel.json` junto de `painel_url`
(derivada do endereço atual do Painel — nunca fixe URL no módulo).
No Painel a chave fica só como hash; emitir nova revoga a anterior.
**A chave nunca vai ao navegador**: quem chama é o controller
(server-side), e o usuário vai da sessão da base
(`usuario_id`/`usuario_nome`/`usuario_admin` no corpo/query — o
navegador não pode forjar).

Resposta sempre JSON:
`{ok:true, apiVersion, timestamp, data:{...}}` ou
`{ok:false, apiVersion, timestamp, error:{code,message,treatment,...}}`.
`treatment` é a tratativa padronizada do erro (o que fazer). Erro de
comunicação na tela deve mostrar a URL chamada **sem a chave**.

Rotas disponíveis a qualquer módulo ativo/conectado:

| Rota | Uso |
|---|---|
| `health` | Pública; estado do serviço. |
| `ping` | Instalação/módulo/deployment + config efetiva (se declara schema). |
| `config` (GET) | `schema` + `values` das próprias configurações. |
| `mapos/clientes\|produtos\|usuarios\|grupos\|os\|vendas` (GET) | Leitura nativa via APIv2 da base, pelo Painel. Query: `pagina`, `por_pagina`, `busca`. |
| `cadastros/cliente\|produto\|usuario` (POST) | Cadastro rápido (mesmo padrão de Pedidos/PDV). |
| `pedidos/*`, `trocas/*`, `bancada/*`, `pdv/*`, `equipamentos/*`, `transferir/*` | Domínios dos módulos oficiais (ver docs de backend de cada um). |

Erros comuns: `401 UNAUTHORIZED` (chave inválida/revogada),
`403 MODULE_DISCONNECTED` (não implantado/desativado/desconectado),
`403 MODULE_INCOMPATIBLE`, `404 NOT_FOUND` (rota inexistente — confira
se o Core já tem a rota), `405 METHOD_NOT_ALLOWED`,
`422 VALIDATION`, `409 CONFLICT`/códigos de domínio,
`502 BASE_UNREACHABLE`/`MAPOS_API_ERROR` (base/APIv2), `503 NOT_INSTALLED`.

**Limite honesto — backend de domínio novo:** não há plugin genérico de
backend. Um módulo externo usa as rotas acima (leitura, config,
cadastros). Dados próprios novos (tabelas `app_*` + rotas próprias)
exigem backend no Core (`moduleApi<Nome>()` em `lib.php` + despacho em
`api/modulos.php`, tabelas criadas por `ensure<Nome>Schema()` no banco
da base com prefixo configurável, acessadas só pelo Painel) — como
PDV/Equipamentos/Importar-Exportar. Não crie tabela nem rota por fora.

## 6. Configurações centrais

Declare `configSchema` (§3) e leia com `route=config` (ou `ping`).
Valores ficam no banco do Painel, por instalação+módulo; a central
(Extras → Configurações do Painel) só deixa admin da base alterar e
guarda auditoria. Contrato completo: `CONFIGURACOES-MODULOS.md`.

## 6.1 Relatórios (obrigatório avaliar; centralizados)

Módulo com fluxo de dados gera relatório com informações relevantes
ao domínio (totais por status/tipo/período, pendências/vencimentos),
em tela própria, com dados pelo Painel — já na primeira versão. Para
ele aparecer também na **área centralizada** (módulo Relatórios
Avançado, quando instalado na base), declare no manifesto:

```json
"reports": [{"id": "exemplo", "titulo": "Relatório do Exemplo",
  "descricao": "Totais por status e período.",
  "rota": "exemplo/relatorios", "fonte": "exemplo/relatorios"}],
"configSchema": [{"key": "relatorios_ativos",
  "label": "Relatórios centralizados", "type": "boolean",
  "defaultValue": true, "section": "Relatórios",
  "help": "Ligado (padrão): os relatórios aparecem só na área de relatórios (módulo Relatórios Avançado), quando ele estiver instalado nesta base, e somem da tela deste módulo. Desligado: voltam a aparecer neste módulo e somem da área central. Sem o módulo Relatórios instalado, continuam neste módulo."}]
```

O Painel agrega genericamente os `reports` dos módulos instalados e
ativos na base (`relatorios/catalogo` → `modulos`, agrupado por
módulo) e a área central mostra cards que abrem a `rota` no seu
módulo. Com `relatorios_ativos` ligado e Relatórios instalado, sua
tela **esconde menu/abas/botões de relatório** (só a área central
exibe): leia `relatorios.ocultar_no_modulo` da rota `config`/`ping`
e esconda só quando `true`. `relatorios_ativos=false` volta a
mostrar no módulo e esconde da área central. **Sem o módulo
Relatórios instalado, nada some**: seu relatório continua na sua
tela — nunca remova a rota por causa da centralização (o card
central abre ela). Contrato completo: `docs/RELATORIOS-BACKEND.md` e item
35 do `docs/GUIA-NOVOS-MODULOS.md`.

## 7. Tela: tema, CSP, responsivo

- Wrapper com id próprio (`#pm-<modulo>-app`) e CSS escopado nele,
  embutido na view com `nonce="<?= segurancaNonceAtual() ?>"` +
  arquivo externo idêntico versionado. Confira que o id do wrapper é o
  mesmo do CSS (divergência = tela sem formatação).
- Cores de `var(--mapos-*, fallback)`: `--mapos-primary`, `-surface`,
  `-surface-subtle`, `-border`, `-text`, `-muted`, `-field`, `-input`,
  `-ring`, `-danger-soft/ink`, `-success-soft/ink`, `-warning-soft/ink`,
  `-info-soft/ink`, `-neutral-soft/ink`, `-bg`.
- Mensagens: verde sucesso, amarelo sucesso com avisos, vermelho só
  falha real. Consoles/listas com mais recentes no topo.

## 8. Rodapé padrão (obrigatório em toda tela)

```
Integração extra via Painel Master · Painel vX · <Módulo> vY · © <ano> Edgar Meireles · GitHub
```
GitHub = link para https://github.com/ICCodeLib/-Map-OS---Painel-Extra
(`target="_blank" rel="noopener"`). Sem conexão, prefixar
"Sem conexão com o Painel ·". Versão do Painel vem de `apiVersion` da
resposta; a do módulo, de constante no controller igual ao manifesto.
Widget embutido e comprovante impresso ficam fora.

## 9. Ciclo de vida no Painel

- **Importar**: guarda de versão → catálogo → modal instalar/atualizar
  nas bases (backup preventivo, vínculo `requiresModules` respeitado,
  dependência instala antes).
- **Implantar/atualizar**: copia `files/`, aplica patches, injeta menu
  Extras (ou remove, se `extraMenu:false`), grava
  `pm_<slug>_painel.json` (URL + chave), cria tabelas próprias pelo
  backend do Core.
- **Desativar**: oculta tudo do módulo na base (menu/telas), mantém dados.
- **Reativar**: regrava URL/chave e menu; exige dependência ativa.
- **Desinstalar** (por base ou total+catálogo): remove arquivos,
  patches e interações da base com backup; tabelas só se marcado.
- Card do módulo confirma integração com a base: versões, estado,
  credencial, chave, backup, último teste.

## 10. Módulo de exemplo passo a passo (`mapos-exemplo`)

1. Manifesto com `extraMenu` objeto, `configSchema` (mensagem/limite),
   `files` e patch `php_config` (§3–4).
2. `Exemplo extends MY_Controller`, `layout()`, lê `pm_mapos-exemplo_painel.json`.
3. Tela lê `route=config` + `route=mapos/clientes` pelo Painel e lista.
4. `exemplo/relatorios`: relatório simples (total lido + config).
5. View com `--mapos-*`, nonce CSP, rodapé padrão, responsiva.
6. README/CHANGELOG/LICENSE (MIT, Edgar Meireles) e `docs/`.
7. ZIP com a estrutura do §2 → importar no Painel → instalar na base →
   abrir Extras → Exemplo (HTTP 200) → mudar a mensagem na central →
   conferir na tela e no relatório.

## 11. Checklist de integração (teste real antes de entregar)

- [ ] ZIP importa sem erro; guarda de versão bloqueia versão antiga.
- [ ] Instala na base (backup registrado); menu Extras aparece (ou não,
      se `extraMenu:false`); card mostra integração confirmada.
- [ ] Tela abre logado HTTP 200, formatada (CSS/nonce/tema claro+escuro),
      no PC e no celular; sem sessão, cai no login da base.
- [ ] Dados só pelo Painel (nenhum SQL/credencial no módulo); erro de
      comunicação mostra URL sem chave; `ping`/`config` respondem.
- [ ] Configuração aparece na central, salva (admin) e reflete na tela.
- [ ] Relatório acessível e com dados do período.
- [ ] Rodapé padrão com versões e crédito; README/CHANGELOG/docs prontos.
- [ ] Atualizar (versão+1) reimplanta sem quebrar; desativar oculta;
      desinstalar remove interações (backup restaurável).
- [ ] Dependência (`requiresModules`), se houver, bloqueia os dois lados.

Diagnóstico rápido de 404/tela quebrada: ver fim de
`GUIA-NOVOS-MODULOS.md`.
