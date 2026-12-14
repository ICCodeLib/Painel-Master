# TV Corporativa — backend no Core (rotas `tv/*`)

Backend das rotas `tv/*` da API de módulos (`moduleApiTv()` em
`lib.php`, despachado em `api/modulos.php` junto a
PDV/Equipamentos/Importar-Exportar/Relatórios/Pagar Depois). A tela
do módulo `mapos-tv-corporativa` v1.1.0 é só apresentação.

**Por que módulo próprio (e não recurso só do PDV):** a mesma
playlist serve à TV da loja (tela `tv_corporativa/tela` em qualquer
navegador/TV), ao protetor de tela do PDV e a futuros terminais —
um cadastro só, um registro de exibições só, relatórios únicos. O
PDV consome o contrato abaixo quando `tv_corporativa_ativa` está
ligado nas configurações dele; sem o módulo/playlist, o PDV segue
com o fundo/protetor próprios.

## Tabelas próprias (banco da base, prefixo configurável, só pelo Painel)

- `app_tv_playlists`: `nome`, `ativa`, fundo
  (`fundo_tipo` padrao|cor|gradiente|imagem, `fundo_cor`,
  `fundo_cor2`, `fundo_imagem_url`), destino
  (`destino` todos|caixa|terminal + `caixa_id`/`terminal_id`),
  agenda opcional (`dias` CSV 0=domingo..6=sábado, `hora_inicio`,
  `hora_fim` — janela pode virar a meia-noite), `criado_por`.
- `app_tv_itens`: `playlist_id`, `tipo`
  (imagem|video|texto|relogio|promocao), `titulo`, `texto`,
  `midia_url`, `duracao_segundos` (3–3600), `ordem`, `ativo`.
- `app_tv_exibicoes`: `playlist_id`, `item_id`, `caixa_id`,
  `terminal_id`, `origem` (pdv|tv), `exibido_em` + (v1.1.0, por
  migração idempotente) `campanha_id`, `campanha_item_id`,
  `dispositivo_id`, `ip`. Excluir playlist/campanha/dispositivo
  apaga itens/vínculos, mas mantém as exibições como histórico
  (relatórios mostram o excluído via LEFT JOIN).
- `app_tv_campanhas` (v1.1.0): `nome`, `descricao`, `ativa`,
  `prioridade`, vigência `inicio`/`fim` (DATE, opcionais), agenda
  (`dias`, `hora_inicio`, `hora_fim`, mesmo padrão da playlist),
  fundo (`fundo_*`), `criado_por`.
- `app_tv_campanha_itens`: mesmo formato de `app_tv_itens`, com
  `campanha_id` (imagem|video|texto|relogio|promocao; mídia por
  URL ou pelo upload/biblioteca existente `tv/midia/upload`).
- `app_tv_grupos`: `nome`, `descricao`, `ativo`.
- `app_tv_dispositivos`: `codigo` público único
  (`<instalação>-XXXXXX`, prefixo só identifica a base, não é
  segredo), `nome`, `local`, `grupo_id`, `playlist_id`,
  `campanha_id`, `ativo`; segredos **só como hash** (`pin_hash`
  via `password_hash`, `token_hash`/`vinculo_*_hash` via SHA-256),
  `pin_tentativas`/`pin_bloqueado_ate`, `vinculo_expira_em`,
  `fingerprint` leve do navegador, presença (`ultimo_ip`,
  `user_agent`, `ultimo_acesso_em`, `ultimo_heartbeat_em`) e
  localização (`ip_cidade/regiao/pais/lat/lon`, `geo_lat/lon`,
  `geo_status` ok|recusada|indisponivel|sem_resposta, `geo_em`).
- `app_tv_campanha_dispositivos` / `app_tv_campanha_grupos`:
  vínculos campanha × dispositivo/grupo.
- `app_tv_acessos`: `dispositivo_id`, `tipo`
  (vinculo_pin|vinculo_codigo|vinculo_qr|vinculo_falha|exibir|
  exibir_falha|pin_gerado|pin_removido|vinculo_gerado|revogado),
  `ip`, `user_agent`, geo declarada, `detalhe`, `created_at`.
  Heartbeat/exibir atualizam a presença no dispositivo; o log de
  `exibir` é limitado (IP novo ou 10 min) para não inundar.

## Acesso

- Administração (`tv/estado`, `tv/playlist/*`, `tv/item/*`,
  `tv/campanha/*`, `tv/grupo/*`, `tv/dispositivo/*`,
  `tv/relatorios`, `tv/midia/upload`, `tv/config`): só a chave do
  módulo `mapos-tv-corporativa`; exige `usuario_admin` quando
  declarado (padrão dos outros backends — a rota na base já exige a
  permissão `pmTvAdmin` e o controller sempre declara da sessão).
- Consumo (`tv/terminal`, `tv/exibicao`): chave do módulo TV **ou**
  do PDV (`mapos-pdv`), sem exigência de admin.
- **Público só-TV** (`tv/vincular`, `tv/exibir`, `tv/heartbeat`,
  `tv/exibir/registrar`): **sem chave de módulo**, despachado em
  `api/modulos.php` antes da autenticação por chave (padrão
  `health`), com autenticação própria do dispositivo validada em
  `moduleApiTvPublica()` — ver modelo de segurança abaixo. Só
  devolve o conteúdo da TV daquele dispositivo.

## Contrato de consumo (PDV / tela TV)

```
GET  index.php?api=modulos&route=tv/terminal&caixa_id=&terminal_id=
→ { playlist: {id, nome} | null,
    fundo: {tipo, cor, cor2, imagem_url} | null,
    itens: [{id, tipo, titulo, texto, midia_url,
             duracao_segundos, ordem, ...}],
    config: {nome_empresa, duracao_padrao_segundos,
             mostrar_relogio, mostrar_rodape}, gerado_em }

POST index.php?api=modulos&route=tv/exibicao
     {playlist_id, item_id, caixa_id, terminal_id, origem: 'pdv'|'tv'}
→ 201 {id, exibido_em, origem}
```

