# Comunicação caixa ↔ TV/administrador (v1.5.0)

Chamada do caixa para a TV/administrador e banner de mensagem do
administrador no caixa. Tudo transita pelo Painel Master (chave do
módulo PDV gravada no deploy; a chave nunca vai ao navegador) — o
módulo é só apresentação, como o resto do PDV.

## Chamar (3.2.4: F10 cliente, F11 supervisor, F12+F12 emergência)

> Atualização 3.2.4: F12 mostra a linha de atalhos acima do rodapé
> e F12 de novo é emergência direta identificando o PDV
> (`emergencia=true`, caixa/terminal/turno/malote). Cliente é F10 e
> o menu do supervisor é F11/Solicitar; a antiga tecla configurável
> de chamada não vale mais nesta tela. O histórico abaixo fica como
> registro das versões anteriores.

- Botão na faixa do caixa isolado (`pdv` redireciona para
  `pdv/caixa` standalone) e em tela cheia (mesma tela/JS).
- Atalho **F12** por padrão, **escolhível** em Extras →
  Configurações do Painel → PDV → Comunicação
  do PDV (mesma chave `chamada_tecla`, sincronizada pelo Painel:
  F12/F10/F11/sem tecla). F11 pode alternar a tela cheia do
  navegador e F12 pode abrir as ferramentas do navegador em alguns
  aparelhos — nesses casos escolha outra tecla ou use o botão.
  Abre modal leve: motivos rápidos (Preciso de ajuda, Troco,
  Sangria, Produto em falta, Cliente aguardando, Falar com o
  gerente — clicar envia) ou motivo livre opcional; **Enter** envia,
  **Esc** cancela. Operável só por teclado (Tab + Enter).
- Identifica **caixa, terminal e operador** do estado atual do PDV
  (turno/terminal identificado; operador é o usuário logado, sempre
  da sessão no controller — o navegador não forja usuário).
- Feedback claro sem travar a venda: fecha o modal, mostra
  "Chamada enviada para <destino>" (verde; amarelo se vier aviso do
  anti-spam) e devolve o foco à busca. Botão fica em espera 10s,
  espelhando o anti-spam do backend (chamada repetida em <10s
  devolve a chamada ativa com aviso).
- **Offline não chama**: aviso na tela e a venda continua pelo cache.

## Banner de mensagem do administrador

- Polling de ~10s (`ajax_mensagens`), silencioso: falha de rede ou
  backend ainda sem `comunicacao/*` não mostra erro nem rouba o foco
  de quem está digitando. Offline, sem banner.
- Banner **no fluxo, abaixo da faixa do topo**: empurra a grade de
  itens (que encolhe) em vez de cobrir itens/pagamento; caixa
  continua sem rolagem de página. Mostra título, texto, remetente,
  contador da fila ("Mensagem 1 de N") e tempo até sumir.
- Fila: uma mensagem por vez, na ordem de chegada. Botões
  **Confirmar / Recusar / Fechar** e atalhos **Alt+C / Alt+R /
  Alt+X** (não conflitam com os atalhos da venda). A ação é
  registrada via `ajax_mensagem_acao` com o usuário logado.
- **Expira sozinho** (`expira_em`, ou `duracao_segundos` a partir da
  primeira exibição) sem registrar ação. Mensagem nova acorda o
  protetor de tela para o operador ver o banner.

## Contrato com o Painel (Core)

| Rota do módulo | Rota do Painel | Corpo/consulta |
|---|---|---|
| `POST pdv/ajax_chamar` | `POST comunicacao/chamar` | `{caixa_id?, terminal_id?, caixa_nome?, terminal_nome?, usuario_id, usuario_nome, motivo?}` → `{mensagem:{id,tipo:'chamada_caixa',origem,destino_tipo,expira_em,...}, aviso?}` |
| `GET pdv/ajax_mensagens` | `GET comunicacao/pendentes?contexto=pdv&caixa_id=&terminal_id=` | → `{mensagens:[{id,tipo:'mensagem_admin',titulo,texto,remetente_nome,duracao_segundos,expira_em,criado_em}]}` |
| `POST pdv/ajax_mensagem_acao` | `POST comunicacao/acao` | `{mensagem_id, acao:'confirmada'\|'recusada'\|'fechada', contexto:'pdv', caixa_id?, terminal_id?, usuario_id, usuario_nome}` |

`usuario_id`/`usuario_nome` vão sempre da sessão da base (o
controller sobrescreve qualquer valor vindo do navegador). CSRF da
base no POST, como nos demais `ajax_*`.

## Permissão, configuração e relatório

