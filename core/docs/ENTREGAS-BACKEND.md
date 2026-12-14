# Entregas e Delivery — backend (rotas `entregas/*`)

Módulo `mapos-entregas` v1.1.0 (Core 1.6.15m) (slug canônico; o Core também aceita
`mapos-entregas-delivery`/`mapos-delivery` na chave, mas o manifesto
deve usar `mapos-entregas`). Entregadores próprios ou externos
(Uber/99/iFood/outro), fila de entregas ou retiradas na loja a
partir de venda/OS/PDV/pedido/compra ou avulsa, viagens agrupando
entregas de origens mistas, rota do dia com links de navegação,
comprovante (código + assinatura + foto), recebimento na entrega,
acerto com o caixa por entregador/dia, taxa por bairro/distância,
WhatsApp (só link pronto), Kanban e relatórios p/ área central.
Dados próprios em `app_entregas_*` (banco da base, só pelo Painel);
cliente, venda/OS e lançamento financeiro pela APIv2 via Painel.
Padrão financeiro: `docs/PADRAO-FINANCEIRO-MODULOS.md`.

A tela chama `index.php?api=modulos&route=entregas/...` com a chave
do módulo e envia **`usuario_id`/`usuario_nome`** da sessão da base
em toda chamada: permissão é reconferida no banco da base
(`pmEntregas` opera; `pmEntregasAdmin` cadastra entregador, fecha
acerto, vê relatórios e regera código; id 1, grupo 1 ou `cSistema`
também passam). Resposta no envelope padrão da API de módulos;
erro amigável com `code` (`VALIDATION`/`FORBIDDEN`/`NOT_FOUND`/
`CONFLICT`) e HTTP 403/404/409/422/502.

## Rotas (API de módulos, chave do módulo Entregas e Delivery)

| Rota | Método | O que faz |
|---|---|---|
| `entregas/config` | GET | Configurações efetivas da central + `usuario{admin,pode_operar}` |
| `entregas/clientes?busca=` | GET | Busca cliente p/ combobox (nome, documento, telefone, endereço) |
| `entregas/entregadores` | GET | Lista (`busca`, `ativo`, `disponibilidade`) + `entregas_hoje_abertas` |
| `entregas/entregadores/criar` | POST | Admin. Nome obrigatório; veículo/placa, telefone/WhatsApp, disponibilidade, `app_navegacao`, `tipo`/`plataforma`/`solicitado_por`/`codigo_corrida` |
| `entregas/entregadores/atualizar` | POST | Admin. Atualização parcial; desativar avisa se há entrega aberta |
| `entregas/entregadores/disponibilidade` | POST | Operação: `disponivel`/`em_rota`/`indisponivel`/`folga` |
| `entregas/entregadores/excluir` | POST | Admin. Só sem entregas/acertos; com histórico, 409 orientando desativar |
| `entregas/criar` | POST | Nova entrega (`uuid` idempotente). Ver corpo abaixo |
| `entregas/listar` | GET | Fila resumida ordenada (status, prioridade, prazo). `status` (lista com vírgula), `entregador_id`, `modalidade`, `viagem_id`, `data`, `busca`, `limite` |
| `entregas/detalhe?id=` | GET | Completo + histórico/auditoria (`foto=1` inclui a foto) |
| `entregas/atualizar` | POST | Edita campos enquanto não entregue/cancelada |
| `entregas/atribuir` | POST | `{id, entregador_id}`; `entregador_id` 0/ausente desatribui p/ fila |
| `entregas/status` | POST | `{id, status, motivo}`: `a_caminho`, `nao_entregue`/`cancelada` (motivo obrigatório), `aguardando` (reabrir), `entregue` = confirmar |
| `entregas/confirmar` | POST | Confirma entrega: código, assinatura, foto, recebimento (abaixo) |
| `entregas/regerar_codigo` | POST | Admin. Novo código; o anterior deixa de valer |
| `entregas/rota?entregador_id=&data=` | GET | Paradas do dia ordenadas + `rota_completa` (links) |
| `entregas/rota/ordenar` | POST | `{entregador_id, data, ids[]}` na ordem desejada |
| `entregas/kanban?data=&entregador_id=` | GET | 6 colunas por status c/ contagem, total a receber e cards resumidos (fila `aguardando` de dias anteriores continua visível) |
| `entregas/taxa/simular` | POST/GET | `{bairro, distancia_km, valor_pedido}` → taxa + origem + detalhe |
| `entregas/whatsapp?id=&tipo=` | GET | Link `wa.me` pronto: `saiu`/`entregue`/`codigo`. **Nunca envia** |
| `entregas/comprovante?id=` | GET | Código, quem recebeu, assinatura, foto (`foto_data_uri`), recebimento |
| `entregas/acerto?entregador_id=&data=` | GET | Prévia do acerto + acertos já fechados do dia |
| `entregas/acerto/fechar` | POST | Admin. `{entregador_id, data, valor_entregue, uuid}` |
| `entregas/acertos` | GET | Lista (`entregador_id`, `inicio`, `fim`, `limite`) c/ itens e financeiro |
| `entregas/acerto/financeiro_gerar` | POST | Admin. (Re)gera lançamentos do acerto sem duplicar |
| `entregas/relatorios?inicio&fim` | GET | Admin. Ver Relatórios |
| `entregas/viagens` | GET | Viagens (`data`, `status`, `entregador_id`, `limite`) c/ entregas resumidas, `entregas_qtd`, `valor_total_receber` |
| `entregas/viagens/criar` | POST | `{nome?, data?, entregador_id?, entrega_ids[], observacoes?}` → 201 `{viagem}` |
| `entregas/viagens/vincular` | POST | `{viagem_id, entrega_ids[], acao: adicionar\|remover}` → `{viagem}` |
| `entregas/viagens/atribuir` | POST | `{viagem_id, entregador_id\|null}`: atribui/desatribui as abertas da viagem |
| `entregas/viagens/status` | POST | `{viagem_id, status: aberta\|concluida\|cancelada}` |
| `entregas/app/posicao` | POST | App (token): posição GPS; só c/ rastreio ligado e entrega `a_caminho` (senão 409 sem gravar) |
| `entregas/mapa` | GET | Operação: entregadores a caminho/posição <30min c/ sinal e entregas ativas |
| `entregas/rota_historico?entregador_id=&data=` | GET | Operação: pontos do dia (máx. ~300) + distância estimada |

