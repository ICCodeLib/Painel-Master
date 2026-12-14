# App do Entregador (APK) — backend no Painel Master

Core 1.8.3m. O APK fala só com o Painel, nunca com a base direto e
**sem chave de módulo**:

```
index.php?api=entregador&route=<rota>&base=<installation_id>
```

`api/entregador.php` valida a base, exige o módulo Entregas ativo
nela, aplica o bloqueio por inadimplência (exceto `config` e
`baixar_apk`) e despacha internamente para `moduleApiEntregas`
(`lib/entregas.php`, rotas `entregas/app/*`) com
`module_slug=mapos-entregas`. Autenticação: token do entregador em
`Authorization: Bearer <token>` (campo `token` também é aceito, p/
compatibilidade com o app/PWA atual). Resposta JSON plana:
sucesso `{ok:true, ...}`, erro `{ok:false, erro:"...", code}` com
mensagem em pt-BR e HTTP 403/404/405/409/422/429/502. Dinheiro nos
retornos novos vai em decimal **e** em centavos inteiros
(`*_centavos`); o servidor calcula ganho/saldo, o app nunca fecha
valor.

## Correspondência: requisito → o que já existia → rota do APK

| Requisito (doc do app) | Já existia no Painel | Rota do APK |
|---|---|---|
| `GET /app/config` | config do módulo (`entregasConfig`) | `config` (nova) |
| `POST /drivers` | entregador + acesso (`entregas/acesso/definir`) | `cadastro` (nova) |
| `POST /drivers/me/documents` | foto validada do concluir | `documentos` GET/POST (nova) |
| `POST /auth/login|logout` | `entregas/app/login|logout` (token, isolamento) | `login`, `logout` (reuso; login aceita e-mail/celular) |
| recuperar senha | log de acesso | `recuperar` (nova, resposta genérica) |
| `PUT /drivers/me/status` | `disponibilidade` do entregador | `status` (nova, online/offline) |
| `GET /deliveries/active` | `entregas/app/fila` | `fila` (reuso + `oferta`) |
| oferta/aceitar/recusar | `entregas/app/aceitar`, atribuição | `oferta`, `aceitar` (reuso), `recusar` (nova) |
| `POST /deliveries/{id}/events` | status/histórico da entrega | `evento` (nova, `event_id` idempotente) |
| iniciar entrega | `entregas/app/iniciar` | `iniciar` (reuso) e `evento=iniciar` |
| pagamento/prova | `entregas/app/concluir` (código/foto/assinatura/recebimento) | `concluir` (reuso) |
| `GET /earnings|statement|payouts` | `entregas/app/valores`, pagamentos/acerto | `ganhos` (nova) e `valores` (reuso ampliado) |
| histórico | `entregas/app/historico` | `historico` (reuso + filtro) |
| `GET,POST /messages` | — | `mensagens` (nova) |
| `POST /incidents` | — | `ocorrencia` (nova) |
| `POST /drivers/me/locations` | `entregas/app/posicao` + rastreio | `posicao` (reuso + lote `posicoes[]`) |
| `GET,PATCH /drivers/me`, `PUT .../payment` | `entregas/app/perfil` (+ `chave_pagamento`) | `perfil` (reuso), `pix` (nova; trocar exige senha) |
| excluir conta | — | `excluir_conta` (nova, anonimiza) |
| baixar o app | padrão `api/atualizador.php` | `baixar_apk` (nova, sem `base`) |

Fora desta entrega (não simulado no app): push FCM
(`POST /drivers/me/device`), QR Pix gerado pelo servidor,
despacho automático por proximidade e tela nova de chat/aprovação
no módulo — aprovação é pela rota admin existente (abaixo) e
mensagens da central/cliente são lidas pelo app quando gravadas em
`app_entregas_mensagens` (autor `central`/`cliente`).

## Rotas

Pré-login: `config`, `cadastro`, `recuperar`, `login`, `baixar_apk`.
As demais exigem o token; entregador só enxerga os próprios dados
(entrega de outro = 404).

