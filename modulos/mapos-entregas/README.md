# Entregas e Delivery — módulo do Painel Master

Gestão de entregas e retiradas do dia: kanban, viagens, entregadores
(próprios e externos), rota, comprovante, acerto, pagamento de
entregadores, app do entregador e relatórios. Botão moto (só ícone)
na OS, na venda e no pedido/troca gera entrega ou retirada
pré-preenchida em poucos cliques.
Versão **3.2.16** · Autor: **Edgar Meireles** ·
Licença MIT.

## Como funciona

Tela única em Extras → Entregas e Delivery: quadro Kanban no topo
(setinha embaixo oculta/expande, sem botão/aba Kanban) e abas abaixo:

1. **Quadro do dia (Kanban)** — mini painel do dia em 6 colunas (Aguardando,
   Atribuída, A caminho, Entregue, Não entregue, Cancelada), cards
   resumidos com total a receber por coluna, selo de atrasada, selo
   Entrega/Retirada e código da viagem quando vinculada.
   Arrastar o card para outra coluna é opcional: os botões do card
   (Atribuir, Saiu p/ entrega, Entregue, Não entregue, WhatsApp,
   Abrir) fazem a mesma coisa sem arrastar — importante no celular.
2. **Entregas** — lista enxuta (10 por vez + "Mostrar mais", busca,
   filtro de status/modalidade/dia) e detalhe ao abrir (endereço completo,
   origem, valores, código do cliente, comprovante com foto,
   histórico, regerar código, cancelar com motivo). **Nova
   entrega** com seletor **Entregar/Retirar** a partir de **venda,
   OS, pedido, compra ou PDV** (número ou referência do PDV; o
   Painel completa cliente e valor a receber da origem) ou
   **avulsa** (busca de cliente cadastrado ou manual). Entregar
   pede endereço; **Retirar** pede só cliente, valor, prazo e
   observações (sem endereço, taxa, distância nem entregador) e
   confirma com o botão **Retirado**. Na criação dá para vincular
   a uma viagem aberta. A taxa é calculada pelo Painel (grátis
   acima de um valor → bairro → faixa de distância → padrão) com
   prévia no formulário e pode ser sobrescrita (0 = sem taxa);
   "valor a receber" é o que o entregador cobra na porta (0 = já
   pago).
3. **Viagens** — agrupa entregas abertas (de entrega, OS, pedido
   ou compra) na mesma saída: nova viagem (nome, data, entregador
   opcional, entregas por checkbox de lista curta buscável — só
   modalidade entrega), cards resumidos expansíveis (código,
   nome/data, entregador, quantidade, total a receber; expandir
   mostra as vinculadas), vincular/remover entregas, atribuir
   entregador e concluir/cancelar/reabrir.
4. **Entregadores** — cadastro (administrador): **próprio** (nome,
   telefone/WhatsApp, veículo, placa, aplicativo de navegação
   preferido) ou **externo** (Uber, 99, iFood ou outro; quem pediu
   — loja ou cliente — e código da corrida, com selo da plataforma
   no card e ao atribuir), disponibilidade (disponível/em rota/
   indisponível/folga), ativo e observações, com a carga de
   entregas abertas do dia. Excluir só sem histórico; com
   histórico, desativa.
5. **Rota do dia** — paradas do entregador na ordem de entrega
   (↑ ↓ ordena as pendentes e salva), botão por parada para abrir o
   endereço no aplicativo preferido (links vindos do Painel) e
   botões de rota completa Google/Waze/Apple (Waze abre a primeira
   parada, com aviso).
6. **Acerto** — por entregador e dia: prévia do esperado em
   dinheiro (Pix/cartão/crediário vão direto para a loja), por
   forma de recebimento e taxas; fechar (administrador) informa o
   dinheiro entregue ao caixa, registra a diferença e gera os
   lançamentos configurados, sem duplicar. Acertos já fechados do
   dia ficam visíveis, com itens e financeiro.
7. **Mapa ao vivo** — com entrega a caminho, o app do entregador
   pede a localização (selo "Localização ativa/desligada" na fila;
   sem permissão o app funciona normal) e envia a posição a cada
   ~20s ou 25m, parando ao concluir/sem entrega ativa. A aba mostra
   quem está em rota, há quanto tempo atualizou ("há 35s"),
   velocidade/bateria, alerta visual se atrasado/sem sinal e
   atualiza sozinha a cada 15s com a aba aberta. Toque num
   entregador p/ ver entregas ativas e a rota do dia (km, início/
   fim, trajeto). O desenho é esquemático (pontos relativos, sem
   ruas): a CSP da base bloqueia iframe/biblioteca de mapa externo,
   então o ponto de verdade abre pelo link "Abrir no Maps".
   Configurável em Extras → Configurações do Painel → Rastreamento
   (ligar/desligar, intervalo, alerta sem sinal).
