# Master Entregas — app do entregador (Android)

APK nativo em **Java** (ambiente de build sem Flutter): Android 8+ (`minSdk 26`, `targetSdk 34`),
Activity única com telas programáticas, botões de 56dp, tema claro limpo (fundo cinza claro,
cartões brancos) e escuro neutro (cinzas fechados) — a cor da marca da rota `config` entra só
como acento discreto (texto/botão principal escurecido p/ contraste ≥ 4,5:1, sem fundo
alaranjado), tema claro/escuro/do celular, barra inferior Início/Entregas/Ganhos/Meu bolso/Perfil,
deslizar para confirmar nas ações críticas, estados carregando/vazio/erro com "Tentar de novo"/sucesso,
textos em pt-BR, ícone de moto de entrega com baú (`gerar-icone.py` gera mipmap + 512) e abertura
animada (moto entrando + nome **Master Entregas**). Versão **3.2.27** (`versionCode 3002027`) — **o APK acompanha a versão do módulo Entregas** (regra do Edgar): `versionName` igual à do módulo e `versionCode` derivado dela no `build.sh`, que sincroniza o manifesto do Android a partir do manifesto do módulo.

APK pronto: dentro do módulo Entregas (`files/assets/instalador/Painel-Entregador.apk` + `.sha256`), para baixar pela tela Entregas → Entregadores na base
como os `.exe` do atualizador. Assinatura **debug** (instalação direta/teste; para a Play Store é
preciso chave de release e AAB).

## Como o entregador usa

1. APK baixado pelo sistema **já vem identificado** (ver abaixo): abre direto no login, mostrando
   a empresa para quem ele entrega e o desenvolvedor. Só o APK genérico pede, na primeira abertura,
   o **endereço do Painel** e o **código da loja (base)** (configuração manual de reserva).
2. Entra pelo **código de acesso** que a loja passou (campo principal; celular/e-mail + senha fica
   como alternativa discreta) ou se cadastra (dados + selfie), envia documentos/veículo (lista vem da `config`),
   aguarda análise, concede permissões explicadas.
3. Fica online (deslizar), recebe corrida com contagem regressiva (polling da `fila` a cada ~10s
   + notificação local), aceita/recusa com motivo. **Sons diferentes por tipo**: nova corrida
   = 3 bipes ascendentes fortes + vibração longa (canal Android “Nova corrida solicitada”);
   mensagem da loja (alerta/chat) = 2 dings suaves + vibração curta (canal “Mensagem da loja”);
   cancelamento/avisos vão p/ “Avisos da central” e vale/pagamento p/ canal próprio
   “Vale e pagamentos”. Sons próprios em `res/raw/som_corrida.wav`
   e `som_mensagem.wav`; em **Perfil → Notificações** dá p/ **ligar/desligar cada tipo**
   (nova corrida, mensagem da loja, vale e pagamentos, avisos da central — ou todas de
   uma vez), salvo no aparelho e valendo na hora (desligado: sem notificação, som nem
   vibração daquele tipo; a tela dentro do app continua mostrando), ouvir os sons e abrir
   as **configurações de notificação do Android** (atalho, com reserva p/ detalhes do app).
   “Rastreamento ativo” não tem interruptor: o Android exige a notificação do serviço
   enquanto online — offline ela para.
4. Coleta → entrega (navegar no Maps/Waze, **WhatsApp/ligar p/ o cliente** com botões
   visíveis na coleta, na entrega e na finalização usando o telefone/WhatsApp da entrega,
   chat) → **finalizar numa tela só**
   (botão grande de 72dp): cobrança pré-preenchida (dinheiro com atalhos de valor e troco
   calculado, **Pix com chave + copia-e-cola + QR na tela** e confirmar recebimento,
   cartão débito/crédito + código, formas extras de provedor vindas do Painel,
   já pago = **NÃO COBRAR**) + comprovação só do exigido (código de 4 dígitos e/ou foto
   e/ou assinatura; sem exigência da loja, um destes basta) → confirmação com resumo →
   resumo do ganho. Se a corrida pede troco, antes de sair da loja o app trava na tela
   **“Saí com o troco de R$ X”** — sem confirmar, não avança p/ coletado/iniciar entrega.
   A **rota sugerida** (Início/Coleta/Entrega) lista as paradas numeradas na ordem,
   com Maps/Waze por parada, rota completa no Maps e botão **Aceitar esta rota**.
5. Histórico com filtro, ganhos/extrato/repasses, chat com respostas rápidas, ocorrência
   (com ligar 190/192), perfil/Pix/tema/navegação/sair/excluir conta.
