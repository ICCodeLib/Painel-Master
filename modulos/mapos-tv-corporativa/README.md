# TV Corporativa — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → TV Corporativa** da base (MapOS, rota
`tv_corporativa`, sem prefixo — nome próprio, sem colidir com
controller nativo; ícone Lucide `monitor`, pois `tv` não está no
sprite da base). Versão **1.0.1**, PHP 8.2+, Painel Master 1.0.1+.

**Módulo independente, sem `requiresModules`.** Tela só de
apresentação: todos os dados transitam pelo Painel Master (`tv/*`),
nunca SQL nem credencial da base no módulo. Contrato completo:
`docs/TV-CORPORATIVA.md` (módulo) e `docs/TV-CORPORATIVA-BACKEND.md`
(Core).

## Por que módulo próprio (e não recurso só do PDV)

A mesma playlist serve a três consumidores sem duplicar cadastro:
a **TV da loja** (tela fullscreen em qualquer navegador/TV), o
**protetor de tela do PDV** e **futuros terminais**. Um cadastro
só, um registro de exibições só, relatórios únicos. O PDV consome
`tv/terminal` + `tv/exibicao` quando `tv_corporativa_ativa` está
ligado nas configurações dele; sem playlist aplicável, o PDV cai
para o fundo/protetor próprios (degradação graciosa).

## O que faz

- **Uso básico, seções separadas** (v2.1.0): **Campanhas** (só
  conteúdo/destino + itens), **Mensagem rápida** (escrever →
  destino → enviar), **Avisos do PDV** (chamadas do caixa,
  diagnóstico, voz, histórico) e **Dispositivos** (só aparelhos:
  associação QR/código de 6 dígitos, ver o que a TV exibe).
  Editor de layout/widgets, aba Layouts e editor de imagem fora
  da tela por enquanto (backend/dados preservados; layout salvo
  continua na TV). A **Campanha padrão** é a base de todos os
  dispositivos, com vínculo automático.

- **Associar uma TV sem confusão**: aba Dispositivos com passo a
  passo (nomear → abrir `/tv` no aparelho → PIN ou QR → grupo/
  campanha), confirmação automática quando a TV conecta, e
  **Grupo/Campanha padrão** criados sozinhos quando não há nada —
  a TV já exibe boas-vindas/relógio ao associar.
- **Admin em abas**: Campanhas, Mensagem rápida, Avisos do PDV,
  Dispositivos, Grupos, Playlists, Mídia e Relatórios.
- **Mensagens e chamadas do caixa** (aba Mensagens e Chamadas,
  permissão `pmTvMensagens`): o administrador manda mensagem em
  tela cheia (com som) para todos, grupos de TV/PDV, um grupo, um
  dispositivo, um caixa ou um terminal; quando o **caixa chama**, a
  TV mostra “Caixa X chamando” (terminal/operador/motivo) com som
  gerado no navegador (sino/campainha/alerta/suave, volume e
  repetição configuráveis) e **voz sintetizada pt-BR do aparelho**
  falando “Caixa 2 chamando” (com o motivo) e o texto da mensagem
  — som curto primeiro, depois a voz — até alguém
  **confirmar/recusar** na tela
  — depois volta sozinha à programação. Histórico com destino,
  exibição e quem confirmou/recusou/fechou (e quando), também como
  relatório na área centralizada. Destino/som das chamadas ficam em
  Extras → Configurações do Painel → TV Corporativa → Chamadas do
  caixa. Grupos e dispositivos têm **tipo TV/PDV** (campo + selo),
  que é o que separa os destinos.
- **Layouts (backend preservado, sem tela na v2.1.0)**: layout já
  salvo continua aplicado na exibição/prévia; o editor volta
  depois, parte por parte.

- **Playlists** com fundo (padrão/cor sólida/gradiente/imagem),
  destino **todos | caixa | terminal** (prioridade
  terminal > caixa > todos) e **agenda opcional** (dias da semana
  + horário, inclusive janela que vira a meia-noite).
- **Itens** imagem, vídeo, texto, relógio e promoção, com título,
  texto, mídia (URL ou upload), duração por item, ordem e
  ativo/inativo. Erro de mídia na tela pula o item.
