# Crediário do Cliente — funcionamento e contrato

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo `mapos-pagar-depois` v1.0.8, independente. Nome de exibição:
**Crediário do Cliente** (antes "Pagar Depois"; slug/rotas/tabelas/
permissões/chaves mantidos). Backend no Core:
`docs/PAGAR-DEPOIS-BACKEND.md` (rotas `crediario/*`, tabelas
`app_crediario_*`, valores em centavos, dados só pelo Painel;
cliente/OS/venda nativos só pela APIv2).

## Regras

- Limite efetivo = limite próprio do cliente; sem ele, o
  `limite_padrao` da central (Extras → Configurações do Painel).
  Utilizado (dívida do limite) = soma dos efeitos só do limite
  (uso +, pagamento/estorno −, ajuste com sinal, pagamento no ato
  0; saldo de troca fora). Disponível =
  limite − utilizado (pode ficar negativo se estourar).
- Acima do limite: `exigir_admin_acima_limite` (padrão ligado) barra
  quem não é admin; `permitir_estourar_confirmacao` (padrão
  desligado) permite com confirmação na tela. Sem permitir, bloqueia.
- Vencimento de cada uso = hoje + `prazo_padrao_dias`. Vencido é
  calculado por FIFO: pagamentos/estornos cobrem os usos mais
  antigos primeiro.
- **Saldo de troca separado do limite (v1.0.18)**: crédito de
  troca (`credito_troca`/`uso_saldo`, `saldo_troca_centavos`) não
  abate dívida nem aumenta o disponível; uso do saldo não consome
  limite e o faturamento valida o limite só sobre a diferença.
- Pagamento maior que o saldo pede confirmação (excedente =
  crédito do cliente). Ajuste e estorno: só admin, motivo obrigatório.
- Termômetro: verde padrão; só admin altera. Exibição é um ponto
  pequeno e sem texto nos seletores de cliente do PDV, Pedidos e
  Equipamentos (backend expõe `crediario{termometro,limite,
  utilizado,disponivel,vencido}` em `pdv/clientes`,
  `equipamentos/clientes` e `mapos/clientes` só para os módulos
  nossos). Nunca em comprovante/documento do cliente.

## Faturamento

- **PDV**: forma Fiado = Crediário do Cliente. Com o módulo implantado, a
  finalização valida o limite antes de criar a venda na base
  (`CREDIARIO_LIMITE` 403/409, `CREDIARIO_CONFIRMAR` 409 pede
  confirmação e o caixa reenvia com `crediario_confirmado`), registra
  o uso idempotente pelo uuid da venda e mostra o disponível ao
  selecionar o cliente. Sem fiado e com cliente identificado,
  registra pagamento no ato (histórico). Cancelar a venda estorna o
  uso. Sem o módulo implantado, o fiado do PDV segue como antes
  (sem limite) — instale o Crediário do Cliente para ligar o controle.
- **OS/venda nativas (v1.0.5)**: ponto exato do fluxo — botão
  **Faturar** no cabeçalho de `vendas/visualizar.php`/
  `os/visualizar.php` abre o modal `#faturar-venda`/`#faturar-os`;
  os campos têm `form="form-faturar"` e o submit é AJAX
  (`data-os-acao="faturar"` → POST `vendas/faturar`/`os/faturar`,
  que cria o lançamento, marca faturado e responde JSON com
  `redirecionar`). A forma nativa é lista fixa validada no servidor
  (`OS_FORMAS_PAGAMENTO`: Dinheiro, Pix, Cartão de Crédito/Débito,
  Boleto, Depósito, Cheque) — **não existe forma "crediário"
  aceita pela base, nem gancho na APIv2**. Caminho entregue (patch
  leve reversível do cabeçalho + asset do módulo, sem editar
  controller/view nativos além do bloco marcado): o modal ganha o
  bloco **Usar Crediário do Cliente** em **uma linha discreta, sem
  caixa/borda** (v1.0.8, captura do Edgar — a caixa anterior fazia o
  modal pedir rolagem): checkbox + ponto do termômetro + "disp. R$ X"
  e, marcando, o **valor** total/parcial aparece **inline na própria
  linha** (sugestão = menor entre total e disponível), sem empurrar o
  modal. Sem disponível, linha apagada e checkbox desabilitado com
  motivo curto ("sem limite"/"limite usado") quando a configuração
  não permite estourar o limite; permitindo (confirmação/admin),
  continua marcável. Sem limite total,
  devendo, vencido nem textos longos no modal — esses detalhes
  ficam na ficha do cliente e na página do módulo. Ao faturar, o JS intercepta o submit (capture,
  antes do motor nativo) **só com permissão do módulo**:
  1. pré-valida o limite fresco pelo Painel (acima do disponível:
     exige admin / bloqueia / confirma, conforme a central — nada
     fatura se barrar);
  2. fatura pelo endpoint nativo com os mesmos campos (uso total:
     forma **Boleto a receber**, sem "já recebido", vencimento
     sugerido = hoje + prazo do crediário, editável; parcial: forma
     escolhida vale para o restante);
  3. registra o **uso** idempotente (`uuid`
     `nativo-uso-venda-<id>`/`nativo-uso-os-<id>`, origem vinculada,
     forma `pagar_depois`) e, se o restante foi marcado recebido, o
     **pagamento no ato** do restante (`nativo-ato-...`, forma
     nativa mapeada; Depósito→transferência, Cheque→outra c/ obs.).
  Sem usar o crediário e com "Já foi recebido", registra só o
  pagamento no ato do total; sem recebido (a receber comum), não
  registra ato (não houve pagamento). Se o registro falhar **após**
  faturar, o modal fica aberto com o erro e clicar Faturar de novo
  tenta **só o registro** (uuid idempotente no backend, inclusive
  sem revalidar limite no reenvio) — nunca fatura duas vezes.
  Limites honestos: o lançamento financeiro nativo é **único**
  (total da venda/OS); no parcial ele fica com a forma do restante
  e o vencimento informado, e a parte do crediário vive na
  movimentação do módulo (vencimento pelo prazo) — a base não
  divide o lançamento. Cancelar/excluir venda/OS já faturada na
  base **não** estorna o uso automaticamente (sem gancho): estorne
  na tela do módulo (admin, com motivo). Sem permissão
  `pmPagarDepois`, bloco e interceptação não existem e o modal
  nativo funciona como antes.