6. **Vale (adiantamento)**: em Mensagens (ou Ganhos) o entregador pede o vale — o pedido vai
   pelas mensagens (`tipo:"vale_pedido"`, valor/motivo, texto legível). Quando a loja gera o
   vale no Financeiro, o app mostra banner/notificação e a tela do vale p/ **aceitar/recusar**
   p/ finalizar; pago, o **comprovante** fica visível (copiar/enviar/abrir link) e o vale entra
   no Meu bolso (recebido + desconto como "a pagar"), atualizando a receber/a pagar.
7. **Meu bolso** (gerenciador pessoal, também acessível antes do login): ganhos da empresa
   (corrida concluída com valor informado entra sozinha como "a receber", sem duplicar),
   entregas particulares fora da empresa, custos (combustível, conserto/manutenção, documento,
   acessórios, alimentação, desconto do vale, outros), valor a receber/a pagar, sobrou
   hoje/semana/mês, média por entrega, meta do mês, ganho padrão por entrega e gráficos
   animados tocáveis (barras 7 dias ganhos×custos, rosca de custos por categoria, linha do
   saldo acumulado 14 dias). **Combustível**: abastecimentos com odômetro/litros/valor,
   consumo km/litro pelo método tanque-cheio, custo por km, gasto do mês e calculadora rápida.
   Tudo em SQLite local (`pessoal.db`) — **nada é enviado à loja/Painel**, e a tela deixa isso claro.
8. **Backup do Meu bolso**: exportar/importar JSON pelo seletor de arquivos do Android (dá p/
   salvar/abrir direto na pasta do **Google Drive** da conta do entregador), importar juntando
   sem duplicar ou substituindo tudo, enviar cópia e exportar CSV. O backup automático do
   Android na conta Google inclui **só** `pessoal.db` (`res/xml/backup_rules.xml` +
   `data_extraction_rules.xml`; sessão/token e fila fora). **Vincular conta Google** abre a
   janela do Google no navegador (OAuth Authorization Code + PKCE, sem biblioteca externa,
   retorno `br.com.painelmaster.entregador://oauth2redirect`) e salva/restaura direto na pasta
   oculta do app no Drive (`drive.appdata`); tokens só no aparelho, criptografados
   (AndroidKeyStore). Client ID configurável (campo na tela de backup, `google_client_id` na
   `config` do Painel ou `CLIENT_ID_GOOGLE` em `BackupGoogle.java`); sem Client ID o botão
   avisa curto e não abre janela. Exige projeto Google Cloud do Edgar com consentimento +
   OAuth Client ID Android vinculado ao pacote e ao SHA-1 da chave que assina o APK.

Localização: **só com o entregador online, o tempo todo enquanto online** (não só com entrega
a caminho) — serviço em primeiro plano com notificação "Rastreamento ativo", envio a cada 60s
online sem corrida, 15s indo à coleta, 7s em rota. **Offline para de enviar na hora** (serviço
para, posição da fila não sai, mesmo com corrida ativa salva; volta a sincronizar ao ficar
online de novo). Sem internet (mas online), posições/eventos/mensagens/ocorrências entram em
fila SQLite e são reenviados **em ordem**, com faixa "Sem conexão · N itens aguardando envio".
Sessão e corrida ativa ficam salvas: ao reabrir, volta à corrida. Aceitar corrida exige
internet. O app nunca calcula o ganho final nem marca Pix como pago — o servidor é a fonte da
verdade; dinheiro exibido de `*_centavos` quando vem, senão do valor decimal só para exibição.

**Política de privacidade**: tela completa no app (`S_PRIVACIDADE`), acessível no login, no
cadastro (antes de aceitar os termos) e em Perfil — mesmo texto de
`../docs/POLITICA-DE-PRIVACIDADE.md` na parte do entregador: localização só online, Meu bolso
só no aparelho/backup Google dele, mensagens registradas na loja, pagamentos/Pix sem cartão
do cliente/senha de banco/segredo de provedor, o que vai e o que não vai ao Painel, direitos
LGPD/contato e exclusão de conta. Se a `config` trouxer `privacidade_url` da loja, a tela
mostra botão p/ a política publicada dela.

**Sem vínculo com a empresa** (acesso revogado/desvinculado/bloqueado/inativo, ou conta
excluída): o app **continua acessível só para o controle financeiro pessoal** — abre direto no
**Meu bolso**, com barra inferior Meu bolso / ＋ Particular / Vincular empresa, anotação de
**corridas particulares** e custos, combustível, gráficos e backup. As telas da loja somem
(início/online, entregas, ganhos da loja, chat, vale, perfil da loja), a localização para,
sessão/corrida/vale/fila da loja são apagados do aparelho e **os dados do Meu bolso ficam
intactos**. Vale também ao reabrir o app (modo salvo no aparelho) e quando a revogação aparece
no meio do uso (resposta 401, ou 403 de sessão/vínculo — 403 de negócio, ex.: senha do Pix
incorreta, não derruba o vínculo). "Vincular empresa" leva ao login/cadastro; ao entrar de
novo com vínculo válido, o app volta ao normal.

