# Guia de criação de novos módulos — erros que não podem se repetir

Registro das lições aprendidas em produção (2026-12-09), para todo módulo
novo já nascer no padrão certo.

## Checklist obrigatório de um módulo novo

1. **Manifesto** `mapos-module.json` com `slug`, `version`, `minPhpVersion`
   8.2.0 (piso do Core desde a 1.6.25m; o módulo roda dentro da
   base, que pode exigir PHP mais alto), `minPanelVersion` **real** (item 125: a maior geração do Core
   que introduziu alguma rota/recurso que o módulo usa — nunca um número
   decorativo nem zerado), `requiresModules` quando depender de outro
   módulo (ex.: Bancada depende de Pedidos).
2. **Rota sem prefixo**: declarar `maposRoute`/`extraMenu.route` só com o
   caminho (`bancada`, `pedidos`), **nunca** `/index.php/bancada`. O Core
   normaliza, mas rota com prefixo já gerou `/index.php/indexphp/...` e
   HTTP 404 no menu Extras.
3. **Controller** estende `MY_Controller`, renderiza com `layout()` e
   registra todas as rotas públicas no `permissions_map.php` via patch
   `php_config` do manifesto. Rota fora do mapa = acesso negado/404.
   Controller público é exceção declarada (ex.: Site público).
4. **Dados só pelo Painel**: tela é apresentação; chama
   `index.php?api=modulos&route=...` (não usar a pasta `api/`: há hospedagem que não a serve e devolve 404 "Página não publicada") com a chave gravada no deploy
   (`application/cache/pm_<slug>_painel.json`). Nunca SQL direto em
   tabela nativa, nunca credencial da API da base no módulo.
5. **URL do Painel**: quem grava é o deploy, derivada do endereço atual
   do Painel. Não fixar URL no módulo nem depender de configuração
   antiga (URL sem o caminho `/app` já gerou HTTP 404 na comunicação
   módulo → Painel). Erro de comunicação deve mostrar a URL chamada
   (sem a chave) para diagnóstico.
6. **CSS/JS da tela**: embutir o CSS crítico na própria view **com o nonce da CSP da base** (`segurancaNonceAtual()`; sem nonce o navegador bloqueia e a tela fica só texto) e versionar
   assets (`?v=x.y.z`). Arquivo externo pode não carregar (cache/CSP) e
   a tela fica só texto, como aconteceu com Pedidos/Bancada.
7. **Layout responsivo PC + celular** desde o desenho; widget na topbar
   escolhe o formulário de busca desktop visível (há 3 forms: mobile
   oculto, desktop e paleta) e no celular vai para segunda linha.
8. **Versão**: guarda de versão na importação bloqueia pacote mais
   antigo antes de extrair; subir a versão do módulo a cada geração e
   o codinome do Painel a cada arquivo gerado (1.4.x m).
9. **Vínculo**: dependência ativa na mesma base para instalar/reativar;
   desinstalar/desativar dependência com dependente ativo é bloqueado.
10. **Atualização/instalação**: importar atualiza o catálogo e abre o
    modal para instalar (módulo novo, onde ainda não está implantado)
    ou atualizar (onde já está) nas bases, com backup preventivo e
    respeito ao vínculo `requiresModules` (dependência instala antes).
    "Só no catálogo" não instala; depois é "Instalar / Associar".
11. **Teste real** no ambiente antes de entregar: implantar, abrir a
    tela logado (HTTP 200), exercitar o fluxo principal e conferir o
    console. Documentação individual (README, CHANGELOG, docs) sempre.
12. **Mensagens honestas**: verde sucesso, amarelo sucesso com avisos,
    vermelho só falha real. Consoles com mais recentes no topo.

13. **Câmera/microfone**: a base envia `Permissions-Policy: camera=(),
    microphone=(), ...`, que bloqueia o `getUserMedia` antes de o
    navegador pedir permissão. Módulo com câmera/microfone precisa
    liberar na própria tela, no controller antes de renderizar:
    `header('Permissions-Policy: camera=(self), microphone=(self), ...')`
    (resto bloqueado) e, se houver preview de gravação, acrescentar
    `media-src 'self' blob:` à CSP existente preservando o restante.
    O JS deve mostrar o nome do erro (`NotAllowedError` etc.) com
    orientação clara. (Bancada v1.0.7.)

## Onde mora o backend do módulo no Core (desde a 1.6.25m)

O `lib.php` monolítico foi quebrado por domínio em `lib/<dominio>.php`
(ex.: `lib/pdv.php` + `lib/pdv-api.php`, `lib/compras.php`,
`lib/tv.php`); o `lib.php` ficou só com bootstrap + `require_once` dos
domínios. Backend novo de módulo nasce no arquivo do domínio dono
(módulo novo = arquivo novo em `lib/` + um `require_once` no `lib.php`,
na posição correspondente), nunca de volta no `lib.php`. Dentro de
`lib/`, caminho da raiz do Painel é `dirname(__DIR__)` (não `__DIR__`).
Depois de mexer em qualquer domínio, rodar `php tests/run.php`: se a
superfície pública mudou de propósito (função nova/assinatura), regravar
o snapshot com `php tests/run.php --update-snapshot` e citar a mudança
na doc da geração. Mapa completo: `docs/PAINEL-MASTER-V1.6.25M.md` e
`docs/INVENTARIO-LIB-1.6.25M.md`.

## Ponte módulo→Painel: helper único + HMAC (desde a 1.6.25m)

Controller de módulo **não** copia `painel()` nem faz cURL próprio:
delega ao helper que o Core distribui no deploy
(`application/helpers/pm_painel_helper.php`), mantendo a assinatura
`painel()` do módulo:

```php
private function painel(string $route, string $method = 'GET', ?array $body = null, array $query = []): array
{
    $helper = APPPATH . 'helpers/pm_painel_helper.php';
    if (!is_file($helper)) { /* erro genérico; detalhe só admin */ }
    require_once $helper;
    $r = pm_painel_chamar($this->painelCfg, $route, $method, $body, $query,
        $this->usuarioAtual(), ['slug' => 'mapos-meu-modulo', 'timeout' => 60]);
    if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
    return $r;
}
```

Regras que o helper já garante (não reimplementar): assinatura HMAC v1
quando a config tem `key_id` (a chave não viaja), usuário da sessão
vencendo o corpo, erro sem URL p/ não-admin, `painel_url` http pública
recusada, TLS verificado. Backend novo no Core: registrar a família de
rota no gate de slug (`moduleRouteSlugGate` em
`lib/modulos-deploy.php`) — chave de outro módulo não chama a rota.

## Diagnóstico rápido de HTTP 404 em módulo

- URL com `indexphp` duplicado → rota do menu (item 2).
- Tela abre mas diz "Painel respondeu HTTP 404 em ..." → comunicação
  módulo → Painel (item 5); conferir
  `<painel>/api/modulos.php?route=health` no navegador.
- Tela só texto, sem formatação → CSS externo não carregou (item 6).
- Módulo "Disponível" no card → importado no catálogo, não instalado
  na base (item 10).

- Conferir que o wrapper da view tem o mesmo id/classe que o CSS usa como escopo (CSS escopado em `#pm-<modulo>-app` sem esse id no HTML = tela sem formatação).

- Toda tela de módulo exibe rodapé discreto: conexão via Painel, versão do Painel e versão do módulo (facilita verificação visual de erros).

- Tela de módulo usa o tema da base: referenciar as variáveis `--mapos-*` do tema (sempre emitidas) com fallback; não depender das classes utilitárias compiladas das views nativas, que podem não existir para classes novas.

14. **Relatórios obrigatórios**: todo módulo com fluxo de dados gera
    relatórios com informações relevantes ao seu domínio (totais por
    status/tipo/período, pendências e vencimentos, itens sem vínculo),
    em tela própria do módulo, com dados vindos pelo Painel.
    (Regra do Edgar, 2026-12-10, módulo Equipamentos.) E declara o
    relatório no manifesto para ele aparecer também na área
    centralizada — ver item 35.

15. **Configurações na central**: módulo com configuração declara
    `configSchema` no manifesto (`key`/`label`/`type`
    text|number|boolean|select|textarea/`defaultValue`/`options`/
    `section`/`help`) e ela aparece em Extras → Configurações do
    Painel (tela do Core, só admin da base), com valores no banco do
    Painel e auditoria. O módulo lê os próprios valores pela rota
    `config` da API de módulos (ou pelo `ping`); não criar tela de
    configuração paralela nem guardar configuração só na base.
    Chave que já existia em tabela/arquivo legado entra no mapa de
    sincronização do Core (`moduleConfigLegacyMap()`). Contrato
    completo: `docs/CONFIGURACOES-MODULOS.md`.

16. **Módulo sem item no menu Extras**: declarar `"extraMenu": false`
    no manifesto (opt-out explícito). O deploy não cria item e, numa
    base onde uma versão anterior já tinha item, **remove o item
    antigo** de `tema/menu.php` com backup prévio (mesmo padrão dos
    patches; falha de escrita vira aviso amarelo, não sucesso).
    Ausência de `extraMenu` **não** é opt-out: módulo legado só com
    `maposRoute` continua ganhando item, e o manifesto sintético da
    central de configurações não apaga o próprio item. Objeto
    `extraMenu` (`label`/`route`/`icon`) = item normal. `maposRoute`
    continua valendo como rota de dados/compatibilidade mesmo sem
    menu (ex.: Relógio v2.3.3: widget na topbar + rota
    `relogio_clima/clima`, preferências só em Extras → Configurações
    do Painel, e a rota antiga `relogio_clima` redireciona para a
    central). Módulo que sai do menu não mantém tela de interação
    própria nem grava configuração fora da central.


17. **Rodapé de integração padrão**: toda tela de módulo (e a central
    de configurações) exibe rodapé discreto:
    "Integração extra via Painel Master · Painel vX · <Módulo> vY ·
    © <ano> Edgar Meireles · GitHub", com link para
    https://github.com/ICCodeLib/-Map-OS---Painel-Extra
    (`target="_blank" rel="noopener"`). Sem conexão, prefixar
    "Sem conexão com o Painel ·". Widget embutido (topbar) e
    comprovante impresso ficam fora.

18. **Aba em tela da base + duplicata de permissão**: para entrar numa
    tela nativa (ex.: aba Equipamentos na OS, v1.0.3), patch mínimo
    após a âncora da faixa de abas injetando link para a tela do
    módulo + JS que move o link para a faixa — nunca editar
    controller/view nativos além do snippet marcado (desativar/
    desinstalar remove). E atenção: entrada antiga da mesma chave no
    `permissions_map.php` **sem marcadores**, depois do bloco novo,
    sobrescreve as rotas novas (última chave vence) e a tela cai para
    a home; o deploy `php_config` agora remove essa duplicata legada
    com backup prévio. Reativar módulo também regrava a URL do Painel
    derivada da requisição quando `public_base_url` não está
    configurada (desativar apaga o arquivo de config do módulo).

19. **Créditos padrão**: autor/criador **Edgar Meireles** no rodapé
    (item 17), README, LICENSE (MIT) e campo `author` do manifesto do
    Core e de todos os módulos.

20. **Caixa direto/terminais (PDV v1.0.5)**: entrada própria
    `pdv_caixa` (controller público) mostra login da base e volta ao
    caixa com destino fixo interno (sem open-redirect; 2FA volta pelo
    atalho). Caixas/terminais cadastrados no admin do PDV (backend
    `pdv/admin/caixas|terminais/*`, tabelas `app_pdv_caixas/terminais`);
    token do terminal só identifica (hash gravado, login continua
    exigido), turno/venda registram caixa+terminal, instalador ZIP sem
    credencial. Relatórios de Pedidos (`pedidos/relatorios`), Bancada
    (`bancada/relatorios`) e PDV (`pdv/relatorios`, por caixa/terminal)
    completam a regra do item 14.

21. **Módulo externo**: documentação completa em
    `docs/MODULO-EXTERNO.md` (índice em `docs/README.md`) com módulo de
    exemplo mínimo instalável `mapos-exemplo`. Backend de domínio novo
    continua exigindo rota no Core (sem plugin genérico).

22. **Ícone no menu Extras**: `extraMenu.icon` é nome **Lucide** do
    sprite da base (`wrench`, `barcode`, `monitor`…; legado `bx-*` é
    traduzido pelo Core). O item v5 renderiza `icon()` igual ao menu
    nativo; nome fora do sprite cai para `package`, nunca quebra o
    menu. Atualizar módulo implantado regrava o item com backup.
23. **Permissões por módulo**: declarar `permissions`
    (`code` `pm*`/`label`/`description`/`defaultProfiles`
    admin|caixa|tecnico|vendedor|todos) e usar os códigos no patch
    `php_config` sempre como `['pmCodigo','cSistema']` (admin nunca
    trancado fora). Deploy concede aos grupos pelos perfis (só
    adiciona); sem permissão o item some do Extras e a rota nega.
    Ajuste do admin: Extras → Configurações do Painel → Permissões
    dos módulos. Contrato: `docs/PERMISSOES-MODULOS.md`. Padrões:
    PDV caixa só caixa/admin (técnico não abre), administração do
    PDV e central só admin, Bancada técnico/admin.
24. **Exibição sem overflow + PDV sem rolagem**: texto quebra dentro
    do card (`overflow-wrap:anywhere`, `min-width:0` em grade/flex,
    `minmax(min(Npx,100%),1fr)`, tabela rola dentro do card, botões
    alinhados, foco visível). Tela do caixa do PDV (normal,
    `pdv/caixa` standalone e tela cheia) cabe inteira na viewport
    (`100dvh`, sem rolagem de página; só a grade de itens rola
    internamente) e é operável por teclado/leitor; administração
    dos PDVs é tela/rota separada (`pdv/admin`, só admin), com link
    cruzado discreto só para admin. Bancada em tela cheia usa o
    mesmo tema `--mapos-*` (sem faixa escura sobre fundo claro),
    campos/botões grandes, foco automático e Ctrl+Enter para enviar
    laudo/anotação. Anotações/laudo/anexos da Bancada registram a
    origem: prefixo `[Bancada · usuário]` e arquivo
    `bancada-<usuário>-<nome>`.
25. **PWA do Painel (app distinto da base)**: manifest/SW servidos pelo
    PHP (`index.php?pwa=manifest|sw|offline`, antes de sessão/banco),
    identidade absoluta da subpasta sem query (`id`/`start_url`/`scope`
    = `/app/`), ícones `any` 192/512 + `maskable` 512 separados, SW com
    escopo absoluto, `skipWaiting`/`clients.claim`, cache versionado
    pela versão do Core e precache tolerante a falha (nunca
    `caches.addAll` atômico: um asset falhando mata o SW e o Chrome não
    libera o `beforeinstallprompt`). Erro de registro/manifest nunca em
    silêncio: diagnóstico em `window.__pmPwaDiag`, linha de estado sob o
    botão e motivo provável no clique. Contrato e limpeza de SW antigo
    no aparelho: `docs/PWA-PAINEL.md`.

26. **Pagar Depois / crediário (v1.0.0)**: limite por cliente (ou
    padrão da central) + termômetro verde/amarelo/vermelho só-admin,
    backend `crediario/*` (`app_crediario_*`, centavos). Com o módulo
    implantado, o fiado do PDV valida o limite na finalização e
    registra uso idempotente pelo uuid (sem fiado + cliente =
    pagamento no ato, só histórico; cancelar venda estorna o uso);
    sem o módulo, o PDV não muda. Termômetro+saldo vão na busca de
    clientes dos módulos nossos (`pdv/clientes`,
    `equipamentos/clientes`, `mapos/clientes` só p/ slugs nossos) e
    aparecem como ponto discreto sem texto nos seletores — nunca em
    comprovante/documento do cliente. Faturamento nativo OS/venda
    sem gancho na APIv2: registro vinculado pela tela do módulo ou
    PDV. Contrato: `docs/PAGAR-DEPOIS-BACKEND.md`.
