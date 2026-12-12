# TV Corporativa — documentação do módulo

Módulo `mapos-tv-corporativa` v1.6.1 (Extras → TV Corporativa,
rota `tv_corporativa`). Autor/Criador: Edgar Meireles · MIT.
Backend/contrato no Core: `docs/TV-CORPORATIVA-BACKEND.md`.

## Arquitetura

Tela só de apresentação (controller `Tv_corporativa` estende
`MY_Controller`, renderiza com `layout()`; a tela logada da TV é
documento standalone sem menus, com o mesmo login/permissão).
Nenhum dado é lido/gravado direto na base: tudo transita pelo
Painel Master em `index.php?api=modulos&route=tv/...` com a chave
da instalação gravada no deploy
(`application/cache/pm_mapos-tv-corporativa_painel.json`, nunca
exposta ao navegador). O usuário/admin vai sempre da sessão da
base — o navegador não forja `usuario_admin`.

**Exceção pública declarada:** `Tv_exibir` estende `CI_Controller`
(padrão Site público/Pdv_caixa), fora do `permissions_map`, sem
sessão da base. Ele chama as rotas públicas
`tv/vincular|exibir|heartbeat|exibir/registrar`, autenticadas pelo
dispositivo (PIN/código/QR + token de sessão) no Painel. A página
só exibe a campanha/playlist daquele aparelho; nenhum outro dado
da base é acessível por ela. IP/UA reais do aparelho são
declarados ao Painel (`dispositivo_ip/ua`), pois quem chama o
Painel é o servidor da base.

É **módulo próprio reutilizável**, não recurso só do PDV: a mesma
playlist alimenta a TV da loja, o protetor de tela do PDV
(`tv/terminal` + `tv/exibicao` com `tv_corporativa_ativa`) e
futuros terminais, com um registro de exibições e relatórios
únicos.

## Telas e rotas

| Rota | Permissão | O que é |
|---|---|---|
| `tv_corporativa` | `pmTvAdmin` | Admin em abas: Campanhas (com "mostrar também no site"), Mensagem rápida, Avisos do PDV, Dispositivos, Grupos, Playlists, Mídia (biblioteca com onde-usada/órfãs/quebrada), Layout, Relatórios. **Layout tem caminho único**: editor na aba Layout + escolha do layout na campanha/grupo/dispositivo (editor dentro da campanha fechado) |
| `tv_corporativa/tela` | `pmTvExibir` | Exibição logada fullscreen sem menus (`?caixa_id=&terminal_id=` miram o destino) |
| `tv_corporativa/relatorios` | `pmTvAdmin` | Exibições por item/playlist/campanha/dispositivo/origem/dia + acessos/IP/localização |
| `tv_corporativa/ajax_*` | conforme a ação | Proxies ao Painel (estado, playlist/item, campanha/item, grupo, dispositivo/PIN/vínculo/revogar, QR, upload, terminal, exibição, relatórios) |
| `tv_exibir` | **pública** (dispositivo) | Página só-TV: vínculo PIN/código/QR + exibição do aparelho, sem login da base |
| `tv_exibir/ajax_*` | **pública** (dispositivo) | Proxies às rotas públicas do Painel (vincular, exibir, heartbeat, registrar) |

CSS/JS embutidos nas views com o nonce da CSP da base +
arquivos externos versionados (`assets/css|js/pm_tv_corporativa.*`,
`?v=110`), tema `--mapos-*`, responsivo PC + celular, rodapé
padrão de integração (na tela da TV, discreto e desligável pela
configuração `mostrar_rodape`).

## Como usar

1. Extras → TV Corporativa → aba **Playlists**: crie a playlist
   (nome, destino, fundo, agenda opcional) e adicione itens
   (imagem/vídeo por URL ou upload de até 15 MB, texto, relógio,
   promoção), com duração e ordem.