Resolução da playlist em `tv/terminal`: ativa + agenda valendo
agora (dias/horário no fuso do servidor do Painel), prioridade
**terminal específico > caixa > todos**; empate resolve pela
atualizada mais recentemente. Sem playlist aplicável:
`playlist: null, fundo: null, itens: []` (o consumidor cai para o
fundo/protetor próprios). Itens só ativos, ordenados por
`ordem, id`. `midia_url`/`imagem_url` podem ser URL http(s) externa
ou relativa à raiz da base (`uploads/pm-tv/...`, do upload). O
payload ganhou campos aditivos `fonte` (playlist|campanha|nenhuma)
e `campanha` (null fora de campanha) sem quebrar o PDV.

**Resolução do dispositivo** (`tv/exibir` público e
`tv/terminal?dispositivo_id=` autenticado), nesta ordem:

1. **Campanha** ativa + vigente hoje (`inicio`/`fim`) + agenda
   valendo agora + vinculada ao dispositivo (direto em
   `tv_campanha_dispositivos`, pelo grupo do dispositivo ou
   `campanha_id` do dispositivo): vence a de **maior prioridade**
   (empate: atualizada mais recentemente). Campanha sem item ativo
   não segura a tela: cai para a próxima.
2. **Playlist vinculada** ao dispositivo (`playlist_id`), se ativa
   + agenda + com item ativo.
3. **Playlist de destino existente** (`todos`, mesmo resolvedor do
   `tv/terminal` sem caixa/terminal).

Sem campanha, o comportamento v1.0.0 fica intacto, inclusive
PDV/protetor (que não passam `dispositivo_id`).

## Rotas de administração

- `GET tv/estado` — playlists (com itens), campanhas (com itens e
  vínculos), grupos, dispositivos (online/IP/localização, nunca
  hash de PIN/token), config, tipos, limites de mídia e resumo.
- `POST tv/playlist/salvar` — cria/atualiza (fundo aceito aninhado
  `fundo{tipo,cor,cor2,imagem_url}` ou plano `fundo_*`; destino
  caixa/terminal exige o id; cor `#rrggbb`; dias/horários validados).
- `POST tv/playlist/excluir` — apaga playlist + itens (histórico fica).
- `POST tv/item/salvar` — cria/atualiza item (imagem/vídeo exigem
  `midia_url`; texto exige título/texto; duração padrão da central).
- `POST tv/item/excluir`.
- `POST tv/campanha/salvar` — cria/atualiza campanha (vigência,
  prioridade −100..1000, agenda, fundo, `dispositivo_ids[]`,
  `grupo_ids[]` validados; vínculos substituídos).
- `POST tv/campanha/excluir` — apaga campanha/itens/vínculos,
  limpa `campanha_id` dos dispositivos; histórico fica.
- `POST tv/campanha/item/salvar` / `tv/campanha/item/excluir` —
  itens da campanha (mesma validação dos itens de playlist).
- `POST tv/grupo/salvar` / `tv/grupo/excluir` — grupos de
  dispositivos (excluir desvincula dispositivos e campanhas).
- `POST tv/dispositivo/salvar` — cria (gera `codigo` público
  único) / atualiza dispositivo (grupo/playlist/campanha validados).
- `POST tv/dispositivo/excluir` — apaga cadastro e vínculos; a
  sessão morre junto; exibições/acessos ficam como histórico.
- `POST tv/dispositivo/pin` — `{id, pin?}` gera (6 dígitos) ou
  define (4–8 dígitos) o PIN e o devolve **uma única vez**;
  `{id, remover:true}` remove. Zera tentativas/bloqueio.
- `POST tv/dispositivo/vinculo` — gera token de QR
  (`tv1.<instalação>.<segredo>`) + código manual
  (`<instalação>-XXXXXXXX`), uso único, expira em 30 min; o
  controller da base monta a URL `tv_exibir?vinculo=...` e o QR
  PNG com o `mpdf/qrcode` já presente na base (sem lib externa;
  sem a biblioteca, admin mostra código + URL).
- `POST tv/dispositivo/revogar` — invalida token de sessão e
  código/QR pendente (`remover_pin:true` também apaga o PIN); o
  aparelho volta a pedir vínculo.
- `GET tv/relatorios?inicio=&fim=` — total, exibições por item,
  playlist, **campanha, dispositivo (com IP/cidade)**, origem e
  dia, dispositivos com online/IP/localização, acessos recentes
  (50) e últimas 50 exibições com campanha/dispositivo/IP
  (período padrão: últimos 30 dias). Manifesto declara
  `reports: [{id:'tv-exibicoes', rota:'tv_corporativa/relatorios',
  fonte:'tv/relatorios'}]` e `relatorios_ativos` na central.
- `POST tv/midia/upload` — `{nome, conteudo_base64}`; o Painel
  grava em `<raiz da base>/uploads/pm-tv/` com nome aleatório
  seguro (`tv-AAAAMMDD-<hex>.<ext>`, `.htaccess` anti-execução +
  `index.html`) e devolve `{url: 'uploads/pm-tv/...', tipo,
  tamanho_bytes}` (URL relativa servida pela base).
  **Limite: 15 MB** por arquivo; extensões de imagem
  jpg/jpeg/png/gif/webp e de vídeo mp4/webm/mov; o conteúdo real é
  conferido por MIME (`finfo`) contra a extensão. Vídeo acima
  disso: hospedar fora e colar a URL (atenção à CSP abaixo).

## Configuração (central)

`tvConfig()`: padrão + valores efetivos da central (Extras →
Configurações do Painel, slug `mapos-tv-corporativa`):
`nome_empresa`, `duracao_padrao_segundos` (10),
`mostrar_relogio` (true), `mostrar_rodape` (true),
`relatorios_ativos` (true, seção Relatórios).

## Aparência/protetor do PDV (sincronização legada)

