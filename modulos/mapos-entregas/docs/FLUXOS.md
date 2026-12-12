# Entregas e Delivery — fluxos e contrato com o Painel

A tela (controller `Entregas`, view única com abas) é só apresentação.
Toda ação chama o Painel server-side com a chave do módulo
(`application/cache/pm_mapos-entregas_painel.json` →
`index.php?api=modulos&route=entregas/...`), sempre com
`usuario_id`, `usuario_nome` e `usuario_admin` da sessão da base
(GET na query, POST no corpo JSON). Resposta no padrão dos módulos:
`{ok, apiVersion, data}` ou `{ok:false, error:{message}}`;
`data.avisos[]` (opcional) é exibido em amarelo junto da confirmação.
Contrato do backend: `docs/ENTREGAS-BACKEND.md` do Core (fonte da
verdade; esta tela foi reconciliada a ele em 2026-12-11).

## Decisões de reconciliação (sem rota nova no Core)

- **`entregas/estado` não existe**: o controller monta o estado
  inicial de `entregas/config` (config + `usuario{admin,pode_operar}`)
  + `entregas/entregadores`. Menor risco: backend provado intacto.
- **`entregas/buscar_origem` não existe**: a nova entrega pede o
  número da venda/OS/PDV (ou `origem_ref` do PDV) e o próprio
  `entregas/criar` completa cliente e `valor_a_receber` pela APIv2
  (origem inexistente = 404 amigável, sem criar nada). Cliente
  avulso usa a busca real `entregas/clientes`.
- Cancelar é `entregas/status` com `status: cancelada` e motivo
  obrigatório; comprovante é leitura (`GET entregas/comprovante`),
  confirmar é `POST entregas/confirmar`.

## Status da entrega