2. Aba **Dispositivos**: cadastre cada TV (nome, local, grupo,
   playlist/campanha vinculada) e clique em **Gerar PIN** ou
   **Código/QR**. No aparelho, abra `tv_exibir` (sem login),
   digite código + PIN ou o código de vínculo — ou aponte a
   câmera para o QR do admin, que abre a página já vinculada
   (leitura do QR é do dispositivo). Toque em **Tela cheia**; o
   conteúdo atualiza sozinho a cada 60s, o heartbeat marca
   online/IP/localização e cada item exibido é registrado.
   **Revogar** desvincula o aparelho na hora.
3. Aba **Campanhas**: crie a campanha (vigência, prioridade,
   agenda, fundo), adicione itens e vincule a dispositivos/
   grupos. Campanha vigente+agendada vinculada (maior prioridade)
   vence a playlist do aparelho; fora da vigência/agenda, volta a
   playlist vinculada e depois a de destino "todos".
4. Tela logada continua existindo: `tv_corporativa/tela`
   (`?caixa_id=1`/`?terminal_id=2` miram o destino; terminal >
   caixa > todos).
5. No PDV, ligue a TV Corporativa nas configurações do PDV para o
   protetor de tela consumir a playlist do caixa/terminal.
6. Nome da empresa, duração padrão, relógio, rodapé e relatórios
   ativos: Extras → Configurações do Painel → TV Corporativa.

## Dados (só pelo Painel)

Tabelas próprias no banco da base (prefixo configurável, criadas
pelo backend): `app_tv_playlists`, `app_tv_itens`,
`app_tv_exibicoes` (com campanha/dispositivo/IP),
`app_tv_campanhas`, `app_tv_campanha_itens`, `app_tv_grupos`,
`app_tv_dispositivos` (PIN/token/vínculo só como hash, presença,
IP e localização), `app_tv_campanha_dispositivos`,
`app_tv_campanha_grupos`, `app_tv_acessos`. Mídia enviada é gravada pelo Painel em
`uploads/pm-tv/` da base (nome aleatório, `.htaccess`
anti-execução) e servida pela própria base; a URL relativa volta
para o campo do item/fundo.

## Limites

- Autoplay de vídeo só mudo; codec do aparelho manda (mp4/H.264 é
  o mais seguro; webm/mov nem toda TV toca). Erro de mídia pula o
  item e a rotação continua.
- CSP da base sem `media-src`: a tela da TV acrescenta
  `media-src 'self' https: blob:` só nela; imagem externa já é
  liberada pelo `img-src`. Upload (mesma origem) é o caminho
  seguro em qualquer tela.
- Upload até 15 MB via base64; vídeo maior por URL externa.
- Agenda (dias/horário) avaliada no relógio/fuso do Painel.
- A tela logada exige login da base; a página só-TV é pública mas
  restrita ao dispositivo vinculado (PIN com bloqueio após 5
  erros/15 min, código/QR de uso único por 30 min, rate-limit por
  IP, sessão revogável). Quem tem o PIN/código vincula um aparelho
  como aquela TV: trate como senha, prefira QR e revogue trocas.
- Localização por IP é aproximada (cidade/região/país, via
  ipwho.is pelo Painel, falha silenciosa); GPS do navegador só com
  permissão no aparelho (`geolocation=(self)` só na página só-TV)
  e recusar não trava a exibição — o admin vê a recusa/ausência.
- QR gerado na base com o `mpdf/qrcode` que o MapOS já traz; se a
  biblioteca faltar numa base, o admin mostra código + URL para
  digitar/copiar (documentado na tela).


Destino e prioridade (v1.2.0): campanha para **todos** (geral), **um grupo** ou **um único dispositivo**. Exibição: dispositivo único vence grupo, que vence a geral; no mesmo destino, maior prioridade, com vigência/agenda. A lista de dispositivos mostra a campanha atual e o motivo.

## v1.3.0 — prévia, editor, biblioteca e URL amigável