As chaves novas do PDV entram em `moduleConfigLegacyMap()`
(`mapos-pdv` → `tabela:pdv_config:<chave>`) e em
`pdvConfigPadrao()`: `fundo_tipo` (padrao), `fundo_cor`,
`fundo_cor2`, `fundo_imagem_url`, `protetor_ativo` (true),
`protetor_minutos` (5), `protetor_tipo` (tv),
`protetor_midia_url`, `protetor_relogio` (true),
`protetor_nome_empresa` (texto, vazio), `protetor_nao_com_venda` (true),
`tv_corporativa_ativa` (false). Salvar na central escreve em
`app_pdv_config`; o PDV lê pelo caminho de sempre.

## Acesso só-TV: modelo de segurança (PIN/QR)

Página pública `tv_exibir` na base (controller `Tv_exibir extends
CI_Controller`, exceção declarada como Site público, **fora do
`permissions_map`**, sem sessão da base) só exibe a TV do aparelho
vinculado. Ela lê só a URL do Painel do arquivo de deploy — a
chave do módulo não é usada nem exposta — e chama as rotas
públicas do Painel via ajax da própria base (CSRF da base no POST;
PIN/token só no corpo, nunca na URL, exceto o token de vínculo do
QR, que a página apaga da URL após vincular).

```
POST tv/vincular {codigo_dispositivo, pin}            → {token, dispositivo, config}
POST tv/vincular {codigo_vinculo}                     → idem (uso único)
POST tv/vincular {token_vinculo}                      → idem (QR, uso único)
POST tv/exibir {token, fingerprint, geo_*}            → conteúdo resolvido + dispositivo
POST tv/heartbeat {token, fingerprint, geo_*}         → {online, servidor_em}
POST tv/exibir/registrar {token, playlist_id|item_id|campanha_id|campanha_item_id}
```

- A instalação é identificada pelo prefixo do código/token
  (`<instalação>-...` / `tv1.<instalação>....`), que não é segredo;
  o Painel ainda exige deployment da TV ativo/conectado naquela
  instalação. Resposta de credencial inválida é genérica (não
  revela se o dispositivo existe).
- PIN: `password_hash` no banco, comparação com
  `password_verify`; **5 erros bloqueiam o PIN por 15 min**
  (`pin_bloqueado_ate`), sucesso zera o contador. Código/QR de
  vínculo: segredo aleatório guardado só como SHA-256, **uso
  único** (apagado ao vincular) e **expira em 30 min**; gerar
  outro invalida o anterior.
- Sessão de exibição: token aleatório `tv1.<instalação>.<48 hex>`
  salvo no `localStorage` do aparelho (+ fingerprint leve
  persistente); no banco só o SHA-256. Vincular de novo substitui
  a sessão anterior do mesmo dispositivo; **revogar/excluir/
  desativar no admin invalida na hora** (próximo `tv/exibir`
  responde 401 e a página volta ao vínculo).
- Rate-limit: 20 falhas/15 min por IP (declarado do aparelho e
  real da conexão) em `tv_acessos` → 429. Todo vínculo, falha,
  revogação e abertura de exibição (limitada) registra IP/UA/geo.
- IP/localização: a página da base declara `dispositivo_ip/ua`
  reais do aparelho (quem chama o Painel é o servidor da base);
  um chamador direto da rota pública poderia declarar IP falso —
  isso só afeta log/localização/rate-limit declarado, nunca a
  autenticação, e o IP real também entra no rate-limit.
  Localização aproximada por IP via **ipwho.is** (mesmo serviço do
  Relógio), pelo servidor do Painel, timeout 3s e falha silenciosa,
  só quando o IP muda ou a consulta tem +24h; IP privado nem
  consulta. Geolocalização do navegador é opcional
  (`Permissions-Policy: geolocation=(self)` só na página só-TV):
  registra coordenadas ou `recusada/indisponivel/sem_resposta`,
  sem travar a exibição. Admin e relatórios exibem IP, cidade/
  região/país, GPS/recusa, online e último acesso.

## Limites honestos

- **CSP da base**: `img-src` aceita https externa, mas não há
  `media-src` (cai em `default-src 'self'`): vídeo externo é
  bloqueado nas telas da base. A tela TV do módulo acrescenta
  `media-src 'self' https: blob:` à CSP só nela (padrão Bancada);
  no PDV, vídeo do protetor/playlist deve ser o enviado por upload
  (mesma origem) ou a tela do PDV precisa do mesmo ajuste.
- **Autoplay**: vídeo só toca sozinho mudo (`muted playsinline`);
  codec depende do aparelho (mp4/H.264 é o mais seguro; webm nem
  toda TV toca; mov/quicktime é arriscado).
- **Upload**: 15 MB e base64 (+~33% no corpo) — hospedagem com
  `post_max_size` menor recusa antes; para vídeo grande, URL externa.
- Agenda/vigência usa o relógio/fuso do servidor do Painel, não o
  da TV.
- PIN é segredo curto por desenho (digitar numa TV): bloqueio +
  rate-limit mitigam, mas quem tem código+PIN vincula um aparelho
  como aquela TV. Prefira QR/código de uso único e revogue
  aparelhos trocados/perdidos.
- Leitura do QR é da câmera do dispositivo (o QR só abre a URL de
  vínculo); TV sem câmera usa código manual ou PIN.
- Localização por IP é aproximada (cidade) e depende do ipwho.is;
  GPS depende de permissão e hardware do aparelho.

## v1.3.0 — prévia, biblioteca e URL amigável

Rotas novas (chave do módulo, admin): `GET tv/previa?tipo=campanha|dispositivo|grupo&id=` (mesma resolução da exibição, `previa_info`, sem registrar exibição) e `GET tv/midia/biblioteca` (tabela `app_tv_midia` + arquivos legados de `uploads/pm-tv/`). `tv/midia/upload` aceita `origem=upload|editor` e `titulo`, registrando na biblioteca. Na base, controller público `Tv` serve `/tv` e `/tv/<codigo>` herdando `Tv_exibir` (sem rewrite: `/index.php/tv`).

## v1.4.0 — abas, associar guiado, padrões, layouts e clima

Admin reorganizado em abas (Dispositivos/Grupos/Campanhas/
Playlists/Mídia-Editor/Layouts/Relatórios) com fluxo guiado
"Associar uma TV" (nomear → abrir `/tv` → PIN/QR com confirmação
automática de conexão → grupo/campanha/layout). Backend:

- **Padrões automáticos idempotentes** (`tvGarantirPadroes`, em
  `tv/estado`, `tv/terminal` e `tv/exibir` público): sem nenhum
  grupo/campanha/layout, cria **Grupo padrão**, **Campanha padrão**
  (destino todos, prioridade -100, itens boas-vindas + relógio
  editáveis) e o layout-modelo **Padrão com barra inferior**
  (`padrao=0`, não aplicado). Só cria o que falta; excluir tudo
  recria na próxima abertura (nunca tela vazia ao associar).
- **Layouts** (`app_tv_layouts`: nome/descricao/ativo/padrao/
  `blocos_json`; `layout_id` em `tv_campanhas`/`tv_grupos`/
  `tv_dispositivos` por migração idempotente). Bloco validado em
  `tvBlocosValidar`: tipo `principal|barra|texto|logo|relogio|
  clima|preco`, x/y/w/h em % (clamp, mínimo 4%), z, titulo/texto/
  preco, `midia_url` (URL/upload), cores `#rrggbb`,
  `tamanho_fonte` 50–220, alinhamento, `mostrar_data/hora/clima`
  (barra); máximo 30 blocos e 1 área principal. Rotas admin:
  `POST tv/layout/salvar` (marcar `padrao` desmarca os outros —
  um único layout geral), `POST tv/layout/excluir` (desvincula),
  `POST tv/layout/aplicar` `{alvo_tipo: campanha|grupo|
  dispositivo, alvo_id, layout_id|null}`. Salvar campanha/grupo/
  dispositivo aceita `layout_id` (ausente mantém o atual).
- **Resolução do layout** (`tvResolverLayout`): dispositivo >
  grupo do dispositivo > campanha em exibição > layout `padrao`
  (geral); só ativo. Payloads de `tv/exibir`, `tv/terminal` e
  `tv/previa` (inclusive novo `tipo=layout`) ganham `layout`
  (com `origem`) e `clima` — campos aditivos, PDV antigo ignora;
  o protetor do PDV recebe layout/clima no `tv/terminal` e a
  renderização no caixa é do módulo PDV.
- **Clima via servidor** (`tvClima`, rota `GET tv/clima` também
  para a chave do PDV): Open-Meteo (mesmo padrão do Relógio; CSP
  da base bloqueia fetch externo), cache de 15 min em
  `app_tv_cache` com cache vencido como reserva. Coordenadas:
  central (`clima_cidade/lat/lon`) > dispositivo (GPS/IP) > IP da
  requisição > São Paulo. Falha/limite da API devolve
  `clima: null` (bloco mostra `--°C`, exibição não trava).
- **Correções**: identificador do vínculo público agora ignora
  campos vazios (o controller sempre manda `token_vinculo: ''` e
  o `??` recusava PIN/código válidos com "Código inválido" — a TV
  não associava); `curl_close()` removido das funções `tv/*`
  (depreciado no PHP 8.5; o warning corrompia o JSON).
- `tv/estado` inclui `layouts`, `tipos_bloco`, `padroes_criados`
  e resumo de layouts; `tv/relatorios` inclui os layouts com
  contagem de aplicação. Manifesto declara config de clima
  (seção Clima) e as tabelas novas.

## Comunicação PDV ↔ TV + mensagens do administrador (`comunicacao/*`)

Backend no Core (`moduleApiComunicacao()` em `lib.php`, despachado
em `api/modulos.php` junto a `tv/*`). O caixa do PDV **chama a TV**
(sino/alerta + voz opcional na tela configurada) e o administrador
manda **mensagens** para TVs e/ou caixas PDV. Dados só pelo Painel;
tabelas próprias no banco da base (prefixo sanitizado), nenhum SQL
em tabela nativa; caixas/terminais (`app_pdv_*`) e
grupos/dispositivos (`app_tv_*`) são lidos com guarda de existência.

### Tabelas

- `app_comunicacao_mensagens`: `tipo` (`chamada_caixa` |
  `mensagem_admin`), `titulo`, `texto`, `motivo`, origem
  (`origem_caixa_id/nome`, `origem_terminal_id/nome`,
  `origem_usuario_id/nome`), `destino_tipo`/`destino_id`/
  `destino_nome`, `som`, `volume`, `repetir`, snapshot de voz
  (`voz_ativa`, `voz_velocidade`, `voz_repetir`, `voz_nome`),
  `duracao_segundos`, `remetente_id/nome`, `criado_em`, `expira_em`.
- `app_comunicacao_entregas`: uma linha por destinatário, única por
  (`mensagem_id`, `destino_chave`) — `tv:dispositivo:{id}`,
  `pdv:terminal:{id}`, `pdv:caixa:{id}` ou `pdv:sem-caixa`;
  `dispositivo_id/nome`, `caixa_id/nome`, `terminal_id/nome`,
  `exibida_em` (primeira entrega), `acao`
  (`confirmada`|`recusada`|`fechada`), `acao_em`, `usuario_id/nome`.

### Grupos/dispositivos tipo `tv` × `pdv`

`app_tv_grupos.tipo` e `app_tv_dispositivos.tipo`
(`tv`|`pdv`, padrão `tv`, migração idempotente em
`ensureTvSchema`) distinguem tela de TV de tela vinculada ao PDV.
`tv/grupo/salvar` e `tv/dispositivo/salvar` aceitam `tipo`
(ausente mantém o atual; inválido = 422) e o campo sai em
`tvGrupoNormalizar`/`tvDispositivoNormalizar`, `tv/estado`,
`comunicacao/destinos` e no `dispositivo` do `tv/exibir` público.

### Semântica de destinos (`destino_tipo`)

| destino | quem recebe |
|---|---|
| `todos` | dispositivos (tv e pdv) + caixas PDV (`pendentes`) |
| `todos_tv` | só dispositivos tipo `tv` (padrão da chamada) |
| `grupo` (legado) / `grupo_tv` | dispositivos daquele grupo; `grupo_tv` exige grupo tipo `tv` |
| `grupo_pdv` | **grupo lógico dos caixas**: qualquer caixa/terminal PDV em `pendentes` e, com `destino_id` de grupo tipo `pdv`, também os dispositivos tipo `pdv` daquele grupo (`tv/exibir`/`heartbeat`); sem `destino_id`, só os caixas |
| `dispositivo` | aquele dispositivo (tv ou pdv) |
| `caixa` / `terminal` | aquele caixa/terminal do PDV (`pendentes`) |