## Criar entrega

Corpo: `uuid` (idempotência), `origem_tipo`
(`avulsa`|`venda`|`os`|`pdv`|`pedido`|`compra`), `modalidade`
(`entrega` padrão | `retirada`), `viagem_id` opcional, `origem_id`
(número na base) e/ou
`origem_ref` (referência livre, ex.: venda do PDV ainda sem número),
`cliente_id` **ou** `cliente_nome` (**cliente obrigatório**),
`cliente_telefone`, `endereco` (texto ou objeto
`{rua,numero,complemento,bairro,cidade,cep}`) + campos soltos
`numero/complemento/bairro/cidade/cep/referencia`, `distancia_km`,
`valor_a_receber` (total a cobrar do cliente), `taxa_entrega`
(omitida = calculada pela configuração; `0` explícito = sem taxa),
`prioridade` (`baixa`/`normal`/`alta`/`urgente`), `prazo`
(data/hora; omitido usa `prazo_padrao_minutos`), `observacoes`,
`entregador_id` opcional (já nasce `atribuida`).

- Origem venda/OS/PDV com `origem_id`: o Painel lê a origem na
  APIv2 e completa cliente e `valor_a_receber` (total) quando não
  informados; origem inexistente = 404 amigável, sem criar nada.
- Origem `pedido`/`compra` com `origem_id`: o Painel lê
  `app_pedidos`/`app_compras` (tabelas dos módulos) no banco da
  base. Pedido completa `cliente_id` (`clientes_id`) e
  `valor_a_receber` (`valor_liquido`) quando não informados.
  Compra completa `cliente_nome` com `fornecedor_nome` e
  `valor_a_receber` com `valor_total` só se não informado (0
  explícito é respeitado — coleta no fornecedor pode não ter
  cobrança). Inexistente = 404 orientando conferir ou criar
  avulsa; tabela ausente = erro curto (módulo não instalado).
- **Retirada** (`modalidade: retirada`): endereço não obrigatório,
  taxa sempre 0 (`taxa_origem: retirada`), não entra na rota do
  entregador (Kanban mostra com a modalidade), atribuir entregador
  e status `a_caminho` são recusados com mensagem curta, e
  confirmar vale como retirado. `entregas/atualizar` troca a
  modalidade só em `aguardando`/`atribuida`: virar retirada zera a
  taxa, desatribui o entregador, volta p/ `aguardando` e sai da
  viagem; virar entrega exige endereço (taxa informada ou
  recalculada). WhatsApp tipo `saiu` em retirada usa
  `whatsapp_template_retirada` (tipo `retirada` também aceito).
- **Viagem na criação**: `viagem_id` vincula na hora (viagem precisa
  estar `aberta`; retirada + viagem = erro). Se a viagem tem
  entregador e nenhum foi informado, já nasce atribuída a ele.
- `cliente_id`: completa nome/telefone/endereço do cadastro;
  cliente inexistente = 422. Falha temporária da base vira aviso
  amarelo, não silêncio.
- Gera `codigo` (`ENT-000001`) e `codigo_confirmacao` de 4–6 dígitos
  (config `codigo_confirmacao_digitos`), devolvido no detalhe p/ a
  tela/WhatsApp informarem ao cliente.
- Status: `aguardando` → `atribuida` → `a_caminho` → `entregue`;
  `nao_entregue` (motivo obrigatório, pode reatribuir/retentar) e
  `cancelada` (motivo obrigatório). `entregue`/`cancelada` são
  finais. Toda transição entra em `app_entregas_historico` com
  usuário e hora. Ao sair (`a_caminho`) o entregador vira `em_rota`
  e a resposta traz o link de WhatsApp "saiu para entrega".

## Viagens

`app_entregas_viagens` (`codigo` `VIA-000001`, `nome`, `data`,
entregador, `status` `aberta`/`concluida`/`cancelada`,
observações, quem criou). A entrega carrega `viagem_id`,
`viagem_codigo` e `viagem_ordem` (ordem dentro da viagem) em
lista/detalhe/Kanban/rota/comprovante.

- Criar com `entrega_ids` (pode ser vazio e vincular depois):
  valida que existem, não estão entregues/canceladas e não são
  retirada (erro lista os códigos). Com entregador, atribui todas
  (`atribuida`, `rota_ordem` sequencial) com um histórico por
  entrega.
- `vincular` adicionar: mesma validação, viagem precisa estar
  aberta, ordem entra no fim e, se a viagem tem entregador,
  atribui. Remover: limpa `viagem_id`/`viagem_ordem` e mantém o
  entregador.
- `atribuir`: troca/remove o entregador da viagem e de todas as
  entregas abertas dela (histórico em cada uma).
