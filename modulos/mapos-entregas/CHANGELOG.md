## 3.2.25 — Concluir de verdade + rota com próxima, seleção e mapa (2026-12-13)

- **Causa do "não conclui"**: o app mandava foto/assinatura/forma aninhadas e o Painel lia só o topo — foto sumia (422 mesmo anexada) e já-pago virava dinheiro. Backend aceita os dois formatos; app manda plano. Erro curto na tela, sem travar nem perder o preenchido; basta um comprovante (código OU foto OU assinatura).
- Concluiu e tem mais na rota: vai **automaticamente p/ a próxima** (online e offline). Entregador **troca manualmente a atual/próxima** ("Fazer esta agora").
- Aceitando a rota, **mapa com todas as paradas numeradas** (atual em verde), no APK e no app web.
- Cliente só recebe aviso quando a entrega dele é a **atual/próxima e o entregador marca iniciada** — não ao aceitar a rota nem antes; uma vez só.
- Fila offline idempotente: não duplica nem descarta conclusão com erro. Nova config **Assinatura na finalização** (padrão ligada): desligada, o campo some no APK, app web e central. Requer Painel 1.8.28.

## 3.2.24 — Botão de finalizar entrega sempre visível (2026-12-13)

- App traduz o estado do servidor (status + etapa_app): corrida a caminho volta a mostrar **ENTREGUEI — finalizar** na tela de entrega e no card da inicial. Estado desconhecido também mostra o finalizar, nunca fica sem saída. Devolver/recusado padrão iFood/Uber/99: motivo, tentar de novo, foto da ocorrência ou devolver p/ a loja. Requer Painel 1.8.27 p/ guardar a foto.

## 3.2.23 — Coleta por motoboy + externo só app e valor (2026-12-13)

- Modalidade **Coleta**: motoboy busca no local informado e leva p/ a **própria loja** ou p/ um **fornecedor**. Filtro, card e detalhe mostram coleta e destino.
- Entregador externo (Uber/99/iFood/outro) com **menos campo**: só **app + valor**, no cadastro, na nova entrega/coleta e na atribuição. Requer Painel 1.8.25.

## 3.2.22 — Perfil com logo da loja + mapa da região (2026-12-13)

- Master Entregas 3.2.22 (= versão do módulo): card do Perfil com o **logo da loja na foto circular bem no centro**, fundo na **cor dominante do logo** (logo azul = fundo azul; logo vermelho = fundo vermelho; sem logo = cor primária e inicial do entregador) e **mapa fixo esmorecido da região da loja** por cima dessa cor (imagem fixa, sem toque/zoom/arraste; logo e mapa em cache no aparelho; sem coordenadas ou offline = fundo desenhado de reserva). Nome/loja/estado legíveis por cima. Requer Painel 1.8.22 (config do app passa logo e coordenadas da loja).

## 3.2.21 — olhinho p/ ocultar valores + inicial sem ganhos (2026-12-13)

- Master Entregas 3.2.21 (= versão do módulo) e app web: botão **👁 Ocultar valores / 🙈 Mostrar valores** (preferência salva no aparelho) mascara ganhos, saldo, dinheiro em mãos, vale, Meu bolso, gráficos e notificações como `R$ ••••`. **Exceção: o que será cobrado do cliente quando não está pago continua visível** (total a cobrar, troco e cobrança Pix/cartão), p/ não travar a entrega.
- Card "Ganhos de hoje" saiu da tela inicial do APK; valores só em **Meus ganhos**. Requer Painel 1.8.21 (backend não mudou).

## 3.2.20 — disponíveis, clima, Pix/biometria, Google e visual (2026-12-13)

- Tela de Entregas: botões separados **Baixar APK** e **Copiar link**.
- Master Entregas 3.2.20 (= versão do módulo): previsão do tempo na inicial; entregas/coletas aguardando aparecem p/ assumir (um único entregador ativo recebe automaticamente); Pix sem travar por senha não colocada — senha padrão configurável em Perfil → Segurança, biometria/rosto substitui; botões todos no layout novo e Perfil em seções recolhíveis; aviso de atualização do APK corrigido (versão do manifesto do módulo manda); vincular conta Google (OAuth) p/ backup do Meu bolso; atalho WhatsApp/ligar p/ o cliente da entrega. Requer Painel 1.8.21.

