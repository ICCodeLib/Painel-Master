# PWA do Painel Master — app distinto do MapOS

O Painel roda numa **subpasta** do mesmo domínio da base (ex.:
`seu-sistema.exemplo.com.br/app/`) e a base (MapOS/InteliOS) roda na
**raiz**. São **dois apps separados** no aparelho:

| App | Endereço | Escopo PWA | Identidade (`id`) |
|---|---|---|---|
| MapOS / InteliOS | `/` (raiz) | `/` | da base |
| Painel Master | `/app/` (subpasta do Painel) | `/app/` | `/app/` |

## Diagnóstico (capturas do Edgar, 2026-12-10)

No Painel o botão mostrava "A instalação pelo botão ainda não foi
liberada pelo navegador" e no MapOS o prompt nativo funcionava: o
`beforeinstallprompt` **não disparava** para o Painel. Comparando com a
base (que funciona), as diferenças que podiam quebrar a instalabilidade:

1. A base serve manifest e SW **pelo PHP** (controller `Pwa`), com
   `Content-Type` e headers explícitos; o Painel dependia de arquivos
   estáticos + mime/`.htaccess` da hospedagem.
2. A base usa `id`/`start_url`/`scope` como **caminho absoluto sem
   query**; o Painel usava `./index.php?app=painel-master` e escopo
   relativo `./`.
3. A base tem ícones `any` 192, `any` 512 e `maskable` 512 **separados**;
   o Painel tinha o 512 como `any maskable` combinado.
4. O SW do Painel fazia `caches.addAll(...)` atômico: **um** asset
   falhando (ícone/offline) derrubava a instalação inteira do SW — sem SW
   controlando a página, o Chrome não libera o prompt. A base tolera
   falha nos assets opcionais.
5. O erro de registro do SW era engolido em silêncio
   (`.catch(function(){})`), sem diagnóstico nenhum.

## Como ficou (mesmo padrão da base, identidade própria)

- **Manifest e SW servidos pelo PHP**, antes de sessão/banco (o
  navegador busca sem login): `index.php?pwa=manifest` devolve
  `application/manifest+json` e `index.php?pwa=sw` devolve
  `text/javascript` com `Service-Worker-Allowed: /app/` (a pasta do
  Painel) e `Cache-Control: no-cache`. `index.php?pwa=offline` serve a
  tela offline. Não depende de mime/`.htaccess` nem de arquivo estático
  ter chegado no ZIP do Core.
- **Identidade absoluta da subpasta, sem query**: `id`, `start_url` e
  `scope` = `/app/` (derivado do `SCRIPT_NAME`; na raiz, `/`), nome
  "PAINEL Master", `display: standalone`, ícones próprios 192/512
  `any` + 512 `maskable` separado (`assets/pwa/`).
- **SW com escopo absoluto da pasta** (`scope: '/app/'`), registrado
  cedo no `<head>` do login e da página logada, junto com a captura do
  `beforeinstallprompt`. `skipWaiting` + `clients.claim` assumem a
  página sem esperar fechar abas; o nome do cache leva a versão do Core
  (`pm-pwa-v3-<versão>`), então atualizar o Core troca o SW e apaga os
  caches antigos do Painel (nunca os da base). Precache tolerante a
  falha (`Promise.allSettled`): o SW sempre instala e controla; cache
  só de ícones/offline, páginas e dados sempre da rede, com `fetch`
  handler de navegação (rede, senão tela offline).
- **Arquivos estáticos de reserva** (`manifest.webmanifest`, `sw.js`,
  `offline.html`) com o mesmo conteúdo/identidade relativa, e o
  `.htaccess` sem bloquear `.webmanifest`/`.js`/`.png`/`.html`
  (a regra de negação só pega `.json`/`.md`/etc.).
- **Diagnóstico visível e discreto**: sob o botão **Instalar app** uma
  linha de estado ("Pronto: toque em Instalar app.", "App já instalado…",
  "App em preparação: recarregue…", erro de SW/manifest). Se o prompt
  não foi liberado, tocar no botão mostra o **motivo provável**
  (já instalado, sem HTTPS, navegador sem suporte, erro de registro do
  SW com a mensagem, manifest/ícone inválido, SW ainda não controlando,
  ou tudo válido mas Chrome segurando o prompt) em vez do alerta
  genérico. O diagnóstico completo fica em `window.__pmPwaDiag` e no
  console (`[Painel Master PWA] …`).

## Como instalar pelo botão

1. Atualizar o Core pela interface do Painel (o ZIP precisa incluir
   `assets/pwa/icon-maskable-512.png`; manifest/SW vão no `index.php`/
   `lib.php`).
2. Se já existia atalho/app antigo do Painel, ou o prompt continua sem
   aparecer, limpar o estado antigo no aparelho (passo abaixo).
3. Abrir o Painel no Chrome/Android pelo endereço **https**, logado,
   aguardar alguns segundos (a linha sob o botão deve dizer "Pronto").
4. Abrir o menu lateral e tocar em **Instalar app** e confirmar:
   instala o **Painel Master**, separado do app da base — os dois
   coexistem na tela inicial.

## Limpar cache/SW antigo no aparelho (Chrome Android)

Necessário quando o navegador guarda SW/manifest/atalho de uma versão
anterior (prompt não aparece, ou instala com nome/ícone da base):

1. Desinstalar o atalho/app antigo do Painel: segurar o ícone na tela
   inicial > **Desinstalar** (ou arrastar para remover). Não mexer no
   app do MapOS/InteliOS.
2. No Chrome: menu **⋮ > Configurações > Configurações do site** >
   tocar no endereço do domínio (ex.: `seu-sistema.exemplo.com.br`) >
   **Limpar dados** (ou **Excluir dados**). Atenção: como base e Painel
   dividem o domínio, isso **desloga dos dois** e apaga o SW antigo dos
   dois — é o comportamento esperado; basta logar de novo.
   Alternativa pelo site aberto: ícone de ajustes ao lado do endereço >
   **Configurações do site** > **Limpar dados**.
3. Fechar a aba, abrir o Painel de novo pelo https, logar, aguardar a
   linha "Pronto: toque em Instalar app." e instalar pelo botão.

Se mesmo assim o botão disser que está tudo válido mas o Chrome não
liberou, pode ser prompt dispensado recentemente (o Chrome segura o
prompt por um tempo após recusar) ou app já instalado com outra
identidade: repetir a limpeza acima e tentar pelo menu **⋮ > Instalar
app** (deve aparecer "Painel Master").

## Limite

A instalação real (prompt do navegador, ícone na tela inicial) só se
confirma no aparelho do Edgar; no ambiente de teste provam-se manifest/
SW servidos com tipos e headers corretos, JSON válido, ícones com
dimensões reais, HTML com manifest/captura cedo/registro com escopo
absoluto e SW com `fetch` handler, inclusive servido de subpasta.