> **FUTURO (registrado, NÃO codado)**: ao ofertar corrida, escolher primeiro o **entregador
> online mais próximo do ponto de retirada/empresa** (usando a localização sincronizada
> enquanto online), com os demais como próximos da fila. Depende de regra no Painel/backend
> (ordenação da oferta) — no app, hoje, a oferta chega como o servidor mandar.

## Contrato com o Painel

**Identidade no APK**: ao baixar, o sistema grava um par extra no APK Signing Block
(ID `0x504d4c4a`) com JSON `{"painel_url","base_id","empresa_nome","desenvolvedor"}` — par extra
não quebra a assinatura v2/v3. O app lê do próprio APK (`ApkIdentidade.java`), aplica
painel/base automaticamente (pula a tela de configurar servidor/loja) e mostra empresa +
desenvolvedor no login. Sem o par (APK genérico), vale a configuração manual. Login pelo código
envia `{"codigo_acesso": "..."}` na rota `login`.

Base configurável; chamadas `{painel}/index.php?api=entregador&route=<rota>&base=<id>`, JSON,
token no corpo e na query. A `fila` traz `disponiveis[]` (entregas/coletas aguardando sem
entregador): aparecem na inicial e em Entregas p/ assumir em um toque (`evento` aceitar);
`atualizacao_app` vem na `config` e no polling da `fila`/`avisos` e o app compara
`versionCode`/versão (inclusive derivando da versão do módulo) com o instalado. Rotas usadas: `config`, `clima` (GET, previsão via servidor/Open-Meteo pelo Painel, aceita `lat`/`lon` do GPS; sem eles usa a última posição do entregador), `cadastro`, `documentos`, `login`, `logout`,
`recuperar`, `perfil` (GET/POST), `status`, `fila`, `recusar`, `evento` (aceitar e mudanças de
status, com `event_id` UUID, `occurred_at`, lat/lng), `concluir` (pagamento + comprovação),
`valores`, `historico`, `mensagens` (GET/POST), `ocorrencia`, `posicao`, `excluir_conta`,
`alertas`/`alerta_responder`, `rota_sugerida` (GET), `rota_aceitar` (POST),
`pagamento_status` (POST, verificar se a cobrança caiu), `vale_responder` e
`confirmar_recebimento` (POST, entregador confirma que vale/repasse caiu).

**Rota sugerida (contrato esperado, cliente tolerante a 404):**
`GET rota_sugerida` → `{ok:true, rota:{id, aceita, paradas:[{ordem, entrega_id, numero,
tipo:"coleta"|"entrega", nome, endereco, bairro, lat, lng, telefone, status,
distancia_km, eta_minutos}]}}` (também aceita `paradas` soltas na raiz/`data` ou embutidas
na corrida/oferta). `POST rota_aceitar` com `{rota_id, paradas:[entrega_id...], acao:"aceitar",
event_id, occurred_at}`. Enquanto o servidor não tiver essas rotas, o app monta a sugestão
no aparelho a partir da corrida ativa (coleta → entrega), o aceite fica salvo no aparelho
(e na fila offline se estiver sem internet) e a tela avisa que a loja ainda não confirma.