- `status`: concluir só se todas entregues/canceladas (senão 409
  curto); cancelar desvincula as abertas (entregues mantêm o
  vínculo p/ histórico); reabrir volta p/ `aberta`.

## Entregador externo (Uber/99/iFood/outro)

Cadastro ganha `tipo` (`proprio` padrão | `externo`), `plataforma`
(`uber`/`99`/`ifood`/`outro`, obrigatória no externo),
`solicitado_por` (`loja` padrão | `cliente`) e `codigo_corrida`
(código/link da corrida). Nome continua obrigatório. Lista aceita
filtro `tipo`/`plataforma`; a entrega expõe
`entregador_tipo`/`entregador_plataforma`/
`entregador_solicitado_por`.

Acerto: externo solicitado pelo **cliente** não entra no acerto
com o caixa (o dinheiro não passa pela loja) — prévia e
fechamento recusam com mensagem curta e os valores a acertar dos
relatórios o excluem. Externo solicitado pela **loja** acerta
normalmente (recebimento em dinheiro precisa acertar).

## Rota do dia e navegação (server-side)

Paradas = entregas (modalidade `entrega`; retirada fica fora) do
entregador na `rota_data` (data do prazo),
ordenáveis por `rota/ordenar` (`rota_ordem`). Cada parada traz
`navegacao{google,waze,apple,app_preferido,preferido}` e a rota
completa traz os mesmos links p/ as paradas pendentes, conforme o
`app_navegacao` do entregador (`google`/`waze`/`apple`/`outro`;
`outro` cai p/ Google no `preferido`):

- Google: `google.com/maps/dir/?api=1` com `origin` =
  `endereco_loja` (config), `waypoints` intermediários e
  `destination` final.
- Apple: `maps.apple.com/?daddr=A+to:B+to:C`.
- Waze não monta rota com várias paradas: `rota_completa.waze`
  abre a **primeira** parada e vem com aviso; use o link de cada
  parada ou Google/Apple p/ a rota completa.

## Rota sugerida, troco a levar e maquininha

- **Rota sugerida** (vizinho mais próximo): `POST entregas/rota/sugerir`
  `{entregador_id, data?, ids:[...], latitude?, longitude?}` gera a
  ordem das paradas selecionadas a partir da posição informada >
  posição do entregador (em rota/fresca) > loja (`endereco_loja`
  geocodificado, com cache) > última posição > 1ª parada. Parada sem
  coordenada fica no fim, na ordem atual, com aviso em `avisos`/
  `sem_coordenada_ids`. A sugestão fica **pendente**
  (`app_entregas_rota_sugestoes` + `rota_sugerida_ordem` em cada
  entrega; nova sugestão substitui a pendente do dia) até
  `POST entregas/rota/sugestao/decidir` `{sugestao_id, entregador_id?,
  aceitar}` — aceitar grava `rota_ordem`, recusar mantém a ordem do
  entregador; repetir a mesma decisão é idempotente
  (`ja_decidida`). `GET entregas/rota/sugestao?entregador_id=&data=`
  e `entregas/rota` (campo `sugestao`) devolvem a pendente com
  paradas numeradas (`ordem_sugerida`/`parada_numero`,
  `distancia_trecho_km`, `distancia_total_km`, `origem_tipo`).
  `entregas/mapa` numera as paradas (`parada_numero`: sugestão
  pendente manda) p/ o mapa ao vivo.
- **Troco a levar**: `criar`/`atualizar` aceitam `troco_para` (nota
  do cliente) e/ou `troco_a_levar` direto
  (`troco_a_levar = troco_para − valor_a_receber`). A entrega expõe
  `troco_a_levar(_centavos)`, `troco_status`
  (`sem_troco|pendente|confirmado`), `troco_confirmado_em/valor/
  por`. Com troco pendente, marcar saiu é **bloqueado** (409
  `TROCO_PENDENTE`) em `entregas/status` a_caminho,
  `entregas/app/iniciar` e evento `iniciar` — a menos que o corpo
  traga `troco_confirmado=1`/`troco_confirmado_valor` (confirma e
  sai num passo). Confirmação avulsa: `POST entregas/troco/confirmar`
  (loja) e `POST entregas/app/troco_confirmar` (entregador),
  idempotente, valor divergente = 409 `TROCO_VALOR_DIFERENTE`.
  Mudar o valor do troco reabre a confirmação.
- **Maquininha**: cadastro do entregador ganha `maquininha_codigo` e
  `maquininha_empresa` (criar/atualizar, lista, mapa, perfil do app
  editável e `entregador_maquininha_*` na entrega).

## Vale do entregador (saldo em mãos), próxima da fila e origem

- **Saldo em mãos** = dinheiro recebido das entregas sem acerto +
  troco confirmado com ele − vales gerados/aceitos. Aparece em
  `pagamento/listar` (`saldo_em_maos{disponivel, vale_maximo,
  liquido_a_pagar_dinheiro, sobra_em_maos}`, `vales[]`), na fila e
  nos ganhos do app.
- **Mensagens da loja** (`entregas/mensagens` GET lista/conversa,
  `.../contador`, `.../responder`, `.../lida`; pmEntregas): canal
  central tipo mensagem/vale (alerta e chat com cliente fora).
  Não lida = do entregador com `lida_em` nulo; contador soma vale
  `solicitado` mesmo com a mensagem lida, sem duplicar. Responder
  marca as dele como lidas; abrir a conversa não marca.
