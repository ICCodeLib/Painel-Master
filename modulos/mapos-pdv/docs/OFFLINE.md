# PDV offline — cache local, fila e sincronização (v1.1.0, ATIVO)

Sem conexão com a base/Painel, o caixa **continua vendendo** pelo
cache local e guarda cada operação numa fila persistente do
navegador; ao reconectar, a fila sincroniza com o MapOS **através
da API do Painel** (`index.php?api=modulos&route=pdv/sync`, via
proxy do controller — a chave do módulo nunca vai ao navegador).
Desligável em Extras → Configurações do Painel → PDV → Offline
(`offline_ativo`, padrão ligado).

**Primeiro acesso precisa ser online** (login da base + download do
cache). Sem cache neste aparelho e sem rede, a tela mostra essa
orientação e não vende — não há dado inventado.

## Regra do fiado offline: BLOQUEADO

Fiado/Pagar Depois **não vende offline** — nem com limite conhecido
no cache. Motivo: limite, saldo e termômetro do cache podem estar
desatualizados (outra venda, pagamento ou ajuste pode ter acontecido
depois do download), e fiado é crédito: errar aqui é prejuízo, não
divergência de estoque. Na tela, o cartão Fiado fica desabilitado
offline com o aviso na área de pagamento; se uma venda com fiado
chegar à fila mesmo assim (ex.: conexão caiu no envio), ela vira
**conflito** na sincronização para o administrador decidir — nunca
aplica sozinha. Online, o fiado segue validando o limite real.

## Cache local (leitura)

- Rota `pdv/cache` (Painel) → `pdv/ajax_cache` (controller): baixa
  **produtos** (id, código/EAN, descrição, preço em centavos,
  estoque conhecido), **clientes** (id, nome, documento, telefone e,
  com Pagar Depois implantado, termômetro/limite conhecidos),
  **configuração** do PDV, **formas de pagamento**, **caixas**,
  **terminal** identificado e **operador**/turno aberto — com
  `versao_cache`, `gerado_em` (timestamp) e `hash`.
- Guardado em **IndexedDB** (`pm-pdv-offline`, stores `kv`/`fila`);
  `localStorage` só como reserva se o navegador não tiver
  IndexedDB. Teto padrão de 2.000 produtos e 2.000 clientes
  (parâmetro até 5.000), com flag `truncado` e aviso na resposta —
  produto fora do cache não vende offline.
