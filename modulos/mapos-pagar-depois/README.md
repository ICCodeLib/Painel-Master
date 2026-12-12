# Crediário do Cliente — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → Crediário do Cliente** da base (MapOS, rota
`pagar_depois`, sem prefixo — nome próprio, sem colidir com
controller nativo; ícone Lucide `circle-dollar-sign`). Versão **1.0.1**, PHP 8.2+, Painel Master 1.0.1+.

**Módulo independente, sem `requiresModules`.** Tela só de
apresentação: todos os dados transitam pelo Painel Master
(`crediario/*`), nunca SQL nem credencial da base no módulo.
Valores monetários em centavos nas respostas. Contrato completo:
`docs/PAGAR-DEPOIS.md` (módulo) e `docs/PAGAR-DEPOIS-BACKEND.md`
(Core).

## O que faz

- **Limite por cliente** (próprio, editável só por admin ao editar
  o cliente) ou **limite padrão** da central de
  configurações para quem não tem limite próprio. Saldo
  **utilizado/disponível** e vencidos por cliente. A página do
  módulo é consulta/recebimentos/relatórios (sem edição duplicada
  de limite).
- **Termômetro do cliente** verde (padrão) / amarelo / vermelho,
  editável só por admin ao editar o cliente. Nos seletores de cliente
  dos módulos nossos (PDV, Pedidos, Equipamentos) aparece só como
  **ponto discreto**, sem texto/legenda — e **nunca** em comprovante
  ou documento do cliente.
- **Ao faturar**: no PDV, a forma **Fiado** é o Crediário do Cliente — valida
  o limite na finalização (acima do limite: bloqueia, exige admin ou
  pede confirmação, conforme a central), registra o uso e mostra o
  disponível no caixa. Sem fiado e com cliente identificado, o PDV
  registra **pagamento no ato** no histórico (ex.: "Pagamento da
  OS #123 em dinheiro"), sem consumir limite. No **faturamento
  nativo de venda/OS**, o modal Faturar ganha a opção **Usar
  Crediário do Cliente** em uma linha discreta sem caixa (checkbox +
  disponível; o **valor** total/parcial aparece inline ao marcar;
  sem limite total, devendo, vencido nem textos longos): pré-valida limite/permissão, fatura na base e registra
  o uso vinculado idempotente; o restante já recebido vira
  pagamento no ato. Sem usar e com "Já foi recebido", registra só
  o pagamento no ato. Detalhes/limites em `docs/PAGAR-DEPOIS.md`.
- **Recebimento posterior** parcial/total (forma + observação),
  liberando limite, com vencimento pelo prazo padrão e atrasados
  calculados por FIFO (pagamento cobre o uso mais antigo).
- **Histórico completo** (uso, pagamento, pagamento no ato, ajuste,
  estorno) com origem (OS/venda nº), forma, usuário e data;
  ajuste/estorno só admin, com motivo.
- **Relatórios** (`pagar_depois/relatorios`): clientes com saldo
  devedor, vencidos/atrasados, limite estourado, movimentações por
  período (por tipo + lista) e por termômetro.

## Configurações (Extras → Configurações do Painel)

`limite_padrao` (R$), `exigir_admin_acima_limite`,
`permitir_estourar_confirmacao`, `prazo_padrao_dias` —
declaradas no `configSchema` do manifesto; só admin da base altera.
O tema segue a escolha do MapOS (sem campo de tema).

## Permissões

`pmPagarDepois` (caixa + admin: usar no faturamento, recebimento,
histórico), `pmPagarDepoisAdmin` (só admin: limite, termômetro,
ajuste, estorno), `pmPagarDepoisRelatorios` (admin/gerente:
relatórios; liberável na central). Sem permissão, o item some do
Extras e a rota nega.

## Integração à tela de clientes, venda e OS (v1.0.5)

Patches leves e reversíveis do manifesto (backup prévio pelo
Painel; desativar/desinstalar remove; sem permissão
`pmPagarDepois` nada aparece e a tela nativa não muda):

- **Lista de clientes**: ponto do termômetro + "devendo R$ X"
  discreto só ao lado do nome (limite/disponível/vencido no
  `title`) — nunca sobre os ícones de ação.
- **Ficha do cliente**: **aba própria "Crediário do Cliente"** ao
  lado de Dados/OS/Vendas, com limite (próprio/padrão), devendo,
  disponível, vencido, **recebimento** e **histórico**; a aba
  **Dados nativa fica intacta** (dados do cliente não somem).
  Limite/termômetro editam-se ao **editar o cliente**.
- **Formulário de venda e de OS**: ao selecionar o cliente no
  autocomplete nativo, ponto do termômetro + disponível discreto
  sob o campo (observa o campo oculto `clientes_id`).
- **Cabeçalho da venda e da OS**: ponto do termômetro ao lado do
  cliente (limite/saldo no `title`, sem texto).
- **Modal Faturar da venda e da OS** (v1.0.8): **uma linha discreta,
  sem caixa/borda** — checkbox "Usar Crediário do Cliente" + ponto do
  termômetro + "disp. R$ X"; marcando, o **valor** (total/parcial)
  aparece **inline na própria linha**, sem empurrar o modal nem pedir
  rolagem. Sem disponível, a linha fica apagada e desabilitada com
  motivo curto ("sem limite"/"limite usado") quando a configuração
  não permite estourar o limite. Sem limite total, devendo, vencido
  nem textos explicativos no modal (detalhes na ficha/página do
  módulo), respeitando limite e permissões.
- **Editar cliente** (formulário nativo): seção Crediário do
  Cliente com limite próprio/termômetro/saldo, **só admin**,
  salvando junto com o cliente; cadastro novo não mostra (ainda
  sem id — defina após cadastrar, na edição).
- PDV, Pedidos e Equipamentos já exibiam o ponto nos seletores.

Termômetro é só o ponto colorido, sem texto/legenda chamativa, e
**nunca** em comprovante/documento do cliente. Dados só pelo
Painel (`crediario/resumos|cliente|cliente/salvar|uso|pagamento|
pagamento_no_ato|movimentacoes` via `ajax_*` do controller).

Nome de exibição desde a v1.0.3: **Crediário do Cliente** (antes
"Pagar Depois"); slug, rota `pagar_depois`, tabelas
`app_crediario_*`, permissões `pmPagarDepois*` e chaves mantidos.

## v1.0.9 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel na tela principal.

## Essenciais 2026-12-12 (v1.0.1)

Fila de cobrança no WhatsApp com multa/juros e promessa,
extrato imprimível com Pix, parcelar/renegociar dívida, prazo
por cliente e data por uso, estorno de uso de venda/OS
cancelada com alerta de divergências, exportar CSV/XLS e
permissões por ação (`pmPagarDepoisReceber/Cobrar/Limite/
Exportar`). Detalhe em `docs/PAGAR-DEPOIS.md`.