- **Vale**: entregador pede pelas mensagens (`app/mensagens`
  tipo=vale ou `POST entregas/app/vale {valor?, texto?}` →
  `solicitado` + mensagem central); Financeiro gera
  (`POST entregas/pagamento/vale_gerar {vale_id}` ou
  `{entregador_id, valor}` total/parcial, alocado FIFO por entrega;
  alias `faturamento/entregadores/vale_gerar`, lista
  `.../vales`, cancelar `.../vale_cancelar`); entregador aceita/
  recusa no app (`app/vale_aceitar|vale_recusar`, idempotente).
  Aceite finaliza: lançamento despesa paga (Dinheiro) + comprovante
  (`vale.comprovante`) no app/Financeiro. Vale aceito abate do
  pagamento (`vale_abatido`, `liquido_dinheiro`; lançamento só do
  líquido) e do esperado no acerto (`vales_total`) — sem duplicar.
  `pagamento/gerar {usar_saldo_em_maos:1}` gera o vale do saldo
  (aguarda aceite) e não trava na conferência.
- **Próxima da fila**: cliente só é avisado quando a entrega dele é
  a próxima (ordem da rota) e já saiu — uma vez
  (`cliente_avisado_proxima_em/status`). Envio automático pelo
  WhatsApp oficial das Integrações Externas se ligado
  (`aviso_proxima_ativo`, `whatsapp_template_proxima`); senão fica
  pendente + link manual. Rastreio público só mostra posição ao
  vivo da próxima (`proxima_da_fila`).
- **Saiu na origem**: ao sair p/ entrega (loja, app iniciar/evento
  ou entrega inserida pelo entregador `POST entregas/app/criar`,
  que nasce a caminho), OS/venda vinculada é marcada
  "Saiu para entrega" no MapOS (`marcar_saiu_origem`,
  `os_status_saiu`/`venda_status_saiu`; faturada/cancelada não muda;
  status da OS criado se não existir, com histórico).

## Comprovante e recebimento

`entregas/confirmar`: `{id, codigo, recebido_por, assinatura_nome,
foto_base64, forma_recebimento, valor_recebido, troco_para}`.

- Código: se informado, precisa conferir (errado = 422 + tentativa
  registrada). **Comprovante mínimo**: basta **um** dos exigidos na
  config (`exigir_codigo_confirmacao`/`exigir_foto`/
  `exigir_assinatura`) — código **ou** foto **ou** assinatura
  (nome/desenho); nenhum exigido = conclui sem comprovante. Sem
  nenhum dos exigidos: 422 `COMPROVANTE_MINIMO` listando as opções.
  Vale p/ `entregas/confirmar` e `entregas/app/concluir` (foto/
  código já gravados contam e não são apagados ao concluir sem
  reenviar).
- Foto: base64 (com ou sem `data:`), JPEG/PNG/WebP conferidos pelos
  bytes, até `foto_max_kb` (padrão 800 KB), guardada em
  `app_entregas_entregas.foto_base64` com mime/bytes/hash — lista e
  Kanban nunca carregam a foto; só `detalhe?foto=1`/`comprovante`.
- Forma: `dinheiro`/`pix`/`cartao`/`crediario`/`sem_cobranca`
  (omitida: dinheiro se há valor a receber, senão sem cobrança).
  `valor_recebido` é o **líquido que fica**; `troco_para` é a nota
  entregue pelo cliente (`troco = troco_para − valor_a_receber`).
  Dinheiro recebido acima do devido sem `troco_para` é tratado como
  nota maior: excedente vira troco com aviso. Recebido menor que o
  devido confirma com aviso de diferença (nunca silêncio).
- Confirmar de novo devolve `ja_entregue: true` sem duplicar
  recebimento. Resposta traz link WhatsApp "entregue".
- Crediário: sai do acerto em dinheiro. Uso no módulo Crediário do
  Cliente só é lançado se `crediario_registrar_uso` estiver ligado
  **e** o módulo estiver ativo na base (idempotente,
  uuid `entrega-uso-<id>`); desligado por padrão p/ não duplicar
  venda/OS já faturada — a resposta avisa.

## Acerto com o caixa

Prévia/fechamento por entregador + data (data de `entregue_em`),
só entregas `entregue` ainda sem acerto:

- `esperado_dinheiro` = soma do recebido em **dinheiro** (é o que o
  entregador tem em mãos); Pix/cartão/crediário vão direto p/ a loja
  e aparecem em `por_forma`/`esperado_total`, fora do esperado.
- Fechar (admin) informa `valor_entregue` (dinheiro entregue ao
  caixa): `diferenca = valor_entregue − esperado_dinheiro`,
  snapshot dos itens em `app_entregas_acertos_itens`, entregas
  marcadas com `acerto_id`, auditoria por entrega. `uuid`
  idempotente; entregas posteriores no mesmo dia formam um novo
  acerto. Sem entrega pendente = 409 amigável.
- Financeiro (config `gerar_lancamento_acerto`, padrão ligado;
  desligado avisa e marca `financeiro_status: desligado`):
  **taxas do acerto** viram lançamento `receita` já pago
  (`forma_lancamento_taxa`) e **diferença negativa** (faltou) vira
  conta a receber do entregador vencendo em
  `diferenca_vencimento_dias`. Sobra não gera lançamento automático
  (fica registrada c/ aviso). Espelho em `app_entregas_financeiro`
  (`UNIQUE acerto_id+tipo_lancamento`): repetir/fechar de novo/
  `financeiro_gerar` nunca duplica; falha parcial fica `pendente`
  e é retomável. Descrição amigável, rastreio nas observações.
  ⚠️ Se a taxa já entra no total da venda/OS faturada, desligue
  `gerar_lancamento_acerto` p/ não duplicar receita.