8. **Relatórios** (administrador) — período com tempo médio,
   atrasadas, por entregador, por status, por forma de recebimento,
   valores a acertar, não entregues com motivo e por bairro.
   Declarados no manifesto: entram automaticamente na área central
   quando o módulo Relatórios está instalado.

**Comprovante**: ao confirmar a entrega, registra quem recebeu, o
código de confirmação do cliente, foto (reduzida no aparelho antes
de enviar) e o recebimento (forma, valor e troco) — código,
assinatura e foto exigíveis por configuração. **WhatsApp**: botão
abre `wa.me` com a mensagem pronta dos templates configurados
(saiu/pronto para retirada/entregue/código), montada pelo Painel;
nada é enviado
automaticamente.

## Arquitetura

- A tela do módulo é **só apresentação**: nenhum SQL nem credencial da
  base no módulo. Tudo transita pelo Painel Master
  (`index.php?api=modulos&route=entregas/...`, chave da instalação
  gravada no deploy em `application/cache/pm_mapos-entregas_painel.json`,
  nunca no navegador).
- Backend no Core: rotas `entregas/*` (contrato completo em
  `docs/FLUXOS.md` deste módulo). Venda/OS/PDV de origem são lidos
  pelo Painel; a tela nunca fala direto com a base.
- Permissões próprias: `pmEntregas` (operação do dia) e
  `pmEntregasAdmin` (cadastro de entregador, regerar código, fechar
  acerto, financeiro do acerto e relatórios), reconferidas pelo
  Painel no banco da base — a flag do navegador nunca basta.
- Configurações na central (Extras → Configurações do Painel), no
  `configSchema` do manifesto igual ao backend: comprovante
  (dígitos/exigir código, assinatura e foto, tamanho da foto),
  taxas (padrão, por bairro `Bairro=valor`, por distância
  `3=5,00`/`0-5=8,00`, grátis acima de), operação (prazo padrão,
  limite da lista, endereço da loja, app de navegação), templates
  de WhatsApp (saiu/retirada/entregue/código, marcadores `{cliente}`,
  `{entrega}`, `{codigo}`, `{entregador}`, `{previsao}`, `{valor}`,
  `{endereco}`), financeiro do acerto e relatórios centralizados.
- Layout: tema da base (`--mapos-*`), bordas na cor dos botões do
  tema, CSS embutido com nonce idêntico ao arquivo externo, reforço
  `@layer shell` completo, zero `style=`/JS inline, JS pela rota
  `entregas/asset_js` com reserva em `assets/js/` e banner se o JS
  não carregar, celular primeiro sem rolagem lateral, ajuda "?",
  rodapé de integração com versões.

## Limites honestos

- A rota é a ordem manual das paradas (↑ ↓): não há otimização
  automática de trajeto; o Mapa ao vivo é esquemático (sem ruas,
  CSP da base) e a navegação abre no Google Maps/Waze do aparelho.
- GPS só com o app aberto e permissão concedida: tela bloqueada/
  app fechado pode pausar o envio (limite do navegador/PWA) e aí o
  Mapa ao vivo marca atrasado/sem sinal.
- Distância é informada manualmente (ou vem da origem): sem
  geocodificação, a faixa de distância só vale com o km preenchido.
- Foto do comprovante exige internet na hora de confirmar; sem ela,
  confirme sem foto se a configuração não exigir — não há
  comprovante avulso pós-entrega (a rota é de leitura).
- Requer o backend `entregas/*` no Painel (Core ≥ 1.6.15): sem ele, a
  tela mostra o erro com a URL chamada em vez de falhar em silêncio.

Contrato do backend e fluxos detalhados: `docs/FLUXOS.md` deste módulo.

Privacidade: política completa no app do entregador, no Perfil do
app web e no rodapé do rastreio do cliente (localização só com o
entregador online; Meu bolso só no aparelho/backup Google dele).
Resumo em `docs/FLUXOS.md` (§ Privacidade).