Mensagem expirada sai de `pendentes`/`tv/exibir`/`heartbeat` e
fica no histórico com `status: expirada` (ativa = não expirada).
Ação final de um destinatário tira a mensagem da fila dele (ação
de um terminal fecha para o caixa dele); ação tardia, após
expirar, ainda registra. Fila de exibição é FIFO (mais antiga
primeiro); histórico é mais recente no topo.

### Rotas

```
POST comunicacao/chamar            (só chave mapos-pdv)
  {caixa_id?, terminal_id?, caixa_nome?, terminal_nome?,
   usuario_id?, usuario_nome?, motivo?}
  → 201 {mensagem, aviso?}
POST comunicacao/mensagem          (só chave TV + usuario_admin)
  {texto, titulo?, destino_tipo, destino_id?, duracao_segundos?,
   expira_segundos?, som?, volume?, repetir?, voz?, usuario_id?,
   usuario_nome?}                  → 201 {mensagem}
GET  comunicacao/pendentes&contexto=pdv&caixa_id=&terminal_id=
                                   (só chave PDV) → {mensagens}
POST comunicacao/acao              (chave PDV contexto pdv |
                                    chave TV contexto tv)
  {mensagem_id, acao, contexto, caixa_id?, terminal_id?,
   dispositivo_id?, usuario_id?, usuario_nome?}
  → {ok:true, entrega, mensagem}
GET  comunicacao/destinos          (só chave TV)
  → {grupos, dispositivos, caixas, terminais, sons}
GET  comunicacao/historico&limite= (só chave TV, 1–200, padrão 50)
  → {mensagens:[{...mensagem, entregas:[...]}]}
```

- **Chamar**: destino/som/volume/repetir/duração/expiração/voz vêm
  da config central da TV (abaixo). Nome/número reais do
  caixa/terminal (`app_pdv_caixas`/`app_pdv_terminais`) vencem os
  nomes do corpo; sem nada, `Caixa`. Grupo/dispositivo configurado
  inexistente, inativo ou que não é de TV **cai para `todos_tv`**
  com `aviso` no payload (sucesso com aviso, nunca falha silenciosa);
  TV desativada na base também avisa. **Anti-spam**: mesma origem
  (terminal > caixa > usuário > nome) chamando de novo em <10s
  recebe a chamada ativa existente (`200 {mensagem, duplicada:true,
  aviso}`), sem duplicar o alerta.
- **Mensagem**: sem `usuario_admin` truthy = 403. `texto`
  obrigatório (≤1000), destino validado (grupo/dispositivo/caixa/
  terminal inexistente = 404; `grupo_tv` em grupo pdv e vice-versa
  = 422; caixa/terminal sem tabela PDV = 404). Padrões: som
  `suave`, volume 80, duração 30s, expira em 3600s (clamp
  30–86400; chamada expira no padrão de 300s da config).
- **Pendentes/exibir/heartbeat** registram `exibida_em` na primeira
  entrega daquele destinatário.
- **Ação** é idempotente: a primeira ação final vence; repetir
  (mesma ou outra) não duplica nem muda hora/usuário. Mensagem não
  destinada àquele caixa/terminal/dispositivo = 422; chave PDV só
  age no contexto `pdv` e chave TV só no `tv`.
- **Destinos**: grupos `{id,nome,tipo,ativo,dispositivos}`,
  dispositivos `{id,nome,local,tipo,grupo_id,grupo_nome,ativo,
  online}`, caixas `{id,nome,numero,ativo}` e terminais
  `{id,nome,caixa_id,ativo}` (vazios se o PDV não tem as tabelas).

### Payload da mensagem (formato único em todas as rotas)

```json
{"id":1,"tipo":"chamada_caixa","titulo":"Chamada do Caixa 1",
 "texto":"Caixa 1 está chamando — Maria: Troco","motivo":"Troco",
 "origem":{"caixa_id":1,"caixa_nome":"Caixa 1","terminal_id":2,
   "terminal_nome":"Terminal 1","usuario_id":3,"usuario_nome":"Maria"},
 "destino_tipo":"todos_tv","destino_id":null,
 "destino_nome":"Todas as TVs","som":"sino","volume":80,
 "repetir":true,
 "voz":{"ativa":false,"velocidade":1,"repetir":0,"nome":null},
 "duracao_segundos":30,"expira_em":"...","criado_em":"...",
 "remetente_id":3,"remetente_nome":"Maria","status":"ativa"}
```

`tv/exibir` e `tv/heartbeat` públicos incluem
`comunicacao: [mensagens ativas daquele dispositivo]` (chamadas +
mensagens do admin destinadas a ele/grupo/`todos_tv`/`todos`, sem
ação final dele, registrando exibição) — a tela usa sem outra
chamada; falha na comunicação devolve `[]` e não derruba a
exibição. `tv/estado` inclui `comunicacao` resumido (totais por
tipo/ação + 5 últimas com entregas) e `tv/relatorios` inclui a
seção `comunicacao` no período (`total`, `ativas`, `expiradas`,
`por_tipo`, `por_acao` — `exibida` = entregue sem ação final — e
`ultimas` 20 com entregas), o relatório consultável da comunicação.

### Configuração (central, slug `mapos-tv-corporativa`)

`tvConfigPadrao()`/`tvConfig()` (expostas em `tv/config`, com
validação/clamp; o manifesto do módulo declara as chaves no
`configSchema` para aparecerem em Extras → Configurações do Painel):

- `chamada_destino_tipo`: `todos_tv` (padrão) | `grupo` |
  `dispositivo`; `chamada_destino_id` (int, 0 = nenhum).