- **Permissão**: reusa `pmPdvCaixa` (perfis caixa/admin) — quem opera
  o caixa chama e responde; nenhuma permissão nova foi criada.
  Rotas registradas no `permissions_map.php` pelo patch `php_config`
  do manifesto, como as demais.
- **Destino e som** da chamada são configurados no módulo **TV
  Corporativa** (Extras → TV Corporativa). A tecla fica no PDV
  (central/admin sincronizados, acima).
- **Na TV, sem confirmação**: a chamada ocupa a tela com 100% de
  foco no PDV chamando, som mantido, e **expira voltando à
  programação** — nenhum botão Confirmar/Recusar/Fechar. O payload
  traz `exige_confirmacao:false` e `acoes:[]` (mensagem do
  administrador: `true` e as três ações); `comunicacao/acao` recusa
  ação sobre chamada do caixa.
- **Relatório**: declarado no manifesto (`pdv-comunicacao`, fonte
  `comunicacao/historico`, rota `pdv/admin`) para aparecer na área
  central de relatórios quando o módulo Relatórios estiver
  instalado. Se o backend restringir `comunicacao/historico` à chave
  da TV, o histórico continua disponível na TV Corporativa e a
  declaração deve ser revista no Core.

## Limites

- Depende do backend `comunicacao/*` no Core: sem ele, chamar mostra
  o erro tratado do Painel (com a URL chamada, sem a chave) e o
  banner simplesmente não aparece — a venda nunca é afetada.
- Sem turno aberto também dá para chamar (identifica terminal/
  operador e o caixa do terminal, se houver).
- A chamada não é enfileirada offline (diferente da venda): sem
  conexão, o operador chama de novo quando voltar.

## Solicitações do caixa (tela específica)

Os motivos rápidos (ajuda, troco, sangria, gerente, outro) vão como
`categoria_solicitacao` e o Painel grava o tipo `solicitacao_caixa`,
com **destino próprio** configurável na TV Corporativa (Extras →
Configurações do Painel → TV Corporativa → Solicitações do caixa:
seguir a chamada, todas as TVs, TVs e caixas, um **grupo** TV/PDV ou
um **dispositivo** — ex.: tela dos caixas/supervisão), som/volume/
duração/expiração próprios. A tela de destino mostra a **fila de
solicitações** (caixa, operador, motivo e hora), sem botão de
confirmação: expira e volta à programação; nova solicitação reabre
a fila e toca o som. Histórico em `comunicacao/historico` (tipo
`solicitacao_caixa`, com `categoria`).

## v1.6.7 — Cliente × supervisor × emergência (F12)

F12 (configurável) ou **Solicitar** abre o menu discreto acima da
barra de status fixa. **F12 de novo** chama o cliente na TV de
chamada escolhida nas Configurações do PDV (Comunicação: dispositivo ou grupo de TVs; mesmo campo na TV Corporativa, sincronizado) (tela/voz educadas, cliente
selecionado/OS importada quando houver, nenhum motivo interno —
o Painel ignora/filtra). **1** troco, **2** sangria, **3** ajuda,
**4** gerente/supervisor, **5** situação com cliente, **6** outro
motivo: supervisor discreto no destino próprio (tela neutra se
cair na TV de cliente). **E** emergência com confirmação
(Enter/Esc): supervisão + banner nos caixas/Retaguarda
(`pmPdvCaixa`/`pmPdvAdmin`). Esc cancela; anti-spam 10s (emergência
separado); histórico distingue as situações. Caixa sem créditos/
rodapé e sem "?"; barra de status fixa na viewport (rodapé do
sistema), acima de modal/protetor. Retaguarda mantém créditos e
ganha "?" + banner de emergência.

## Fila do supervisor e diagnóstico (v1.6.20)

- Retaguarda → Mensagens e chamadas: solicitações de supervisor
  ativas (qualquer caixa) com Confirmar ciência
  (`comunicacao/pendentes?fila_supervisor=1`), mesmo com destino
  só-TV; confirmar não esconde da TV.
- Diagnóstico de entrega (`pdv/ajax_diagnostico_comunicacao` →
  `comunicacao/diagnostico`): destino resolvido, TVs online/
  offline, som/voz e última chamada/supervisor/mensagem com estado
  (aguardando/entregue/exibida/expirada) e motivo.
- O retorno de `comunicacao/chamar` traz `entrega` (dispositivos do
  destino/online) e `aviso` quando ninguém pode exibir agora.


## Retaguarda (v1.6.22)

A Retaguarda do PDV lista chamadas/mensagens ativas e o histórico completo (com entregas/confirmações), envia mensagem aos caixas/TVs e confirma ciência de chamada/emergência, via `comunicacao/historico|destinos|mensagem|acao` com `retaguarda_admin` conferido no Painel contra `pmPdvAdmin`.