## Taxa de entrega

Precedência: grátis acima de `taxa_gratis_acima` (valor do pedido)
→ bairro (`taxas_por_bairro`) → faixa de distância
(`taxas_por_distancia`) → `taxa_padrao`. Formatos aceitos nas
textareas da central: uma linha por item, `Centro=7,50` /
`Jardins: 12,00` (bairro sem acento/caixa na comparação) e
`3=5,00` / `0-5=8,00` (teto em km = taxa; acima da maior faixa vale
a maior), ou JSON (`{"Centro":7.5}`, `{"3":5}`). `taxa_origem`
gravada na entrega: `manual`/`bairro`/`distancia`/`padrao`/
`gratis_acima`.

## WhatsApp

Telefone normalizado p/ `55+DDD+número` (inválido = erro amigável).
Templates da central (`whatsapp_template_saiu`/`_entregue`/`_codigo`/
`_retirada`)
com `{cliente}` `{entrega}` `{codigo}` `{entregador}` `{previsao}`
`{valor}` `{endereco}`. Só gera `https://wa.me/<tel>?text=...`;
o envio é manual, ao tocar no link.

## Relatórios (área central)

`entregas/relatorios` (admin): por status, por modalidade, por
tipo de entregador/plataforma/solicitado por, viagens do período,
por entregador
(entregues, não entregues, recebido, taxas, **tempo médio** de
saída→entrega), tempo médio geral, não entregues com motivo, por
forma de recebimento (c/ troco), por bairro, **valores a acertar**
(dinheiro entregue sem acerto, por entregador), atrasadas abertas e
acertos do período. Manifesto declara em `reports` (abaixo) +
`relatorios_ativos` no `configSchema` (guia itens 14/35/55).

## Rastreamento em tempo real do entregador

Config (central, seção Rastreio no `configSchema` do módulo):
`rastreio_tempo_real` (bool, padrão ligado), `rastreio_intervalo_seg`
(20, 10–120), `rastreio_alerta_seg` (120, 60–900),
`rastreio_historico_dias` (30, 1–365). O backend normaliza/limita
mesmo se a central salvar fora da faixa; sem as chaves no manifesto,
valem os padrões. `entregas/app/fila` devolve
`rastreio{tempo_real, intervalo_seg}` p/ o app saber se/quanto enviar.

- **`POST entregas/app/posicao`** (mesma auth por token do app):
  corpo `latitude`, `longitude`, `precisao_m`, `velocidade_kmh`,
  `direcao`, `bateria_pct`, `registrado_em` opcional (ISO ou epoch;
  relógio do aparelho fora de ±janela razoável cai p/ hora do
  servidor) e `entrega_id` opcional (válida só se dele e
  `a_caminho`; senão usa a primeira `a_caminho` da rota).
  **Só grava** com rastreio ligado **e** entrega ativa `a_caminho`;
  fora disso **409 curto sem gravar** (pausa/fora de serviço não
  rastreia). Coordenada inválida/fora da faixa/(0,0) = 422.
  Precisão/velocidade/direção/bateria inválidas viram `null`/clamp,
  sem recusar o ponto. **Throttle de bateria:** último ponto há
  <10s e moveu <15m responde `{ok, ignorado: true, intervalo_seg,
  entrega_id}` sem gravar. Aceito: grava em
  `app_entregas_posicoes`, atualiza `ultima_lat/lon/posicao_em` do
  entregador (nunca p/ trás) e poda pontos além de
  `rastreio_historico_dias` (DELETE limitado por chamada).
  Resposta `{ok, intervalo_seg, entrega_id, registrado_em}`.
- **`GET entregas/mapa`** (permissão de operação `pmEntregas`):
  entregadores com entrega `a_caminho` ou posição recente (<30min):
  `id, nome, veiculo, placa, latitude, longitude, precisao_m,
  velocidade_kmh, bateria_pct, ultima_posicao_em, idade_seg, sinal`
  (`ok` até `alerta_seg`; `atrasado` até 3×; `sem_sinal` depois ou
  sem posição), `entregas_ativas[]` (`atribuida`+`a_caminho`:
  `id, codigo, cliente_nome, bairro, status, latitude, longitude`
  do destino geocodificado), `alerta` (só `true` com entrega
  `a_caminho` e sinal ≠ `ok`) + `config{rastreio_tempo_real,
  rastreio_intervalo_seg, rastreio_alerta_seg, intervalo_seg,
  alerta_seg}` e `gerado_em`. Rastreio desligado: lista vazia +
  config (a tela mostra o estado, sem posição velha).
- **`GET entregas/rota_historico?entregador_id=&data=YYYY-MM-DD`**
  (operação; data padrão hoje): `pontos[]` do dia resumidos
  (downsample p/ máx. ~300 mantendo primeiro/último; cada ponto
  `latitude, longitude, precisao_m, velocidade_kmh, bateria_pct,
  entrega_id, registrado_em`), `total_pontos`, `distancia_km`
  estimada (soma haversine, salto de GPS com velocidade implícita
  >160 km/h não soma), `inicio`/`fim`. Entregador inexistente 404,
  data inválida 422.