27. **Colisão com controller/arquivo nativo da base**: a base já tem
    controller `Relatorios`, por isso o módulo Relatórios usa rota/
    controller `relatorios_avancado`. Deploy com nome igual ao nativo
    sobrescreveria a tela da base sem bloqueio — agora há guarda:
    `moduleNativeFileCollisions()` lista arquivos do ZIP em
    `application/{controllers,models,libraries,helpers,core,config}/`
    cujo destino já existe sem o slug/marcador do módulo; o deploy
    bloqueia inteiro (nada muda na base, aviso no console) e o modal
    pós-importação marca a base como incompatível com a explicação.
    Módulo novo: conferir os controllers nativos da base antes de
    escolher rota/controller (prefixo próprio ou sufixo, ex.:
    `relatorios_avancado`, `pdv_caixa`).

28. **Renomear módulo (nome de exibição)**: admin do Painel renomeia
    pelo lápis no card; grava `display_name` em `ext_modules`
    (`ensurePainelSchema`), sem alterar slug/manifesto, e reimportar
    preserva o nome. Vale em cards/listas/modais (`moduleDisplayName()`)
    e no menu Extras das bases ativas (reaplicado ao renomear, com
    backup, e em todo reimplantar/atualizar); vazio ou igual ao
    original volta ao nome do manifesto. Auditoria `module.rename` +
    console do módulo registram a troca.

29. **Modal pós-importação + cards resumidos**: no modal, bases onde
    o módulo **já está instalado** (Atualizar) vêm no topo e
    **pré-marcadas**; onde não está (Instalar, novo) vêm depois e
    **desmarcadas** — o usuário marca para incluir; incompatível/
    vínculo/colisão continua desabilitado com explicação. Card de
    módulo recolhido mostra só nome (personalizado se houver),
    versão, estado, base resumida e ações principais
    (Instalar/Associar, Abrir/Ver, Console só se houver erro);
    descrição, tier, rota, vínculo e demais detalhes só na gaveta
    expandida (setinha), PC e celular.

30. **Dropdown em coluna sem rolagem (PDV v1.0.8)**: resultados de busca
    absolutos precisam de pai `position:relative` e direção que caiba:
    card no rodapé da coluna abre **para cima** (`bottom:100%`), senão a
    lista é recortada pelo `overflow:hidden` e a busca "não funciona"
    mesmo com backend OK. Erro de busca aparece na própria lista, nunca
    em elemento oculto. Vendedor do PDV é o usuário logado (sem campo);
    barra de status de conexão no rodapé do caixa (base, usuário,
    caixa/terminal/turno, Painel/PDV, rede, data/hora, ping 30s).
31. **Ícones PWA pelo PHP**: manifest aponta `index.php?pwa=icon-*`
    (arquivo se existir, cópia embutida base64 se não) — hospedagem que
    não serve `assets/` não quebra a instalação. Diagnóstico lista URL
    e HTTP do ícone que falhou.
32. **Créditos visíveis na base** (revertido em parte pelo item 44):
    central de configurações tem bloco "Sobre — Painel Master ·
    © Edgar Meireles", além do rodapé padrão em toda tela de módulo.
    O título da seção do menu **não** carrega mais "· PAINEL MASTER"
    (item 44). Nunca em documento/comprovante do cliente.
33. **TV Corporativa / mídia em tela (v1.0.0)**: módulo próprio
    reutilizável (`mapos-tv-corporativa`, backend `tv/*`,
    `app_tv_*`) em vez de recurso só do PDV — a mesma playlist serve
    à TV da loja (`tv_corporativa/tela`, fullscreen sem menus,
    polling 60s), ao protetor do PDV (consome `tv/terminal` +
    `tv/exibicao` com `tv_corporativa_ativa`) e a futuros terminais.
    Destino todos|caixa|terminal (prioridade terminal>caixa>todos) +
    agenda dias/horário; upload de mídia pelo Painel para
    `uploads/pm-tv/` da base (15 MB, imagem/vídeo, nome aleatório,
    anti-execução). CSP da base não tem `media-src`: vídeo externo é
    bloqueado — a tela TV acrescenta `media-src 'self' https: blob:`
    só nela (padrão Bancada, item 13) e o caminho seguro é upload
    (mesma origem). Vídeo autoplay só mudo; erro de mídia pula o
    item. Contrato: `docs/TV-CORPORATIVA-BACKEND.md`.