- **Tela da TV** (`tv_corporativa/tela`, aceita
  `?caixa_id=&terminal_id=`): fullscreen standalone sem menus da
  base, playlist rotacionando, relógio no topo, barra de progresso,
  polling de 60s (mudança de playlist entra sozinha), registro de
  cada exibição e botão de tela cheia. Login da base continua
  exigido (permissão `pmTvExibir`).
- **Upload de mídia** no admin: arquivo → base64 → Painel
  (`tv/midia/upload`) grava em `uploads/pm-tv/` da base com nome
  aleatório e devolve a URL, já preenchida no item/fundo.
  **Limite 15 MB**; imagem jpg/jpeg/png/gif/webp, vídeo
  mp4/webm/mov (mp4/H.264 é o mais compatível com TVs).
- **Campanhas** (aba Campanhas): vigência início/fim, prioridade,
  agenda dias/horário, fundo e itens (imagem, vídeo URL/upload,
  texto/promoção, relógio), vinculadas a dispositivos e/ou grupos.
  Campanha vigente+agendada vinculada (maior prioridade) **vence a
  playlist** do aparelho; sem campanha, volta a playlist vinculada/
  de destino — PDV e protetor não mudam.
- **Dispositivos de exibição** (aba Dispositivos): nome, local,
  grupo, playlist/campanha vinculada, código público, status
  online/último acesso, IP e localização (aproximada por IP +
  GPS do navegador se permitido), gerar PIN, gerar código/QR de
  vínculo e revogar a sessão.
- **Página só-TV** (`tv_exibir`, pública e restrita): o aparelho
  abre sem login da base, vincula com **código do dispositivo +
  PIN numérico** ou com **código/QR** gerado no admin (uso único,
  30 min; a câmera do aparelho lê o QR e abre a página já
  vinculada) e exibe só a campanha/playlist dele. O vínculo fica
  salvo no navegador; revogar no admin derruba a sessão.
- **Relatórios** (`tv_corporativa/relatorios`): exibições por
  item, playlist, campanha, dispositivo e origem/dia, dispositivos
  com online/IP/localização e acessos/vínculos recentes.

## Configurações (Extras → Configurações do Painel)

`nome_empresa`, `duracao_padrao_segundos`, `mostrar_relogio`,
`mostrar_rodape`, `relatorios_ativos` (seção Relatórios) e a seção
**Chamadas do caixa** (`chamada_cliente_destino` escolha nomeada
Todas as TVs/Grupo/Dispositivo — mesmo campo nas Configurações do PDV, sincronizado; legado tipo+id preservado, `chamada_som`, `chamada_volume`,
`chamada_repetir`, `chamada_duracao_segundos`,
`chamada_expira_segundos`, `chamada_voz_ativa`,
`chamada_voz_velocidade`, `chamada_voz_repetir`,
`chamada_voz_nome`, `mensagem_voz_ativa`) — declaradas no
`configSchema` do
manifesto; só admin da base altera. O rodapé da tela da TV é discreto e pode ser
desligado para uma tela 100% limpa.

## Permissões

`pmTvAdmin` (só admin: playlists, campanhas, dispositivos, PIN/QR,
upload, relatórios — é a permissão do item no menu Extras),
`pmTvMensagens` (só admin: enviar mensagem do administrador e ver o
histórico de mensagens/chamadas; o Painel também exige admin no
envio) e `pmTvExibir` (todos os grupos logados por padrão: abrir a
tela logada da TV e confirmar chamada nela). A página só-TV `tv_exibir` é **controller público**
(exceção declarada, fora do mapa de permissões): não usa sessão da
base nem chave de módulo — autentica o dispositivo por
PIN/código/QR no Painel, com limite de tentativas e sessão
revogável. Sem permissão, o item some do Extras e a rota nega.

## Limites honestos

- Vídeo só toca sozinho **mudo** (`autoplay muted playsinline`);
  codec depende do aparelho — prefira mp4/H.264.