- `GET config` — `config{marca_nome, empresa_nome, desenvolvedor
  ("Edgar Meireles"), cor_primaria, raio_coleta_m,
  tempo_oferta_seg, versao_minima, documentos_exigidos[],
  formas_pagamento[], exigir_codigo_confirmacao,
  codigo_confirmacao_digitos, exigir_foto, exigir_assinatura,
  endereco_loja, rastreio_tempo_real, rastreio_intervalo_seg,
  painel_versao, base{id,nome}}`. Valores da config do módulo
  (`app_marca_nome`, `app_cor_primaria` padrão `#FF6A00`,
  `app_raio_coleta_m` 150, `app_tempo_oferta_seg` 30,
  `app_versao_minima` `1.0.0`, `app_documentos_exigidos`
  `selfie,cnh,documento_moto`, `app_formas_pagamento`
  `dinheiro,pix,cartao,sem_cobranca`); marca sem config = nome da
  base. As chaves `app_*` precisam ser declaradas no `configSchema`
  do manifesto do módulo Entregas para aparecerem na central de
  configurações; sem isso valem os padrões.
- `POST cadastro` — `{nome, cpf, data_nascimento (AAAA-MM-DD),
  celular, email, endereco, senha}`. CPF com dígito verificador,
  celular DDD+número, e-mail válido, senha ≥ 6. Cria entregador
  `situacao_cadastro=pendente`, `login=email`, devolve
  `{token, expira_em, situacao_cadastro, perfil}` p/ já enviar
  documentos. Duplicado (e-mail/CPF/celular) = 409.
- `GET documentos` — lista (sem a foto) + exigidos + situação.
  `POST documentos` — `{tipo, foto_base64, validade?, placa?,
  veiculo_modelo?/modelo?, veiculo_cor?/cor?, veiculo_ano?/ano?}`;
  foto JPEG/PNG/WebP validada (limite `foto_max_kb`), veículo
  atualiza o cadastro. Tipo fora dos exigidos/conhecidos = 422.
- `POST login` — `{codigo_acesso}` (código próprio do entregador,
  gerado na tela Entregadores → Acesso ao app; 1.8.11m) **ou**
  `{login|email|celular, senha}` (reserva). Usuário do sistema
  vinculado ao entregador precisa estar ativo nos dois caminhos e
  em toda rota com token: desativar revoga o token. Devolve `{token, expira_em,
  situacao_cadastro, motivo_recusa, perfil}`. Pendente/recusado
  **entra** (completa cadastro/documentos), mas não recebe corrida:
  `fila`/`oferta` vazias e `status` online/`aceitar`/`iniciar`/
  `evento`/`concluir`/`recusar` = 403 com a situação. Trava de 10
  falhas/15 min como antes.
- `POST logout` — revoga o token.
- `POST recuperar` — `{login|email|celular}`; registra o pedido
  (`recuperacao_solicitada_em` + log) e responde sempre a mesma
  mensagem genérica. A central redefine pela rota de acesso
  existente; não há envio automático de e-mail/SMS.
- `POST status` — `{online:bool}` ou `{status:"online"|"offline"}`.
  Online = `disponivel`, offline = `indisponivel` (em rota mantém
  `em_rota`). Pendente/recusado não fica online (403).
- `GET fila` — fila existente + `oferta` + `situacao_cadastro` +
  `disponiveis[]`/`disponiveis_qtd` (entregas/coletas da loja
  `aguardando` sem entregador, p/ busca no app; assumir com
  `aceitar` ou `evento aceitar` — quem chegar primeiro leva,
  outro recebe 409) + `atualizacao_app` (idem no `avisos`).
- `GET clima` — previsão do tempo via servidor (Open-Meteo pelo
  Painel, cache 15 min, mesmo padrão do Relógio/TV): aceita
  `lat`/`lon` (GPS do app) e `cidade`; sem eles usa a última
  posição do entregador (token). Resposta `{clima:{cidade,temp,
  codigo,min,max,chuva_chance,atualizado_em}|null, disponivel}`.
- `GET oferta` — entrega atribuída e não aceita, com `expira_em`,
  `tempo_restante_seg`, `ganho`/`ganho_centavos`. O prazo
  (`app_tempo_oferta_seg`) começa quando o app vê a oferta;
  vencido sem aceite, a entrega volta p/ `aguardando` sem
  entregador (histórico `oferta_expirada`).
- `POST aceitar` — `{id}` (reuso; limpa o prazo da oferta). Em
  entrega `aguardando` sem entregador, assume a entrega p/ ele.
- `POST recusar` — `{id, motivo?}`; só oferta não aceita; volta p/
  `aguardando` sem entregador, motivo no histórico.