- `tv_corporativa/ajax_previa?tipo=campanha|dispositivo|grupo&id=` → Painel `tv/previa` (admin): payload igual ao da exibição + `previa_info` (nome, passando_agora, motivo, código do dispositivo; grupo traz dispositivos e divergentes). Não grava exibição/presença.
- Editor em canvas no admin (sem biblioteca externa/CSP): camadas, texto, formas, chroma key com tolerância, borracha, undo/redo, rascunho em `localStorage`. Exporta via `ajax_upload` com `origem=editor`.
- Biblioteca: `ajax_biblioteca` → `tv/midia/biblioteca`; tabela `app_tv_midia` registra uploads/editor e arquivos antigos de `uploads/pm-tv/` também são listados.
- URL amigável: controller público `Tv` (`/tv`, `/tv/<codigo>`, `_remap`), herda `Tv_exibir`; forma garantida `/index.php/tv`. QR do admin aceita as URLs da TV.

## v1.4.0 — abas, associar guiado, padrões e layouts

Admin em abas **Dispositivos | Grupos | Campanhas | Playlists |
Mídia/Editor | Layouts | Relatórios** (aba fixa com contadores,
item recolhível, formulário e lista lado a lado no PC).

**Associar uma TV** (aba Dispositivos): 1 nomear (ou continuar TV
cadastrada sem vínculo) → 2 abrir `/tv` no aparelho (URL + QR na
tela) → 3 gerar PIN ou código/QR; o admin confere a cada 3s e
confirma sozinho quando o dispositivo conecta → 4 grupo/campanha/
layout (pré-preenchidos com os padrões) e prévia.

**Padrões automáticos** (backend `tvGarantirPadroes`, idempotente):
sem nenhum grupo/campanha/layout, nascem **Grupo padrão**,
**Campanha padrão** (geral, prioridade -100, boas-vindas + relógio
editáveis) e o layout-modelo **Padrão com barra inferior** (não
aplicado). Excluir tudo recria na próxima abertura/exibição.

**Layouts** (`app_tv_layouts`, blocos JSON em % da tela): tipos
`principal|barra|texto|logo|relogio|clima|preco`, arrastar/
redimensionar no editor (pointer events + campos numéricos),
cores/fonte/alinhamento/z. Aplicação: `layout_id` em dispositivo,
grupo e campanha + layout `padrao` (geral); resolução
**dispositivo > grupo > campanha > geral**, só layout ativo. O
payload de exibição/prévia/terminal ganha `layout` e `clima`
(campos aditivos; PDV antigo ignora). Sem área principal, o slide
fica em tela cheia atrás dos blocos. Com layout, o topo
(empresa/relógio) some — o layout é o desenho.

**Clima** via servidor do Painel (`tv/clima` + embutido no
payload quando algum bloco pede): Open-Meteo, cache 15 min
(`app_tv_cache`, vencido como reserva), coordenadas da central
(Clima: cidade/lat/lon) > dispositivo (GPS/IP) > IP > São Paulo.
Falha/limite da API: `clima: null` e o bloco mostra `--°C`.

**Correções**: identificador do vínculo ignorando campos vazios
(PIN/código válidos eram recusados) e `curl_close()` removido
(depreciado no PHP 8.5, warning quebrava o JSON).

## v1.5.0 — mensagens do administrador, chamadas do caixa, tipo TV/PDV

**Tipo TV/PDV**: grupos e dispositivos ganham `tipo` (`tv`|`pdv`),
campo nos formulários (inclusive no passo a passo de associar) e
selo nas listas; `tv/grupo/salvar` e `tv/dispositivo/salvar`
recebem o campo e `tv/estado` o expõe. É o tipo que separa os
destinos de comunicação.

**Aba Mensagens e Chamadas** (permissão `pmTvMensagens`, só admin;
admin nunca trancado fora — mapa `['pmTvMensagens','cSistema']` e
checagem no controller):

- Enviar: `ajax_mensagem_enviar` → Painel `comunicacao/mensagem`
  (chave do módulo, exige `usuario_admin` da sessão da base) com
  texto, título opcional, `destino_tipo`
  `todos|grupo_tv|grupo_pdv|grupo|dispositivo|caixa|terminal`,
  `destino_id` quando específico, `som`, `duracao_segundos` e
  `expira_segundos` opcionais. Destinos populados por
  `ajax_destinos` → `comunicacao/destinos` (grupos com tipo,
  dispositivos com online, caixas, terminais).