34. **Avisos de compatibilidade honestos + módulos dentro do card da
    base**: `evaluatePhpModuleCompatibility()` recebe a **linha do
    módulo** (`manifest_json` + `readme_md` de `ext_modules`), nunca o
    manifesto decodificado — passar o manifesto fazia README/tela
    chegarem vazios e gerava avisos falsos ("README.md ausente", "Sem
    tela própria") em módulo íntegro (PDV v1.0.8). A função devolve
    `status` compatible|warning|incompatible (+ `compatible` booleano,
    falso só em incompatible) e checks com `severity`
    ok|warning|error; a tela pinta pelo status (verde/amarelo/
    vermelho só em falha real, item 12) — ler chave inexistente do
    retorno deixa o cabeçalho vermelho para sempre. README/tela/
    recursos faltando são **warning**; erro só Core/PHP abaixo do
    mínimo. Capacidade nova declarada em `requiredCapabilities` entra
    no registro `getPainelCapabilities()` quando o Core a fornece —
    chave ausente do registro é outro aviso falso ("recursos não
    reconhecidos"). Todo módulo declara tela/menu (`maposRoute`/`extraMenu`
    ou `"extraMenu": false`) e tem `README.md` na raiz do ZIP (a
    importação grava em `readme_md`). Na tela de Módulos, cada base é
    um **card expansível** com subcard expansível de informações
    (versões, estado, credencial/chaves/backup/último teste, flags de
    conexão) e os módulos dela dentro; módulo em mais de uma base tem
    o card completo só na base principal (menor id de instalação) e
    linha de referência com link nas demais — duplicar o card
    duplicaria ids (âncora/flash/gaveta/modais). Integradores ficam
    em "Integrações" e extras sem base em "Catálogo", fora dos cards
    de base.
35. **Relatórios centralizados de verdade (regra permanente do
    Edgar, revisada na 1.6.25m)**: módulo novo avalia relatório
    (item 14) e, havendo fluxo de dados, ele entra **já na primeira
    versão** declarando uma vez só no manifesto
    `"reports": [{"id", "titulo", "descricao", "rota", "fonte",
    "permissao"}]` (`fonte` = rota da API de módulos que gera os
    dados em seções; `permissao` = código `pm*` do relatório).
    **Tela não se duplica por módulo**: a tela é o renderizador
    comum do Core (`pm_relatorios_comum.js/css`, distribuído no
    deploy) — na tela de Relatórios e na casca fina do módulo
    (`<div data-pm-rel-comum data-url=".../ajax_relatorios">`).
    A **configuração de centralizar mora no módulo Relatórios**
    (`centralizar_relatorios`, Extras → Configurações →
    Relatórios Avançado, padrão ligado): ligado + Relatórios
    instalado/ativo = relatórios de todos **só** na tela de
    Relatórios (card gera ali via `relatorios/modulo`, com
    permissão por relatório reconferida no banco da base, editor
    de layout e CSV/XLS) e botão/tela somem de dentro de cada
    módulo (rota redireciona p/ `relatorios_avancado`);
    **desligado ou sem Relatórios instalado, cada módulo mostra
    os seus** na casca fina. Desativável por módulo:
    `relatorios_ativos=false` nas configurações dele tira ele da
    central e volta a mostrar o dele. Contrato:
    `docs/RELATORIOS-BACKEND.md`.

36. **TV campanhas/dispositivos + acesso só-TV (v1.1.0)**: campanhas
    (vigência, prioridade, agenda, itens) vinculadas a dispositivos/
    grupos vencem a playlist de destino; sem campanha, comportamento
    anterior intacto. Página `tv_exibir` é controller público exceção
    declarada (fora do `permissions_map`, sem sessão da base): vínculo
    por PIN numérico (hash, bloqueio por tentativas) ou QR/código de
    uso único expirável, token de aparelho só como hash no
    `localStorage`, revogável no admin; rotas públicas `tv/vincular|
    exibir|heartbeat|exibir/registrar` sem chave de módulo, com
    rate-limit e erro genérico — nunca expor chave/credencial. IP,
    localização aproximada por IP e GPS opcional registrados sem
    travar a exibição. Contrato: `docs/TV-CORPORATIVA-BACKEND.md`.
37. **Faturamento de módulos + créditos**: preço por módulo base/extra
    (diário/mensal/anual/único, padrão + sobrescrita por instalação),
    fatura discriminada sem duplicar, baixa manual, relatórios na área
    de relatórios. Créditos por empresa/instalação (1 crédito = 1
    centavo), recarga manual, débito diário idempotente por
    dia/instalação/módulo, extrato completo, aviso de saldo baixo.
    Inadimplência/saldo insuficiente **nunca bloqueia** sem decisão do
    Edgar (configurações desligadas e não aplicadas). Gateway futuro =
    expansão do Painel tipo gateway creditando via API de conexão
    (escopo `write:credits`, idempotência por `external_key`).
    Contrato: `docs/FATURAMENTO-MODULOS.md`.
38. **Expansões do Painel + API de conexão**: módulo `"target":"painel"`
    instala pelo mesmo botão (guarda de versão), seção própria no
    catálogo, arquivos só declarativos em `storage/modules/<slug>/`
    (**PHP do pacote nunca executa**), tela em iframe sandboxed via
    ponte `postMessage` com escopos do manifesto. API de conexão
    (`index.php?api=conexao&route=...`): chave `pmc_` só-hash, escopos
    `read:*`/`write:credits`, revogação/expiração/auditoria/rate-limit,
    somente leitura onde seguro, nunca credencial de base. Contratos:
    `docs/EXPANSOES-PAINEL.md`, `docs/API-CONEXAO.md`; exemplo
    `painel-exemplo-expansao`.
39. **PDV offline (v1.1.0)**: cache local (produtos/clientes/config) em
    IndexedDB via `pdv/cache`, venda offline completa com UUID,
    fila persistente em ordem enviada ao reconectar por `pdv/sync`
    (idempotente por UUID, resultado por operação, conflito não trava
    a fila e é resolvido no admin: aceitar/ajustar/descartar), fiado
    **bloqueado offline**, barra de status com pendências, relatório
    de sincronização declarado em `reports`, SW do caixa direto
    (ajax nunca em cache, login nunca cacheado). Primeiro acesso
    precisa ser online. Contrato: `docs/OFFLINE.md` do módulo +
    `docs/PDV-BACKEND.md`.
40. **Conversão única de pedido (Pedidos v2.2.15)**: pedido convertido
    para venda/OS nunca converte/importa de novo — backend 409 com
    destino/data/usuário (`convertido_em/convertido_por`), tela esconde
    as ações e mostra o vínculo; vale p/ troca e PDV. Falha parcial
    não trava: item lançado marcado (`lancado_*` no item), pendência
    em `conversao_pendencia`, retomada só no mesmo destino sem
    duplicar; convertido só após sucesso completo.

41. **Termômetro nos pontos pertinentes (Pagar Depois v1.0.2)**:
    ponto discreto verde/amarelo/vermelho (sem texto/legenda, nunca
    em documento do cliente) onde o cliente é selecionado/exibido:
    lista e ficha de clientes (ficha com painel limite/saldo,
    edição só admin, recebimento e histórico), seletor do
    formulário de venda/OS nativos (observar o oculto
    `clientes_id`: evento + MutationObserver + polling leve, o
    autocomplete grava `.value` sem evento), cabeçalho da venda/OS
    e seletores dos módulos nossos (PDV/Pedidos/Equipamentos).
    Injeção por patch leve reversível + asset JS/CSS do módulo
    chamando `ajax_*` do próprio controller (dados pelo Painel,
    `crediario/resumos` em lote p/ listas); sem permissão do
    módulo, nada aparece e a tela nativa não muda. Âncora de patch
    em view: o bloco entra **depois** da âncora inteira — âncora
    terminando dentro de chamada (`<?= component('data-table', [`)
    injeta o snippet dentro dos argumentos e gera HTTP 500 na tela
    nativa; ancorar no fechamento anterior (`</form>` com contexto
    único) e conferir a tela logada (lista de clientes, v1.0.2).
42. **TV prévia/editor/URL amigável (v1.3.0)**: prévia reutiliza a
    resolução real do backend (`tv/previa`) sem registrar exibição;
    editor de imagem é canvas próprio sem biblioteca externa (CSP),
    chroma+borracha em vez de IA, CORS de URL externa documentado;
    mídia salva pela rota de upload existente com `origem=editor` e
    registrada em `app_tv_midia` (biblioteca lista também arquivos
    legados da pasta). URL curta pública = controller próprio sem
    colisão nativa (`Tv`, `_remap` p/ `/tv/<codigo>`), fora do
    `permissions_map` como exceção declarada; forma com `index.php`
    sempre funciona sem rewrite. Conferir que o controller repassa
    TODOS os campos que o JS manda (destino da campanha era
    descartado no controller e a tela parecia salvar).

43. **Crediário do Cliente no faturamento nativo (v1.0.3)**:
    renomeado de "Pagar Depois" (slug/rotas/tabelas/chaves mantidos).
    Modal Faturar de venda/OS (campos `form="form-faturar"`, submit
    AJAX `data-os-acao`, forma de lista fixa `OS_FORMAS_PAGAMENTO`
    sem opção crediário e sem gancho APIv2): bloco injetado no modal
    + interceptação do submit em capture **só com permissão** —
    pré-validar limite fresco pelo Painel, faturar pelo endpoint
    nativo (uso total = Boleto a receber, vencimento = prazo),
    registrar uso/ato idempotentes (`nativo-uso|ato-<tipo>-<id>`;
    backend devolve uuid repetido sem revalidar limite) e, se o
    registro falhar após faturar, retry só do registro sem
    refaturar. Lançamento nativo é único (parcial não divide) e
    cancelar na base não estorna sozinho — documentar sempre.
    Limite/termômetro editam **no cliente** (seção só-admin no
    formulário nativo de edição, salvando antes do POST nativo;
    cadastro sem id não mostra) e na ficha; página do módulo é
    consulta/recebimentos/relatórios.

44. **Nome de exibição sem "_" + Extras como título de seção**:
    nome de módulo exibido é sempre Primeira Letra Maiúscula de Cada
    Palavra (Title Case), sem "_" e nunca slug/rota crua
    (`tv_corporativa` → "TV Corporativa", `mapos-pagar-depois` →
    "MapOS Pagar Depois"), respeitando siglas/nomes próprios já
    corretos (PDV, TV, OS, APIv2, NF-e, MapOS, Pix, InfinitePay). Helper único no Core:
    `formatModuleDisplayName()` (via `moduleDisplayName()`/
    `moduleMenuLabel()`) — cards, menu, títulos, relatórios
    (inclusive título do relatório e nome do módulo na área
    central), modal de importação, console, central de
    configurações/permissões e mensagens passam por ele; manifesto
    sem `name`/`extraMenu.label` cai para o slug formatado, nunca
    cru. Manifesto novo já declara `name`/`extraMenu.label` nesse
    padrão. No menu da base, **"Extras" é título de seção** (só
    "Extras", padrão visual nativo v5 `v5-grupo`/`v5-rotulo`) com
    os módulos abaixo **sempre visíveis** — sem botão que
    esconde/mostra (sem `<details>`/toggle); créditos continuam nos
    rodapés e na central. Ícones Lucide e permissões mantidos: sem
    permissão o item não aparece e a seção some se ficar vazia
    (itens capturados em buffer no `menu.php`). O Core regrava/
    migra a seção a cada deploy/reaplicar/remover item
    (`extrasMenuRebuildShell()`, idempotente, com backup prévio,
    preservando itens/guardas e padronizando rótulos já
    implantados); remover o último item apaga a seção inteira.

45. **Importar/Exportar em lote + objeto idêntico + apagar pós-exportação
    (v1.1.0)**: Exportar e Importar são **abas/telas separadas**
    (`importar_exportar/exportar|importar`). Cada OS/venda/**pedido**
    é um **objeto completo e coeso** (itens/vínculos/histórico
    juntos); lote (.edg formato 1.1, unitário OS/venda segue 1.0) é
    lista de objetos com de/para consolidado deduplicado, resultado
    e auditoria **por objeto**, falha de um não derruba o lote e
    reimportar retoma sem duplicar (`registro_chave`). Objeto
    **idêntico** (mesmo UUID, mesma origem já importada ou pacote
    da própria base) e item idêntico (documento/e-mail, EAN, nome
    de serviço, IMEI/série) **não mostram de/para**: pulam/vinculam
    automaticamente sem duplicar. Pedido importado **não nasce
    convertido** (conversão única). **Apagar após exportar** é fluxo
    separado pós-exportação, só admin, confirmação forte (ciência +
    digitar EXCLUIR + modal), só objeto exportado naquele UUID, com
    auditoria e relatório de exclusões — nunca padrão, nunca sem
    exportar antes. Contrato: `docs/IMPORTAR-EXPORTAR-BACKEND.md` e
    `docs/FORMATO-EDG.md` do módulo.

46. **Integração em tela nativa sem tomar a tela + central em abas +
    lista de módulos do Painel organizada** (Crediário v1.0.4):
    (a) lista nativa: nunca anexar texto/selo em botão de ícone —
    o rótulo sr-only dele tem textContent e o texto cai sobre os
    ícones; só o link do nome (sem `svg` dentro) recebe a indicação
    discreta. (b) ficha do cliente: módulo entra como **aba própria**
    ao lado das nativas, nunca dentro/acima da aba Dados (dados
    nativos intactos); edição de valores no formulário nativo de
    edição (localizar o form pelo campo, seção visível de imediato
    para admin mesmo se o Painel falhar). (c) Extras →
    Configurações do Painel é **tela única agrupada por módulo**:
    grupos recolhíveis por módulo/seção (+ Permissões e Sobre na
    mesma tela), busca única, salvar por seção e Salvar tudo dos
    alterados (item 74). (d) Tela de Módulos do Painel: barra fixa (sticky)
    com busca/filtro por estado, recolher/expandir seções e
    Importar/Confirmar sempre visíveis; seções base/integrações/
    catálogo recolhíveis; cards compactos em grade responsiva
    (gaveta aberta ocupa a largura toda); modal de importação
    múltipla com busca, lista compacta rolável por dentro e
    confirmar fixo no rodapé do modal.
47. Aviso nunca é por registro varrido: busca por número é exata
    (consulta só aquele registro) e filtro que oculta registros
    gera UM aviso agregado e discreto — nunca um aviso por item
    da base (enxurrada na tela da Bancada, 2026-12-10).
48. **Evitar rolagem de tela (regra geral do Edgar, 2026-12-10)**:
    sempre que possível, tela de módulo/central não obriga a ficar
    rolando: layout compacto, **abas** por categoria, **seções
    recolhíveis** (`<details>` por grupo/módulo, fechadas por padrão
    quando a lista é longa, com contador no título), **busca** que
    filtra escondendo (nunca removendo campo do formulário — salvar
    continua enviando tudo) e **ações fixas** (Salvar visível,
    `position:sticky` ou rodapé de modal). Nada de lista infinita
    empilhada: agrupar por categoria/perfil/módulo em grade
    responsiva. Aplicado na central de configurações: mesma
    interface das Configurações do sistema da base
    (`component('tabs'|'input'|'switch'|'select'|'textarea'|'button'|'alert'|'checkbox')`
    quando a base tem a biblioteca de componentes; fallback CSS
    escopado `--mapos-*` com as mesmas métricas), busca de módulos
    (>8), de campos da seção (>6) e de permissões, permissões
    agrupadas perfil → módulo recolhíveis com contadores e grade, e
    Salvar da seção fixo no rodapé da viewport. JS de tela vai em
    arquivo externo `assets/js/pm_<slug>.js` implantado pelo deploy
    (CSP da base é `script-src 'self'`; inline é bloqueado) e é
    progressivo: sem JS a tela funciona inteira e nenhuma caixa de
    busca morta aparece. Contrato: `docs/CONFIGURACOES-MODULOS.md`.
49. **Dois itens no menu Extras (operação × administração, PDV
    v1.2.0)**: módulo com tela de operação e tela de administração
    declara os dois como itens distintos — o principal em
    `extraMenu` (`label`/`route`/`icon`/`permission`) e os demais em
    **`extraMenu.items[]`** (`{key,label,route,icon,permission}`).
    Ex.: PDV = "PDV / Frente de Caixa" (`pdv`, `pmPdvCaixa`) +
    "Administração de PDVs" (`pdv/admin`, `pmPdvAdmin`): caixa não vê
    administração, admin vê os dois (ou só o que a permissão dele
    tiver), técnico não vê nenhum dos dois. O Core registra todos no
    deploy (marcador `MAPOS_EXTRA_ITEM:<slug>--<key>`), remove os que
    saírem do manifesto ao atualizar, reaplica no renomear (só o
    principal ganha o nome personalizado), esconde todos ao desativar
    (guarda pelo slug base) e remove todos ao desinstalar — sempre
    com backup do `menu.php`. Administração nunca se mistura na tela
    de operação: no máximo link discreto para quem tem a permissão.
50. **Tela standalone no tema + anexo binário via Painel (Bancada
    v1.0.14)**: tela sem layout da base (tela cheia) precisa do
    `<html>` completo da base — `temaAtributosHtml($configuration)`
    (classe `dark`, `data-tema` da cor do sistema, preferência
    gravada do usuário) além de `tema.js`/`layout.css`; só o
    `tema.js` lê localStorage e a tela abre no tema padrão (cor do
    sistema/preferência do servidor não chegam). Variáveis
    `--mapos-*` são chaveadas em `html.dark`/`html[data-tema=...]`.
    Arquivo nativo da base (anexo de OS) nunca vai ao navegador pela
    URL da APIv2 (Bearer): detalhe resume o anexo (tipo/extensão/tem
    miniatura, sem URL/caminho), o Painel baixa o binário com a
    credencial da instalação (rota `bancada/anexo_arquivo`, só a
    chave do módulo dono) e o controller do módulo serve com sessão
    + permissão do módulo; tipo fora da lista segura vira download,
    `nosniff` + CSP `sandbox`. Base sem Range = vídeo carrega
    inteiro ao abrir (documentar).

51. **Caixa sem cortes + cliente oculto + gateway futuro (PDV
    v1.3.0)**: tela sem rolagem não pode ter `min-height` fixo nem
    card com `overflow:hidden` segurando o rodapé — em tela baixa o
    Finalizar some cortado; o app encolhe (`min-height:0`, filhos
    flexíveis), o secundário some por altura (`max-height`) antes
    de cortar, e só a grade principal rola por dentro. Campo
    irrelevante na operação comum (cliente no PDV) nasce **oculto**
    e só aparece ao chamar (atalho/botão discreto) ou quando a
    regra exige (fiado, configuração, padrão) — espaço vai para o
    conteúdo principal. Forma de pagamento é **registro
    declarativo** (provedor/tipo/requer cliente/troco) desde já:
    gateway futuro declara a forma, usa estados
    pendente/aprovado/recusado/expirado + referência externa única
    e concilia pelo Painel, sem mudar a tela nem o formato da
    venda; forma declarada sem provedor aparece desabilitada com
    aviso honesto, nunca cobra no vazio.
52. **Associar TV / layouts (TV Corporativa v1.4.0)**: (a) campo
    vazio não é identificador: o controller público sempre manda
    todos os campos do vínculo (`token_vinculo: ''`) e o backend
    lia com `??`, então PIN/código válidos caíam em "Código
    inválido" e a TV nunca associava — identificador é o primeiro
    valor **não vazio**. (b) `curl_close()` é depreciado no PHP
    8.5 e o warning impresso **corrompe o JSON** da API (cliente
    vê erro genérico HTTP 200): não chamar. (c) Cadastro vazio não
    pode travar o primeiro uso: grupo/campanha padrão automáticos
    idempotentes (só cria o que falta, prioridade mínima para o
    cadastro do usuário vencer) + fluxo guiado com confirmação de
    conexão. (d) Layout de tela é dado do Painel (blocos JSON em
    %), aplicado com prioridade dispositivo > grupo > campanha >
    geral e entregue no payload de exibição/prévia/terminal;
    clima sempre via servidor com cache (CSP), falha vira
    `clima: null` sem travar a tela.
53. **Comunicação entre módulos pelo Core (PDV ↔ TV)**: módulo não
    fala com módulo — o caixa chama a TV e o admin manda mensagem
    p/ TVs/caixas pelas rotas `comunicacao/*` do Core
    (`moduleApiComunicacao`, tabelas `app_comunicacao_*` na base,
    entrega única por destinatário com exibição/ação idempotente).
    Quem consome declara só a própria chave (PDV chama/lê
    pendentes/age; TV manda mensagem com `usuario_admin`, lista
    destinos/histórico e recebe no `tv/exibir|heartbeat` no campo
    `comunicacao`, sem polling novo). Grupo/dispositivo têm `tipo`
    `tv|pdv`; `grupo_pdv` é grupo lógico (todos os caixas +
    dispositivos pdv do grupo). Destino configurado inválido cai
    p/ o padrão com aviso (sucesso com aviso, nunca silêncio),
    anti-spam de chamada <10s devolve a ativa, e preferências de
    exibição (som/volume/voz sintetizada) vão snapshot no payload
    p/ a tela não precisar de outra chamada. Contrato:
    `docs/TV-CORPORATIVA-BACKEND.md` (Comunicação) e
    `docs/PDV-BACKEND.md`.

54. **Segurança do pacote na importação (análise estática)**: o Painel
    analisa o ZIP sem executar nada e sinaliza acesso fora da API do
    Painel (banco direto `mysqli`/PDO/`$this->db`, SQL em tabela
    nativa clientes/vendas/OS, `.env`/config/credenciais, rede
    externa, `eval`/`exec`/include dinâmico, superglobais sensíveis),
    por categoria e risco, com arquivo/linha, no modal de
    instalação/atualização e no Instalar/Associar. Módulo limpo mostra
    que só usa a API do Painel (cURL ao Painel e leitura do próprio
    `pm_<slug>_painel.json` são baixo/esperado); risco alto exige
    ciência expressa, sem bloquear por padrão. Achados de cada versão
    ficam no catálogo (`ext_module_security_analyses`): atualização
    que abre brecha nova avisa no console e no modal; mudança só
    visual não informa nada. Análise estática não é garantia absoluta
    (ofuscação pode escapar). Contrato: `docs/SEGURANCA-MODULOS.md`.
55. **Abas da central sem sobreposição + relatórios só na central**
    (2026-12-10): (a) abas nativas `component('tabs')` na central de
    configurações: com muitos módulos os links encolhiam no flex e o
    nome em `nowrap` sobrepunha o vizinho — a view da central força
    `[data-abas-lista]>a{flex:0 0 auto;white-space:nowrap}` e a faixa
    rola na horizontal (PC/celular, sem rolagem vertical), idem
    fallback `.pm-nav`. (b) `relatorios_ativos` (rótulo "Relatórios
    centralizados") ligado + módulo Relatórios ativo na base =
    relatórios **só** na área central: o Core devolve
    `relatorios.ocultar_no_modulo` em `config`/`ping`
    (`relatoriosCentralizadosEstado()`) e Pedidos, Bancada, PDV,
    Equipamentos, Importar/Exportar, Crediário e TV escondem
    menu/abas/botões/seção de relatório. Desligado volta ao módulo;
    sem Relatórios instalado nunca esconde; rota do relatório fica
    (card central abre ela). Módulo novo com relatório nasce assim.
54. **Tela isolada fora da base (PDV v1.5.0)**: módulo cuja operação
    não pode aparecer embutida no layout da base declara
    `extraMenu.route` para a rota standalone (ex.: `pdv/caixa`) +
    **`extraMenu.openInNewWindow: true`** (também vale em
    `extraMenu.items[]`): o item do menu Extras abre em nova
    janela/app (`target="_blank" rel="noopener"`), nunca dentro do
    MapOS. `extraMenu.route` tem precedência sobre `maposRoute` no
    menu (a rota principal pode só redirecionar p/ a isolada, como
    `pdv` → `pdv/caixa`). Administração continua item/tela própria
    (`items[]`, mesma janela). Conferir todos os caminhos de entrada
    (menu, links internos, instalador, caixa direto/manifest).
56. **Login próprio de tela isolada + instalador local (PDV v1.6.0)**:
    tela isolada não repassa ao login nativo que exige e-mail no
    campo (era o erro "pedindo o e-mail" no login por ID): fluxo
    próprio aceita ID/crachá (leitor) ou e-mail + senha, validação
    server-side via Painel (`pdv/usuario_login`, chave do módulo),
    navegador nunca recebe e-mail/hash, sessão da base criada pelo
    controller, limite de tentativas e 2FA preservados. Instalador
    isolado leva configurações locais (`pdv-local.json`: URLs sem
    credencial, impressora padrão/impressão silenciosa
    `--kiosk-printing`, frequência do banco local) e logs locais
    com rotação/exportação; barra de status mostra banco local
    atualizado/desatualizado e pendências.

57. **Login de tela isolada nunca mostra JSON cru (PDV v1.6.1)**:
    endpoint de login responde JSON só para ajax de verdade
    (`X-Requested-With`/`Accept`); envio comum redireciona — erro
    volta à tela com mensagem amigável e sucesso entra direto,
    mesmo com JS bloqueado. Validação espelha o login nativo da
    base (trim da senha, situação, `password_verify`) e tolera ID
    de leitor com prefixo/zeros/separadores, e-mail em qualquer
    caixa e hash legado (promovido no sucesso); motivo da recusa
    só em log/diagnóstico server-server, nunca senha/hash, e
    backend desatualizado não pode ser disfarçado de senha inválida.

58. **CSRF regenerado exige POST serializado (PDV v1.6.2)**: a base
    regenera o token a cada POST; ajax em paralelo (chamada, sync,
    ação de mensagem) disputando o mesmo token faz o segundo cair
    em **403 HTML sem JSON**. Tela com ajax frequente serializa os
    POSTs numa fila, renova o token em toda resposta e, num 403 sem
    JSON, renova via rota de estado e repete uma vez; o erro final
    cita rota e diagnóstico (token/sessão/permissão), nunca genérico.
    Asset JS/CSS versionado a cada versão do módulo (`?v=`), senão o
    navegador segura o JS antigo e o conserto não chega ao operador.

59. **Caixa só operação + solicitação discreta + horizontal (PDV
    v1.6.3)**: tela de operação não carrega botão de administração
    nem de voltar ao sistema (administração só pela tela própria);
    solicitação de ajuda/troco/gerente é discreta na **barra de
    status fina** (uma linha, texto compacto, painel compacto acima
    dela, retorno na barra, sem modal chamativo nem foco preso);
    modal de cobrança é compacto e **sem rolagem** (tamanhos
    proporcionais à altura em `dvh`, formas em 2 colunas — 3 no
    landscape baixo); PDV móvel é **horizontal**: manifest
    `orientation: landscape`, trava de orientação tentada em tela
    cheia/app instalado e aviso de girar em retrato sem travar a
    operação. Importar OS pelo **QR code** (câmera com
    `BarcodeDetector` quando houver — `camera=(self)` só na tela do
    caixa —, leitor ou digitar/colar): formato
    `PMOS1:os=<id>;base=<base>` sem dados sensíveis, validado no
    Painel (`pdv/importar_os` com `qr`, 422 formato/base), contrato
    em `mapos-pdv/docs/QR-OS.md`.

60. **CSRF serializado vale para todo módulo com ajax POST
    (Crediário v1.0.7)**: o padrão do item 58 não é só do PDV —
    qualquer tela/patch com POST ajax (receber, limite/termômetro,
    ajuste, estorno, faturamento) serializa os POSTs, renova o
    token em toda resposta e pelo cookie, faz parse seguro da
    resposta (nunca `r.json()` direto: 403 HTML virava "token
    inválido ... is not valid JSON" na tela) e, num 403 sem JSON,
    renova via rota de estado (`ajax_estado`) e repete uma vez.
    Erro de negócio volta em JSON com código (ex.:
    `CREDIARIO_CONFIRMAR` no recebimento maior que o devido) e
    vira confirmação/mensagem amigável, nunca erro cru.

61. **Menu Extras com grupo/subitens (`extraMenu.submenu`, PDV
    v1.6.4)**: com `"submenu": true` o item principal vira grupo no
    padrão nativo da base (`details`/`summary`, aberto por padrão) e
    `extraMenu.items[]` viram subitens indentados, na ordem declarada,
    cada um com `permission` própria e `openInNewWindow` quando for
    tela isolada. O grupo só aparece p/ quem tem alguma permissão dos
    subitens (ou admin/cSistema); sem permissão o subitem some e a
    rota continua barrada pelo `permissions_map`. Exemplo do Edgar:
    **Frente de Caixa** > Administração (primeiro, `pmPdvAdmin`) e
    PDV (`pmPdvCaixa`, nova janela) — caixa e administração separados
    também no menu. Atualizar módulo antigo (itens soltos) p/ grupo
    remove os itens anteriores sem deixar órfão (marcadores
    `<slug>`, `<slug>--<key>`, `<slug>--grupo-fim`).
62. **Retaguarda + fechar caixa offline + lançamento amigável + barra
    em 2 partes (PDV v1.6.5)**: a administração do PDV chama-se
    **Retaguarda** (menu Frente de Caixa > Retaguarda + PDV; rota
    `pdv/admin` e `pmPdvAdmin` mantidos, caixa isolado mantido).
    Turno aberto de terminal offline fecha pela Retaguarda (só
    `pmPdvAdmin`, motivo obrigatório, esperado por forma, contagem
    opcional, auditoria; `fechamento_tipo='retaguarda_offline'`) e a
    fila que sincronizar depois reconcilia como **ajuste
    pós-fechamento** visível na Retaguarda — sem duplicar (UUID),
    sem reabrir, conferência original preservada, divergência continua
    conflito. Descrição de lançamento financeiro gerado por módulo é
    **amigável** (caixa · venda Nº · operador): UUID é só
    interno/auditoria, nunca em descrição/observação visível. Barra
    de status do caixa em **2 partes**: fixa (caixa, online/offline,
    usuário, turno) + deslizante em looping se não couber (pausa
    mouse/toque/foco, sem roubar foco, `prefers-reduced-motion` sem
    deslize), fina e de uma linha. Contrato: `docs/PDV-BACKEND.md` e
    `docs/OFFLINE.md` do módulo.
63. **Layout do comprovante do PDV (v1.6.6)**: editor na Retaguarda
    com **prévia ao vivo em bobina usando o mesmo renderizador** da
    impressão real (`htmlComprovante` compartilhado caixa/admin) —
    prévia com renderizador paralelo diverge do papel. Chaves
    `comprovante_*` individuais no `configSchema` (seção Comprovante)
    + mapa legado p/ `app_pdv_config`, padrões = cupom anterior; texto
    livre escapado e com limite no backend; logo só http(s)/caminho da
    base. QR só com dado (OS `PMOS1`, venda `PMVENDA1`, sem dado
    sensível), PNG na base via `mpdf/qrcode` com validação de formato/
    host (padrão TV), falha imprime código em texto sem travar.
    Reimpressão fiel exige persistir o que o cupom mostra (código do
    item, nome do cliente). Contrato: `docs/COMPROVANTE.md` do módulo.

64. **Chamadas cliente × supervisor × emergência, notificações do
    sistema, autenticação de movimentação e ajuda "?" (PDV v1.6.7,
    TV v1.5.2)**: o menu de chamada do caixa (tecla configurável,
    padrão F12; botão Solicitar abre o mesmo) distingue **cliente**
    (tecla de novo: TV de chamada de cliente configurada na TV —
    normalmente um dispositivo, grupo permitido — tela/voz educadas
    com caixa/operador e cliente/OS quando houver; motivo livre é
    ignorado e termos internos são filtrados no Painel, nunca
    vazam), **supervisor** (1 troco, 2 sangria, 3 ajuda, 4 gerente,
    5 situação com cliente, 6 outro: destino próprio discreto; se
    alcançar a TV de cliente, tela/voz **neutras** e aviso na
    configuração) e **emergência** (E + confirmação Enter/Esc:
    supervisão destacada + banner p/ `pmPdvCaixa`/`pmPdvAdmin` em
    caixas/Retaguarda, pois a base não tem escrita segura de
    notificação nativa). Histórico distingue cliente/supervisor/
    emergência/sistema/administrador (`situacao` no payload).
    **Notificações do sistema da base** na TV: a base não tem caixa
    de notificações; o Painel deriva avisos (manutenção
    install/migrations sem ler `.env`, estoque baixo, OS atrasadas,
    lançamentos vencidos) só com contagens, destino/tipos/som/
    duração configuráveis, genérico se cair na TV de cliente.
    **Sangria/suprimento** exigem autenticação de `pmPdvAdmin` no
    ato (padrão ligado; desligar só admin, com aviso): ID/leitor +
    senha validados no Painel, **autorização pontual** — não faz
    logoff, não troca o usuário logado, turno e venda intactos na
    autorização e na recusa, senha nunca guardada (campo limpo,
    fora de fila/log/cache); offline bloqueado (sync sem autorização
    vira conflito; aceitar na Retaguarda autoriza e audita);
    auditoria operador × autorizador × valor × hora.
    **Ajuda embutida "?"** é obrigatória em módulo com tela
    (exceto caixa do PDV e telas públicas/operacionais de exibição):
    campo `ajuda:{objetivo,secoes[]}` no manifesto, servido pelo
    Painel em `config`/`config/central` (permissões/relatórios vêm
    das declarações), assets comuns `pm_ajuda.css/js` instalados
    pelo Core, modal compacto no tema da base, sem rolar a página.
    **Wiki do módulo** também é obrigatória: bloco
    `wiki:{resumo,onde,recursos[],casos[{titulo,passos[]}],
    configuracoes[],atencao[],imagem{arquivo,legenda,tipo,
    marcacoes[]}}` no manifesto — alimenta Wiki do Painel, Wiki
    nas configurações da base e detalhe/Wiki automática da PM
    Store (formato e regras em `docs/WIKI-MODULOS.md`). Imagem em
    modo escuro com marcações numeradas; captura real só sem dado
    pessoal, senão ilustração fiel declarada na legenda e no
    `tipo` — nunca fingir print, nunca inventar recurso.
    **Exceções do caixa do PDV**: sem créditos/rodapé de integração
    e sem "?" (Retaguarda mantém os dois); a barra de status é o
    rodapé do sistema do caixa — `position:fixed` na viewport, fora
    do layout, acima de modal/protetor, sempre visível (tela cheia/
    direto/landscape), mantendo parte fixa + deslizante.
65. **Busca rápida + cadastro em modal + troca sem venda (Pedidos
    v2.2.18)**: campo de cliente/produto em formulário de módulo é
    **combobox de busca** pelo Painel (nome/documento/telefone;
    resultados com documento, telefone e endereço resumido; setas +
    Enter, Esc fecha, limpar seleção, erro na própria lista, ponto
    do termômetro discreto), nunca `<select>` gigante com a base
    inteira pré-carregada. Cadastro rápido é **modal** com os dados
    relevantes ao fluxo (documento, telefone/WhatsApp, endereço
    resumido, observações), salva via Painel e já seleciona no campo
    que abriu; observação sem coluna nativa volta como aviso e a
    tela anexa ao registro do módulo, nunca some em silêncio.
    Processo de troca aceita **venda de origem opcional**: sem venda
    para importar gera normalmente; "últimas vendas do produto"
    (data, forma de pagamento, cliente) ajuda a localizar e vincular
    (`venda_origem_id`), completando cliente/crédito sugerido. A
    APIv2 não expõe itens/forma de pagamento da venda: essa consulta
    é leitura agregada somente-leitura do Painel (exceção dos
    Relatórios), documentada no módulo.
66. **PDV sempre autentica ao abrir (v1.6.8)**: abrir o PDV pede
    ID/leitor + senha mesmo já logado na base (flag
    `pm_pdv_autenticado` na sessão, amarrada ao usuário; recarregar
    em operação não pede de novo, nova abertura limpa a flag).
    Pós-login: turno aberto do operador → caixa direto; sem turno,
    **PDV local** (instalador/caixa direto) confirma abrir o PDV ou
    somente configurações (Retaguarda, conforme `pmPdvAdmin`), e
    **no navegador** (menu) só questiona se quer abrir o caixa —
    configurações não entram nessa pergunta. Sem permissão de PDV,
    recusa amigável sem mexer na sessão (sem logoff da base); 2FA
    conclui a autenticação ao voltar, sem senha nova. Login devolve
    `pdv_caixa`/`pdv_admin`/`turno_aberto` server-server.

67. **Instalador local organizado + identificador de login (PDV v1.6.9)**: pacote local com só o executável solto (com ícone embutido) e o resto em subpasta `dados/` (config/logs/scripts/atalhos), opções do terminal (iniciar com o SO, atalho, tela cheia, impressora padrão, impressão automática/silenciosa) declaradas no `configSchema`/Retaguarda e aplicadas pelo lançador na primeira abertura, sem admin nem senha. Login por identificador: **e-mail é verificado antes** de normalizar ID/crachá — e-mail com números nunca pode virar ID; CPF pode identificar; erro diferencia credencial inválida (com código de diagnóstico e base na tela/log, sem senha) de indisponibilidade/configuração.

68. **Palco 16/9 contido em modal (TV v1.5.3)**: palco de prévia/editor
    nunca é limitado só pela largura — em tela baixa a altura 16/9
    passa da viewport, o modal rola e os textos parecem sobrepostos a
    info/rodapé. Padrão: modal em coluna flex **sem rolagem**
    (`overflow:hidden`, altura `min(94dvh,Npx)`), caixa flexível
    (`flex:1;min-height:0`) como `container-type:size` e palco com
    `width:min(100cqw,calc(100cqh*16/9))` (fallback
    `min(100%,calc((100dvh - reserva)*16/9))`), espaçador
    `::before{padding-top:56.25%}` garantindo a altura se
    `aspect-ratio` faltar, fontes do conteúdo em `cqw` **do palco**
    (nunca `vw`, que ignora o tamanho real da caixa) sempre com
    fallback px declarado antes, barra/faixa em linha única
    (`nowrap` + reticências, nunca quebra gigante) e
    nome/info/progresso **fora** do palco, compactos (lista longa
    rola por dentro, com teto em `dvh`). No celular, modal com
    altura automática exige desligar a contenção da caixa
    (`container-type:normal`), senão ela colapsa para altura zero.
    Vale igual para palco de layouts e editor de imagem.
69. **Uso diário × uso único + QR com informações (PDV v1.6.10)**:
    tela de administração de uso diário (Retaguarda: turnos/caixas
    abertos incl. fechar offline, sincronização/conflitos,
    relatórios, mensagens/chamadas — abrindo na aba mais relevante)
    não carrega instalação/configuração: instalador (genérico/por
    caixa/por terminal, gerar token), cadastro (caixas/terminais) e
    todas as configurações (venda, formas, permissões, comprovante
    com prévia ao vivo, instalador/impressora, comunicação,
    aparência, protetor) ficam em Extras → Configurações do Painel →
    módulo, declarados no manifesto como `configSchema` +
    **`centralActions`** (link/form/itens dinâmicos resolvidos pelo
    Core, CSRF com fila/renovação via `csrfTokenRoute`, confirmação)
    + **`centralPreview`** (asset do módulo lê `cfg[...]` e desenha
    com o mesmo renderizador da tela real) — contrato genérico em
    `docs/CONFIGURACOES-MODULOS.md`, sem código por slug na central
    (o card fixo do PDV saiu). Atalho discreto nos dois sentidos e
    ajuda "?" dizendo onde fica cada coisa. Comprovante: ao lado do
    QR vão as informações dele (venda/OS, número, data, valor,
    empresa, "Aponte a câmera para consultar…", código em texto) no
    mesmo `htmlComprovante` da prévia/impressão/reimpressão/offline;
    80 mm lado a lado, 58 mm empilha sem cortar.

70. **Select dinâmico na central + destino da chamada nas
    Configurações (PDV v1.6.11, TV v1.5.4)**: campo `select` do
    `configSchema` pode declarar `optionsFrom`
    (`{fonte,lista,valueField,labelTemplate}`, mesmo contrato das
    ações da central) + `valuePattern`: o Core resolve a lista viva
    da base no `config/central`
    (`moduleConfigSchemaResolverOpcoes`, despacho interno sem chave
    no navegador), valor atual fora da lista continua visível como
    inativo/removido e fonte que falha avisa na ajuda sem derrubar a
    central; ao salvar vale o formato, e o backend consumidor valida
    existência/ativo com fallback avisado. Configuração nunca pede
    id digitado quando dá para listar nomeado. Exemplo do Edgar: o
    dispositivo/grupo que exibe a **chamada de clientes na fila** é
    um campo único (`chamada_cliente_destino` =
    `todos_tv|grupo:<id>|dispositivo:<id>`, só tipo TV ativo) nas
    Configurações do PDV (Comunicação) **e** da TV (TV de chamada de
    cliente), sincronizado ao salvar nos dois lados, com legado
    tipo+id preservado; Retaguarda não guarda configuração nenhuma.

71. **Login de módulo confere duplicados; configurações locais sem
    login + teste de impressão** (PDV v1.6.12): validar credencial
    da base conferindo TODAS as linhas com o mesmo e-mail/CPF
    (ativos primeiro) — LIMIT 1 sem situacao faz duplicado inativo
    sombrear o ativo e recusar a senha certa; variantes de
    codificação (latin1/NFC) e hash truncado têm diagnóstico
    próprio, com banco/instalação no log (base errada aparece).
    Configuração LOCAL do terminal (URL, impressora, iniciar com o
    Windows, largura da bobina) abre SEM login no PC
    (dados/Configuracoes-Locais.bat), sem dados da base nem
    operação, e inclui teste de impressão no layout/largura
    configurados sem logar nem abrir turno.
72. **Login público sem 403 de token velho (PDV v1.6.13)**: tela de
    login/autenticação de módulo é pública (controller sem
    `permissions_map`, permissão só depois de autenticar) e segue o
    padrão CSRF completo: token lido do cookie no envio, envios
    serializados e, num 403/sem JSON, renovar numa rota pública de
    token (só devolve o token do cookie do próprio navegador) e
    repetir uma vez — nunca 403 cru nem culpar a senha. Vale igual
    para a confirmação pós-login. Token embutido na página envelhece
    quando outra aba/janela posta (regenera a cada POST).
73. **TV campanhas em destaque + editor visual na campanha + padrão
    vinculada (TV v1.6.0)**: admin abre em **Campanhas**, com
    **Mensagens e Chamadas** em 2º destaque; dispositivos/grupos/
    playlists/mídia/layouts são organização secundária. Editor
    arrasta-e-solta mora **dentro da campanha** (palco 16/9 contido,
    item 68; prévia ao vivo com dados reais) reaproveitando o sistema
    de layouts/blocos: salvar a campanha manda `layout_blocos` e o
    Core grava num layout ligado a ela — layout compartilhado com
    outro alvo nunca é alterado por baixo (nasce cópia própria).
    Widgets novos são tipos de bloco (`empresa`, `saudacao`,
    `chamadas`, `mensagens`, `campanhas`, `midia`) e os dados vêm no
    payload (`widgets`, só o que algum bloco pede; chamada de cliente
    sempre no texto educado do contexto `tela`, supervisor/
    emergência fora de widget). **Campanha padrão** (`padrao=1`) é a
    base de todos: criação/adoção idempotente com layout de widgets
    (empresa + saudação conforme o horário + clima) e vínculo
    automático de dispositivo sem campanha (novo e existente), mas
    na resolução ela vale como **nível geral** — vínculo direto à
    padrão nunca pode vencer campanha de grupo/dispositivo.
    Visualizar terminal/grupo fica acessível a partir de Campanhas
    (prévia fiel da resolução real). Conferir que o controller
    repassa TODOS os campos (o `dispositivo_id` do `ajax_terminal`
    era descartado e a exibição caía para playlist — mesmo erro do
    item 42).

74. **Central em tela única agrupada por módulo + tema segue a
    base + salvar sem 403** (Edgar, 2026-12-12; substitui a grade
    de cards/chips de 2026-12-10 e a faixa de abas do item 55a):
    Extras → Configurações do Painel lista **todos os módulos numa
    tela só**, cada um grupo recolhível (`<details>`, sem JS
    também) com seções recolhíveis dentro (Relatórios por último;
    Permissões e Sobre são grupos próprios na mesma tela, módulos
    da matriz recolhíveis pela linha-cabeçalho); busca única no
    topo filtra módulos/seções/campos/permissões abrindo os grupos
    que casam (campo escondido continua no formulário; limpar
    restaura o abre/fecha), Expandir/Recolher tudo, Salvar por
    seção/permissões + **Salvar tudo fixo** só dos formulários
    alterados (dirty, marca no grupo/seção, fila única, mensagem
    resumida); menu `?modulo=`/`?aba=` abre o grupo certo e rola
    até ele; IDs de campo levam o slug do módulo; campos alinhados em grade
    no padrão MapOS (switch em meia largura — 2 por linha —, só
    textarea inteira), rótulos/ajudas curtos no manifesto (detalhe
    vai p/ a ajuda "?"). **Tema não é configuração de módulo**: não declarar
    `themeMode`; tela segue a escolha do MapOS (`--mapos-*`),
    campo antigo é descartado na normalização e valor salvo é
    ignorado (forçado `auto`) — exceções: PDV (tema próprio da
    tela isolada) e TV (exibição é escolha do usuário, sem
    `themeMode`). Salvar na central (seções, permissões,
    `centralActions` POST) segue o padrão CSRF dos itens 58/60/72:
    fila única de POSTs, token renovado do cookie/rota de
    estado/resposta, parse seguro, retentativa uma vez em 403 sem
    JSON e mensagem amigável com diagnóstico — nunca 403 cru;
    ajax recebe JSON, sem JS o POST clássico com flash+redirect
    continua. Navegar entre módulos/seções também **sem
    recarregar**: fetch + history trocando só o conteúdo (sem
    piscar), mantendo busca/rolagem, religando formulários e
    reexecutando scripts de prévia; falha cai p/ navegação
    clássica (progressivo). Contrato:
    `docs/CONFIGURACOES-MODULOS.md`.
75. **Login de caixa compartilhado sem autofill + caixa fechado só com
    opções dele + diagnóstico local sem login (PDV v1.6.15)**: tela de
    login de terminal compartilhado (ID/crachá + senha digitada) usa
    `autocomplete="off"` nos dois campos — `username`/`current-password`
    faz o Edge/Chrome do **aplicativo instalado** preencher a senha
    salva antiga sem o operador perceber (`senha_nao_confere` só no
    app, navegador digitando entra). Se o navegador preencher mesmo
    assim, a tela detecta (valor sem digitação/colar), avisa na tela
    (conferir em Mostrar/Ocultar ou apagar e digitar; atualizar/remover
    a senha salva do aparelho), mostra Caps Lock, limpa a senha após
    erro e registra origem (app instalado/terminal/navegador) +
    `senha_automatica` só no log — comprimento recebido só no log do
    Painel (`senha_chars`), nunca na tela. Asset JS/CSS versionado a
    cada versão sem exceção (`?v=` atrasado = perfil do app com JS
    antigo). **Caixa fechado** (sem turno) exibe só abrir caixa,
    configurações locais (app local) e sair — operação/venda/itens/
    pagamento invisíveis e inacessíveis (CSS por classe já no
    servidor + atalhos barrados + modais fechados), barra de status só
    informando. **Diagnóstico local sem login** é tela pública do
    módulo (botão na tela de login): configurações do terminal, teste
    de rede/internet (aparelho, base com latência, Painel testado a
    partir da base sem expor URL/chave), impressora padrão, teste de
    impressão e logs locais — nenhum dado da base; página local do
    instalador testa a rede do PC até a base e diz como ver tudo.
76. **Redução Z + verificação dos fechamentos (PDV v1.6.16)**: fechar
    caixa/turno gera Redução Z com numeração sequencial **geral da
    base** (não por caixa), snapshot congelado em
    `app_pdv_reducoes_z` (`UNIQUE turno_id` = idempotente; fechar de
    novo/reenviar fila nunca duplica; backfill cronológico dos
    fechamentos antigos antes de numerar Z nova) e estado de
    conferência `pendente`. Vale p/ fechamento do operador, remoto
    pela Retaguarda e offline sincronizado/reconciliado; ajuste
    pós-fechamento posterior não altera o snapshot (aparece no
    detalhe). Tela pergunta imprimir em modal Imprimir/Não sem
    travar (modal sobrevive ao estado caixa-fechado:
    `data-pm-reducao-z`), impressão/reimpressão no layout da bobina
    com o mesmo renderizador do comprovante (`htmlReducaoZ`).
    Conferência padrão ERP é primeira aba da Retaguarda (pendentes
    em destaque + contador na aba, filtros período/caixa/operador/
    estado, detalhe com trilha, aprovar/divergência com motivo
    obrigatório, relatório declarado p/ área central), só
    `pmPdvAdmin` com permissão reconferida no Painel contra a base
    (flag do navegador não basta) e **sem autoaprovação** quando há
    outro admin ativo — admin único aprova com exceção auditada
    (`autoaprovacao=1`). Contrato: `docs/REDUCAO-Z.md` do módulo +
    `docs/PDV-BACKEND.md`.
77. **Conferência de layout é bloqueante (regra permanente, TV
    v1.6.1)**: toda entrega confere o layout de **todos os módulos
    alterados** antes de concluir — CSS embutido com **nonce da
    CSP** e arquivo externo **idênticos**, **wrapper** com o
    id/classe que o CSS usa como escopo, tema da base
    (`--mapos-*` com fallback), responsivo PC/celular e
    anti-rolagem. **Nenhum atributo `style=`** em view nem em HTML
    gerado por JS: a CSP da base (`style-src 'self'` + nonce, sem
    `'unsafe-inline'`) bloqueia atributo `style` — posição/cor
    dinâmica vai em `data-*` aplicada via CSSOM
    (`el.style.*`/`setProperty`), o resto vira classe no CSS.
    Layout bagunçado/campos soltos/texto corrido é **defeito
    bloqueante**: não entrega, não gera ZIP, não fecha geração.
    **Causa raiz do layout desmontado (confirmada no Core, central/
    ajuda/menu Extras)**: a base MapOS v6 tem reset agressivo em
    `assets/dist/layout.css` — `:where(.v5-shell) *{margin:0!important;
    padding:0!important;border:0 solid!important}`, controles
    (`button/input/select/textarea`) com `width:auto`, fundo
    transparente, `border-radius:0` e `appearance:none`, tudo
    `!important`, e títulos/labels com `font:inherit!important`.
    CSS normal perde para esse reset: card sem borda/padding, campo
    solto sem caixa, botão sem forma. **Correção definitiva**:
    bloco de reforço no CSS embutido com nonce, `!important` **só
    nas propriedades críticas** e escopado no wrapper do módulo
    (especificidade maior que o `:where` da base) — inputs/selects/
    textarea/buttons (`display/width/padding/border/background/
    radius/appearance`), `label` (`display`/fonte), grades/flex do
    layout e cards/seções (`border` na cor primária do tema
    `var(--mapos-primary,#F37338)` — cor dos botões — + fundo +
    padding). Não re-estilizar componente nativo da base
    (`component()`), que já usa as utilitárias `!important` dela;
    reforçar o contêiner e o fallback próprio. Esconder/mostrar
    elemento com `display !important` no reforço **não** pode ser
    via CSSOM (`el.style.display` perde): usar atributo/classe com
    `display:none!important` (ex.: `[data-pm-oculto]` na central).
    CSS comum instalado na base (ex.: `pm_ajuda.css`) segue a mesma
    regra e, quando houver reserva embutida, ela sai da **mesma
    fonte** do arquivo externo (sem cópia divergente).
78. **Splash de abertura de app instalado (PDV v1.6.17)**: animação
    de abertura é só do aplicativo instalado/terminal (token do
    instalador ou `display-mode: standalone`), nunca do navegador
    comum; curta (~1 s), uma vez por abertura da janela
    (`sessionStorage`, recarregar não repete), qualquer tecla/clique
    pula sem perder o primeiro caractere digitado/lido pelo leitor
    (vai para o campo focado) e respeita `prefers-reduced-motion`
    (sem animação, saída quase imediata). Splash nunca atrasa a
    operação nem segura foco/teclado do fluxo principal.
79. **CSP `script-src 'self'` sem nonce**: JS inline em tela de módulo
    é bloqueado pelo navegador (nonce só vale no `style-src`).
    Todo JS vai em arquivo externo da mesma origem declarado no
    manifesto — tela standalone/app instalado sem JS externo perde
    CSRF retry, splash e handlers (login do PDV e teste de
    impressão quebraram assim, PDV v1.6.19). Instalador local:
    configurações sem login servidas pelo próprio .exe em
    127.0.0.1 (file:// não lista impressora nem lê logs), com
    seleção de impressora, teste real e logs automáticos ao abrir.
79. **Comunicação precisa chegar em TODA tela de exibição + diagnóstico
    (TV v1.6.3, PDV v1.6.20)**: payload de conteúdo (`tv/terminal`) sem o
    campo `comunicacao` fazia a tela logada nunca exibir chamada/
    supervisor/mensagem (só a pública recebia) — tela de exibição
    identificada (`?dispositivo_id=`) recebe a fila do dispositivo e
    marca presença; genérica só `todos/todos_tv` e só quando pede
    (`comunicacao=1`, p/ o protetor do PDV não marcar entrega falsa).
    POSTs de tela com polling (heartbeat/exibir/registrar/ação)
    serializam numa fila única com token do cookie e repetição em
    403 sem JSON (itens 58/60) — paralelo derruba o CSRF em silêncio.
    Som/voz de chamada nascem **ligados** e o botão "Ativar som e
    voz" fica visível desde a abertura até o navegador liberar o
    áudio. Entrega tem diagnóstico visível (admin da TV e
    Retaguarda): destino resolvido, online/offline/vinculado,
    som/voz, última chamada com estado (aguardando/entregue/
    exibida confirmada pela tela/expirada) e motivo; o retorno da
    chamada avisa na hora se ninguém do destino está online. Fila
    do supervisor também vive na Retaguarda (ciência confirmável),
    sem depender só da TV. Configuração que o backend lê
    (`solicitacao_*`, `chamada_cliente_destino` na TV) precisa estar
    no `configSchema` dos dois lados, senão a central não mostra e
    o destino "não salva".
67. **Imagem de campanha/TV + biblioteca + imagem padrão (TV v1.6.4)**:
    campanha só com widgets do editor visual (sem itens) ou só com
    imagem de fundo **é conteúdo** e vence a campanha padrão — pular
    "sem itens" fazia a padrão vencer e nenhuma imagem aparecer.
    Upload que preenche campo de mídia **dispara `input`/`change`**
    (só `.value` não atualiza o bloco do editor e a imagem some ao
    salvar) e ajusta o tipo automaticamente (item imagem/vídeo,
    fundo imagem — imagem informada força `fundo_tipo=imagem` também
    no backend). CSP da base só libera `img-src https:` e não tem
    `media-src`: tela de exibição de mídia acrescenta
    `img-src/media-src http:+https:` só nela (mixed content em base
    https continua possível — preferir https/importar). Biblioteca
    de mídia é **reutilizável em todo campo de imagem** (busca +
    miniaturas + preview): importada, por URL (`tv/midia/url`) ou
    reaproveitada; URL usada em item/widget/fundo registra sozinha,
    reimportar reaproveita pelo conteúdo. **Imagem padrão**
    (`imagem_padrao_url` na central) é o fallback sem mídia/erro de
    mídia na TV, protetor e fundo do PDV; URL relativa da biblioteca
    resolve contra a raiz da base, nunca contra a rota da tela
    (`/pdv/caixa` quebrava fundo/protetor).

80. **Relatório sem duplicação + editor de layout só-admin + XLS
    (Relatórios v1.1.4)**: resumo (cards) é a fonte dos totais e o
    detalhe não repete o mesmo valor — gráfico sem número ao lado
    da barra (já está na tabela), título/período só no cabeçalho,
    linha de total já no resumo e extra idêntica ocultadas no
    backend com registro do que foi ocultado; vale tela, impressão
    e exportações, e `{{resumo}}` no layout esconde os cards.
    Cabeçalho/rodapé são **layout editável só por administrador**
    (botão nem aparece p/ não-admin; controller e backend recusam
    com 403 ao ver e ao salvar), com placeholders clicáveis de
    todos os dados do sistema (empresa/emitente lida **pelo
    Painel**, documento, endereço, contato, logo, relatório,
    período/filtros, linhas, geração, usuário, paginação, versões),
    prévia ao vivo e salvamento como config do módulo no Painel
    com auditoria. Paginação “Página X de Y” vai na margem de
    impressão (`@page @bottom-center` com `counter(page/pages)`) e
    no XLS como `&P/&N` — placeholder no corpo viraria “—”.
    Exportação XLS sem biblioteca externa = SpreadsheetML com
    células numéricas tipadas; logo em CSV/XLS entra como URL
    (limite honesto do formato). Contrato:
    `docs/RELATORIOS-BACKEND.md`.
80. **Deploy verificado por hash — pacote vence, versão só avança
    conferindo (TV v1.6.5)**: layout corrigido na fonte não chegava à
    base porque (1) o `_workspace` do editor, semeado uma vez e nunca
    ressincronizado na importação, sobrescrevia silenciosamente
    view/CSS do ZIP a cada deploy; (2) `installed_version` avançava
    mesmo com arquivo falho/divergente, então o modal de atualização
    sumia (pendência era só por diferença de versão) e o card mostrava
    "instalado vX" olhando só o banco. Correção no Core:
    `extractModuleFilesToMapos()` grava sempre o pacote (workspace
    divergente vira aviso no console), confere SHA-256 pós-gravação;
    `verifyModuleFilesOnBase()` compara todos os `files/` do ZIP com a
    base; deploy/atualização só registram a versão nova com verificação
    OK (senão mantêm a antiga/`-parcial` e o modal reoferece, inclusive
    com versão igual e arquivo divergente); card de integração e
    console mostram fingerprint/total ou a lista de divergentes com
    alerta. Módulo com layout novo sobe versão, troca `?v=` dos assets
    e marca o wrapper (`data-pm-layout="<slug>-x.y.z"`).
81. **Moldura dos cards do Painel na cor dos botões**: a regra
    `.card{border-color:var(--pm-accent)}` existia, mas todo card usa
    a classe utilitária `border` do Bootstrap, que é
    `border:...var(--bs-border-color)!important` (cinza) e vence CSS
    normal — moldura cinza mesmo com a regra verde no arquivo. A
    moldura (`--pm-accent` #1b5e3f, 1.5px) precisa de `!important`
    e/ou da variável do componente (`--bs-card-border-color`,
    `--bs-modal-border-color`, `--bs-list-group-border-color`) e vale
    para card de base/módulo/catálogo/integração/configuração,
    subcard (`border rounded`, exceto `border-danger/warning/
    success` semânticos), modal, console (`.pm-console`), abas e
    divisórias internas do card, nos temas claro e escuro. Card novo
    no Painel nasce com `card border` e já herda; caixa nova sem
    `.card` usa `border rounded` ou `.pm-console`. Conferir no HTML
    servido (regra presente depois do CSS do Bootstrap), não só no
    arquivo-fonte.

82. **Senha salva do perfil do app nunca entra no lugar da digitada
    (PDV v1.6.24)**: aplicativo instalado/instalador abre o
    navegador com perfil próprio — senha salva antiga nesse perfil
    é preenchida automaticamente (inclusive após o erro limpar o
    campo e focar; digitar por cima concatena) e o servidor recusa
    com `senha_nao_confere` enquanto na web (outro perfil) a mesma
    senha entra. Tela de login de terminal compartilhado: valor
    que aparece sem digitação/colar é removido com aviso, envio
    com senha automática é bloqueado, "manual" só conta edição de
    verdade (Tab/Shift não marcam), campo pré-preenchido é
    selecionado ao focar (substituir, nunca concatenar), splash/
    timer nunca rouba foco de campo já focado, POST urlencoded
    UTF-8 igual ao login web (+ `accept-charset`) e asset JS da
    entrada com `?v=` da versão do módulo (perfil do app segura
    cache: `?v=` parado = conserto que não chega).
83. **Configurações locais só do app instalado, sem rolagem (PDV
    v1.6.25)**: página de configurações locais/diagnóstico de
    terminal instalado aparece **somente** no aplicativo
    (`pm_app`/terminal/PWA standalone revelado por `display-mode`);
    na web comum o link some e a rota barra com aviso curto — nunca
    expor configuração de terminal no navegador comum. Layout em
    grade compacta `100dvh`: todas as configurações visíveis sem
    rolagem vertical/horizontal no PC (só logs/prévia rolam por
    dentro), celular empilha. Impressora é **lista** (página local
    do `.exe` enumera o Windows; web do app seleciona entre padrão/
    conhecidas com fallback honesto — navegador não enumera).
    Impressão sem confirmação é **um clique** que fixa a padrão do
    Windows e mostra o estado (`--kiosk-printing` só vale na
    próxima abertura — dizer isso). Campo de sincronização nasce
    **autopreenchido do padrão da central** (lido server-side pela
    chave do módulo), nunca vazio. Testar a rede **atualiza o banco
    local** (mesmo IndexedDB do caixa) e exibe resultado/logs na
    própria tela; sem sessão p/ baixar dados da base, avisar
    honestamente em vez de fingir atualização.
84. **Senha de acesso do PDV é a alternativa garantida ao login da
    base (PDV v1.6.26)**: quando a senha da base não confere no
    caixa (senha salva antiga do app, hash truncado/legado,
    duplicado), o Painel tenta a senha do PDV definida pelo admin
    (só `pmPdvAdmin` reconferido contra a base; Retaguarda +
    central) p/ o operador identificado (ID/crachá/CPF/e-mail, só
    linha ativa) e autentica igual ao fluxo normal (sessão,
    permissão, situacao, 2FA, limite de tentativas). Guardada só
    como hash (`password_hash`) em tabela própria do módulo via
    Painel (`app_pdv_operador_senhas`), mínimo 6 com confirmação,
    remoção com confirmação, nunca exibida nem no navegador;
    recusa genérica sem vazar existência (verify de fachada sem
    hash), auditoria/log com `metodo=senha_pdv` e aviso na tela.
    Campo de senha em `centralActions` é `type=password`
    (renderiza mascarado, `autocomplete=new-password`).
85. **QR da tela de associação é de auto-associação, não da URL
    (TV v2.0.0)**: tela pública de aparelho não associado mostra QR
    que **associa** (token de uso único que abre o admin já no
    formulário), com o código curto grande embaixo e a URL básica
    visível como texto — QR só do endereço obriga o admin a abrir a
    página e digitar tudo, e parece associação sem ser. O aparelho
    guarda o `token_associacao` (variável + `localStorage`) e faz
    polling do status com ele: recarregar não pode trocar o código
    que o admin está digitando; expirado, gera novo sozinho; ao
    associar, apaga a guarda. Endpoint antigo do QR básico fica só
    por compatibilidade, fora da tela.
86. **"Login indisponível" nomeia a causa (PDV v1.6.28)**: falha de
    comunicação módulo→Painel nunca é mensagem genérica — a tela
    mostra HTTP, código, causa provável e ação (chave revogada 401
    `UNAUTHORIZED`, módulo desconectado 403, URL errada/Core antigo
    404, banco da base inacessível 502, redirect p/ outro host,
    não-JSON/WAF, cURL/DNS/SSL, config ausente), com a URL chamada
    sem a chave e as versões — nunca chave/senha. Chamada do módulo
    normaliza a URL gravada (sem `/index.php` duplicado), segue
    redirect só no mesmo host (outro host não recebe chave/senha),
    usa User-Agent próprio (WAF bloqueia o do cURL), tolera aviso
    PHP antes do JSON e repete uma vez em falha de conexão.
    Diagnóstico testa `ping` autenticado, não health público
    (health OK escondia chave revogada). No Core, gravar
    `pm_<slug>_painel.json` normaliza a URL, não revoga chave sem
    URL, restaura a chave anterior se a gravação falhar e só marca
    deployment `connected` com a configuração gravada.
91. **Aprovação nunca bloqueada por contagem de admins** (PDV
    v1.6.29): quem fechou aprova o próprio fechamento como
    autoaprovação auditada, com aviso de outros admins. Contar
    qualquer usuário com `cSistema`/grupo 1 como "outro admin"
    bloqueava o dono para sempre (botão desabilitado). Erro de
    ação aparece na própria seção, não só no feedback do topo.
92. **Conferência: filtros no topo, aprovados ocultos** (PDV
    v1.6.30): filtros da seção ficam no topo, antes das listas —
    nunca embaixo dos pendentes. Fechamento aprovado/conferido
    some da lista do período por padrão (com contagem dos
    ocultos); "Mostrar aprovados" ou Estado=Conferido revela. O
    recém-aprovado fica visível uma vez, destacado, p/ conferir
    o efeito; na próxima carga some como os demais.
93. **Layout garantido na tela do cliente** (TV v2.0.3): correção de
    layout que "não chega" pode ser tag `<style nonce="...` sem o
    fechamento `">` (causa raiz real da TV: CSS embutido engolido
    como valor do atributo, nunca aplicava — conferir no HTML
    SERVIDO que o nonce do `<style>` confere com o da CSP), cache
    de asset, deploy só no catálogo ou deploy parcial — sem selo
    visível ninguém sabe. Módulo com
    tela declara versão/layout visível no cabeçalho (selo), assets
    com `?v=filemtime` (nunca `?v=` fixo: reimplantar tem de mudar
    a URL) e autochecagem no JS (computed style dos contêineres
    críticos + versão HTML × JS) com fail-safe: se a contenção não
    estiver aplicada, oculta o que vazaria e mostra alerta com o
    passo exato. No Core, verificação de arquivos sem raiz
    localizada/pacote vazio NUNCA é silêncio nem "arquivos
    conferem": card alerta, modal reoferece, console registra.
94. **Comunicação módulo→Painel com auto-recuperação** (PDV v1.6.32):
    login "indisponível" com senha certa, igual por ID e e-mail, é
    falha ANTES do identificador: WAF/proxy bloqueando POST JSON ou
    removendo header `X-Module-Key`, URL gravada errada (sem `/app`,
    http, www↔apex), chave revogada ou deployment desconectado.
    Cliente manda chave em `X-Module-Key` E Bearer; sem JSON válido
    da API (ou 401 UNAUTHORIZED) repete urlencoded com `_module_key`
    no corpo server-side (Core aceita `_route`/`_module_key`/`$_POST`);
    em 404/sem JSON prova variantes da URL só do próprio site com
    ping autenticado (slug confere) e regrava a URL que funciona.
    Resposta válida do Painel nunca é repetida (senha inválida = uma
    tentativa). Diagnóstico de login usa rota gated POST
    (`pdv/login_teste`), nunca ping/health (respondem antes do gate e
    escondem desconectado). Erro de banco ao ler senha de operador é
    502 próprio, nunca "senha não definida".
95. **Polimento não pode brigar com o reforço** (TV v2.0.4): bloco de
    reforço `@layer shell` com `display:block !important` numa linha
    flex mata o `gap` e gruda contadores; `flex-wrap:nowrap` +
    `overflow-x:auto` em abas corta e rola para o lado. Linha de
    contadores = chips flex com respiro; abas quebram de linha
    (`flex-wrap:wrap`, sem rolagem lateral); grade de campos alinhada
    no topo; conferir a captura do cliente item a item antes de
    entregar.
96. **Login nunca vira 500 nem textão** (PDV v1.6.33): consulta
    acessória do login (grupo/`permissoes.situacao`, turno aberto,
    schema/config, `usuarios.situacao`/`cpf` em base migrada antiga)
    tem fallback — senha certa não pode virar HTTP 500 INTERNAL por
    coluna que falta. Exceção do backend é logada no servidor
    (classe/arquivo/linha) e a tela mostra 1 linha + código curto;
    causa detalhada é p/ log, não p/ operador. Tela de entrada:
    pouco texto, direto ao ponto.
97. **502 do banco da base tem causa nomeada** (PDV v1.6.34): parse do
    `.env` como o phpdotenv (senha com `#`/espaço/aspas não pode ser
    mutilada por trim), conexão tenta `localhost` e `127.0.0.1`
    (socket x TCP do cPanel aceitam usuários diferentes), host com
    porta/socket, e todo 502 leva `diagnostico` curto
    (`banco_base_<motivo>`/`excecao_<classe>_l<linha>`) p/ a tela.
98. **Limite de login de módulo é próprio, nunca o escopo nativo
    compartilhado** (PDV v1.6.35, Core 1.6.5m): `Limite_login` da
    base tem escopos fixos em arquivo nativo (módulo não edita) e o
    escopo `usuario` é o mesmo do login do sistema — usar ele no
    caixa somava falhas do caixa + sistema + IP da loja inteira
    (NAT), sucesso não limpava o IP e o backoff chegava a 1h
    bloqueando ANTES de conferir a senha (nem testar dava, e podia
    travar o login do sistema). Módulo com login próprio limita no
    Core, em tabela própria (`app_pdv_login_tentativas`, chave
    HMAC com segredo do Painel, sem identificador/IP puros):
    operador 10 falhas/15 min, IP 100/15 min (loja em NAT não se
    pune), pausa 60 s dobrando com teto de 300 s, mensagem com os
    segundos que faltam e código curto (`pdv_bloqueio_operador|ip`),
    tela contando regressivamente. Só conta senha que não confere
    e identificador desconhecido — erro de configuração (sem senha
    definida, inativo, sem permissão, banco inacessível) NÃO conta,
    senão a instalação/teste se autobloqueia. Sucesso zera o
    operador; admin definir/remover a senha também desbloqueia
    (saída manual). Recusa nomeia o motivo na tela
    (`senha_pdv_nao_confere · operador #N`, restantes antes da
    pausa) e no log do Painel (`[pdv_login] motivo=...`), sem
    senha/hash/e-mail; erro de banco ao resolver identidade é 502
    próprio (`identidade_banco_erro`), CPF sem coluna orienta
    ID/e-mail, e só linha inativa é `usuario_inativo` (não
    "sem senha definida"). Bloqueios antigos do escopo nativo
    expiram sozinhos (≤1h) e não são apagados pelo módulo.

99. **Compras separado dos Pedidos + padrão financeiro (Compras
    v1.0.0, Core 1.6.7m)**: compra é módulo próprio (`mapos-compras`,
    backend `compras/*`): importar XML por upload **ou colando o
    texto** (NF-e/NFC-e estrito; CT-e e XML genérico tolerante),
    texto de comprovante/OCR com prévia editável (foto só com OCR
    nativo do navegador — CDN bloqueada pela CSP; sem OCR, cola-se o
    texto), compra manual, de/para de fornecedor e de **cada item**
    (vínculos lembrados), entrada no estoque, conta a pagar
    parcelada e **troca/devolução ao fornecedor** (baixa + crédito/
    abatimento/conta a receber) — nada disso fica nos Pedidos.
    Lista é resumida (últimos registros); detalhe só ao abrir.
    Idempotência por chave/uuid e falha parcial retomável sem
    duplicar estoque/lançamento. **Financeiro de qualquer módulo**
    segue `docs/PADRAO-FINANCEIRO-MODULOS.md`: lançamento da base via
    Painel (despesa/receita), descrição amigável, espelho local
    idempotente, config na central, status sincronizado, crédito com
    saldo/usos, relatório declarado. Contrato: `docs/COMPRAS-BACKEND.md`.

100. **Admin básico, seções separadas (TV Corporativa v2.1.0)**:
    recurso complexo que atrapalha o uso sai **da tela** sem apagar
    backend/dados (editor de layout/widgets, aba Layouts e editor
    de imagem da TV): rotas/tabelas/assets preservados, dado salvo
    continua valendo na exibição/prévia e salvar o registro
    principal **nunca limpa** o vínculo oculto (reenviar o
    `layout_id` atual, blocos `null`). Gerenciamentos distintos não
    se misturam: conteúdo × aparelhos (Campanhas × Dispositivos,
    "ver o que a TV exibe" no aparelho) e ação rápida × operação
    (Mensagem rápida: escrever → destino → enviar, opções em
    `<details>`; Avisos do PDV: chamadas/diagnóstico/voz/
    histórico). Visual: abas menores em grade que quebra linha
    (2 colunas no celular, sem pílula gigante nem rolagem
    lateral), contadores discretos sem chips, textos curtos,
    poucos campos por tela, cards/formulários alinhados, prévia
    contida — CSS embutido com nonce idêntico ao externo,
    `@layer shell`, bordas na cor dos botões do tema, zero
    `style=`/JS inline. Acertar parte por parte, com facilidade de
    uso antes de recurso novo.

101. **Wrapper fechado no meio = tela sem CSS e abas mortas (TV
    v2.1.1)**: um `</div>` excedente após a primeira seção fechava
    o `#pm-<modulo>-app`; as seções seguintes ficavam fora do
    escopo do CSS (`#pm-... .classe`) e do JS
    (`app.querySelectorAll('.secao')` nunca desocultava) —
    sintoma idêntico a CSP/nonce/asset bloqueado, sem ser nenhum
    dos três. Conferência bloqueante: balancear as tags da view
    (open=close) **e** provar no DOM servido que toda seção está
    dentro do wrapper; autochecagem no JS ao abrir (seção fora do
    wrapper/versão HTML×JS/grade das abas) com alerta visível e
    selo. JS de tela também pela **rota do controller**
    (`<rota>/asset_js`, mesma origem, `script-src 'self'`, lendo
    o arquivo implantado) com o arquivo em `assets/js/` como
    reserva e guarda anti-dupla execução — hospedagem que não
    serve `assets/` não deixa botão morto em silêncio; se nenhum
    carregar, alerta visível (animação CSS com atraso, o JS
    oculta ao iniciar) diz o passo.
102. **Módulo novo nasce com asset_js + reforço completo (Compras
    v1.0.1, Pedidos v3.0.2, Crediário v1.0.13, Relatórios v1.1.6)**:
    a leva 1.6.7m repetiu o defeito da TV — JS só pelo arquivo em
    `assets/js/` (hospedagem do Edgar não serve `assets/` ⇒ botões
    mortos em silêncio) e reforço anti-reset parcial (Compras só
    card/campo/botão; Crediário/Relatórios com `!important` **fora**
    da `@layer shell`, que perde para o reset em camada). Regra:
    toda tela com JS carrega pela rota `<rota>/asset_js` do
    controller **e** pelo arquivo como reserva, com guarda
    anti-dupla execução e banner sem-JS (item 101) — inclusive JS
    injetado em tela nativa por patch (Crediário clientes:
    `asset_js_clientes`). E o reforço `@layer shell` cobre **todas**
    as classes da tela (abas, selos, alertas, chips, tabela,
    cabeçalho, grades, modal, botão primário com fundo/cor):
    conferir classe a classe contra o reset
    (`margin/padding/border:0!important` + controle transparente),
    não só card/campo/botão. `!important` fora de camada não conta
    como reforço.

103. Inventário/Etiquetas (1.6.8m): ajuste de estoque só após aprovação de admin (limite configurável exige 2ª aprovação de outro admin); etiquetas editadas na central de configurações, impressão acionada dos contextos (produtos, OS, inventário), sem tela solta; JAMAIS incluir informações de projetos futuros em módulo/painel.
104. **Lista enxuta + nome sem sufixo + Compras já pago**: lista
    principal de módulo mostra os últimos 10 registros resumidos,
    detalhe só ao abrir e botão "Mostrar mais" (+10), celular
    primeiro sem largura horizontal sobrando; impressão mostra
    tudo. Nome de módulo exibido nunca carrega "(Extras MapOS)"
    nem variantes — manifesto limpo e `formatModuleDisplayName()`
    remove o sufixo legado em qualquer exibição (configurações,
    cards, menu, relatórios). Compras: forma de pagamento, data e
    "já pago" juntos e pré-preenchidos na confirmação/importação
    (e ao gerar financeiro no detalhe); já pago trava parcelas em
    1 e gera lançamento baixado (`pago` + `data_pagamento`
    escolhida), nunca ignorado em silêncio.

104. **Gerenciador de Impressões (Etiquetas v2.0.0, Core 1.6.9m)**:
    recurso de administração grande não fica espremido na central —
    tela própria como **subitem de Configurações** no Extras
    (`extraMenu.submenu` grupo "Configurações", item com
    `permission: pmPainelConfiguracoes`: só quem tem acesso às
    configurações vê; rota no `permissions_map` idem + `cSistema`).
    Central guarda só ajuste declarativo + ações (abrir a tela, baixar
    servidor). Modelos em **select**, nunca monte de botões; botão de
    imprimir nas telas é **só ícone**, resolvido pelo Painel
    (`impressoes/botoes`) conforme impressora padrão/ícone por tipo
    (incl. PDV) — mostrar só o que vai imprimir. Etiqueta
    pré-definida p/ cada módulo nasce no catálogo do Core com origem
    lida pelo Painel (tabela `app_*` do dono ausente = aviso no lote,
    nunca 500). Perfil de impressora com colunas (80 mm: 2/3) e
    offset X/Y entra na prévia fiel e na página de impressão.
    Servidor local Windows baixa em ZIP pelas configurações, sem
    credencial embutida (token gerado uma vez, hash no banco) e
    sincroniza o log por `uuid` idempotente. Contrato:
    `docs/IMPRESSOES-BACKEND.md`.
105. **QR das etiquetas nos fluxos (Core 1.6.9m, Etiquetas v2.0.0,
    PDV v1.6.36)**: formato único sem dado sensível — `PMOS1:os=<id>`,
    `PMPEDIDO1:pedido=<id>`, `PMLOTE1:lote=<id>` (+ `;base=` opcional),
    parser único `pmQrParse()`/`pmQrRota()` no Core. Botão QR ao lado
    da barra de pesquisa (patch no rodapé, form de busca visível;
    câmera pode ser bloqueada pela Permissions-Policy nas telas
    nativas → leitor em tela cheia `etiquetas/leitor_qr` libera
    `camera=(self)` só nela; leitor de código/digitar sempre funciona;
    número puro = OS). OS abre direto em `os/visualizar/<id>`, pedido
    em `pedidos/aba/pedidos?pedido=<id>` (abre o registro), lote em
    `inventario/detalhe/<id>`. No PDV, QR de OS entra com valores e a
    finalização fatura a própria OS pelo processo da base
    (`os/{id}/faturar`: financeiro + status de faturamento); QR de
    pedido vira venda do PDV (conversão única); QR de lote/venda no
    caixa é recusado com orientação. Modal de etiqueta de produto:
    produto + quantidade + impressora selecionada (cadastradas no
    Gerenciador ou lista da central; navegador não troca a impressora
    física — seleção define formato e nome sai no topo da folha).
    Botões de impressão só-ícone diferenciados (A4/térmica/etiqueta/
    código de barras), filtrados por `mostrar_botao` do tipo e por
    `impressora_padrao_tipo`. Contrato: `docs/ETIQUETAS-BACKEND.md`.
106. **Configurações têm um único ponto de entrada (Core 1.6.10m,
    Etiquetas v2.0.1; substitui o arranjo do item 104)**: nenhum
    módulo cria grupo/item "Configurações" (nem "Config. do Painel")
    no menu Extras — isso duplicava a central do Core e o subitem
    cortava no celular. Rótulo reservado
    (`extrasMenuReservedConfigLabel()`): o deploy não cria, remove o
    bloco antigo inteiro (cabeçalho + subitens + fecho, com backup) e
    avisa em amarelo; (re)instalar a central também limpa duplicado
    legado de qualquer módulo (`removeReservedConfigMenuDuplicates()`).
    Tela administrativa grande de módulo é **subitem/aba dentro de
    Extras → Config. do Painel**: `"extraMenu": false` no manifesto +
    `centralActions` com `"sectionFirst": true` (seção vira primeiro
    chip/aba padrão do módulo na central) abrindo a tela própria, que
    mantém título completo, retorno "← Config. do Painel" e rota só
    `pmPainelConfiguracoes`/`cSistema` — quem não tem acesso às
    configurações não vê nem abre. Ex.: Gerenciador de Impressões.

107. **Tela de Módulos enxuta + versão divergente evidenciada (Core
    1.6.11m)**: nada de parágrafo explicativo de arquitetura/
    importação nem menção a projeto futuro em tela do Painel (regra
    do Edgar, cobrada de novo). Busca, filtro, importar/atualizar,
    confirmar nas bases, excluir não associados e o Console de
    Importação vivem num card só (`#import-area`); console
    ocultável/expansível (Bootstrap collapse, abre sozinho só logo
    após importar — flash de escopo `import`) e com Limpar. Versão
    do catálogo (Painel) ≠ `installed_version` da base nunca fica
    escondida na gaveta: selo amarelo com contagem no topo, selo no
    card fechado por base divergente, moldura âmbar
    (`.pm-versao-divergente`), filtro "Versão diferente na base"
    (`data-divergente`) e selo na aba Integração/card de referência.
    Cards sempre resumidos: base, seções e gaveta do módulo nascem
    recolhidos (sem auto-expandir por parâmetro); informação além do
    resumo (nome, versão, estado, base, ações principais) só ao
    expandir. Busca/filtro e âncora (`#mod-<id>`) expandem o caminho
    até o card — ação do usuário, não abertura automática.
108. **Marcador de layout HTML × JS sempre juntos no bump**: ao
    versionar módulo com autochecagem de layout, atualizar na mesma
    leva o `data-pm-layout` das views, a constante no JS e o texto do
    selo — divergência na fonte gera alarme falso que reaplicar nunca
    resolve (TV 2.1.2 × JS tv-2.1.1). Endereço público exibido/
    copiado/QR sempre via `site_url()` (sem rewrite vira
    `/index.php/...` e funciona); nunca `base_url().'/rota'` cru.
109. **Texto em tela: só o que deve ser lido (Core 1.6.12m, regra do
    Edgar cobrada repetidamente)**: tela = rótulos, campos e ações.
    Nada de parágrafo introdutório, subtítulo explicativo ("Controle
    de...", "Detecte... e edite..."), descrição do módulo em
    card/cabeçalho, texto de arquitetura/marketing ou dica que repete
    o rótulo — em nenhuma tela do Core nem de módulo, inclusive
    modais, consoles e central de configurações. Explicação de para
    que serve/como usar só no botão "?" de ajuda; ajuda de campo e
    descrição de ação/prévia declaradas no manifesto não viram
    parágrafo na tela (vão para o `title` do rótulo/cabeçalho).
    Permitido fora do "?": erro curto com próximo passo, confirmação
    destrutiva curta (o que sai, backup, o que não é tocado — em
    poucas linhas), aviso funcional indispensável à ação (ex.:
    pré-requisito, "chave mostrada uma única vez") e estado vazio de
    1 linha. Placeholder curto, sem frase explicativa. Guia/README
    de módulo só em aba ou recolhido (`<details>`), nunca aberto na
    tela de uso. Ao criar/alterar tela, reler cada texto visível e
    apagar o que não muda a decisão do usuário.
110. **Nada de bloco grande em tela nativa de lista (Etiquetas
    v2.0.3, regra do Edgar)**: módulo não injeta barra/painel com
    situação/modelo/cópias/impressora/seleção em lista da base
    (OS, produtos). Impressão/ação do módulo em tela nativa é
    **botão discreto no padrão da base**: ícone na linha (modal
    curto) ou, dentro do registro (OS), ícones só-ícone no lugar
    dos botões nativos equivalentes, mostrando só os tipos
    configurados; sem permissão/configuração, tela nativa intacta.
    Patch que some numa versão vira snippet-comentário no mesmo
    alvo, para o reimplantar limpar o bloco antigo da base.
    Edição de recurso do módulo: um caminho só (sem formulário
    duplicado na central), passos curtos com prévia ao lado e
    ajustes finos recolhidos (`<details>`).
111. **Botão nativo nunca é substituído/escondido + sem moldura
    laranja (Etiquetas v2.0.4, regra do Edgar)**: módulo em tela
    nativa **acrescenta no máximo 1 botão** e mantém os botões
    originais da base intactos e funcionais. Na OS: 1 botão sem
    texto, só com os ícones das impressões automáticas escolhidas
    na central (`os_automatica_*` + ordem; padrão térmica +
    etiqueta da OS + A4 = 3 ícones/3 impressões num clique, falha
    de uma não impede as demais, feedback curto; nada escolhido =
    botão não aparece). Ícone/impressora por tipo seguem no
    Gerenciador. Reimplantar limpa resíduo da versão que escondia
    os nativos. **Moldura laranja fora**: botões/cards/módulos usam
    borda neutra do tema (`--mapos-border`, 1px), como o MapOS
    nativo — vale CSS externo, embutido idêntico e ajuda "?"
    compartilhada do Core; botão primário preenchido mantém a cor
    e a **única moldura mantida é a do widget Relógio & Previsão
    do Tempo** na barra superior. Estado selecionado/ativo indica
    por fundo, sem borda laranja.
112. **Cliente com autocompletar, nunca lista sem fim (regra do
    Edgar)**: seleção de cliente (e produto) é campo de busca que
    sugere ao digitar — mínimo 2 letras, debounce ~300 ms, no
    máximo 10 sugestões, setas/Enter/Esc. Nada de lista ao abrir
    a tela, ao focar o campo ou botão "Buscar" separado.
113. **Micro barra de loading no Painel (regra do Edgar)**: ação que
    demora (enviar arquivo, instalar nas bases, salvar, navegar)
    mostra barra fina fixa no topo + rótulo curto do que está
    acontecendo, discreto mas visível — o usuário precisa saber se
    ainda está carregando/instalando. Some ao concluir; confirm
    cancelado e validação não mostram; sem texto explicativo.
114. **Central de configurações também sem moldura (Core 1.6.16m)**:
    a varredura sem moldura laranja (item 111) vale também para
    telas do próprio Core implantadas na base — a central
    `#pm-config-app` ficou de fora e todos os cards/botões
    apareciam com moldura laranja. Borda neutra do tema
    (`--mapos-border`) em card/chip/botão outline/lista; cor
    primária só no selecionado (fundo/nome, chip ativo
    preenchido) e no botão primário preenchido. Ao varrer
    moldura, conferir também o CSS embutido do Core e o reforço
    `!important`, não só os módulos.
115. **Layout de etiqueta é contrato do Core (Core 1.6.17m)**:
    modelo de etiqueta tem `layout` versionado
    (`{versao:1, elementos:[{id, tipo:campo|codigo|imagem|texto,
    campo?, texto?, src?, x/y/largura/altura em % da etiqueta,
    alinhamento, fonte_pt, negrito, ordem}]}`) gravado em
    `layout_json`; quem desenha é a tela do módulo, quem valida é o
    Painel (máx. 30 elementos, % dentro da etiqueta, campo só da
    situação, imagem data URL até ~400 KB ou https curta, um código
    só; inválido descarta, imagem grande pede menor). `codigo_tipo`
    manda no elemento `codigo`. Modelo legado sem layout recebe
    layout padrão bonito gerado na leitura (empresa pequena, nome,
    preço grande, código embaixo sem duplicar o texto do código) —
    prévia feia com código duplicado/cortado não volta: texto do
    código aparece uma vez só, dentro do elemento de código.
116. **Modal de instalar/atualizar só quando chamado (Core
    1.6.18m, regra do Edgar)**: login abre na tela inicial
    (dashboard), sem modal de módulos. O modal pós-importação só
    abre sozinho uma vez, logo após importar/atualizar módulo
    (marca `pending_base_updates_show` na sessão, consumida na
    exibição — fechar no X não reabre na próxima tela nem no
    próximo login); fora disso, pendência antiga só aparece como
    botão "Confirmar nas bases" na tela de Módulos. Nunca
    recalcular pendências em toda página logada para rearmar o
    modal: era isso que fazia ele voltar a cada login.

117. **Faturamento em lote + parcial + financeiro fora da central
    (Faturamento v1.0.0, Core 1.6.19m)**: faturar várias vendas/OS/
    pedidos reaproveita o faturamento nativo via Painel e a conversão
    única do Pedidos — já faturado nunca refatura, falha parcial é
    item a item retomável, lote/plano idempotentes por uuid. Fatura
    parcial (adiantamento + restante cartão/boleto parcelado, receita
    e despesa) gera lançamentos pelo Painel com espelho próprio
    (`app_faturamento_planos/parcelas`), saldo e status
    aberto/parcial/faturado/quitado — o faturar nativo é total/único,
    então venda/OS parcial não é marcada faturada na base e sai dos
    faturáveis do módulo (documentar sempre). Configuração de seção
    **Financeiro** sai da central: vive em Extras → Faturamento → Financeiro (tela
    do Faturamento, só admin, mesmos valores/auditoria); a central só
    esconde a seção com o Faturamento ativo. Contrato:
    `docs/FATURAMENTO-BACKEND.md`.

118. **Menu consistente + onde fica cada configuração (Core
    1.6.25m, regra do Edgar — substitui a regra de submenus da
    1.6.19m)**: módulo de **uma tela só = UM item direto** no Extras,
    sem submenu nem subitem de mesmo nome (acabou Compras >
    Compras); módulo com **várias telas = submenu**
    (`details`/`summary` nativo, fechado, abrindo na tela atual,
    `data-atual`/`aria-current`), **um subitem por tela, sem
    duplicado** de rota nem de nome — tela principal homônima ao
    grupo declara `extraMenu.principalLabel` (Faturamento >
    Faturar em Lote, Holerites, Terceirizados, Financeiro; Frente
    de Caixa > Retaguarda + PDV). App próprio não ganha item
    (Entregador em `/entregador`; Entregas é item direto). Módulo
    sem tela (`"extraMenu": false` — Relógio, Gerenciador de
    Impressões) não ganha item próprio. `extraMenu.submenu` é
    aceito e ignorado. Permissão por tela esconde item/subitem e o
    grupo só aparece p/ quem tem alguma tela (ou admin/`cSistema`;
    `cSistema` é permissão válida de tela, ex.: Financeiro só
    admin); celular: grupo fechado, item direto com ícone+rótulo.
    A central reaplica o menu de todos os módulos ativos a cada
    deploy/atualização/reativação (versão instalada = catálogo),
    limpando grupo/subitem antigo duplicado com backup do
    `menu.php` — atualizar só o Core já reorganiza o Extras.
    **Configurações**: item **Configurações** no Extras (submenu,
    último, só `pmPainelConfiguracoes`/admin) com **Permissões**
    (único lugar: matriz de todos os módulos, sem repetição por
    módulo; `?aba=permissoes`) e **um subitem por módulo** com
    configuração (`configSchema`/`centralActions`, incluindo
    Relógio e Gerenciador; `?modulo=<slug>` abre a central já
    nele). Configuração de módulo **não** aparece no submenu do
    módulo; seção Financeiro continua na tela do Faturamento
    (item 117), sem duplicar. Rota de menu aceita query de
    deep-link segura (`painel_configuracoes?modulo=...`).

119. **Inventário: câmera, equipamentos, exportar/importar
    (Inventário v1.0.4, Core 1.6.19m)**: leitor de código no celular
    é botão sempre visível na contagem + tela liberando
    `camera=(self)`/CSP `media-src blob:` (Permissions-Policy da
    base bloqueia getUserMedia em silêncio — sem liberar, "não
    abre"); BarcodeDetector contínuo (EAN/UPC/Code128/QR), sem
    detector/permissão mensagem curta + digitar/bipar externo.
    Balanço tem escopo produtos/equipamentos/ambos: equipamento por
    IMEI/série/ID é presença (conferido/não encontrado, bipar não
    soma, aplicar não muda status sozinho). Exportar CSV/XLS/PDF
    completo e TXT/EDI só contados; importar CSV/TXT/EDI/XLS/XLSX
    sempre com prévia de/para + divergências, confirmação e
    idempotência — importar só grava contagem, estoque segue
    fechar→aprovar→(2ª)→aplicar. Permissões próprias
    `pmInventarioExportar`/`pmInventarioImportar`. Formato do
    coletor documentado (`identificador;quantidade` por linha) p/
    coletor/APK externo futuro, sem codar o app do coletor.
    Contrato: `docs/INVENTARIO-BACKEND.md`.

120. **Ordem de atualização: Painel primeiro, módulos em sequência
    (Core 1.6.20m, regra do Edgar)**: ao atualizar o Painel junto com
    módulos, o **Core sempre primeiro** e os módulos depois, **um a
    um**, independente da ordem dos arquivos no pacote/seleção —
    importação múltipla e pacote único (ZIP com ZIPs, inclusive
    aninhado) expandem numa fila plana reordenada (Core → módulos →
    desconhecidos, ordem original dentro do grupo) antes de
    processar; guarda de versão vale p/ cada ZIP interno. Se o
    Painel falhar, módulo compatível com o Core que ficou instalado
    (`minPanelVersion` atendida) instala mesmo assim em sequência,
    com aviso amarelo; só bloqueia quem exigir Core mais novo, com
    causa curta + próximo passo. Console mostra a ordem da leva e
    "Módulo N de M"; modal aplicar nas bases aplica um a um na ordem
    do modal (atualizações antes de instalações, dependência antes
    do dependente), com console da sequência. Nunca deixar módulo
    instalar antes do Core que ele pode exigir.

121. **Instalação/atualização não cancela ao fechar a tela ou perder
    a conexão (Core 1.6.21m, regra do Edgar)**: importação de
    Core/módulos (individual, múltipla ou pacote único), aplicar nas
    bases pelo modal e instalar em bases são uma **fila persistida**
    em `storage/install-jobs/<leva>/job.json`, com os ZIPs copiados
    para a pasta da leva e estado/resultado **por item**
    (pendente/rodando/concluído/erro). A requisição responde na hora
    (redirect) e o processamento segue desacoplado
    (`ignore_user_abort`, flush/`fastcgi_finish_request`); sem daemon
    garantido na hospedagem, se o processo morrer a leva **retoma
    sozinha** no próximo acesso a Módulos (poll
    `index.php?page=install_job_status` só-admin), pulando item
    concluído e refazendo só o interrompido/falho — idempotência +
    guarda de versão, nunca duplicar. **Trava única** (`flock`):
    duas levas nunca rodam juntas, a nova entra na fila. Ao reabrir:
    banner com progresso N de M ou resultado (verde/amarelo/vermelho
    curto por item), console da leva com recentes no topo, pendências
    nas bases entregues uma vez (modal) e botão "Retomar o que
    faltou" se algo falhou. Ordem da 1.6.20m preservada: Painel
    primeiro, módulos em sequência, compatível instala mesmo se o
    Painel falhar.

122. **Teste de velocidade no Painel (Core 1.6.22m, pedido do Edgar)**:
    menu Velocidade só-admin, tela enxuta PC/celular: latência (5
    pings, média/mínimo = tempo de resposta do Painel), download e
    upload em Mbps navegador↔servidor do Painel com tamanhos
    adaptativos (para de crescer após ~3,5 s por etapa, teto 8 MB
    por requisição), payload descartável em memória/stream sem
    gravar lixo no servidor nem usar dados do usuário, tempo de
    resposta HTTP de cada base (sem credencial, corpo descartado),
    classificação boa/regular/fraca, histórico das últimas 20
    medições com auditoria, progresso visível e cancelar. Endpoints
    `speed_*` só-admin com CSRF nas escritas; erro curto se falhar.

123. **Edição de usuário no Painel (Core 1.6.23m, pedido do Edgar)**:
    página Usuários com busca, situação e botão de editar por usuário
    (só Super Admin, mesmo nível de criar) abrindo modal com nome,
    e-mail, perfil (`super_admin`/`admin`/`operator`/`auditor`),
    ativo/desativado (`ext_users.active`, já existente) e nova senha
    opcional (mínimo 6, confirmação, atual nunca exibida). E-mail
    válido e único entre usuários, nome obrigatório, CSRF, erro curto
    com causa/próximo passo, mensagens verde/amarelo/vermelho e
    auditoria `user.edit` com os campos alterados (senha nunca
    registrada). Proteções: último Super Admin ativo não pode ser
    rebaixado/desativado; ninguém se auto-desativa nem se
    auto-rebaixa. Usuário desativado não loga e a sessão aberta dele
    é conferida no banco a cada acesso — desativado/excluído perde a
    sessão na hora; nome/e-mail/perfil editados valem sem relogar.

124. **Telemetria anônima com consentimento (Core 1.6.24m, pedido do
    Edgar)**: coleta de adoção só transparente e **desligada por
    padrão** — banner curto só p/ admin/Super Admin na primeira vez
    (Aceitar / Não, obrigado; recusar não insiste), ligar/desligar em
    Administração → Telemetria anônima, não-admin não vê nada.
    Payload fechado: ID aleatório local (UUID ao aceitar; desligar
    apaga, religar gera novo), versão do Painel, módulos instalados
    slug+versão (sem o módulo privado nem o Core), server_os
    linux/windows/other, server_kind local/web (localhost/IP
    privado/host sem domínio público = local), PHP major.minor,
    sent_at. **Nunca** URL/IP/empresa/usuários/clientes/dados da
    base; receptor nunca grava IP/user-agent. Ping ≤1x/dia em
    segundo plano ao admin abrir o Painel (fetch silencioso, timeout
    ~3s, log local discreto, retry 1h). Endpoint `telemetry_endpoint`
    (Administração → config.php → constante
    `TELEMETRY_ENDPOINT_DEFAULT`, vazia no pacote); sem endpoint não
    envia nada; HTTPS obrigatório fora da rede local. Receptor
    `POST index.php?api=telemetria&route=ping` só grava com o módulo
    privado `mapos-uso-painel-privado` instalado/ativo nesta
    instalação (expansão ativa, implantação ativa ou instalado no
    catálogo sem implantação desativada); sem ele 403 sem gravar.
    Validação estrita, corpo ≤16 KB, rate-limit 30/h por install_id,
    tabela `ext_telemetry_installs`. Dashboard
    `telemetria/dashboard` na API de módulos, chave + slug exato do
    privado (antes do gate de deployment), agregados total/ativas e
    novas 7-30d/versões/servidor/PHP/módulos/recentes com ID curto.
    Contrato e transparência pública em `docs/TELEMETRIA.md`.

125. **`minPanelVersion` real, auditada por rota/recurso (2026-12-12)**:
    o mínimo declarado no manifesto é a **maior geração do Core que
    introduziu alguma rota da API de módulos ou recurso que o módulo
    realmente usa** — não a geração em que o módulo nasceu nem um
    número decorativo. Auditar controllers/views/JS
    (`index.php?api=modulos&route=...`, inclusive rotas dinâmicas
    `prefixo . $acao`, fontes de `reports`/`centralActions.items` e
    clientes externos) e os recursos de manifesto (`configSchema`/
    central de configurações 1.5.1m, `permissions.defaultProfiles`
    1.5.3m, `reports`/`relatorios_ativos` 1.5.6m, ajuda embutida
    `ajuda:{objetivo,secoes}` 1.5.25m, `centralActions`/
    `centralPreview` 1.5.29m, `sectionFirst` 1.6.11m,
    `extraMenu.submenu` 1.5.23m/`openInNewWindow` 1.5.18m,
    `requiresModules` 1.4.13m), conferindo a geração de introdução
    nos docs `PAINEL-MASTER-V*.md`/histórico de gerações. Contrato de
    backend novo sem rota nova também impõe (ex.: `financeiro-contas`
    1.6.7m, parser `PMPEDIDO1` 1.6.9m, `fingerprint_alt` da TV
    1.6.14m, `layout_json` de etiquetas 1.6.17m, `saldo_troca`
    1.6.19m). **Nunca baixar sem prova** (rota/recurso presente e
    funcionando na geração menor); se o declarado já é maior e
    correto, manter e justificar no changelog/README. Ao mudar o
    manifesto, versionar o módulo (numeração única: todos os
    módulos distribuídos na mesma versão; módulo que mudar sobe
    junto com os demais a cada geração/sprint — `tests/run.php`
    falha se divergirem; constantes de versão em
    controller/views e `?v=` de assets sincronizados, changelog e
    README com o mínimo novo). É esse campo que o Core confere no
    card de compatibilidade e na importação (bloqueia só quem exige
    Core mais novo; item 120) — mínimo errado para baixo instala
    módulo que quebra em Core antigo, para cima bloqueia à toa.
    **Pacote público 1.0.0 (GitHub)**: renumerar Core/módulos p/
    1.0.0 **não** autoriza zerar `minPanelVersion` p/ 1.0.0 se o
    backend do módulo exige geração maior do Core de desenvolvimento.
    O pacote só pode declarar 1.0.0 se **incluir o Core compatível
    renumerado** (o Core 1.0.0 do pacote = geração de desenvolvimento
    que já tem todas as rotas/recursos exigidos, e os módulos só são
    distribuídos junto dele); módulo avulso, ou pacote que possa ser
    instalado sobre Core anterior ao exigido, declara o **mínimo
    real** na numeração do Core com que será instalado. Na dúvida,
    declarar o mínimo real — nunca 1.0.0 por simetria com a versão do
    módulo.

126. **Tutorial interativo (2026-12-12)**: tela com fluxo principal
    ganha tour curto no registro central do Core
    (`lib/tutorial.php`, contrato em `docs/TUTORIAL.md`): âncoras
    `data-pm-tour="..."` nos recursos, raiz com
    `data-pm-tutorial-tela`/`data-pm-tutorial-url`, includes de
    `pm_tutorial.js/css` (distribuídos pela central) e texto de
    1–2 linhas em português de loja. Motor único — módulo não copia
    overlay/balão. Passo sem elemento visível é pulado; tour só
    mostra recurso que o usuário pode ver (permissão no registro).

127. **Confirmação de risco (1.7.1m)**: padrão é não perguntar —
    nem a primeira vez; instala direto e registra no
    console/auditoria. Admin troca em Administração → Segurança
    na instalação de módulos: nunca (padrão), uma vez por leva
    ou por módulo. Não voltar com checkbox vermelho por módulo
    como padrão.

128. **Site público (Core 1.7.2m)**: site da empresa é backend do
    Core (`lib/site.php`, contrato `docs/SITE-BACKEND.md`), módulo
    `mapos-site` só configura pelas rotas `site/*` (configurar só
    admin). Página pública (`site.php`, slug ou domínio) e API
    pública (`api/site.php`) nunca expõem dado interno/chave de
    módulo; visita é contador agregado sem IP/UA e orçamento tem
    honeypot + limite por hash de telefone. Botão Área do cliente
    usa `area_cliente_url` (vazio = endereço da base). Item
    selecionado (`itens_site`) guarda imagem/descrição próprias
    sem mexer no cadastro da base; preço só com os dois
    interruptores. Campanha da TV só entra marcada `destino_site`
    e, sem campanha ativa p/ o site, a seção nem renderiza.
    Animação de site público é CSS leve (`transform`/`opacity`)
    respeitando `prefers-reduced-motion`.

129. **App Windows de atualização + ID único (Core 1.7.3m)**: app
    local conversa só pela API `index.php?api=atualizador` com
    token por local (hash no Painel, revogável, nunca senha do
    Painel); pacote `.exe` baixa com SHA-256 conferido e backup
    antes de trocar. ID único do Painel é UUID estável da
    instalação (suporte, app, telemetria consentida), regenerável
    só por admin com auditoria — não confundir com o ID da
    telemetria, que some ao desligar o consentimento.

130. **Menu da base sempre por cima (1.7.4m)**: barra fixa/sticky
    de ação de módulo e lista de sugestões ficam abaixo do menu
    da base (menu z-50, topo z-30) — usar z-index até 20. Modal
    próprio continua acima de tudo. Captura do Edgar: barra
    "Faturar selecionados" por cima do menu aberto no celular.

131. **Tela e backend com o mesmo contrato (1.7.5m)**: lista de
    opções (temas, tipos) vem do backend no estado, nunca duplicada
    na tela com ids próprios; backend aceita alias de versões
    anteriores da tela. Assistente tem navegação livre entre passos
    e Salvar em qualquer passo.

132. **Site com galeria, biblioteca e layout + central em tela
    única (1.7.6m)**: página pública no padrão do exemplo (topo
    com menu/Área do cliente, hero grande com foto/capa e preço,
    cards, galeria com ampliar, depoimentos só com dado, seção
    sem conteúdo some, sem foto usa arte do tema). Imagem se
    importa p/ a biblioteca do módulo (upload base64 via Painel,
    arquivo em `storage/site-media/`, nome pelo hash, registro
    também na biblioteca da TV) e reaproveita em hero, produto,
    carrossel, galeria e logo; URL pública absoluta serve em
    outro domínio. Layout é lista ordenada de seções
    (`config.layout`) editável arrastando com prévia em tempo
    real — ordem, ativo, título e fundo; render segue a lista e
    seção nova entra no fim ligada. Central de configurações e
    permissões: tudo numa tela só, grupo recolhível por módulo
    (seções recolhíveis dentro), busca única que abre o que casa,
    Salvar tudo só dos formulários alterados; nada de grade de
    botões p/ entrar módulo por módulo. IDs de campo levam o slug
    do módulo.

133. **Site completo, sem refinamento eterno (1.7.7m)**: módulo
    novo/revisado nasce com o ciclo inteiro pensado como
    analista — imagem padrão do tema quando o usuário não tem
    foto (gerada, embutida no Core e no módulo p/ standalone,
    campo vazio = padrão, foto própria vence, botão de voltar
    ao padrão em todo campo de foto), rascunho separado do
    publicado (salvar não vaza), publicar/despublicar com
    histórico, compartilhar (copiar link/WhatsApp), aberto
    agora, pagamento/atendimento/garantia/FAQ, sobre/SEO na
    tela, exportar/importar config, dado vivo da base (preço/
    estoque) em vez de foto velha, módulo desativado fora do
    ar, protocolo e métrica simples. O que ficar de fora vai
    listado com motivo, não some em silêncio.

134. **Essenciais completos e padrão único (1.8.0m)**: módulo
    nasce/revisa com o ciclo inteiro — permissões por ação no
    manifesto (`seedFrom` p/ não trancar grupo personalizado que
    já usava; sensível sem herança), toda rota `ajax_*` no
    snippet do mapa de permissões (suíte falha sem), âncoras e
    raiz do tour na tela, erro trocando o "Carregando…" pelo
    erro curto, e `minPanelVersion` honesto (só sobe se o
    backend novo exigir). Admin da base passa sempre (id/grupo
    1, `cSistema`, grupo Administrador), sem depender de código
    de grupo, e o helper leva o usuário da sessão em todo GET.
    Coisa repetida vira padrão único do Core: central de
    configurações agrupada numa tela só e arquivos embutidos
    (central/helper/ajuda/tutorial/relatórios) sincronizados nas
    bases ao subir o Core, sem desinstalar. Funcionário é ficha
    1:1 do usuário da base, nunca cadastro duplicado. Fechar
    sprint sobe Core e todos os módulos juntos, mesma numeração.

135. **Versão real do Painel (1.8.1m)**: compatibilidade lê `version.txt` na hora (`painelVersaoInstalada()`), nunca só a constante que o OPcache pode servir velha; pendência guardada é reavaliada ao abrir Módulos e ao aplicar, destravando sozinha após atualizar o Core.

136. **Tela não refaz trabalho pesado (1.8.5m)**: conferência de
    arquivos do módulo na base tem resultado guardado (invalida por
    mudança de pacote/arquivo ou 5 min); consulta repetida na mesma
    página é reaproveitada; DDL de schema uma vez por requisição.
    Alerta de base reflete estado real: uso recente de módulo =
    base online, teste velho não vira "offline".
