# Integrações Externas — backend (`integracoes/*`)

Módulo `mapos-integracoes-externas` (Google Gemini + Calendário,
Facebook página, WooCommerce via WordPress), **só nas
configurações**: Extras → Config. do Painel → Integrações Externas
(central agrupada, só admin da base), `extraMenu: false`, sem tela
operacional. Módulo de base (não expansão do Painel): é na central
da base que moram as configurações agrupadas com segredo
cifrado/mascarado (`secret`, ver CONFIGURACOES-MODULOS.md); expansão
é tela declarativa sem backend nem cifra.

Backend: `lib/integracoes-externas.php`. Controller na base só faz
ponte das ações da central (`Integracoes_externas.php`). Dados
transitam pelo Painel: quem chama Google/Facebook/loja é o Core,
segredo decifrado só no servidor (`moduleConfigSecretValue`), nunca
devolvido em rota/tela/log; auditoria sem segredo.

## Configuração (configSchema, 4 seções)

- **Google Gemini**: `gemini_ativo`, `gemini_api_key` (secret),
  `gemini_modelo`. Configuração única de IA:
  `integracoesGeminiConfig()` é a fonte p/ qualquer módulo;
  reserva p/ a IA da notinha do Compras (`ia_chave_api`/`ia_ativa`/
  `ia_modelo` em `mapos-compras`) e vice-versa
  (`comprasIaConfig()` cai p/ cá sem chave própria) — chave nunca
  duplicada.
- **Google Calendário**: `google_calendar_ativo`,
  `google_client_id`, `google_client_secret` (secret),
  `google_conta`, `google_calendar_id`, `google_refresh_token`
  (secret; gravado pelo OAuth ou colado). Extensível p/ outros
  serviços Google sobre a mesma conta.
- **Facebook**: `facebook_ativo`, `facebook_app_id`,
  `facebook_app_secret` (secret), `facebook_pagina_nome`,
  `facebook_page_id`, `facebook_page_token` (secret),
  `facebook_user_token` (secret, só p/ listar páginas). Hoje
  conexão/status; publicar é uso futuro dos módulos pelo Painel.
- **WooCommerce**: `woo_ativo`, `woo_url` (https),
  `woo_consumer_key`/`woo_consumer_secret` (secret).

## Ações da central e rotas

`centralActions` por seção: status + **Testar conexão** (item da
fonte `integracoes/estado`, rótulo com status/quando/última
sincronização), **Conectar conta Google**, **Usar este calendário**,
**Usar esta página**, **Baixar plugin p/ WordPress**, **Revogar
vínculo**. Rotas autenticadas `integracoes/estado|testar|
google/conectar|google/calendarios|google/calendario|
facebook/paginas|facebook/pagina|woo/plugin|woo/revogar` (gate de
slug `integracoes/` → só este módulo; admin reconferido; despacho
em `api/modulos.php` e `moduleApiDispatchInterno`).

Públicas com autenticação própria: `integracoes/woo/parear`
(token uso único/expiração) e `integracoes/google/callback`
(state uso único/expiração, página HTML curta de retorno).

## Estado, OAuth e pareamento

- `ext_integracoes_estado`: status
  `conectado|erro|nunca_testado`, mensagem curta pt-BR com próximo
  passo, detalhe sem segredo, `testado_em`, `sincronizado_em`
  (teste ok/pareamento). Teste grava estado + auditoria.
- `ext_integracoes_oauth`: hash do state (15 min, uso único).
  Retorno cadastrado no Google Cloud:
  `<Painel https>/index.php?api=modulos&route=integracoes/google/callback`
  (exige URL pública https do Painel). Callback troca o código,
  grava refresh token cifrado + conta e testa o calendário.
- `ext_integracoes_pareamento`: hash do token (30 min, uso único),
  loja/plugin/Woo detectado, segredo do vínculo **cifrado**
  (contexto `integracoes:woo-vinculo:<instalação>`), confirmação,
  último contato, revogação (apaga o segredo). Plugin WP gerado
  (`integracoesWooPluginFonte`): cabeçalho WP, pareia na
  ativação/`admin_init`, aviso no admin, rota REST
  `painel-master/v1/estado` assinada HMAC com o segredo do vínculo.
  No plugin só endereço do Painel + token temporário.

## Testes de conexão

Gemini `GET generativelanguage.googleapis.com/v1beta/models/<modelo>`
(`x-goog-api-key`); Calendário refresh→`oauth2.googleapis.com/token`
→ `calendar/v3/calendars/<id>`; Facebook `graph.facebook.com/v21.0/me`
com token da página (confere ID); WooCommerce
`GET <loja>/wp-json/wc/v3/system_status` (Basic ck/cs, só https;
sem chaves mas com vínculo do plugin, confirma o vínculo e pede as
chaves p/ sincronizar). Erros: sem chave, recusada/vencida, não
encontrado, rede/TLS — sempre curto, pt-BR, com próximo passo.
HTTP externo por `integracoesHttp()` (mockável em teste via
`$GLOBALS['pm_integracoes_http']`, sem rede real na suíte).

Prova: `tests/integracoes-externas.php` (SQLite temp, HTTP mockado:
sucesso/erro/sem chave nas 4, segredo cifrado/mascarado, plugin WP
válido + pareamento simulado uso único/expiração/revogação, OAuth
simulado, chave compartilhada com Compras). Contas reais só com
credenciais do administrador.