- Histórico: `ajax_mensagens_historico` → `comunicacao/historico`
  (hora, tipo, destino, origem/remetente, status e entregas com
  exibida/ação/quem/quando), com busca e limite. O mesmo histórico
  é o relatório **Mensagens e Chamadas**
  (`tv-mensagens-chamadas`, rota `tv_corporativa/relatorios`, fonte
  `comunicacao/historico`) na área centralizada.
- Atalho de configuração: destino/som/volume/repetição/tempos das
  chamadas do caixa são `configSchema` (seção **Chamadas do
  caixa**: `chamada_cliente_destino` `todos_tv|grupo:<id>|dispositivo:<id>` (escolha nomeada, sincronizada com as Configurações do PDV; legado tipo+id como fallback), `chamada_som`, `chamada_volume`,
  `chamada_repetir`, `chamada_duracao_segundos`,
  `chamada_expira_segundos`) em Extras → Configurações do Painel →
  TV Corporativa; a aba mostra o destino atual quando `tv/config`
  (mesclado ao estado no controller) o traz.

**Exibição** (pública e logada): `tv/exibir`/`tv/heartbeat`
(pública, heartbeat a cada 5s, programação a cada 30s) e
`tv/terminal` (logada, polling 5s) trazem `comunicacao` — fila com
chamada do caixa na frente de mensagem do administrador. Overlay
em tela cheia (“Caixa X chamando” + terminal/operador/motivo, ou
título/texto/remetente), som **WebAudio** gerado no navegador
(sino/campainha/alerta/suave, volume configurado, repetir até
confirmar/expirar/duração) e retorno automático à programação.
**Chamada do caixa/solicitação/aviso do sistema não mostram botões**
(v2.2.3: ações/botões nascem `hidden` e regra `[hidden]` escopada
vence o `display` das ações/botões no CSS compartilhado e no
fallback das views); só a **mensagem do administrador** mantém
Confirmar/Fechar, desocultados pelo JS.
retomando o slide pausado. Ação volta por `comunicacao/acao`
(contexto `tv`): na tela logada, `ajax_comunicacao_acao` com o
usuário da sessão; na pública, `tv_exibir/ajax_acao` — o navegador
manda só o token da sessão do dispositivo e o controller repassa
server-side com a **chave do módulo gravada** (a chave nunca vai ao
navegador; `dispositivo_id` vai quando a resposta/token o revela).

**Voz sintetizada** (`speechSynthesis`, pt-BR): após o som curto,
a TV **fala** a chamada — “Caixa X chamando” (nome/número do caixa
da origem) + motivo + texto, se houver — e a mensagem do
administrador (título + texto), sem sobrepor som e voz: o ciclo é
som curto → voz → pausa, repetindo até confirmar/recusar/fechar/
expirar conforme `repetir` da comunicação e a configuração.
Config na central (seção Chamadas do caixa, lida de
`dados.config` do payload de exibição/terminal e sobrescrevível
por `voz_*` na própria comunicação): `chamada_voz_ativa` e
`mensagem_voz_ativa` declaradas **ligadas** no manifesto (pedido
do Edgar é falar), `chamada_voz_velocidade` 1 (0,5–2),
`chamada_voz_repetir` 1 (número de vezes que fala, 0–5; 0/1 =
uma vez) e `chamada_voz_nome` (nome exato da voz; vazio = melhor
pt-BR do aparelho); supervisor tem os próprios
`solicitacao_voz_*`, respeitados também como reserva na exibição
(v2.2.3, que ainda pré-carrega as vozes via `voiceschanged` p/ a
1ª fala já sair em pt-BR e lê o nome do chamado quando não vem
`texto_voz`). Demonstração nas configurações: frase editável +
Ouvir/Parar com as vozes pt-BR do navegador (central e card
"Voz da TV" do admin). A comunicação traz `voz: {ativa, velocidade,
repetir, nome}` resolvido pelo Painel; a tela lê esse objeto
primeiro e a config do payload como reserva. A aba Mensagens e Chamadas
lista as vozes pt-BR do navegador do admin (ouvir teste + copiar
nome para colar na central); a TV pode ter vozes diferentes.