`aguardando` → `atribuida` → `a_caminho` → `entregue`;
`nao_entregue` e `cancelada` com motivo em texto (obrigatório).
**Modalidade**: `entrega` (fluxo acima) ou `retirada` — sem
endereço, taxa, distância, entregador nem viagem; a tela não
oferece atribuir/"Saiu p/ entrega", confirmar é "Retirado" e o
WhatsApp pede tipo `saiu` (o Painel troca pelo template
`whatsapp_template_retirada`). Arrastar retirada para
Atribuída/A caminho é recusado na tela.
Voltar para `aguardando` (arrastar p/ a primeira coluna ou "Voltar
p/ fila" ao atribuir) limpa a atribuição no backend. `entregue` e
`cancelada` são finais.

## Rotas consumidas (backend `entregas/*` no Core)

| Método | Rota Painel | Query / corpo | Retorno usado pela tela |
|---|---|---|---|
| GET | `entregas/config` | — | `{config{...}, usuario{id, admin, pode_operar}}` (estado inicial) |
| GET | `entregas/kanban` | `data, entregador_id?` | `{data, colunas[{status, rotulo, total, valor_a_receber, cards[]}], config}` — 6 colunas |
| GET | `entregas/listar` | `busca, status, modalidade, viagem_id, entregador_id, data, limite` | `{entregas[], limite, config, usuario}` (sem offset: "Mostrar mais" pede limite maior) |
| GET | `entregas/viagens` | `data?, status?` | `{viagens[{id, codigo, nome, data, entregador_id, entregador_nome, status, observacoes, entregas[{id, codigo, modalidade, origem_tipo, origem_id, cliente_nome, status, viagem_ordem, valor_a_receber}], entregas_qtd, valor_total_receber}]}` (lista enxuta na tela: 10 + "Mostrar mais") |
| POST | `entregas/viagens/criar` | `{nome, data, entregador_id?, entrega_ids[], observacoes}` | `{viagem, avisos?}` |
| POST | `entregas/viagens/vincular` | `{viagem_id, entrega_ids[], acao: adicionar\|remover}` | `{viagem?, avisos?}` |
| POST | `entregas/viagens/atribuir` | `{viagem_id, entregador_id}` | `{viagem?, avisos?}` |
| POST | `entregas/viagens/status` | `{viagem_id, status: concluida\|cancelada\|aberta}` | `{viagem?, avisos?}` |
| GET | `entregas/detalhe` | `id` | `{entrega{..., historico[{evento, detalhe, usuario_nome, created_at}]}, config}` |
| GET | `entregas/comprovante` | `id` | `{comprovante{codigo_confirmacao, recebido_por, foto_data_uri, forma_recebimento, valor_recebido, troco, entregue_em}}` |
| GET | `entregas/entregadores` | — | `{entregadores[{id, nome, telefone, whatsapp, veiculo, placa, disponibilidade, app_navegacao, ativo, entregas_hoje_abertas}], config, usuario}` |
| GET | `entregas/rota` | `entregador_id, data` | `{data, entregador, paradas[], pendentes, rota_completa{google, waze, apple, app_preferido, preferido, paradas, avisos[]}}` |
| GET | `entregas/acerto` | `entregador_id, data` | `{data, entregador, previa{entregas[], entregas_qtd, por_forma{}, esperado_dinheiro, esperado_total, taxas_total}, acertos_fechados[], config}` |
| GET | `entregas/relatorios` | `inicio, fim` (admin) | `{periodo, por_status[], por_entregador[], tempo_medio{}, nao_entregues[], por_forma[], por_bairro[], valores_a_acertar[], atrasadas, acertos{}, config}` |
| GET | `entregas/clientes` | `busca` | `{clientes[{id, nome, documento, telefone, endereco{rua, numero, complemento, bairro, cidade, cep}}]}` |
| GET | `entregas/taxa/simular` | `bairro, distancia_km, valor_pedido` | `{taxa, taxa_origem, detalhe}` (prévia; falha é silenciosa) |
| GET | `entregas/whatsapp` | `id, tipo` (`saiu`/`entregue`/`codigo`) | `{whatsapp{telefone, mensagem, link, tipo}, avisos[]}` — só gera o `wa.me`, nunca envia |
| POST | `entregas/criar` | `{uuid, modalidade (entrega\|retirada), origem_tipo (avulsa\|venda\|os\|pedido\|compra\|pdv), origem_id?, origem_ref?, viagem_id?, cliente_id?, cliente_nome, cliente_telefone, endereco, numero, complemento, bairro, cidade, cep, referencia, distancia_km?, valor_a_receber?, taxa_entrega? (ausente = automática; 0 = sem taxa), prioridade, prazo?, observacoes, entregador_id?}` (retirada omite endereço/taxa/distância/entregador/viagem) | `{entrega{id, codigo, codigo_confirmacao,...}, avisos[]}` |
| POST | `entregas/atualizar` | `{id, modalidade?, ...campos}` | `{entrega}` (rota ligada no controller; edição pela tela fica p/ próxima versão) |
| POST | `entregas/atribuir` | `{id, entregador_id}` (0 desatribui p/ fila) | `{entrega, avisos?}` |
| POST | `entregas/status` | `{id, status, motivo?}` (`a_caminho`/`nao_entregue`/`cancelada`/`aguardando`) | `{entrega, whatsapp?, avisos[]}` |
| POST | `entregas/confirmar` | `{id, codigo, recebido_por, assinatura_nome, foto_base64?, forma_recebimento, valor_recebido?, troco_para?}` | `{entrega{troco,...}, whatsapp, avisos[]}` |
| POST | `entregas/regerar_codigo` | `{id}` (admin) | `{entrega{codigo_confirmacao}, avisos[]}` |
| POST | `entregas/entregadores/criar` · `/atualizar` | `{id?, tipo (proprio\|externo), plataforma (uber\|99\|ifood\|outro\|''), solicitado_por (loja\|cliente), codigo_corrida, nome, telefone, whatsapp, veiculo, placa, disponibilidade, app_navegacao, ativo, observacoes}` (admin) | `{entregador, avisos?}` |
| POST | `entregas/entregadores/disponibilidade` | `{id, disponibilidade}` | `{entregador}` |
| POST | `entregas/entregadores/excluir` | `{id}` (admin; com histórico = 409) | `{excluido, mensagem}` |
| POST | `entregas/rota/ordenar` | `{entregador_id, data, ids[]}` (só paradas pendentes, na ordem) | `{ordenadas, ignoradas[], avisos[]}` |
| POST | `entregas/acerto/fechar` | `{uuid, entregador_id, data, valor_entregue, observacoes}` (admin) | `{acerto{codigo, diferenca, financeiro_status, itens[], financeiro[]}, avisos[]}` |
| POST | `entregas/acerto/financeiro_gerar` | `{acerto_id}` (admin) | `{acerto, avisos[]}` |

Objeto entrega (card/lista/parada/detalhe): `id, codigo, modalidade
(entrega/retirada), viagem_id, viagem_codigo, viagem_ordem,
origem_tipo (avulsa/venda/os/pedido/compra/pdv),
origem_id, origem_ref, cliente_id, cliente_nome, cliente_telefone,
endereco, numero, complemento, bairro, cidade, cep, referencia,
endereco_completo, distancia_km, valor_a_receber, taxa_entrega,
taxa_origem, prioridade, prazo, rota_data, rota_ordem, status,
entregador_id, entregador_nome, observacoes, motivo,
codigo_confirmacao (fora do kanban), recebido_por, assinatura_nome,
tem_foto, forma_recebimento, valor_recebido, troco_para, troco,
acerto_id, atribuida_em, saiu_em, entregue_em, atrasada` e
`navegacao{google, waze, apple, app_preferido, preferido}` (fora do
kanban). Entregador: `tipo` (proprio/externo), `plataforma`
(uber/99/ifood/outro/''), `solicitado_por` (loja/cliente) e
`codigo_corrida` — selo na tela. Viagem: `status`
aberta/concluida/cancelada. Disponibilidade: `disponivel`/`em_rota`/`indisponivel`/
`folga`; app de navegação: `google`/`waze`/`apple`/`outro`; forma de
recebimento: `dinheiro`/`pix`/`cartao`/`crediario`/`sem_cobranca`.

## Permissões

`pmEntregas` opera (kanban, lista, detalhe, criar, viagens,
atribuir, status,
confirmar, rota, ordenar, WhatsApp, clientes, taxa, disponibilidade
e prévia do acerto; perfis admin/vendedor/caixa/tecnico) e
`pmEntregasAdmin` administra (cadastro de entregador, regerar
código, fechar acerto, financeiro do acerto e relatórios; perfil
admin). O `permissions_map` da base libera a rota com as mesmas
permissões (+ `cSistema`); quem barra de verdade é o Painel,
reconferindo no banco da base. A tela esconde abas/botões conforme
`usuario{admin, pode_operar}` de `entregas/config`.

## Configurações (central)

`configSchema` idêntico ao doc do backend: Comprovante
(`codigo_confirmacao_digitos`, `exigir_codigo_confirmacao`,
`exigir_assinatura`, `exigir_foto`, `foto_max_kb`), Taxas
(`taxa_padrao`, `taxas_por_bairro`, `taxas_por_distancia`,
`taxa_gratis_acima`), Operação (`prazo_padrao_minutos`,
`limite_lista`, `endereco_loja`, `app_navegacao_padrao`), WhatsApp
(templates saiu/retirada/entregue/código, marcadores `{cliente} {entrega}
{codigo} {entregador} {previsao} {valor} {endereco}`), Financeiro
(`gerar_lancamento_acerto`, `forma_lancamento_taxa`,
`diferenca_vencimento_dias`, `crediario_registrar_uso`) e
Relatórios (`relatorios_ativos`). Cálculo da taxa, mensagem e
lançamentos são do backend.

## Foto do comprovante

A tela reduz a imagem no aparelho (máx. 1280 px, JPEG q0.8) e envia
`foto_base64` (base64 puro) junto do `entregas/confirmar`; o
detalhe busca a foto em `entregas/comprovante` (`foto_data_uri`)
só quando `tem_foto`, para a lista/kanban nunca carregarem a foto.

## v1.2.0 — botão moto, troca, pagamento e app do entregador

- Origens: venda/OS/PDV/pedido/**troca**/compra/avulsa p/ entrega e
  retirada. `entregas/origem` pré-preenche (cliente, itens, endereço,
  valor, taxa) e lista entregas já criadas da origem;
  `entregas/vincular_origem` liga depois uma avulsa à origem.
- Botão moto: patches `patch_moto_os|venda|pedido` no manifesto
  inserem só o contexto (`asset_js_contexto` + `asset_css`); o JS
  injeta o botão-ícone e o modal, criando pela rota do módulo
  (dados sempre pelo Painel). Sem bloco em lista.
- Pagamento: `entregas/pagamento/tabela*` (regras), `listar`
  (entregues por entregador/período, a pagar × pagos), `gerar`
  (idempotente, conta a pagar c/ observações), `financeiro_gerar`
  (retomada) e `entregas/pagamentos` (histórico). Regra da tabela
  substitui a taxa; sem regra reaproveita `taxa_entrega`.
- App: `/entregador/` (PWA, controller público `Entregador_app`),
  login próprio (`entregas/acesso/*`, só admin) e rotas
  `entregas/app/*` com token do entregador — fila, rota, aceitar,
  iniciar, concluir (código/foto), valores, perfil e histórico só
  dele; token revogável e auditoria em `app_entregas_acesso_log`.

## Rastreamento em tempo real (Mapa ao vivo)

- App: com entrega `a_caminho`, explicação curta + `watchPosition`;
  envia `POST entregas/app/posicao {token, latitude, longitude,
  precisao_m, velocidade_kmh, direcao, bateria_pct}` (repasse
  `entregador_app/ajax_posicao`, números validados) no máximo a cada
  `rastreio_intervalo_seg` (padrão 20s) ou ao andar 25m (piso 5s);
  parado, pulso reenvia a última posição no intervalo. Para ao
  concluir/pausar/sem entrega ativa, ao sair e no **409** do Painel
  (sem entrega ativa — status propagado ao navegador); retoma ao
  iniciar. Sem permissão: selo "Localização desligada — toque p/
  ativar" e o app segue normal. Posição não entra na fila offline.
  Se a fila trouxer `config`/`rastreio`, o app respeita
  `rastreio_tempo_real` e `rastreio_intervalo_seg`.
- Tela: aba **Mapa ao vivo** (`entregas/ajax_mapa` →
  `GET entregas/mapa`; detalhe `entregas/ajax_rota_historico` →
  `GET entregas/rota_historico?entregador_id=&data=`), atualiza a
  cada 15s só com a aba aberta e a página visível. Mostra última
  atualização ("há 35s", contando na tela), sinal
  `ok|atrasado|sem_sinal` + `alerta` do Painel, velocidade/bateria/
  precisão, entregas ativas e rota do dia (pontos, km, início/fim).
- Mapa sem biblioteca/iframe externo: a CSP da base é
  `default-src 'self'` sem `frame-src` (iframe de fora bloqueia),
  então o desenho é SVG esquemático próprio (pontos relativos de
  entregadores e destinos, trajeto do dia) + link "Abrir no Maps".
- Config (`configSchema`, seção Rastreamento): `rastreio_tempo_real`
  (padrão ligado), `rastreio_intervalo_seg` (20),
  `rastreio_alerta_seg` (120).