- **Site de rastreio do cliente** (1.8.10m, página do módulo
  Entregas): `files/rastreio/index.php` + `.htaccess` do pacote,
  implantados na raiz da base em `/rastreio/` (padrão `/entregador`
  e `/tv`). Link gerado em `entregas/rastreio/gerar`:
  `{url da base}/rastreio/?t={token}` — antes apontava p/
  `api/modulos.php` do Painel ("página não publicada" na hospedagem
  que não serve `/api/`, e devolvia JSON). Abre sem login, mostra
  andamento/etapas e mapa (OpenStreetMap embutido) com onde está o
  entregador, atualizando a cada 15s; após `entregue`, mostra
  "Entrega finalizada" + contato da loja + botão WhatsApp. A página
  consulta os dados pelo servidor (`?dados=1`, endereço do Painel do
  `pm_mapos-entregas_painel.json`, só a URL; chave nunca lida).
  Link antigo aberto no navegador (`Accept: text/html` sem
  `formato=json`) redireciona 302 p/ a página na base.
- **Rastreio público** (`entregasRastreioPublico`, link do cliente):
  `posicao{latitude, longitude}` **arredondadas a 3 casas**
  (~100m) + `atualizado_em`/`idade_seg`, só se `a_caminho`,
  rastreio ligado e posição <5min; `distancia_restante_km` (linha
  reta) se o destino está geocodificado; `andamento` texto curto
  sempre (ex.: "Entregador a caminho, a cerca de 1,9 km.",
  "Entregador chegando."). Fora dessas condições as chaves
  `posicao`/`distancia_restante_km` são omitidas. **Nunca**
  telefone, placa ou nome completo (só primeiro nome, como antes). Inclui `loja{nome,telefone,email,endereco,whatsapp_link}` (emitente da base, dado público da empresa) p/ a tela de entrega finalizada.
- Schema: `app_entregas_posicoes` (`entregador_id`, `entrega_id`
  null, `latitude`, `longitude`, `precisao_m`, `velocidade_kmh`,
  `direcao`, `bateria_pct` null, `registrado_em`, `created_at`;
  índices por entregador+data, entrega+data e data p/ poda) +
  `ultima_lat/ultima_lon/ultima_posicao_em` em entregadores
  (CREATE novo + `ALTER` em bases existentes, no
  `ensureEntregasSchema`). Lista de entregadores expõe `ultima_*`.

## Tabelas (banco da base, prefixo da base)

`app_entregas_entregadores`, `app_entregas_entregas` (entrega +
comprovante/foto + recebimento), `app_entregas_viagens`,
`app_entregas_historico`,
`app_entregas_acertos`, `app_entregas_acertos_itens`,
`app_entregas_financeiro` (espelho de lançamentos),
`app_entregas_posicoes` (rastreio GPS). Criadas sob
demanda (`ensureEntregasSchema`), sem SQL em tabela nativa.

## Manifesto esperado (`mapos-module.json`)

- `slug: "mapos-entregas"`, `name: "Entregas e Delivery"`,
  `version: "1.1.0"`, `minPhpVersion: "8.5.0"`,
  `minPanelVersion: "1.6.15"`, `author:
  "Edgar Meireles"`, rota sem prefixo (ex.: `entregas`, conferir
  colisão com controller nativo — guia item 27), ícone Lucide
  (ex.: `truck`/`bike`/`package`).
- `permissions`: `pmEntregas` (operação; perfis
  admin/vendedor/caixa/tecnico) e `pmEntregasAdmin`
  (administração/acerto/relatórios; perfil admin), sempre
  `['pmEntregas','cSistema']`/`['pmEntregasAdmin','cSistema']` no
  `php_config`.
- `reports`: `[{"id":"entregas","titulo":"Entregas e Delivery",
  "descricao":"Por entregador, tempo médio, não entregues e valores
  a acertar","rota":"entregas/relatorios","fonte":
  "entregas/relatorios"}]` (rota da tela conforme o frontend).
- `ajuda:{objetivo,secoes[]}` (guia item 64) e rodapé padrão.
- `configSchema` (chave/tipo/padrão/seção — padrões = backend):

| Chave | Tipo | Padrão | Seção |
|---|---|---|---|
| `codigo_confirmacao_digitos` | number (4–6) | 4 | Comprovante |
| `exigir_codigo_confirmacao` | boolean | false | Comprovante |
| `exigir_assinatura` | boolean | false | Comprovante |
| `exigir_foto` | boolean | false | Comprovante |
| `foto_max_kb` | number | 800 | Comprovante |
| `taxa_padrao` | number | 0 | Taxas |
| `taxas_por_bairro` | textarea | "" | Taxas |
| `taxas_por_distancia` | textarea | "" | Taxas |
| `taxa_gratis_acima` | number | 0 | Taxas |
| `prazo_padrao_minutos` | number | 60 | Operação |
| `limite_lista` | number | 50 | Operação |
| `endereco_loja` | text | "" | Operação |
| `app_navegacao_padrao` | select google/waze/apple/outro | google | Operação |
| `whatsapp_template_saiu` | textarea | ver backend | WhatsApp |
| `whatsapp_template_entregue` | textarea | ver backend | WhatsApp |
| `whatsapp_template_codigo` | textarea | ver backend | WhatsApp |
| `whatsapp_template_retirada` | textarea | ver backend | WhatsApp |
| `gerar_lancamento_acerto` | boolean | true | Financeiro |
| `forma_lancamento_taxa` | select (formas da base) | Dinheiro | Financeiro |
| `diferenca_vencimento_dias` | number | 7 | Financeiro |
| `crediario_registrar_uso` | boolean | false | Financeiro |
| `relatorios_ativos` | boolean | true | Relatórios |
| `rastreio_tempo_real` | boolean | true | Rastreio |
| `rastreio_intervalo_seg` | number (10–120) | 20 | Rastreio |
| `rastreio_alerta_seg` | number (60–900) | 120 | Rastreio |
| `rastreio_historico_dias` | number | 30 | Rastreio |