**Card do Perfil:** a `config` traz `empresa_logo_url` (logo da loja) e
`loja_latitude`/`loja_longitude`; o card mostra o logo na foto circular bem no centro, fundo
na cor dominante do logo (logo azul = fundo azul; sem logo, cor primária + inicial) e mapa
fixo esmorecido da região da loja por cima dessa cor (tiles OpenStreetMap compostos numa
imagem só, sem toque/zoom/arraste; logo e mapa ficam em cache no aparelho; sem coordenadas
ou offline, fundo de mapa desenhado de reserva).
**Troco a levar:** campo explícito `troco_levar_centavos` (aliases `troco_a_levar_centavos`,
`levar_troco_centavos`, decimais `troco_levar`/`troco_a_levar`/`levar_troco`, na corrida ou
em `pagamento`); sem ele, em dinheiro com `troco_para`, o troco é `troco_para − total`.
**Maquininha no perfil:** `maquininha:{codigo, empresa}` (aliases `codigo_maquininha`/
`maquininha_codigo`/`pos_codigo`/`serial` e `empresa_maquininha`/`maquininha_empresa`/
`adquirente`) em `perfil`/`config` — exibido no Perfil e na cobrança em cartão; sem o campo,
mostra “não informada pela loja”. **Comprovação exigida:** `exige_codigo`/`exige_foto`/
`exige_assinatura` (ou `comprovacao_tipo` contendo codigo/foto/assinatura) na corrida/config;
sem exigência, código OU foto OU assinatura. **Mensagem não lida:** `mensagens_nao_lidas`
na resposta da `fila` dispara a notificação de mensagem.
**Pagamento — Pix e provedor genérico (contrato esperado, cliente tolerante):**
o APK não conhece empresa nenhuma e **não guarda segredo/token de provedor**; quem cria a
cobrança com a conta da loja é o Painel, que manda só o que precisa ser mostrado. Opção em
`corrida.pagamento.opcoes[]` (aliases: `opcoes_pagamento`/`provedores_pagamento`/`provedores`/
`formas_pagamento` na corrida, no `pagamento` ou na `config`; objeto único em
`pagamento.provedor`):
`{id, nome, tipo:"pix"|"link_pagamento"|"cartao"|"boleto"|outro, status:"aguardando"|"pago"|
"confirmado"|"expirado"|"cancelado"|"indisponivel"|"aguardando_configuracao", ativo,
valor_centavos, chave_pix, pix_tipo, titular, cidade, pix_copia_e_cola, qr_code_imagem
(data URI/base64), qr_code_url (https), link_pagamento (https), codigo, instrucoes, expira_em,
transacao_id}`. Na cobrança/finalizar, Pix e cada forma extra viram botão próprio e o cartão
mostra chave (copiar), **QR** (imagem do servidor, ou desenhado no aparelho a partir do
copia-e-cola/link/código — `QrCode.java`, byte/M até 331 bytes), copia-e-cola/código (copiar),
link (abrir/copiar/enviar ao cliente, só https), instruções, validade e status. Se vier a
chave Pix sem copia-e-cola, o app monta o BR Code no aparelho (`PixBrCode.java`) **só com
titular + cidade informados**; sem esses dados, mostra só a chave. Confirmar recebimento:
botão **Verificar se o pagamento caiu** (`POST pagamento_status {entrega_id, provedor_id,
provedor_nome, tipo, transacao_id}` → `{pagamento|provedor|status:"pago"...}`; sem a rota,
consulta a `fila`) + confirmação manual do entregador após conferir, enviada no `concluir`
em `pagamento {forma, provedor_id, provedor_nome, tipo, transacao_id, codigo_pagamento,
confirmado_pelo_entregador, status_informado}`. Pagamento confirmado pelo servidor também
chega pelo polling da `fila` e reflete na tela. **Empresa nova** (PagSeguro, InfinitePay ou
outra) entra só o Painel mandando a opção acima — sem editar o APK; enquanto a loja não
conectar a conta/chave dela no Painel, nenhuma opção de provedor aparece e o app não promete
integração ativa (no Perfil, "Pagamentos da loja" lista o que a `config` mandar, com status).
**Receber da loja:** a chave Pix do entregador (Perfil) aparece em Ganhos/Vale/Perfil com
copiar e, no Perfil, QR/copia-e-cola sem valor quando titular+cidade completos; vale pago e
repasse têm botão **Confirmar que recebi** (`vale_responder {acao:"confirmar_recebimento"}`
/ `confirmar_recebimento {tipo:"repasse", repasse_id}`; sem rota, mensagem estruturada
`vale_recebimento_confirmado`/`repasse_recebimento_confirmado`, com fila offline) e o vale
confirmado marca o lançamento como recebido no Meu bolso.
**Vale (contrato esperado, cliente tolerante):** pedido pelas mensagens —
`POST mensagens {tipo:"vale_pedido", valor_centavos, motivo, texto, event_id}` (se a `config`
trouxer `vale_ativo:true`, o app também chama `POST vale_pedir`). Vale gerado no Financeiro
pode chegar por `valores {vales:[vale]|vale_pendente}`, `fila {vale|vale_pendente|vales}`,
`alertas {tipo:"vale_gerado", vale:{...}}` ou item de `mensagens {tipo:"vale", vale:{...}}`,
com `vale={id, valor_centavos, situacao: solicitado|gerado|aguardando_aceite|aceito|pago|
recusado|cancelado, desconto_centavos, parcelas, forma_pagamento, gerado_em, pago_em, motivo,
comprovante:{codigo, forma, pago_em, texto, url}, saldo_apos_centavos}`. Aceite/recusa:
`POST vale_responder {vale_id, acao:"aceitar"|"recusar", motivo?, event_id}` (reservas
`vale_aceitar`/`vale_recusar` e, sem rota, mensagem `tipo:"vale_resposta"` — nesse caso o app
não finge a finalização, aguarda o vale pago/comprovante voltar pelas vias acima).
Erro esperado: JSON com `message` em pt-BR. A leitura de campos aceita aliases comuns
(ex.: `ganho_centavos`/`ganho`, `loja.nome`/`loja_nome`) para conviver com o backend.