**Limite de autoplay/voz**: navegador pode bloquear áudio e voz
até haver toque/tecla na tela, e a voz depende do aparelho. A TV
tenta tocar/falar, detecta voz que não começou, mostra o botão
discreto “Ativar som e voz” e qualquer toque/tecla libera (até
recarregar). Falha de rota, som ou voz nunca trava a programação:
o overlay fecha localmente e a playlist continua.

## v1.5.3 — Prévia contida

Modal da prévia em coluna flex sem rolagem: `.pm-tv-previa-caixa`
(container `size`) limita o palco 16/9 por `min(100cqw, 100cqh*16/9)`
(fallback por `dvh`), espaçador `::before` garante a altura sem
`aspect-ratio`, fontes da prévia/blocos em `cqw` do palco com
fallback px/vw, barra em linha única com reticências e
info/membros fora da tela (membros com rolagem interna). No celular
(≤640px) o modal volta a altura automática, caixa sem contenção de
tamanho e palco em 100% da largura. Palco de layouts e editor de
imagem limitados pela altura da viewport do mesmo jeito.

## v1.5.2 — Chamadas e notificações do sistema

Seções da central: **TV de chamada de cliente** (destino — um
dispositivo normalmente, grupo permitido — som/voz educados),
**Chamada de supervisor** (tela de supervisão, som/voz próprios,
voz desligada por padrão; destino na TV de cliente = tela neutra +
aviso) e **Notificações do sistema** (manutenção/estoque/OS/
lançamentos só com contagens, destino/tipos/som/duração; a base
não tem caixa de notificações, o Painel deriva os avisos).
Emergência destaca na supervisão. Administração com ajuda "?";
exibição pública sem "?".


## v1.6.1 — Layout do admin (CSP × atributo style)

Nenhum `style=` nas views/JS: a CSP da base bloqueia atributo
`style` (só `<style nonce>` e CSS externo idêntico valem).
Posição/cor dos blocos do editor/prévia/tela vão em `data-*` e são
aplicadas via CSSOM em `tickBlocos()`. Conferência de layout é
defeito bloqueante (guia, item de layout).

## v1.6.0 — Campanhas/Chamadas em destaque, editor visual e campanha padrão

- Admin reorganizado: **Campanhas** (inicial) e **Mensagens e
  Chamadas** (2ª) em destaque; Dispositivos, Grupos, Playlists,
  Mídia/Editor, Layouts e Relatórios secundários depois.
- **Editor visual dentro da campanha**: palco 16/9 contido (item 68
  do guia), arrastar/redimensionar com mouse ou toque, propriedades
  (tipo, posição/tamanho em %, título, texto, mídia, quantidade,
  cores, fonte, alinhamento, ordem) e prévia ao vivo com dados
  reais. Widgets: `principal`, `empresa`, `saudacao`
  (`{saudacao}`/`{empresa}` no texto), `relogio`, `clima`,
  `chamadas`, `mensagens`, `campanhas`, `texto`, `midia`
  (imagem/vídeo), `logo`, `barra`, `preco`. Ao salvar, os blocos vão
  em `layout_blocos` e o Painel grava num layout ligado à campanha
  (compartilhado com outro alvo → cópia própria, nunca altera o
  alheio). Desmarcar "Usar o editor visual" volta ao layout
  selecionado na lista.
- **Visualizar terminal/grupo** no topo de Campanhas (prévia fiel
  `tv/previa` de dispositivo/grupo, acessível também nos cards).