- `POST evento` — `{event_id, entrega_id|id, evento, motivo?,
  latitude?, longitude?, ocorrido_em?}`. Eventos e transições
  (sobre status existente + `etapa_app`):

  | Evento | De | Para |
  |---|---|---|
  | `cheguei_coleta` | atribuída e aceita | `etapa_app=na_coleta` |
  | `coletado` | `na_coleta` | `etapa_app=coletada` |
  | `iniciar` | `coletada` | `status=a_caminho`, `etapa_app=em_rota` |
  | `cheguei_cliente` | `em_rota` | `etapa_app=no_destino` |
  | `nao_consegui` (motivo obrigatório) | `em_rota`/`no_destino` | `status=nao_entregue`, `etapa_app=devolvendo`, tentativas+1 |
  | `devolvido` | `devolvendo` | `etapa_app=devolvida` (sai da fila) |

  Inválida = 409 sem consumir o `event_id`. Repetir o mesmo
  `event_id` (mesma corrida) = 200 `ja_registrado:true` sem
  duplicar; `event_id` de outra corrida = 409. Grava
  lat/lng/hora em `app_entregas_eventos_app` e no histórico da
  entrega. Finalizar continua no `concluir` existente.
- `POST iniciar` / `POST concluir` — reuso integral (concluir:
  código, foto, assinatura, forma/valor recebido, troco).
- `GET ganhos` e `GET valores` — mesmo retorno: `hoje`, `semana`
  (segunda a hoje) e `mes` com `{entregues, ganho, ganho_centavos,
  recebido, recebido_centavos}`, `extrato[]` (últimas 50, ganho por
  entrega), `dinheiro_em_maos(+_centavos)` (dinheiro recebido sem
  acerto), `a_receber(+_centavos, _qtd)` (ganho sem pagamento
  gerado), `repasses[]`/`pagamentos[]` com `total_centavos`,
  `pagos_total(+_centavos)` e `saldo(+_centavos)` =
  a receber − dinheiro em mãos. Ganho = tabela de pagamento do
  entregador ou taxa (regra existente), snapshot quando já há
  pagamento.
- `GET historico?status=&inicio=&fim=&limite=` — filtro por
  status (`entregue|nao_entregue|cancelada|atribuida|a_caminho`) e
  período (AAAA-MM-DD); sem filtro, o comportamento anterior.
- `GET mensagens?canal=central|cliente&entrega_id=&desde_id=` /
  `POST mensagens {canal, entrega_id?, texto}` — chat com a central
  e com o cliente da corrida ativa (cliente fora de corrida ativa
  = 409). GET marca como lidas as mensagens recebidas. Respostas
  rápidas são do app.
- `POST ocorrencia` — `{tipo, texto?, foto_base64?, entrega_id?,
  latitude?, longitude?}`; tipos `cliente_ausente`,
  `endereco_errado`, `acidente`, `moto_quebrada`, `emergencia`,
  `outro`. Foto validada como a dos documentos.
- `POST posicao` — ponto único como antes (só com entrega
  `a_caminho` e rastreio ligado) ou lote offline
  `{posicoes:[{entrega_id, latitude, longitude, precisao_m?,
  velocidade_kmh?, direcao?, bateria_pct?, registrado_em}]}` (máx.
  200, ordenado pelo horário original, até 7 dias; entrega já
  concluída/devolvida aceita o lote dela). Retorno do lote:
  `{aceitos, ignorados, recusados, erros[], intervalo_seg}`.
- `GET/POST perfil` — reuso ampliado (cpf, e-mail, nascimento,
  endereço, situação, online, veículo modelo/cor/ano, Pix).
  `POST pix` — `{chave_pix|chave_pagamento, pix_tipo?, pix_titular?,
  pix_documento?, senha}`; trocar a chave/dados Pix pelo `perfil`
  também exige `senha`/`senha_atual` (403 sem ela).
- `POST excluir_conta` — `{senha}`; com corrida ativa = 409.
  Anonimiza nome/contatos/CPF/e-mail/login/Pix/veículo, apaga
  documentos e fotos de ocorrência, desativa, revoga token e
  registra em log de acesso + auditoria do Painel. Histórico
  financeiro permanece sem dado pessoal.