## 3.2.18 — aviso com app fechado + vale por Pix (2026-12-13)

- Master Entregas 3.2.18: enquanto **online**, serviço em primeiro plano avisa nova corrida, mensagem da loja, alerta e vale com som por tipo mesmo com o app em segundo plano/fechado; toque abre na tela certa. Notificação "Online — aguardando corridas" com Ficar offline. Offline para tudo. Sem Firebase: forçar parada do app ou fabricante matar o serviço = aviso só ao reabrir.
- Chat: atualização automática com a conversa aberta, selo de não lidas, rascunho preservado, respostas rápidas em grade, hora formatada, nova/lida.
- Vale: pedir em dinheiro ou **Pix** (chave do Perfil; Pix não mexe no saldo em mãos), resposta da loja visível na tela do vale, aceite do Pix confirma recebimento. Requer Painel 1.8.18.

## 3.2.17 — todas as telas do app no padrão da inicial (2026-12-13)

- Master Entregas 3.2.17: redesenho de TODAS as telas no padrão Uber/colorido da tela inicial — cabeçalho colorido com ícone em cada tela, perfil do usuário com hero/avatar/atalhos, login com hero da loja, oferta/coleta/entrega com etapas da corrida e informações com ícones coloridos, ganhos com destaque, chat em bolhas, Meu bolso/combustível/backup/vale/ajuda/configurações organizados em seções e itens de menu. Fluxo da corrida óbvio e grande no topo da tela: Cheguei na loja → ✓ COLETEI → 🛵 SAÍ P/ ENTREGA → 🏁 ENTREGUEI, com barra de progresso Coletei/Saí/Entreguei sempre visível (sem deslizar escondido). Requer Painel 1.8.16 (backend não mudou).

## 3.2.16 — offline de verdade + tela inicial estilo Uber (2026-12-13)

- Ficar offline vale na hora no aparelho (botão grande na inicial e botão central ⏻ na barra inferior, em qualquer tela), mesmo sem internet: para localização/ofertas e avisa a loja pela fila. Com corrida em andamento, confirma antes.
- Master Entregas 3.2.16 redesenhado na visão do entregador: cabeçalho com avatar/empresa/chat, mapa com ruas/rota/pin, estado online/offline claro, ganhos de hoje em destaque e atalhos coloridos (Ganhos, Meu bolso, Rota, Histórico, Chat, Ajuda). Barra inferior com ícones. Requer Painel 1.8.16 (backend não mudou).

## 3.2.15 — APK na mesma versão do módulo (2026-12-13)

- Master Entregas passa a acompanhar a versão do módulo Entregas: APK **3.2.15** (`versionCode 3002015`, derivado da versão do módulo no build, que recusa manifesto divergente). Atualiza por cima do 1.3.4 sem perder dados/login e o aviso de atualização pelo app compara nessa numeração. Requer Painel 1.8.16.

## 3.2.14 — oferta aguardando aceite (2026-12-13)

- Corrige "Nova corrida" que recusava o aceite: entrega reatribuída que estava a caminho volta a aguardar aceite do novo entregador; registro migrado a caminho sem aceite é ofertado e aceitável. Master Entregas 1.3.4 só mostra como nova corrida quem aguarda aceite. Requer Painel 1.8.16.

## 3.2.13 — atualização do APK pelo próprio app (2026-12-13)

- Master Entregas 1.3.3: aviso discreto na tela inicial quando o módulo tem versão nova, baixar e instalar pelo app sem perder dados/login (mesmo pacote/assinatura, conferidos antes de instalar). Requer Painel 1.8.15.

- Aba Mensagens dos entregadores na tela de Entregas: contador/aviso visível quando há mensagem nova ou vale pedido, lista por entregador, conversa com responder p/ o app e marcar lida. Gerar vale continua no Financeiro.

## 3.2.12 — vale do entregador desativável (2026-12-13)

- Configuração **Vale do entregador** (Financeiro): desligada, some pedido de vale no app/mensagens e geração no Financeiro, sem apagar histórico. Master Entregas 1.3.2 esconde os botões de pedir vale, traz botão grande de ficar online, app mais escuro offline, botões coloridos online e barra discreta de estado no rodapé. Requer Painel 1.8.14.