- **Campanha padrão** (`padrao=1`, prioridade -100, destino todos):
  criada/adotada idempotentemente com layout de widgets (empresa,
  relógio/data, saudação, área principal, clima, barra) e item de
  boas-vindas; dispositivo sem campanha (novo ou existente) é
  vinculado a ela. Na resolução, a padrão vale sempre como nível
  geral — campanha de dispositivo/grupo vence.
- Exibição (tela logada, só-TV, protetor PDV) renderiza os widgets;
  payload traz `widgets` (empresa, saudação do servidor, últimas
  chamadas de cliente em texto educado, mensagens do admin/avisos,
  campanhas vigentes) e `clima` via servidor. Supervisor/
  emergência fora dos widgets.
- Limites: arrastar real e toque dependem do aparelho (sem
  navegador gráfico no teste automatizado; fluxo provado via ajax);
  vídeo de widget externo segue a CSP da tela (upload é o caminho
  seguro); saudação usa o horário do servidor no payload e o do
  aparelho no tick local.

## Entrega das chamadas (v1.6.3)

- Tela pública vinculada (`/tv`): heartbeat 5s traz `comunicacao`.
- Tela logada: `tv_corporativa/tela?dispositivo_id=N` recebe a
  comunicação daquele dispositivo (presença/heartbeat); sem o
  parâmetro, só destinos `todos`/`todos_tv`.
- POSTs da tela serializados (CSRF regenera a cada POST); exibição
  confirmada com `acao=exibida`.
- Som/voz ligados por padrão; botão **Ativar som e voz** visível até
  o navegador liberar o áudio (autoplay).
- Diagnóstico em Mensagens e Chamadas (destino resolvido, online/
  offline, última chamada com estado/motivo).

## v1.6.4 — imagens, biblioteca e imagem padrão

Ver CHANGELOG 1.0.1. Contrato backend: `docs/TV-CORPORATIVA-BACKEND.md`
(Core), seção v1.6.4. Resumo: campanha só-widgets/fundo-imagem vale
na resolução; upload atualiza o widget (evento `input`); fundo com
imagem força tipo imagem; CSP da TV libera img/media http+https;
biblioteca com busca/URL (`tv/midia/biblioteca?busca=`,
`tv/midia/url`) usada em todos os campos de imagem; imagem padrão
(`imagem_padrao_url`, `tv/midia/padrao`) como fallback de exibição.

## Associação simples de dispositivo (v2.0.0 — integração final)

Fluxo definitivo: a TV abre a URL básica (`/tv`), pede a associação ao
Painel e mostra o **QR de auto-associação** (abre o admin já com
`?associar=TOKEN`), o **código de 6 dígitos grande embaixo do QR** e a
**URL básica visível**, aguardando. Dois caminhos equivalentes:
escanear o QR com o celular (admin confirma nome/grupo/tipo) ou, no
admin (Extras → TV Corporativa → Dispositivos), clicar em **Inserir**
e digitar nome, grupo, tipo e o código de 6 dígitos. O caminho antigo
(admin gera PIN/QR e a TV digita) continua disponível recolhido em
"Associação avançada e cadastro manual" e, na TV, em "Já tenho PIN ou
código do admin"; nenhuma função foi removida.

Contratos (backend no Core `lib.php`; controllers da base repassam,
chave do módulo só server-side, nunca no navegador):

- `POST tv_exibir/ajax_associacao_iniciar` → Painel
  `tv/associacao/iniciar` `{fingerprint, geo_*}` →
  `{codigo, token_associacao, qr_token, qr_url, expira}`
  (+ `codigo_formatado`, `expira_em`/`expira_segundos`,
  `poll_segundos` quando o Painel os devolve; a tela aceita as duas
  formas de expiração e gera código novo sozinha ao expirar).
- QR da tela: `POST tv_exibir/ajax_qr_associacao {qr_token}` gera o
  PNG (mpdf/qrcode da base) da `qr_url` de auto-associação — **não**
  mais o QR da URL básica (`ajax_qr_publico` fica só por
  compatibilidade/legado, fora da tela).