- Atualiza ao abrir o caixa, ao abrir o turno, a cada
  `cache_atualizacao_minutos` (padrão 15; ping de 30s confere, em
  erro retenta a cada 2 min, nunca downloads sobrepostos), ao
  reconectar/sincronizar e pelo botão **Baixar banco local** da
  barra de status. Timeout próprio de 120s no controller (a rota
  pagina até 40 chamadas na APIv2; 30s cortava base grande —
  v1.6.31). A barra mostra baixando/atualizado (hora + produtos +
  clientes)/desatualizado/**erro com a causa exata** (sessão
  expirada, chave/URL do Painel, timeout, offline desativado,
  IndexedDB bloqueado); "atualizado" só após gravar no IndexedDB
  (reserva em localStorage se ele falhar).
  busca offline marca os resultados como "offline" com a hora dos
  preços/estoque. Preço/estoque podem ter mudado na base durante o
  offline: a venda guarda o preço cobrado e a divergência é tratada
  na sincronização (conflitos, abaixo).

## Venda offline completa

- **Turno**: se já estava aberto online, continua; se não, a
  abertura offline é registrada na fila (turno local com UUID
  próprio, caixa/terminal do cache) e sincroniza primeiro. Se o
  operador já tinha turno aberto no servidor, a abertura retorna
  esse turno (`ja_aberto`) e as vendas da fila são vinculadas a ele.
- **Busca** de produto/cliente no cache (nome sem acento, código,
  EAN, documento, telefone); itens, quantidades, desconto por item
  e no total (mesmas regras/permissões da config em cache),
  pagamentos **dinheiro (recebido/troco), PIX e cartão como registro
  manual** — igual ao online, sem gateway/TEF.
- **Finalizar** gera UUID local, imprime o **comprovante 80mm**
  (58mm opcional) marcado **"OFFLINE — aguardando sincronização"**
  com o código da venda, e a venda aparece nas últimas vendas com
  selo "aguardando sync".
- **Cancelar venda offline ainda não sincronizada**: nas últimas
  vendas ou na Fila offline (barra de status) — sai da fila, nunca é
  enviada, motivo fica no histórico local. Cancelar venda já
  sincronizada sem rede entra na fila como cancelamento.
- **Sangria/suprimento e fechamento** offline também vão para a
  fila; a conferência do fechamento soma vendas e movimentações
  locais. Importar Pedido/OS e cadastrar cliente novo exigem
  conexão (validação na base) — a tela avisa e a venda direta segue.

## Fila persistente e sincronização (escrita)

- Fila em IndexedDB, **na ordem de criação**: abertura → vendas e
  movimentações → cancelamentos → fechamento. Sobrevive a fechar/
  recarregar o navegador e a reiniciar o aparelho (mesmo perfil do
  navegador; limpar dados do site apaga cache e fila — limite
  honesto, abaixo).
- Envio automático: evento `online`, ping de 30s que volta a
  responder e botão **Sincronizar agora** na barra de status.
  Antes de enviar, um GET de estado renova o CSRF (a tela pode ter
  vindo do cache do service worker). Lote de até 100 operações por
  envio, resultado **por operação**: `aplicado`, `conflito` ou
  `erro` (transitório — tenta de novo no próximo ciclo). Uma
  operação em conflito/erro **não trava as demais**.
- **Idempotência por UUID**: cada operação usa o mesmo UUID da
  venda/turno/movimentação; o Painel aplica pela rota online
  equivalente (`pdv/venda/finalizar`, `pdv/caixa/abrir` etc.) e
  grava o desfecho em `app_pdv_sync_queue` (`sync:<tipo>`).
  Reenvio (retry, fila duplicada, clique repetido) devolve o
  desfecho gravado sem duplicar venda, estoque ou financeiro.
- Barra de status: **online/offline**, **pendências na fila**
  (quantidade), conflitos, **última sincronização** e erro; botão
  **Fila offline** lista as operações com estado/motivo.

## Conflitos: a venda não some

Na sincronização, o Painel confere a venda contra a base atual:

| Divergência | Desfecho |
|---|---|
| Preço do produto mudou | conflito com preço cobrado × atual |
| Estoque insuficiente | conflito com vendido × estoque atual |
| Cliente excluído | conflito (cliente não existe mais) |
| Produto excluído | conflito (produto não existe mais) |
| Fiado na venda offline | conflito (regra: bloqueado offline) |
| Turno fechado pelo operador/inexistente, desconto acima do máximo, limite do Pagar Depois, permissão | conflito com o motivo da rota online |
| Turno fechado **pela Retaguarda** (offline) | **ajuste pós-fechamento**: entra sem duplicar nem reabrir (ver abaixo) |
| Base/Painel indisponível, faturamento pendente | `erro` transitório: a fila tenta de novo (reenvio do UUID conclui sem duplicar) |

Conflito fica registrado no Painel (payload, motivo, terminal,
operador, hora local) e aparece em **Retaguarda →
Sincronização offline**, onde o administrador resolve:

- **Aceitar mesmo assim** — aplica pelo preço/condições cobrados
  offline, se a API da base permitir (ex.: estoque pode ficar
  negativo); se a base recusar, volta a conflito com o novo motivo.
  Aceitar também confirma o Pagar Depois acima do limite.
- **Aplicar ajuste** — corrige cliente, turno e/ou desconto geral
  e reaplica com as conferências (ajuste completo via API
  `pdv/sync/resolver` com `ajustes`).
- **Descartar** — não aplica; fica registrado quem descartou e o
  motivo (relatório de sincronização).

O **fechamento** de um turno com operação em conflito/erro aguarda
como conflito próprio (não congela a conferência sem elas); o admin
resolve as operações e aceita o fechamento — ou aceita o fechamento
mesmo assim, assumindo a diferença.

**Relatório de sincronização** (`pdv/sync/relatorio`, declarado em
`reports` do manifesto como `pdv-sincronizacao`): enviadas,
pendentes e conflitos por período, tipo e terminal, também na
Retaguarda e resumido em `pdv/relatorios` (`sincronizacao`).

## Fechar caixa offline pela Retaguarda (v1.6.5)

Turno aberto de caixa/terminal **offline** (sem contato com o
terminal) pode ser fechado administrativamente em **Extras → Frente
de Caixa → Retaguarda → Turnos → Caixas abertos agora** (só
`pmPdvAdmin`; backend `pdv/admin/turno/fechar_offline` via Painel):

- conferência com **valores esperados por forma de pagamento**
  (fundo + vendas finalizadas + suprimentos − sangrias) e **contagem
  informada opcional** por forma (sem contagem, diferença fica nula —
  nunca inventada);
- **motivo obrigatório**; turno marcado `retaguarda_offline`
  (fechado pela Retaguarda/offline, com selo e motivo na lista);
- **auditoria completa** (`caixa_fechar_retaguarda_offline` em
  `app_pdv_auditoria`): quem fechou, quando, motivo, operador, caixa/
  terminal, conferência e diferença.

**Reconciliação quando o terminal voltar e sincronizar a fila:**

- venda/movimentação do turno fechado pela Retaguarda **entra** no
  mesmo turno como **ajuste pós-fechamento**
  (`ajuste_pos_fechamento=1`, auditoria
  `venda_pos_fechamento_retaguarda`/`movimentacao_pos_fechamento_retaguarda`
  com esperado recalculado × conferência original), aparece na
  Retaguarda (Turnos → Ajustes pós-fechamento) e **não reabre** o
  turno nem altera a conferência do fechamento administrativo;
- reenvio do mesmo UUID continua **idempotente** (não duplica venda,
  estoque nem financeiro);
- o **fechamento** que estava na fila só confirma o já fechado
  (`ja_fechado`, conferência original preservada);
- divergências normais (preço/estoque/cliente/fiado offline) continuam
  virando **conflito** para o administrador resolver — aceitar aplica
  também como ajuste pós-fechamento;
- venda **online** em turno fechado continua recusada: o ajuste só
  vale para a fila de sincronização.

## Abrir offline: service worker do caixa direto

- Rota `pdv/sw` serve o service worker (modelo em
  `assets/js/pm_pdv_sw.js`, URLs injetadas pelo controller) com
  **escopo `pdv/`**, controlando **`pdv/caixa`** (caixa direto). O
  manifest do caixa (`pdv/manifest`) tem `start_url` em `pdv/caixa`,
  dentro do escopo: o app/atalho instalado abre o caixa direto.
- Estratégia: navegação rede-primeiro (estado/CSRF frescos) com o
  shell em cache como reserva offline; assets JS/CSS cache-primeiro
  com atualização em segundo plano; **ajax nunca entra em cache**
  (POST vai para a rede ou para a fila). Cache versionado pela
  versão do módulo; registro só na tela standalone.
- CSP da base: `worker-src` cai em `script-src 'self'` — script da
  mesma origem, liberado. Sem HTTPS (ou contexto seguro) o
  navegador não registra service worker: o offline vale com a aba
  já aberta, mas reabrir sem rede pode falhar.
- A entrada `pdv_caixa` (login) fica **fora do escopo** do service
  worker: offline, abra pelo atalho/app do caixa direto
  (`pdv/caixa`) ou pela aba já aberta — `pdv_caixa` sem rede não
  carrega. Sessão expirada continua pedindo login ao reconectar.
- Na tela normal (Extras → PDV), o offline funciona com a aba
  aberta (cache + fila); reabrir sem rede depende do caixa direto.

## Limites honestos

- Cache é foto do momento do download: preço, estoque, cliente e
  limite podem divergir — divergência vira conflito, não ajuste
  silencioso. Venda offline é compromisso do balcão: o dinheiro/
  PIX/cartão já foi recebido quando o conflito aparece.
- Permissões offline são as do usuário da sessão/cache (admin da
  sessão que sincroniza é quem vale para sangria/cancelamento; o
  operador original da fila é preservado nas operações).
- Limpar dados do site, trocar de navegador/perfil ou aparelho
  apaga cache e fila não sincronizada. Sincronize antes de trocar
  de terminal.
- Relógio do aparelho errado distorce `criado_em_local` (auditoria);
  a ordem da fila usa sequência local, não só o relógio.
- Produto/cliente fora do teto do cache, item avulso sem cadastro e
  venda importada de Pedido/OS não finalizam offline.

## Cliente padrão offline (v1.2.0)

Venda offline sem cliente identificado guarda `cliente_id: null` na
fila (o nome do cliente padrão configurado vai só para o comprovante/
registro local). Ao sincronizar, o Painel aplica a rota online
`pdv/venda/finalizar`, que lança a venda no **cliente padrão
configurado** (`consumidor_final_cliente_id` explícito) ou no
genérico “Consumidor Final” automático — o mesmo desfecho da venda
online. O cache (`pdv/cache`) leva a configuração do padrão (id,
nome, explícito) para a tela mostrar em quem a venda será lançada.
Fiado/crediário continua **bloqueado offline** e exige cliente
identificado no pagamento.

## Banco local: verificação periódica e status (v1.6.0)

Ao abrir e a cada `cache_atualizacao_minutos` (padrão 15, configurável na central/admin e no instalador) o caixa verifica/baixa o banco local (produtos, preços, clientes, valores de OS em cache). A barra de status mostra atualizado/desatualizado, hora, quantidade de produtos, frequência e pendências da fila. Vendas offline sincronizam ao reconectar via API do Painel, idempotentes por UUID.

## v1.6.7 — Sangria/suprimento offline

Com a autenticação de administrador ligada (padrão), sangria e
suprimento **offline ficam bloqueados** (a venda continua): a
autorização é online e pontual, sem trocar o usuário logado. A
senha do administrador nunca entra na fila offline. Operação antiga
sem autorização que chegar ao sync vira conflito; aceitar na
Retaguarda conta como autorização do admin da sessão, com auditoria.