## Prova (ambiente de teste, MapOS real)

Harness contra o ambiente (`~/workspace/ambiente-teste`, MariaDB +
MapOS 8081, Painel sincronizado): **31/31 OK** — config da central
(taxa/código 6 dígitos), entregador, taxa bairro>distância>padrão,
cliente real via APIv2, criar completa/idempotente, origem 404,
cliente obrigatório, PDV por `origem_ref`, rota c/ links
Google/Waze/Apple + ordenar, Kanban, a caminho + WhatsApp, código
errado/exigido, confirmar c/ foto+troco, idempotência, comprovante,
Pix, prévia/fechar acerto (esperado só dinheiro, diferença −5,
lançamentos taxa+diferença sem duplicar), motivo obrigatório,
relatórios, 403 sem permissão/slug errado e dispatch interno.
Dados de teste ficaram no ambiente (marker `TESTE-ENT-*`,
entregador/entregas/acerto nº 1, cliente nº 35); módulo temporário
de config removido do catálogo de teste ao fim. Sem confirmação no
servidor do Edgar; frontend/manifesto são de outra frente.

## Prova v1.1.0 (Core 1.6.15m, ambiente de teste)

Core sincronizado p/ a cópia de teste e harness HTTP real contra a
API de módulos (chave do módulo implantado, `apiVersion: 1.6.15`):
**32/32 OK** — config c/ template de retirada, retirada sem
endereço c/ taxa 0 forçada, atribuir/`a_caminho` recusados,
WhatsApp de retirada, confirmar retirada, origem pedido
(cliente/valor completados) e compra (fornecedor, valor 0
explícito respeitado), pedido inexistente 404, retirada recusada
em viagem listando o código, viagem mista pedido+compra+avulsa
(`VIA-000002`, total a receber), atribuir pela viagem, detalhe c/
`viagem_codigo`/`viagem_ordem`, concluir c/ abertas 409,
remover/readicionar (entregador mantido), criar c/ `viagem_id`
herdando entregador, filtros `modalidade`/`viagem_id`, rota sem
retirada, Kanban c/ retirada, externo Uber solicitado pelo
cliente (sem plataforma recusado), prévia e fechamento de acerto
recusados p/ externo/cliente, concluir viagem, troca de
modalidade em atualizar e relatórios c/ quebras novas. Extras:
externo solicitado pela loja acerta normalmente (prévia 200),
cancelar viagem desvincula abertas e as colunas novas entraram
via `ALTER` nas tabelas já existentes da base de teste. Dados de
teste ficaram no ambiente (marker `TESTE-ENT11-*`). Sem
confirmação no servidor do Edgar; frontend/manifesto são de outra
frente.

## v1.2.0 (Core 1.6.19m) — botão moto, troca, pagamento, app

- **Origem troca**: `origem_tipo=troca` lê `app_pedidos` com `tipo`
  começando em `troca` (senão 409 orientando origem pedido).
  `GET entregas/origem?tipo=&id=` pré-preenche cliente, telefone,
  endereço, `itens_resumo`, valor a receber, taxa sugerida e entregas
  já existentes da origem. `POST entregas/vincular_origem` vincula
  depois uma avulsa (histórico). Coluna nova `itens_resumo`.
- **Botão moto**: patches no manifesto do módulo (OS, venda, detalhe
  do pedido) injetam `asset_js_contexto`; criação segue pelo
  controller do módulo → Painel. Botões originais intactos.
- **Pagamento de entregadores** (só admin): tabela
  `app_entregas_tarifas` (modalidade/bairro/distância/urgência; regra
  mais específica vence e **substitui** a taxa do cliente, nunca
  soma; sem regra reaproveita `taxa_entrega`; retirada sem regra = 0).
  `pagamento/listar` (entregues por entregador/período, a pagar ×
  pagos; externo pedido pelo cliente fora dos totais),
  `pagamento/gerar` idempotente por `uuid` com snapshot em
  `app_entregas_pagamentos_itens` (`UNIQUE(entrega_id)`), conta a
  pagar `despesa` com observações (entregador, período, quantidade,
  unitários, total, códigos), `pagamento/financeiro_gerar` retomável
  e `entregas/pagamentos` com status sincronizado da base. Configs:
  `pagamento_forma_padrao`, `pagamento_vencimento_dias`,
  `app_token_dias`.
- **App do entregador** `/entregador/` (PWA identidade própria):
  acesso definido pelo admin (`entregas/acesso/*`; senha com
  `password_hash`, token só como SHA-256, revogável, bloqueio após
  10 falhas/15 min, auditoria `app_entregas_acesso_log`). Rotas
  `entregas/app/*` exigem o token (exceto login) e isolam por
  entregador: fila do dia, rota Maps/Waze/Apple, aceitar/iniciar/
  concluir (código/foto/valor), valores a receber/pagos, perfil e
  histórico só dele; entrega de outro retorna 404.
  **404 do app (corrigido 2026-12-12):** a pasta é `/entregador`,
  mas o controller era só `Entregador_app`; sem rewrite na pasta
  (mod_rewrite/AllowOverride/nginx) ou sem a pasta gravada,
  `/entregador/ajax_*` caía no roteador da base procurando um
  controller `Entregador` inexistente = 404 da base. Correção:
  controller curto `Entregador` (herda `Entregador_app`, padrão
  `Tv`) no pacote e garantido pelo Core no deploy do Entregas
  (`installEntregadorAppNaBase`, com backup, só grava o que
  falta: controller curto + pasta `entregador/`), valendo mesmo
  p/ pacote antigo já implantado. Rota `ajax_*` inexistente do
  app responde JSON 404 curto e claro, nunca a página crua.