- `POST tv_exibir/ajax_associacao_status`
  `{token_associacao, codigo, fingerprint}` → Painel
  `tv/associacao/status`; a TV faz polling (POST serializado com
  renovação CSRF) com o `token_associacao` **guardado** (variável +
  `localStorage`, para recarregar sem trocar o código que o admin
  está digitando) e, ao receber `token`, salva a sessão do
  dispositivo, apaga a associação guardada e entra na exibição.
- Admin: `POST tv_corporativa/ajax_dispositivo_associar_codigo`
  `{codigo, nome, grupo_id, tipo}` → Painel
  `tv/dispositivo/associar_codigo`; `ajax_associacao_qr` resolve o
  `?associar=TOKEN` vindo do QR escaneado.

Editor de imagens: o editor antigo embutido no JS principal
(`pm-ed-canvas`, sem elemento na view) foi removido na v2.0.0; vale o
editor Paint próprio (`pm_tv_editor.js`, `pm-paint-canvas`, que trata
"Abrir no editor" da biblioteca). A biblioteca de mídia
(`edBiblioteca`, busca/URL/imagem padrão) foi preservada no JS
principal.

Layout: zero `style=`, zero script inline (só JSON de dados com nonce
e JS externo), CSS embutido com nonce **idêntico** ao externo
(`tools/sincronizar-css.py`, que preserva o `?v=` atual), reforço em
`@layer shell` com `!important` escopado nos wrappers e bordas na cor
dos botões do tema (`--mapos-primary`), responsivo PC/celular, POSTs
(inclusive QR/blob) na fila serializada com renovação de CSRF.

## Contenção do palco + demonstração da voz (v2.0.1)

Widgets (editor da campanha/layouts, prévia terminal/grupo/campanha e
exibição real) vivem **só dentro do palco 16/9**: CSS de contenção em
`@layer shell` com `!important` escopado (`position:relative`,
`overflow:clip`, `isolation:isolate`, `contain:layout paint`,
`container-type:inline-size` — fontes em `cqw` do palco) **e** JS
reaplicando a contenção via CSSOM `important` a cada desenho, com
coordenadas limitadas a 0-100%. Não remover nenhuma das duas camadas:
foi a dependência só da folha comum que deixou a campanha padrão
vazar sobre o admin inteiro.