- `GET baixar_apk` — serve o APK de dentro do pacote do módulo Entregas instalado (`storage/modules/mapos-entregas.zip` → `files/assets/instalador/Painel-Entregador.apk`), com `X-SHA256`; senão 404 curto em JSON. Sem `base`, genérico. Com `?base=<id>` (link da tela Entregas → Entregadores, montado do `base_id` gravado no deploy), o APK sai **identificado com a loja** (1.8.11m): par ID `0x504d4c4a` no APK Signing Block (técnica multi-canal) com JSON `{painel_url, base_id, empresa_nome, desenvolvedor:"Edgar Meireles"}` — só identificação pública, nenhum segredo; assinatura v2/v3 continua válida (par desconhecido não entra no conteúdo assinado). Headers `X-Apk-Personalizado: 1|0`, `X-Apk-Version` e `X-Apk-Version-Code` (versão do manifesto do módulo no pacote). O app lê o par do próprio arquivo na primeira abertura e já entra na loja certa.

## Aprovação do cadastro

Sem tela nova: a rota admin existente
`entregas/entregadores/atualizar` (API de módulos, `pmEntregasAdmin`)
aceita `situacao_cadastro` (`pendente|aprovado|recusado`) e
`motivo_recusa`; a lista de entregadores devolve os dois campos
(junto de cpf/e-mail/online/Pix) p/ a tela do módulo mostrar e
aprovar. Entregador criado pelo admin nasce `aprovado`. Mudança de
situação fica no log de acesso (`cadastro_aprovado` etc.).

## Dados novos (banco da base, `ensureEntregasSchema`)

- Tabelas `app_entregas_documentos`, `app_entregas_mensagens`,
  `app_entregas_ocorrencias`, `app_entregas_eventos_app`
  (`event_id` único), todas com `created_at`/`updated_at`.
- Entregador: `cpf`, `data_nascimento`, `email`, `endereco`,
  `situacao_cadastro` (padrão `aprovado`), `motivo_recusa`,
  `online`, `online_em`, `veiculo_modelo`, `veiculo_cor`,
  `veiculo_ano`, `pix_tipo`, `pix_titular`, `pix_documento`,
  `recuperacao_solicitada_em`, `excluido_em`, `usuario_id`
  (vínculo com usuário do sistema), `codigo_acesso_hash` (só o
  hash; código aparece uma vez ao gerar), `codigo_acesso_gerado_em`.
- Entrega: `oferta_expira_em`, `etapa_app`.

## Limites honestos

- Sem push: oferta/mensagem/cancelamento chegam quando o app
  consulta `fila`/`oferta`/`mensagens` (polling do app).
- Chat: o app envia e lê; responder como central/cliente ainda não
  tem tela/rota admin — linhas com autor `central`/`cliente` em
  `app_entregas_mensagens` aparecem no app.
- Pix da cobrança do cliente continua registro manual no
  `concluir` (sem QR/confirmação automática do servidor).
- Raio de coleta é devolvido na config; o servidor não bloqueia
  `cheguei_coleta` fora do raio (sem posição da loja cadastrada).
- Uma corrida ativa por vez não é forçada além do que já existia
  (fila/viagem podem ter várias atribuídas).

## Rota sugerida, troco e maquininha (contrato p/ o app)

Auth igual às demais rotas `app/*` (token do entregador). Valores em
reais + `*_centavos` onde já é padrão da entrega.

- `GET entregas/app/rota_sugerida` — sugestão pendente do entregador
  (`{sugestao: {...}|null}`; `?data=AAAA-MM-DD` filtra o dia).
  `entregas/app/fila` também traz `rota_sugerida` (pendente ou null).
- `POST entregas/app/rota_sugerida` `{ids:[...], latitude?,
  longitude?, data?}` — gera nova sugestão (vizinho mais próximo da
  posição informada/loja) e devolve `{sugestao, ignoradas, avisos}`.
  `sugestao`: `{id, entregador_id, rota_data, status, origem_tipo
  (posicao|loja|sem_origem), origem{latitude,longitude},
  distancia_total_km, ordem_ids, paradas[] (entrega completa +
  ordem_sugerida/parada_numero/distancia_trecho_km/sem_coordenada),
  sem_coordenada_ids, avisos, criado_em, decidido_em/por}`.
- `POST entregas/app/rota_sugerida/decidir` `{sugestao_id?,
  aceitar: true|false}` (sem id = última pendente) — aceitar grava a
  ordem (`rota_ordem`), recusar mantém a do entregador; repetir a
  mesma decisão devolve `ja_decidida: true`.