- **Som e voz da chamada/mensagem**: som gerado no navegador
  (WebAudio, sem arquivo) e voz sintetizada do aparelho
  (`speechSynthesis` pt-BR; a aba Mensagens e Chamadas lista as
  vozes do navegador, com teste e copiar nome para fixar em
  `chamada_voz_nome`). Navegadores bloqueiam áudio/voz automáticos
  até alguém tocar na tela: a TV tenta tocar/falar, mostra o botão
  discreto “Ativar som e voz” e qualquer toque/tecla libera (vale
  até recarregar a página). A voz é declarada ligada no módulo,
  mas no backend nasce desligada: **salve a seção Chamadas do
  caixa da central uma vez** para ela valer. Sem voz pt-BR instalada, fala com a
  voz que houver ou só mostra. Sem som/voz, a chamada continua em
  tela cheia até confirmar/expirar — nada trava. Nas configurações
  (seções Chamadas do caixa e Chamada de supervisor) dá para
  **ouvir cada som** (sino/campainha/alerta/suave) antes de escolher,
  no volume do campo da seção mesmo antes de salvar; no admin, os
  mesmos botões ficam ao lado do seletor de som da mensagem.
- A CSP da base não tem `media-src`: vídeo externo seria
  bloqueado; a tela da TV acrescenta `media-src 'self' https:
  blob:` só nela. O caminho mais seguro é o upload (mesma origem).
- Upload de até 15 MB (base64 infla ~33% no envio); vídeo maior,
  hospede fora e cole a URL.
- A agenda/vigência usa o relógio/fuso do servidor do Painel.
- PIN é segredo curto: 5 erros bloqueiam por 15 min e há
  rate-limit por IP; prefira QR/código para vincular e revogue
  aparelhos perdidos/trocados. Localização por IP é aproximada
  (cidade); GPS só com permissão do navegador no aparelho.


Destino e prioridade (v1.2.0): campanha para **todos** (geral), **um grupo** ou **um único dispositivo**. Exibição: dispositivo único vence grupo, que vence a geral; no mesmo destino, maior prioridade, com vigência/agenda. A lista de dispositivos mostra a campanha atual e o motivo.

## Prévia, editor e URL amigável (v1.3.0)

Botão **Visualizar** em campanha/dispositivo/grupo: prévia ao vivo fiel (prioridade dispositivo > grupo > geral), com rotação, tempo restante e próximo item, sem contar como exibição. Aba **Editor de imagem**: camadas de imagem/texto/faixa/círculo, formatos de TV, remover fundo por cor + borracha, desfazer/refazer, rascunho local e salvar PNG/JPG na biblioteca de mídia para usar em itens. URL fácil do aparelho: **`/tv`** ou **`/tv/<codigo>`** (sem rewrite: `/index.php/tv`), com copiar e QR no admin; vínculo por PIN/código/QR continua exigido.

## v1.5.3 — Prévia ao vivo contida

Correção visual da prévia: caixa de TV 16/9 contida no modal sem
rolagem (limitada por largura e altura), fontes relativas ao palco,
barra data/clima/hora em uma linha e informações fora da tela.
Palco de layouts e editor de imagem com o mesmo limite.

## v1.5.2 — Cliente × supervisor × sistema

TV de chamada de cliente (educada), tela de supervisão (discreta,
neutra se cair na TV de cliente), emergência destacada e
notificações do sistema da base só com contagens. Ajuda "?" na
administração. Ver `docs/TV-CORPORATIVA.md`.

## v1.6.3 — Chamada chega à TV logada + diagnóstico

Tela logada identificada (`tv_corporativa/tela?dispositivo_id=N`)
recebe chamada de cliente/supervisor/mensagem em tela cheia com
som/voz ligados por padrão (botão **Ativar som e voz** visível até o
navegador liberar); sem dispositivo, só o que é para todas as TVs.
Mensagens e Chamadas mostra o **diagnóstico de entrega** (destino
resolvido, online/offline, última chamada com estado/motivo).
Assets `?v=200`.

## Biblioteca de mídia e imagem padrão (v1.6.4)

Toda imagem pode ser **importada** (arquivo até 15 MB), colada por
**URL** (prefira https; http pode ser bloqueado em base https) ou
**reaproveitada da biblioteca** — botão **Biblioteca** com busca e
miniaturas ao lado de cada campo de imagem (campanha, item,
fundo, imagem padrão), com preview. URL usada entra automaticamente
na biblioteca e importar a mesma imagem reaproveita o arquivo. A
**imagem padrão** (aba Mídia ou Extras → Configurações →
`imagem_padrao_url`) aparece quando não há mídia para exibir, na TV,
no protetor e no fundo do PDV. Campanha só com widgets do editor
visual exibe normalmente.