- Relatórios: `pagamentos_entregadores` e `a_pagar_entregadores`.
- Prova local 2026-12-11: harness backend 42/44 + 2 reconfirmações
  (relatórios após correção de inserção; 403 sem permissão) =
  44/44 funcionais; telas e `/entregador/` HTTP 200 no ambiente.
  Instalação PWA, câmera e GPS só no aparelho do Edgar.

## Prova rastreamento em tempo real (ambiente de teste)

Core sincronizado p/ a cópia de teste (`lib/entregas.php`) e harness
HTTP real contra a API de módulos (chave temporária removida ao fim;
marker `TESTE-RASTREIO-069145`, entregador 17, entrega 39):
**26/26 OK** — padrões de config, posição sem `a_caminho` 409 sem
gravar, aceite `{ok, intervalo_seg, entrega_id}`, throttle
<10s/<15m ignorado (histórico ficou com 1 ponto), coordenada
inválida 422, token inválido 403, mapa `ok`/bateria/entrega
ativa/config e 403 sem permissão, `rota_historico` (1 ponto,
data inválida 422, entregador inexistente 404), link público com
posição a 3 casas + andamento sem placa/nome completo/telefone,
poda do ponto de 40 dias (histórico 30), `distancia_restante_km`
1,89 com destino geocodificado via SQL do ambiente, sinal
`atrasado` (200s) e `sem_sinal` (1000s) com `alerta`, 409 ao sair
de `a_caminho`, público sem posição fora de `a_caminho` e migração
(`app_entregas_posicoes` + `ultima_*` nas tabelas existentes).
Extra **3/3**: com schema+valor injetados só no ambiente
(restaurados depois), config desligada + intervalo 999 clampado
p/ 120, posição 409 mesmo `a_caminho` e mapa vazio com config.
Unitário `tests/entregas-rastreio.php` (config/sinal/throttle/
downsample/andamento/rotas) ligado na suíte (`tests/run.php` [11];
snapshot regravado só com os helpers novos). Limites: GPS/bateria
reais só no aparelho do Edgar; a chave de config só é editável na
central quando o módulo declarar as 4 chaves no `configSchema`
(frente do módulo — sem elas valem os padrões do backend). A suíte
completa aponta 1 falha fora do Core: `ajax_mapa`/
`ajax_rota_historico` do módulo ainda sem entrada no snippet de
permissões do manifesto (frente do módulo). Sem confirmação no
servidor do Edgar.

## APK do entregador (Core 1.8.3m)

Endpoint público `index.php?api=entregador&route=<rota>&base=<id>`
sem chave de módulo, despachando p/ `entregas/app/*` (reuso de
login/fila/aceitar/iniciar/concluir/valores/perfil/histórico/
posição + config/cadastro/documentos/recuperar/status/oferta/
recusar/evento/ganhos/mensagens/ocorrência/pix/excluir_conta/
baixar_apk). Contrato, correspondência e limites:
`docs/APP-ENTREGADOR.md`.

## 1.8.11m — APK da loja, código de acesso, pagamento no Financeiro

- **APK identificado**: `baixar_apk?base=<id>` injeta no APK
  Signing Block o par `0x504d4c4a` com `{painel_url, base_id,
  empresa_nome, desenvolvedor}` (multi-canal; assinatura v2/v3
  intacta; sem segredo). A tela de Entregadores monta o link do
  `base_id`/`empresa_nome` gravados no deploy
  (`pm_<slug>_painel.json`). Contrato: `docs/APP-ENTREGADOR.md`.
- **Código de acesso do entregador** (admin): rotas
  `entregas/acesso/codigo` (gera/regenera; código só na resposta,
  hash no banco, regenerar revoga token),
  `entregas/acesso/vincular_usuario` e `entregas/usuarios`
  (usuários ativos p/ select). Corpo usa `usuario_vinculo_id`
  (`usuario_id` é o usuário da sessão). `acesso/definir` também
  aceita o vínculo. Login do app aceita `{codigo_acesso}` e mantém
  login+senha de reserva; usuário vinculado desativado bloqueia
  login e revoga token nas rotas do app. `app/config` devolve
  `empresa_nome` e `desenvolvedor`.
- **Pagamento/conferência no Financeiro**: as telas de Pagamentos
  e Acerto saíram do módulo Entregas; ficam em Faturamento →
  Entregadores, delegando às mesmas rotas `entregas/pagamento/*` e
  `entregas/acerto*` (permissão `pmFaturamentoFinanceiro` equivale
  a admin nessas rotas; delegação em `faturamento/entregadores/*`
  exige Entregas ativo). Regra da tabela ganha `tipo_calculo`
  (`fixo`|`por_km`|`percentual` do cobrado), `valor_minimo` (piso)
  e `entregador_id` (regra do entregador vence a geral); item do
  pagamento guarda snapshot (`tipo_calculo`, `base_calculo`,
  `valor_unitario`). Gerar tem trava por entregador + `uuid` +
  `pagamento_id` (nunca paga a mesma entrega duas vezes).
- **Conferência do recebido** (config
  `conferencia_recebido_ativa`, padrão ligada): gerar pagamento com
  dinheiro recebido e sem acerto no período responde 409
  `CONFERENCIA_PENDENTE` (confirmar com
  `confirmar_sem_conferencia:true`); desligada, o acerto fecha sem
  `valor_entregue`, marcado `conferido=0`.