- `chamada_som`: `sino` (padrão) | `campainha` | `alerta` |
  `suave` | `nenhum`; `chamada_volume` 0–100 (80);
  `chamada_repetir` bool (true); `chamada_duracao_segundos`
  3–3600 (30); `chamada_expira_segundos` 30–86400 (300).
- **Voz sintetizada** (a tela fala via `speechSynthesis` do
  aparelho; o Painel só entrega as preferências no
  `comunicacao[].voz`): `chamada_voz_ativa` bool (false),
  `chamada_voz_velocidade` número clamp 0.5–2 (1),
  `chamada_voz_repetir` bool/int clamp 0–5 (0; `true` = 1),
  `chamada_voz_nome` texto curto ≤80 (vazio = voz padrão do
  aparelho) e `mensagem_voz_ativa` bool (false). Na mensagem do
  admin, `voz.ativa` vem de `mensagem_voz_ativa` e
  velocidade/nome são os da chamada, `repetir` 0; o corpo pode
  sobrescrever por mensagem com `voz:{ativa,velocidade,repetir,
  nome}` (mesmos clamps). Os valores são snapshot na criação:
  mudar a config não altera mensagem já enviada.


## PDV v1.5.0 / TV v1.5.1 (2026-12-10)

- `chamada_tecla` (F12 padrão; F10/F11/nenhuma) em `pdvConfigPadrao`,
  validada em `pdv/admin/config` e sincronizada central↔admin pela
  chave legada `app_pdv_config` (`moduleConfigLegacyMap`).
- Chamada do caixa **sem confirmação na TV**: payload de
  `comunicacaoMensagemNormalizar` traz `exige_confirmacao:false` e
  `acoes:[]` para `tipo=chamada_caixa` (mensagem do administrador:
  `true` + `['confirmada','recusada','fechada']`);
  `comunicacao/acao` recusa ação sobre chamada. Som/voz/expiração
  inalterados: expira e a TV volta à programação.

- Solicitações do caixa: `comunicacao/chamar` com
  `categoria_solicitacao` (ajuda|troco|sangria|gerente|outro) grava
  tipo `solicitacao_caixa` + coluna `categoria`, destino próprio
  (`solicitacao_destino_tipo/id`: padrao|todos_tv|todos|grupo|
  dispositivo, grupo/dispositivo TV ou PDV) e som/volume/duração/
  expiração próprios (`solicitacao_*` na config da TV). Payload sem
  confirmação (`exige_confirmacao:false`, `acoes:[]`); histórico em
  `comunicacao/historico`.

## v1.5.2 — TV de chamada de cliente, supervisão, sistema e ajuda

Config da TV ganha voz/repetir próprios do supervisor
(`solicitacao_repetir/voz_*`, voz desligada por padrão) e
notificações do sistema (`notificacoes_sistema_*`: ativa, destino,
tipos manutenção/estoque/OS/lançamentos, som/volume/duração).
`comunicacao/destinos` devolve `chamadas` (destinos cliente/
supervisor + aviso de sobreposição) e `notificacoes_sistema`
(ativa, fonte por tipo, avisos atuais). A base não tem tabela/
endpoint de notificações: `comunicacaoNotificacoesSistema` deriva
contagens (install/migrations sem ler `.env`, estoque mínimo, OS
atrasadas, lançamentos vencidos) e
`comunicacaoSincronizarNotificacoesSistema` materializa
`notificacao_sistema` deduplicado por hash, expira em 1h e some
quando a condição some; sobreposição com a TV de cliente gera
aviso genérico. Payload de tela (`comunicacaoMensagemNormalizar`
contexto `tela`) regenera textos educados/neutros e zera motivo —
legado também não vaza. Ajuda "?" da administração via manifesto
(`ajuda` em `config`/`config/central`, assets comuns do Core);
tela de exibição pública sem "?".

## v1.5.4 — Destino da chamada de clientes como escolha nomeada

`comunicacao/destinos_chamada_cliente` (GET, chaves PDV/TV) devolve
`opcoes` (`valor`/`rotulo`) + `atual` p/ o select dinâmico da
central. A configuração é `chamada_cliente_destino`
(`todos_tv|grupo:<id>|dispositivo:<id>`), presente nas
Configurações da TV (TV de chamada de cliente) e do PDV
(Comunicação), sincronizada ao salvar; campos antigos
`chamada_destino_tipo/id` saíram do manifesto, mas o valor gravado
segue como fallback em `tvConfig()` até a primeira escolha nova.

## v1.6.0 — Widgets na campanha, campanha padrão vinculada e visualizar terminal/grupo

- Novos tipos de bloco em `tvTiposBloco()`: `empresa`, `saudacao`,
  `chamadas`, `mensagens`, `campanhas`, `midia` (imagem/vídeo, exige
  `midia_url`), além dos anteriores; bloco ganha `quantidade`
  (1–10) para os widgets de lista. Validação em `tvBlocosValidar()`.
- `tv/campanha/salvar` aceita `layout_blocos` (editor visual dentro
  da campanha): valida e grava num layout ligado à campanha —
  atualiza o layout atual só se ele não for compartilhado com outra
  campanha/grupo/dispositivo; compartilhado gera cópia própria
  ("Widgets — <campanha>"). Resposta inclui `layout`.
- Payload de exibição/prévia/terminal ganha `widgets`
  (`tvWidgetsDados()`, anexado em `tvAnexarLayoutClima()`): empresa
  da config, saudação do horário do servidor (`tvSaudacao()`:
  bom dia <12h, boa tarde <18h, boa noite), últimas chamadas de
  cliente (`chamada_caixa`, normalizadas no contexto `tela` — texto
  educado, motivo interno nunca vaza), últimas mensagens
  (`mensagem_admin`/`notificacao_sistema`) e campanhas vigentes.
  Só busca o que algum bloco pede; solicitação de
  supervisor/emergência nunca entra em widget. Clima continua via
  servidor com cache.
