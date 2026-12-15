# Wiki — Pedidos, Insumos & Trocas

Pedidos do cliente e de estoque, trocas do cliente e pedidos recebidos do site (com anexo), ligados ou não a uma venda ou OS, com conversão para venda ou OS uma vez só. NF-e e troca com fornecedor ficam no módulo Compras.

**Onde fica:** Menu Extras → Pedidos & Trocas, na base.

![Pedidos, Insumos & Trocas: lista e conversão (ilustração fiel da tela, modo escuro, marcações numeradas, dados de exemplo)](wiki/pedidos-trocas-lista.png)

*Pedidos, Insumos & Trocas: lista e conversão (ilustração fiel da tela, modo escuro, marcações numeradas, dados de exemplo)*

**Marcações da imagem:** 1. Novo pedido ou troca, 2. Pedido do cliente c/ aprovação, 3. Convertido não converte de novo

## Recursos

- **Pedidos do site.** O que a pessoa envia no formulário do site cai na aba Do site, com contador de novos, contato, mensagem e foto/arquivo anexado (ver e baixar, só logado). Dá para virar pedido, abrir OS com o anexo junto ou virar venda — uma vez só — e cadastrar o cliente ou o produto da arte antes, sem fechar o pedido do site.

- **Três tipos de registro.** Pedido do cliente e Troca do cliente, com cliente obrigatório, e Pedido de estoque, sem cliente, para reposição interna. A origem em venda ou OS é opcional em todos.
- **Busca e cadastro rápido.** Cliente por nome, documento ou telefone, com setas e Enter, ou cadastro em modal sem sair da tela, já ficando selecionado. Produto também tem busca e cadastro rápido, e há aba de cadastro rápido de cliente, produto e usuário.
- **Troca simples.** Só cliente e valor base. Sabendo a venda ou OS, o modal Sei a venda/OS lista itens e serviços dela para selecionar a devolução, com quantidade e valor editáveis.
- **Destino do crédito da troca.** Finalizar como saldo de troca para uso futuro, separado do limite do crediário, ou abater na conversão para a venda ou OS nova. Excesso de crédito na conversão também vira saldo.
- **Converter ou importar.** Converter em venda ou OS nova, ou importar os itens para venda ou OS existente, com o crédito aplicado como desconto e valor, produto e pedido registrados nas observações para rastreio.
- **Conversão única.** Pedido convertido não converte de novo: a tela esconde converter e importar, mostra o destino e a segunda tentativa é recusada indicando destino, número, data e usuário. Falha no meio é retomável no mesmo destino, sem duplicar itens.
- **Aprovação.** O pedido nasce aguardando aprovação, com opção de aprovar na hora da criação e botão Aprovar na lista.
- **Lista resumida e detalhes.** Cada registro mostra código, tipo, cliente, data, total e status, com filtro por tipo e busca que também encontra item e observação. Itens, observações e ações ficam em Detalhes.
- **Financeiro do pedido.** Nos detalhes: líquido a faturar, crédito da troca e destino, destino convertido e estado do faturamento. Converter cria a venda ou OS aberta; o lançamento só nasce ao faturar na base, e Verificar faturamento marca o pedido como faturado.
- **Imprimir o pedido.** No padrão de documentos da base, com cabeçalho da empresa, cliente, itens e totais.
- **Últimas vendas do produto.** Na troca, veja as últimas vendas do produto, com data, forma de pagamento e cliente, para vincular a venda de origem; ou gere a troca sem venda mesmo.
- **Relatórios.** Pedidos e trocas do período, com bruto, abatido, líquido e faturados, e exportação. Também entram na área central de Relatórios, se instalada.

## Casos de uso (passo a passo)

### Cliente pediu pelo site e mandou a arte

1. Abra a aba Do site e veja o anexo (arte/foto).
2. Cadastre o produto com descrição e preços, se ainda não existe.
3. Vire pedido (já entra com o produto) ou abra a OS — o anexo vai junto p/ a OS.

### Cliente encomendou uma peça

1. Crie um Pedido do cliente e busque ou cadastre o cliente.
2. Adicione os itens e aprove na hora ou deixe aguardando aprovação.
3. Quando a peça chegar, converta em venda ou OS, ou importe para a OS existente.

### Troca sem saber a venda

1. Crie a Troca do cliente com cliente e valor base.
2. Finalize como saldo de troca para uso futuro.
3. Na próxima compra, o saldo abate sem mexer no limite do crediário.

### Troca já saindo com produto novo

1. Na troca, use Sei a venda/OS e selecione o item devolvido.
2. Informe o produto ou serviço novo e converta.
3. A venda ou OS abre com o item lançado e o crédito abatido.

## Configurações e permissões

- Status inicial de novos pedidos: aberto, em cotação ou aprovado
- Retorno automático ao estoque nas trocas
- Permissões separadas: ver, criar, editar e cancelar, aprovar, converter, excluir e relatórios
- Pedidos do site usam as mesmas permissões: ver/baixar anexo, editar (atender/arquivar) e converter

## Atenção

- Pedido do site convertido não vira outro destino; cadastrar cliente/produto não fecha o pedido do site.

- NF-e, XML e troca ou devolução com fornecedor não ficam aqui: use o módulo Compras. Registro antigo de troca com fornecedor continua visível como legado, sem ação.
- Depois de faturar a venda ou OS com troca vinculada, só administrador edita o pedido de troca.
- Excluir é travado se o pedido já foi convertido, faturado ou teve troca aplicada.
- Pedido de estoque é reposição interna e não gera conta a receber.

---

Esta página é gerada do bloco `wiki` do `mapos-module.json`, a mesma fonte que alimenta a Wiki do Painel, a Wiki nas configurações do módulo na base e o detalhe/Wiki automática da PM Store. Ao mudar um recurso, atualize o manifesto e esta página juntos.