## Build (manual, sem Gradle)

Requer JDK 17 e Android SDK (platform 34, build-tools 34.0.0) — por padrão em
`~/workspace/tools/jdk17` e `~/workspace/tools/android` (ou `JAVA_HOME`/`ANDROID_HOME`):

```bash
./build.sh   # aapt2 compile/link -> javac -> d8 -> zipalign -> apksigner (debug)
```

Gera o APK dentro do módulo Entregas (`files/assets/instalador/`, + `.sha256` + `.json`) e roda
`apksigner verify` e `aapt dump badging`. A chave `debug.keystore` é gerada na primeira vez e fica
nesta pasta (não é chave de publicação).

**Versão única (não perder ao subir p/ o Git):** quem manda é o `"version"` do manifesto do módulo
Entregas (`mapos-module.json`) — APK sempre na mesma numeração do módulo. Nunca editar versão na mão
no Android: o `build.sh` sincroniza `AndroidManifest.xml` e a linha de versão deste README a partir do
manifesto, deriva o `versionCode` e regera `Painel-Entregador.json`/`.sha256` junto do APK, conferindo
o conjunto no fim. Subiu a versão do módulo → rodar `./build.sh` e subir **todos juntos** (manifesto do
módulo, `AndroidManifest.xml`, este README, APK, `.sha256`, `.json`). O Painel informa a atualização ao
app pela versão do manifesto do pacote importado (config + polling da fila/avisos), então metadado
atrasado não esconde a atualização — mas o APK dentro do pacote precisa ser o novo, senão o app baixa
o antigo. Módulo fora do caminho padrão: `MODULO_DIR=/caminho/mapos-entregas ./build.sh`.

## Limites conhecidos (declarados, não simulados)

- **Sem Firebase/FCM**: sem credencial do projeto, nova corrida chega por polling (~10s) com o
  app aberto/online + notificação local. Com o app fechado/forçado a parar, não há push.
- **Sem mapa embutido**: sem chave do Google Maps, navegação abre Maps/Waze por intent.
- **Biometria** (digital/rosto, framework `android.hardware.biometrics`, sem biblioteca):
  substitui digitar a senha ao trocar o Pix/excluir a conta, junto da **senha padrão**
  configurável em Perfil → Segurança (criptografada no aparelho, nunca pedida p/ abrir o
  app; quem entrou por código e não tem senha não fica travado — salva o resto sem o Pix).
  Validar em aparelho real (Android 9+ com digital/rosto cadastrado).
- **Assinatura debug**, sem AAB/Play Store; instalação direta (permitir fontes desconhecidas).
- Fonte do sistema (sem Inter embutida). QR de pagamento: imagem do servidor ou gerado no
  aparelho do copia-e-cola/link/código (até 331 bytes; maior que isso, fica o copia-e-cola
  p/ copiar). BR Code montado da chave só com titular+cidade — conferir no banco na primeira
  cobrança real.
- **Provedor externo depende do Painel**: o APK está pronto p/ mostrar/confirmar qualquer
  opção no contrato acima, mas nenhuma empresa (PagSeguro, InfinitePay etc.) está integrada
  ou ativa pelo app — isso exige a loja conectar a conta dela no Painel e o servidor criar
  a cobrança/status. Sem isso, vale Pix por chave/copia-e-cola, dinheiro e maquininha.
- **Vale depende do backend**: sem as rotas/campos acima, o pedido e a resposta trafegam como
  mensagens estruturadas e o aceite só finaliza quando a loja devolver o vale pago/comprovante.
- **Login Google depende do Client ID do Edgar** (projeto Google Cloud + consentimento +
  Client ID Android pacote/SHA-1, ver acima); sem ele, backup no Drive é pelo seletor de
  arquivos + backup automático do Android. Fluxo OAuth/Drive só dá p/ provar de verdade
  com o Client ID registrado e conta real no aparelho.
- Não testado em celular real neste ambiente — validar login, GPS em segundo plano, câmera,
  notificações, temas, gráficos do Meu bolso e exportar/importar no Drive num aparelho
  Android 8+ antes de distribuir aos entregadores.