- Campanha padrão: coluna `padrao` em `app_tv_campanhas`
  (migração idempotente em `ensureTvSchema()`).
  `tvGarantirPadroes()` garante sempre: grupo padrão (se não houver
  nenhum), campanha padrão (cria ou adota a legada
  nome/prioridade -100), item de boas-vindas se estiver sem itens,
  layout "Campanha padrão — widgets" (empresa, relógio/data,
  saudação, principal, clima, barra) ligado se a campanha não tiver
  layout escolhido, e **vínculo de todos os dispositivos sem
  campanha** (`campanha_id` = padrão). `tv/dispositivo/salvar` sem
  campanha também vincula à padrão (`tvCampanhaPadraoId()`).
  Na resolução (`tvResolverConteudoDispositivo()`), a padrão vale
  sempre como nível geral (2): o vínculo direto não vence campanha
  de grupo/dispositivo. Excluir a padrão a recria na próxima
  abertura/exibição (nunca tela vazia).
- Prévia por dispositivo/grupo (`tv/previa`) já reutilizava a
  resolução real; a v1.6.0 a expõe no topo da aba Campanhas
  ("Visualizar terminal/grupo") e o payload da prévia também traz
  `widgets`/`clima`.
- Controller do módulo repassa `dispositivo_id` em `ajax_terminal`
  (antes descartado: exibição por dispositivo caía para playlist).

## Comunicação: entrega na tela logada + diagnóstico (Core 1.6.0, TV v1.6.3, PDV v1.6.20)

- `tv/terminal` traz `comunicacao`: com `dispositivo_id` válido, a
  fila daquele dispositivo (+ presença/heartbeat); com
  `comunicacao=1` sem dispositivo, só `todos`/`todos_tv` (chave de
  entrega `tv:tela-logada`). O protetor do PDV não pede e não marca
  entrega. Antes, a tela logada nunca recebia chamada/mensagem.
- `comunicacao/acao` aceita `exibida` (confirmação visual da tela;
  não é ação final) e ciência do supervisor na Retaguarda
  (`solicitacao_caixa` + contexto `pdv` + `confirmada`).
- `comunicacao/pendentes?fila_supervisor=1`: solicitações ativas
  para a Retaguarda, mesmo com destino só-TV.
- `comunicacao/diagnostico` (chaves PDV/TV) e campo `diagnostico`
  em `comunicacao/destinos`: destino resolvido, alvo online/
  offline/vinculado, som/voz efetivos, últimas mensagens por
  situação com estado (`aguardando_entrega`, `entregue`,
  `exibida_na_tela`, `expirada_sem_entrega`, `acao_*`) e motivo.
- `comunicacao/chamar|mensagem` devolvem `entrega` + `aviso` quando
  nenhum dispositivo do destino está online/cadastrado.
- Voz de chamada/supervisor/mensagem nasce **ligada** no padrão do
  Core e do manifesto da TV (valor salvo na central continua
  valendo); supervisor na TV do cliente fala o texto neutro.

## v1.6.4 — imagens da campanha, biblioteca reutilizável e imagem padrão

Correções de exibição de imagem de ponta a ponta:

- **Resolução**: campanha vigente/agendada **só com widgets**
  (layout próprio ativo com blocos, sem itens) ou **só com imagem de
  fundo** é conteúdo válido e vence a campanha padrão (antes era
  pulada por "sem itens" e a padrão — texto de boas-vindas — vencia,
  então nenhuma imagem do usuário aparecia). Payload da campanha
  traz `padrao` (bool).
- **Fundo**: `fundo.imagem_url` informada força `fundo_tipo=imagem`
  (playlist e campanha), mesmo se o tipo vier `gradiente`.
- **URL de mídia** (`tvUrlValida`): aceita `//cdn/...` (vira https),
  relativa com/sem barra inicial e com query; guardada sem barra e
  resolvida contra a `base_url` de quem exibe (TV/PDV em subpasta ou
  com `index.php`).
- **Biblioteca reutilizável** (`app_tv_midia`): `GET
  tv/midia/biblioteca?busca=` (nome/URL/tipo/origem; devolve
  `imagem_padrao_url` e `padrao` por item), `POST tv/midia/url`
  `{url,titulo}` registra URL externa sem baixar (aviso se http).
  Salvar item de playlist/campanha, widget (layout/campanha) ou
  fundo registra a mídia automaticamente, sem duplicar. Upload
  nomeia pelo conteúdo (`tv-<sha1>.ext`): reimportar reaproveita
  (`reutilizada: true`).
- **Imagem padrão**: config `imagem_padrao_url` (central; seção
  Exibição) + `POST tv/midia/padrao` `{url}` (vazio limpa; grava na
  mesma chave com auditoria). Payloads de exibição/prévia/terminal
  trazem `imagem_padrao_url`; sem itens, entra item sintético
  `{id:0, tipo:imagem, imagem_padrao:true}`. Na tela, widget
  imagem/logo sem mídia ou mídia que falhou cai para a padrão.
- **`tv/terminal`** sem playlist com itens reais cai para a campanha
  geral vigente (protetor/fundo do PDV).
- **CSP nas telas da TV** (admin, tela logada e pública):
  `img-src 'self' data: blob: https: http:` e
  `media-src 'self' https: http: blob:` (base https ainda pode
  bloquear http por mixed content — preferir https/importar).

## Associação simples (refação da TV, sem versão ainda)

Fluxo principal novo, sem cadastro prévio do dispositivo. O legado
(PIN/código/QR por dispositivo em `tv/vincular`, `tv/dispositivo/pin`,
`tv/dispositivo/vinculo`, revogar) continua valendo para
dispositivos já cadastrados; campanhas/widgets/campanha padrão/
grupos/playlists/mensagens/biblioteca/relatórios/fundo PDV não
mudam.

1. A TV abre a URL básica (`/tv`, controller público `Tv_exibir`)
   sem token e chama `tv_exibir/ajax_associacao_iniciar`.
2. A tela mostra o **QR** (URL básica da TV e/ou QR de
   auto-associação `qr_url`, que abre o admin com
   `?associar=<qr_token>`) e, embaixo, o **código de 6 dígitos**.
3. No admin, **Inserir** + nome, grupo (vazio = grupo padrão do
   tipo), tipo (`tv|pdv`) e o código — ou escanear o QR
   (auto-associação, nome/grupo/tipo opcionais com padrões).