## Telas nativas da base (v1.0.5)

Integração por patches leves e reversíveis do manifesto (backup
prévio; desativar/desinstalar remove o bloco marcado; sem
permissão `pmPagarDepois` nada aparece e a tela nativa não muda).
Assets `pm_pagar_depois_clientes.js/css` chamam os `ajax_*` do
controller, que chama o Painel server-side:

- Lista de clientes (`clientes/clientes.php`): ponto do
  termômetro + saldo devedor ao lado do nome, via
  `ajax_resumos` → `crediario/resumos` (lote, máx. 100 ids).
- Ficha do cliente (`clientes/visualizar.php`, após as abas):
  painel com limite/devendo/disponível/vencido, edição de
  limite/termômetro só admin (`ajax_salvar_cliente`), recebimento
  (`ajax_pagamento`, confirmação se maior que o saldo) e histórico
  (`ajax_movimentacoes`), sem sair do cliente.
- Formulário de venda/OS (`vendas/formulario.php`,
  `os/formulario.php`): ponto + disponível ao selecionar o cliente
  no autocomplete nativo (observa o oculto `clientes_id` por
  evento, MutationObserver e polling leve, pois o autocomplete
  grava `.value` sem evento em alguns fluxos).
- Cabeçalho da venda/OS (`vendas/visualizar.php`,
  `os/visualizar.php`): ponto ao lado do link do cliente + bloco
  do crediário no modal Faturar (acima).
- Editar cliente (`clientes/formulario.php`, patch após o
  `</form>`; o JS move a seção para dentro do formulário, antes
  dos botões): seção Crediário do Cliente **só admin** com
  limite próprio/termômetro/saldo; ao salvar, se mudou, grava no
  Painel **antes** do POST nativo — se o crediário falhar, o
  cliente não salva e o erro aparece na seção; formulário nativo
  inválido não salva o crediário antes da hora. Cadastro novo não
  mostra (sem id ainda). Sem admin/permissão, nada aparece.
- PDV/Pedidos/Equipamentos: ponto já existia nos seletores.

A página do módulo virou consulta/recebimentos/relatórios: a
edição de limite/termômetro saiu dela (fica no cliente — edição e
ficha); uso manual continua como exceção/correção.
Impressões/documentos do cliente nunca exibem termômetro nem saldo.

## Permissões e configurações

Ver README do módulo. Configurações só na central; sem tela
paralela. Relatórios em `pagar_depois/relatorios` (admin/gerente).

## Essenciais 2026-12-12 (sem subir versão)

- Permissões por ação conferidas no Painel no banco da base:
  receber `pmPagarDepoisReceber`, cobrar `pmPagarDepoisCobrar`,
  limite/prazo/ajuste/estorno/renegociar `pmPagarDepoisLimite`
  (ou admin real), exportar `pmPagarDepoisExportar`, relatórios
  `pmPagarDepoisRelatorios`. A flag `usuario_admin` vinda da tela
  não autoriza mais nada neste módulo.
- Cobrança: fila com multa % + juros %/mês pró-rata (config),
  promessa de pagamento e link `wa.me` pronto; nenhum envio
  automático. Pix da config na mensagem e no extrato.
- Renegociar baixa a dívida atual numa movimentação própria e
  recria o saldo em parcelas com vencimento próprio (histórico
  antigo intacto; limite não é revalidado porque a dívida não
  muda). Prazo por cliente vale p/ uso sem data própria.
- Estorno por origem devolve o uso de venda/OS/pedido cancelado
  sem duplicar; divergências listam usos cuja origem está
  cancelada, não faturada ou ilegível, com ação de estornar.