## 3.2.11 — APK identificado com a loja, código de acesso e pagamento no Financeiro (2026-12-13, Core 1.8.11m)

- Baixar app do entregador já vem identificado com a loja (Painel, base e empresa no arquivo; sem segredo). Requer Painel 1.8.11.
- Entregador com código de acesso próprio (Entregadores → Acesso ao app): aparece uma única vez ao gerar, pode vincular usuário do sistema (desativar bloqueia) e login/senha ficam de reserva.
- Pagamento e conferência/acerto do entregador saíram desta tela: ficam no Financeiro (Faturamento → Entregadores), com regra fixa, por km ou percentual do cobrado.

## 3.2.8 — botão de fechar nos modais (2026-12-13)

- Todo modal das Entregas ganha X visível no cabeçalho fixo (não some ao rolar): detalhe/nova/confirmar entrega e demais modais da tela, modal da moto na OS/venda/pedido e concluir entrega no app do entregador.
- Fecha também com Esc e clique fora. Se já preencheu algo, fechar pede confirmação p/ não perder o que foi digitado.

## 3.2.7 — site de rastreio do cliente (2026-12-13, Core 1.8.10m)

- Site público de rastreio do módulo em `/rastreio/?t=token` (sem login): andamento, mapa com onde está o entregador em tempo real (posição aproximada, sem dados pessoais) e, após a entrega, entrega finalizada com contato da loja e botão de WhatsApp.
- Link gerado corrigido: antes apontava p/ `api/modulos.php` do Painel ("página não publicada"); agora aponta p/ a página do módulo na base. Exige Painel 1.8.10.

## 3.2.5

## 3.2.6
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Compras ganha leitura da foto da notinha com IA; Core 1.8.9m).

- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração (Crediário do Cliente ganha área do cliente com comprovante Pix; Core 1.8.8m).

## 3.2.4 — mapa e app visíveis, saída da empresa (2026-12-13, Core 1.8.7m)

- Topo da tela com "Mapa ao vivo" e "Baixar app do entregador"
  sempre visíveis; aba Mapa ao vivo logo após Entregas.
- Endereço de saída vazio usa o endereço da empresa do MapOS;
  marca do app vazia usa o nome da empresa. Manual fica.

## 3.2.2

- App do entregador (APK) dentro do módulo: baixar em Entregas → Entregadores; o arquivo vai no pacote do módulo e é implantado na base (`assets/instalador/Painel-Entregador.apk`).

## 3.2.2

- Rastreamento em tempo real: app envia posição só durante entrega a caminho, Mapa ao vivo na tela de Entregas com alerta de sinal parado, histórico da rota do dia e posição aproximada no link do cliente. Exige Painel 1.8.2.

# Changelog — Entregas e Delivery

## 3.2.0 — essenciais (2026-12-12, Core 1.8.0m)

- Rotas ajax dos essenciais no mapa de permissões do manifesto; erro não deixa a tela carregando.

- Fecha os essenciais aprovados em 2026-12-12 (detalhe na seção abaixo), com permissões por ação semeadas no deploy pelos perfis padrão e herança de quem já tinha o acesso (seedFrom), âncoras do Tutorial e backend no Core 1.8.0m.
- Todos os módulos na mesma numeração (3.2.0); importar o Painel/Core 1.8.0m antes dos módulos.

## Essenciais incluídos na 3.2.0 — essenciais 2026-12-12 (sem subir versão)
- Nova tentativa sem perder histórico; várias fotos + assinatura desenhada (tela e app).
- App: fila offline e aviso de nova atribuição. Link de rastreio p/ cliente (só status/previsão/1º nome).
- Distância/taxa pelo mapa sem chave paga (Nominatim/OSM, uso justo ~1 endereço/s, sem garantia, linha reta, cache permanente).
- Exportar entregas/acerto CSV/XLS. Rotas: entregas/nova_tentativa|geocodificar|rastreio/gerar|rastreio|exportar|acerto/exportar.

## 3.1.4
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração.

## 3.1.3
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração.

## 3.1.1
- Sem mudança de uso; sobe junto p/ manter todos os módulos na mesma numeração.