- Troco: entrega traz `troco_a_levar(_centavos)`, `troco_para`,
  `troco_status` (`sem_troco|pendente|confirmado`),
  `troco_confirmado_em/valor(_centavos)/por`.
  `POST entregas/app/troco_confirmar` `{id|entrega_id, valor?}`
  confirma (idempotente; valor divergente = 409
  `TROCO_VALOR_DIFERENTE`). Sem confirmar, `app/iniciar` e evento
  `iniciar` respondem 409 `TROCO_PENDENTE` (com `troco_a_levar`);
  reenviar com `troco_confirmado_valor` (ou `troco_confirmado: 1`)
  confirma e inicia num passo.
- Maquininha: `perfil.maquininha_codigo`/`maquininha_empresa`
  (GET/POST `entregas/app/perfil`, editável sem senha) e
  `entregador_maquininha_codigo/empresa` em cada entrega da fila.
- Concluir mínimo: basta **um** dos comprovantes exigidos na config
  (código ou foto ou assinatura nome/desenho); sem nenhum, 422
  `COMPROVANTE_MINIMO` com `comprovante_minimo{exigidos,presentes,
  rotulos}`. `app/config` traz `comprovante_minimo` p/ montar a
  tela. Concluir de novo é idempotente (`ja_entregue`).

## Vale, inserir entrega e nomes do contrato

Rotas públicas (`api/entregador.php?route=...`): `rota_sugerida`
(GET/POST), `rota_aceitar` (POST `{rota_id, paradas:[ids]}`),
`troco_confirmar`, `criar`, `vale` (GET/POST), `vale_aceitar`,
`vale_recusar`, `alertas`, `alerta_responder`.
Campos: entrega traz `troco_levar_centavos`, `maquininha{codigo,
empresa}`, `exige_codigo/foto/assinatura` (basta um dos exigidos);
perfil traz `maquininha{codigo,empresa}`; sugestão traz
`rota{id, aceita, paradas[{ordem, entrega_id, numero, tipo, nome,
endereco, bairro, lat, lng, telefone, status, distancia_km}]}`.
Vale: `POST vale {valor?, texto?}` pede (também `mensagens`
tipo=vale); `GET vale` devolve `saldo_em_maos` + `vales` +
`pendentes`; `POST vale_aceitar {vale_id}` finaliza (lançamento +
`comprovante`), `vale_recusar` devolve o saldo. Fila e ganhos trazem
`saldo_em_maos`, `vales`, `vale_pendente_aceite` e
`a_receber_liquido`. `POST criar {cliente_nome, endereco,
origem_tipo, origem_id, valor_a_receber, troco_para}` insere a
entrega já a caminho e marca a OS/venda no MapOS.

## Pix (receber do cliente)
- `GET app/config` e `GET app/fila` trazem `pix{ativo, provedor,
  provedor_nome, chave, tipo_chave, nome_recebedor,
  copia_cola_disponivel, pronto}` — **sem token** (provedor externo
  fica só no servidor).
- Provedor `chave_manual`: chave da loja funciona já; app mostra a
  chave p/ o cliente pagar. `pagseguro`/`infinitepay`/`outro`:
  preparado nas Integrações Externas, só ativa com conta/token lá —
  app não promete cobrança ativa sem `pronto=true`.

## Privacidade (texto p/ o entregador)

Texto completo e canônico: `docs/POLITICA-DE-PRIVACIDADE.md`
(atualizado 13/12/2026), em linguagem direta. O app mostra a mesma
política numa tela própria (`S_PRIVACIDADE`), acessível no login, no
cadastro (antes de aceitar os termos) e em Perfil — sem depender de
link externo. Se a `config` trouxer `privacidade_url` da loja, a tela
ganha botão p/ a política publicada dela, que vale junto.

Resumo do que o texto promete (e o código cumpre): localização só
com o entregador **online** (o tempo todo online, com ou sem
corrida; offline nada é enviado); Meu bolso só no aparelho e no
backup Google do próprio entregador (nunca vai ao Painel); mensagens
com a central/cliente ficam registradas na loja; pagamento/Pix sem
cartão do cliente, senha de banco ou segredo de provedor no app;
direitos LGPD e contato pela central; exclusão de conta anonimiza o
cadastro e mantém só o financeiro fechado sem dado pessoal.