4. A TV consulta o status a cada ~3 s e, associada, recebe o token
   de sessão e exibe a **campanha padrão** (dispositivo nasce
   vinculado a ela, no grupo escolhido, com presença/fingerprint
   do aparelho que pediu).

### Tabela

- `app_tv_associacoes`: `codigo_hash`, `token_hash`,
  `qr_token_hash` (só SHA-256), `status`
  pendente|associada|expirada|cancelada, `dispositivo_id`, `via`
  manual|qr, `claim_token` (uso único atômico), fingerprint/IP/UA/
  geo declarados, `expira_em`, `associada_em/por`, `entregue_em`.
  Expiração: **10 min** para associar e mais 10 min de janela de
  entrega da sessão após associar. Pedir código novo no mesmo
  aparelho (mesmo fingerprint) cancela a pendente anterior dele.
  Revogar/excluir o dispositivo cancela a associação dele (o
  status não ressuscita sessão).
- **Dispositivo único por aparelho (Core 1.6.14m / TV v2.2.4):**
  `app_tv_dispositivos.fingerprint` (principal, ex.: `dev-...` do
  cookie do aparelho ou `tv-...` do navegador) +
  `fingerprint_alt` (ex.: `srv-...` IP+UA legado), ambos com
  índice único. Reassociar (código/QR), vincular (PIN/código/QR),
  heartbeat/exibir e cadastro manual com identificador reaproveitam
  o cadastro existente (`reaproveitado: true`); duplicados antigos
  com o mesmo identificador são mesclados no `ensureTvSchema`
  (principal: ativo/vinculado/presença mais recente; vínculos e
  histórico movidos). Admin recebe `identificador`/
  `identificador_alt` (somente leitura no card, junto do ID).

### Rotas (API de módulos, chave do módulo TV)

`tv/associacao/iniciar|status` são chamadas pelo controller
público da base **com a chave do módulo server-side** (identifica a
instalação; a chave nunca vai ao navegador), sem `usuario_admin`.
As de associar são do admin (controller declara `usuario_admin`
da sessão, padrão tv/*). Erros sempre JSON amigável
(`{code, message}`), nunca 500 cru por validação.

```
POST tv/associacao/iniciar {fingerprint, geo_lat?, geo_lon?, geo_status?,
                            dispositivo_ip, dispositivo_ua}
→ 201 {associacao_id, status:'pendente', codigo:'123456',
       codigo_formatado:'123 456', token_associacao:'tva1.<inst>.<segredo>',
       qr_token:'tvaq1.<inst>.<segredo>',
       qr_payload:'index.php/tv_corporativa?associar=<qr_token>',
       expira_em, expira_segundos:600, servidor_em, poll_segundos:3}
   (controller público acrescenta qr_url absoluta e url_tv;
    rate-limit: 20 inícios/15 min por IP → 429 RATE_LIMITED)

POST tv/associacao/status {codigo, fingerprint}            (tela)
POST tv/associacao/status {token_associacao, fingerprint}  (preferido)
→ 200 {status:'pendente', associado:false, expira_em, segundos_restantes}
→ 200 {status:'expirada'|'cancelada', associado:false, mensagem?}
→ 200 {status:'associada', associado:true, token:'tv1.<inst>.<segredo>',
       dispositivo:{id,codigo,nome,local,tipo,grupo_id}, config}
→ 401 TV_ASSOCIACAO_INVALIDA (token/código+fingerprint não confere)
   Com código, o fingerprint precisa ser o do aparelho que pediu;
   a sessão é derivada de forma idempotente dentro da janela de
   entrega e só o hash fica no dispositivo.

POST tv/dispositivo/associar_codigo   (Inserir manual; alias
POST tv/dispositivo/associar          tv/dispositivo/associar)
     {codigo|chave|codigo_associacao:'123456', nome, grupo_id?, tipo, local?}
→ 201 {dispositivo:{...normalizado, campanha_atual},
       associacao:{id, via:'manual', status:'associada'}, mensagem}
   nome obrigatório; grupo vazio = grupo padrão do tipo; grupo de
   outro tipo/inativo → 422 com explicação.

POST tv/dispositivo/associar_qr {qr_token|associar, nome?, grupo_id?, tipo?, local?}
→ 201 idem, via:'qr' (nome padrão "TV <sufixo do código público>",
  tipo padrão tv, grupo padrão do tipo)

Erros de consumo (manual e QR, rate-limit 10 falhas/15 min por
usuário do admin → 429 RATE_LIMITED):
  404 TV_ASSOCIACAO_NAO_ENCONTRADA  código/QR não existe ou foi substituído
  410 TV_ASSOCIACAO_EXPIRADA        código venceu (gerar outro na TV)
  409 TV_ASSOCIACAO_JA_UTILIZADA    uso único já consumido
  409 TV_ASSOCIACAO_CANCELADA       associação cancelada/revogada
  422 VALIDATION / TV_ASSOCIACAO_INVALIDA  formato/nome/grupo/tipo/QR
```

`GET tv/estado` ganhou `associacoes_pendentes`
(`[{id,status,expira_em,criada_em,ip}]`, sem código) e
`resumo.associacoes_pendentes`, para o admin mostrar TVs aguardando.

### Controllers na base

- Público `Tv_exibir`: `ajax_associacao_iniciar`,
  `ajax_associacao_status` (aceita `codigo` e/ou
  `token_associacao`), `ajax_qr_associacao` (PNG do `qr_url`, só a
  partir do `qr_token`) e `ajax_qr_publico` (PNG da URL básica
  `/tv`, sem segredo). CSRF serializado como no restante da tela;
  PNG devolve `X-CSRF-Hash` renovado.
- Admin `Tv_corporativa`: `ajax_dispositivo_associar_codigo`
  (Inserir), alias `ajax_associacao_inserir` e
  `ajax_associacao_qr` (auto-associação; o admin lê
  `?associar=TOKEN` da URL do QR).

## 1.8.6m — integração com o PDV (destino do alerta por ação)

Ver `docs/PAINEL-MASTER-V1.8.6M.md` (config `pdv_alerta_*`, banner MapOS 80%, `comunicacao/alertas_base`).