## 3.1.0
- Fecha o sprint 1.7.0m do Painel: todos os módulos na mesma numeração (3.1.0). Sem mudança de uso nesta equalização, além do que a geração do Painel traz.

## Essenciais incluídos na 3.2.2 — âncoras do Tutorial (2026-12-12)

- View ganhou âncoras `data-pm-tour` + raiz `data-pm-tutorial-tela`
  e includes do motor do Core (`pm_tutorial.js/css`), sem mudar
  comportamento. Versão não sobe agora: equalização final dos
  módulos no fechamento da geração.

## 1.2.2 — menu consistente + relatórios centralizados (2026-12-12)

- Menu consistente: Entregas item direto e App do Entregador sem item no Extras (app próprio em /entregador); relatório pelo renderizador comum, centralizado no Relatórios quando ligado. (Core 1.6.25m.)
- **App do entregador dando 404 — corrigido:** a pasta é `/entregador`, mas o controller era só `Entregador_app`; sem rewrite na pasta ou sem a pasta gravada, `/entregador/ajax_*` caía no roteador da base procurando um controller `Entregador` inexistente. Novo controller curto `Entregador` (herda `Entregador_app`, padrão `Tv`), garantido também pelo Core no deploy (grava o que falta, com backup, mesmo p/ pacote antigo). Rota do app inexistente e 404 no aparelho viram mensagem curta com o próximo passo. Provado no ambiente: `/entregador/ajax_login` 404 → 200, fluxo login→fila→aceitar→iniciar→concluir e isolamento entre entregadores, com e sem a pasta física.

## 1.2.1 — PHP mínimo 8.2 (2026-12-12)

- Ponte módulo→Painel pelo helper único do Core (`pm_painel_helper.php`, distribuído no deploy): assinatura HMAC v1 (a chave não viaja), usuário da sessão vencendo o corpo, erro sem URL p/ não-admin e TLS verificado (Core 1.6.25m). Controller só delega, sem cURL próprio.
- `minPhpVersion` de 8.5.0 para **8.2.0** (geração 1.6.25m do Core, provado
  rodando em PHP 8.2.32). Sem mudança de comportamento. O módulo roda
  dentro da base: baixar o piso não libera base antiga (MapOS v6 exige
  PHP alto por conta própria).


## 1.2.0 — botão moto, origem troca, pagamento e app do entregador (2026-12-11)

- **Botão moto (só ícone)** na ficha da OS e da venda e no detalhe do
  pedido/troca (patches no manifesto, botões originais intactos, sem
  bloco em lista): modal pré-preenchido (cliente, itens, endereço,
  valor a receber, taxa sugerida) p/ entregar ou retirar em poucos
  cliques. Nova entrega também pré-preenche ao informar o número da
  origem; entrega avulsa pode ser vinculada depois à origem.
- **Origem Troca** (pedido de troca) além de venda/OS/PDV/pedido/
  compra/avulsa, p/ entrega e retirada.
- **Aba Pagamentos (só admin)**: tabela de valores por modalidade,
  bairro, distância e urgência (a regra substitui a taxa do cliente,
  nunca soma; sem regra reaproveita a taxa), entregues por
  entregador/período a pagar × pagos, gerar pagamento com conta a
  pagar e observações completas, idempotente e retomável.
- **App do entregador** instalável em `/entregador/` (identidade
  própria, celular primeiro): login próprio definido pelo admin
  (Entregadores → Acesso ao app), só a fila dele, rota
  Maps/Waze/Apple, aceitar/iniciar/concluir com código/foto, valores
  a receber/pagos, perfil (veículo, chave de pagamento) e histórico.
  Token revogável, auditoria de acesso e isolamento por entregador.
- `minPanelVersion` 1.6.19; relatórios com pagamentos e valores a
  pagar de entregadores.

## 1.1.0 — retirar/entregar, viagens e entregador externo (2026-12-11)

- **Entregar ou Retirar** na nova entrega (seletor segmentado):
  retirada oculta endereço, taxa, distância e entregador (só
  cliente, valor, prazo e observações), sem "Saiu p/ entrega" nem
  atribuir; confirmar é **Retirado** e o WhatsApp usa o template
  de retirada (`whatsapp_template_retirada`, novo no manifesto).
  Selo Entrega/Retirada e filtro de modalidade na lista.