Demonstração da voz: `centralPreview` no manifesto (seções "Chamadas
do caixa" e "Chamada de supervisor") carrega este asset na central;
`montarVozDemo()` monta frase editável + Ouvir/Parar lendo
voz/velocidade/volume dos campos `cfg[...]` da seção (antes de
salvar também). Botões `type=button` (a prévia fica dentro do form da
seção), frase sem `name` (não salva), zero `style=`/script inline.

## Ouvir os sons nas configurações (v2.0.2)

Pedido do Edgar: ouvir o som de notificação ao escolher. As seções
"Chamadas do caixa" (chamada/mensagem) e "Chamada de supervisor"
declaram `centralPreview` "Ouvir os sons" no manifesto (mesmo padrão
da demonstração da voz): um botão `type=button` por opção
(sino/campainha/alerta/suave — "Sem som" não tem prévia), tocando um
ciclo com o **mesmo gerador WebAudio da exibição**
(`somPadrao`/`tocarPreviaSom`, fonte única no topo do JS; a exibição
delega para ele) e o **volume do campo `cfg[...]` da seção**, mesmo
antes de salvar. O botão do som selecionado fica destacado
(`aria-pressed`); ouvir não muda a seleção nem envia o formulário.
Volume 0 ou WebAudio indisponível/bloqueado geram status honesto, sem
fingir que tocou. No admin (Mensagens e Chamadas), os mesmos quatro
botões ficam ao lado do seletor "Som na tela" da mensagem, no volume
configurado da chamada (`estado.config.chamada_volume`, pois o admin
não tem campo de volume próprio). Limite: o som real depende do
navegador/aparelho (autoplay/WebAudio e volume do aparelho da TV); a
prévia toca neste navegador.

## v2.1.0 — admin básico, seções separadas

Editor de layout/widgets, aba Layouts e editor de imagem fora da
tela (backend, rotas `ajax_layout_*`/`ajax_clima`, tabelas, dados
e assets preservados; layout salvo continua na exibição/prévia e
salvar campanha/grupo/dispositivo não limpa o `layout_id`).
Campanhas (conteúdo) × Dispositivos (aparelhos, com "Ver o que a
TV exibe") e Mensagem rápida (escrever → destino → enviar, opções
recolhíveis) × Avisos do PDV (chamadas, diagnóstico, voz,
histórico) separados. Abas menores em grade que quebra linha,
contadores discretos, textos curtos, cards/formulários alinhados,
prévia contida; CSS embutido com nonce idêntico ao externo,
`@layer shell`, bordas na cor dos botões do tema, zero `style=`/
JS inline, PC + celular sem rolagem lateral.

## v2.1.2 — correção do admin sem formatação/abas mortas

Causa raiz: `</div>` excedente após Dispositivos fechava o
`#pm-tv-app`; as demais seções ficavam fora do escopo do CSS e
do JS das abas. Removido, com autochecagem estrutural no JS
(seção fora do wrapper/versão divergente/abas sem grade = alerta
visível + selo; ok = "layout conferido ✓"). JS das 4 telas pela
rota do controller (`tv_corporativa/asset_js`, pública
`tv_exibir/asset_js`) com reserva em `assets/js/` e guarda
anti-dupla execução; se nenhum carregar, alerta visível após
~5s com o passo. Contadores com respiro maior. Selo/marcador
`tv-2.1.1`.

## Exibição em regiões + TV antiga (sem versão — pai versiona)

- Modelo limpo fixo nas duas telas (`/tv` pública e
  `tv_corporativa/tela` logada): **principal** grande
  (campanha/playlist; sem vínculo, a associação QR + código de 6
  dígitos dentro da principal), **lateral** (empresa, saudação,
  hora/data, clima e info curta) e **rodapé fino único**
  (empresa, data/hora, clima). Sem topo, sem camada de blocos
  flutuando, sem relógio/clima/empresa duplicados: item `relogio`
  mostra saudação/título/texto na principal (hora vive na
  lateral/rodapé).
- Widgets do layout salvo são **normalizados** para as regiões:
  `principal`/`barra` (título vira info curta)/`relogio`/`clima`/
  `empresa`/`saudacao` são absorvidos pelas regiões fixas;
  `texto`/`preco`/`logo`/`midia`/`chamadas`/`mensagens`/
  `campanhas` empilham na lateral (máx. 4, listas máx. 3). Layout
  antigo sobreposto não sobrepõe mais nada.
- Navegador precário de TV antiga: CSS simples em bloco próprio
  das views de exibição (absoluto em %, float, table-cell, px+vw;
  sem grid/flex/clamp/cqw/container), JS próprio ES5
  `assets/js/pm_tv_exibicao.js` (var/function/XMLHttpRequest; sem
  fetch/Promise/arrow/template) servido pela rota `tv/asset_js` +
  arquivo direto como reserva. O JS do admin
  (`pm_tv_corporativa.js`) não é mais carregado na exibição.
- **Nunca pede geolocalização**: `Permissions-Policy:
  geolocation=()`, coordenadas descartadas no controller
  (`geo_status=indisponivel`); clima vem do servidor/config pelo
  Painel.
- Nunca tela azul/vazia: HTML inicial já traz saudação, hora,
  data, clima (quando o Painel responde em até 3s), QR (data URI)
  e código de associação gerados server-side (cookie
  `pm_tv_vinculada` evita gerar código à toa em TV já vinculada)
  e rodapé. Sem JS, meta refresh de 180s recarrega (o JS remove
  ao iniciar). Erro de ajax mantém o último conteúdo; só sessão
  revogada (401/403) volta para a associação.
- Chamadas/mensagens/solicitações continuam em overlay **só**
  com comunicação ativa, com som/voz e ações como antes.