- **Origens Pedido e Compra** no select da nova entrega (número,
  completado pelo Painel), além de venda/OS/PDV/avulsa.
- **Aba Viagens**: entrega, OS, pedido e compra vinculados na
  mesma viagem — nova viagem com seleção de entregas abertas
  (checkbox, lista curta buscável, só modalidade entrega), cards
  resumidos expansíveis, vincular/remover, atribuir entregador,
  concluir/cancelar/reabrir; selo com o código da viagem no
  Kanban e na lista; vincular já na criação da entrega.
- **Entregador externo** (Uber, 99, iFood, outro): tipo
  Próprio/Externo no cadastro, plataforma, quem pediu (loja ou
  cliente) e código da corrida; selo da plataforma e de quem
  pediu no card, ao atribuir, na rota e no acerto.
- `minPanelVersion` 1.6.15; rotas `ajax_viagens`,
  `ajax_viagem_criar|vincular|atribuir|status` no controller e no
  `permissions_map` do manifesto.

## 1.0.4 — cliente com autocompletar (2026-12-11)

- Cliente com autocompletar na nova entrega: busca ao digitar (2+ letras, até 10 sugestões, setas/Enter), sem botão de buscar nem lista sem fim.

## 1.0.3 — quadro no topo, sem botão Kanban (2026-12-11)

- Retirado o botão/aba Kanban: o quadro do dia fica exibido no topo
  da tela, com setinha centralizada embaixo para ocultar/expandir
  (preferência guardada no aparelho). Aba inicial: Entregas.

## 1.0.2 — sem moldura laranja (2026-12-11)

- Retirada a moldura (borda laranja) de botões/cards/módulo: borda
  neutra do tema (`--mapos-border`), padrão do MapOS nativo. Botão
  primário preenchido e widget do Relógio/clima não mudam.

## 1.0.1 — textos enxutos (2026-12-11)

- Removidos subtítulo e dicas do kanban/rota/nova entrega/acerto; rótulos,
  vazios e mensagens curtos. Explicação só no "?"; ajudas das configurações
  encurtadas ao indispensável.

## 1.0.0

- Primeira versão: tela única com abas separadas — Kanban do dia
  (6 colunas por status, cards resumidos, arrastar opcional +
  botões de status que funcionam sem arrastar), Entregas (lista
  enxuta 10 + "Mostrar mais", detalhe ao abrir, nova entrega de
  venda/OS/PDV pelo número ou avulsa com busca de cliente, taxa
  grátis acima/bairro/faixa de distância/padrão com prévia),
  Entregadores (CRUD do administrador, veículo, disponibilidade,
  aplicativo de navegação preferido), Rota do dia (paradas
  ordenáveis ↑ ↓, abrir no Google Maps/Waze/Apple Maps e rota
  completa), Acerto por entregador/dia com fechamento pelo valor
  entregue ao caixa e Relatórios por período/entregador/status/
  forma/valores a acertar/não entregues/bairro.
- Comprovante de entrega: código de confirmação, quem recebeu,
  foto (reduzida no aparelho) e recebimento com forma, valor e
  troco — código/assinatura/foto exigíveis por configuração.
- WhatsApp com mensagem pronta vinda do Painel (templates
  saiu/entregue/código configuráveis na central; só gera o link).
- Permissões próprias (`pmEntregas` operação, `pmEntregasAdmin`
  administração), configurações na central via `configSchema`
  igual ao backend, relatório declarado para a área central,
  ajuda "?", rodapé de integração.
- Reconciliação frontend × backend (2026-12-11): tela/manifesto
  adaptados às rotas reais `entregas/*` do Core (kanban,
  taxa/simular, confirmar, comprovante de leitura,
  entregadores/criar|atualizar|excluir|disponibilidade,
  rota/ordenar, acerto/fechar|financeiro_gerar, regerar_codigo);
  estado inicial montado de `config` + `entregadores` e origem
  pelo número completada pelo backend, sem rota nova no Core.
- Padrão de tela do guia: CSS embutido com nonce idêntico ao externo,
  reforço `@layer shell` completo, bordas na cor dos botões do tema,
  zero `style=`/JS inline, JS pela rota `entregas/asset_js` com
  reserva em `assets/js/` e banner sem-JS, celular primeiro.
