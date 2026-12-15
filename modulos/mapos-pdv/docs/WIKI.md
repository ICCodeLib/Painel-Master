# Wiki — PDV / Frente de Caixa

Frente de caixa rápida, com ou sem mouse, que vende mesmo sem internet e sincroniza depois. Tem Retaguarda para o uso diário e instalador para o caixa no Windows.

**Onde fica:** Menu Extras → Frente de Caixa: PDV abre a tela do caixa em janela própria e Retaguarda é o uso diário. Instalador, caixas, terminais e configurações ficam em Extras → Configurações do Painel → PDV.

![Frente de caixa do PDV (ilustração fiel da tela, modo escuro, marcações numeradas, dados de exemplo)](wiki/pdv-caixa.png)

*Frente de caixa do PDV (ilustração fiel da tela, modo escuro, marcações numeradas, dados de exemplo)*

**Marcações da imagem:** 1. Toque ou bipe p/ adicionar, 2. Venda atual item a item, 3. Total e pagamento aqui

## Recursos

- **Abertura e fechamento do caixa.** Login do operador com ID, crachá, CPF ou e-mail e a senha do PDV definida pelo administrador. Caixa fechado não abre a tela de venda: entra, abre com número automático das configurações, malote opcional e fundo de troco. Fechar pede senha do operador ou de administrador, confere esperado e contado por forma com a diferença e gera a Redução Z numerada, perguntando se quer imprimir.
- **Venda rápida sem mouse.** Busca de produto por código, nome ou EAN com o campo focado: leitor de código de barras, setas e Enter inserem, produto repetido soma na mesma linha e há grade de produtos rápidos clicáveis. Atalhos F2 buscar, F3 importar, F4 cobrança, F5 ler código, F6 desconto, F7 cliente, F8 cancelar venda, F9 tela cheia e Esc voltar.
- **Itens, preços e descontos.** Quantidade e preço editáveis, desconto por item e no total com o máximo configurado, e cancelar item com motivo registrado. Campos de valor só aceitam número, com máscara em reais e teclado numérico no celular.
- **Cliente quando precisa.** Na venda comum o cliente nem aparece e o espaço fica para os itens. F7 chama a busca por nome, documento ou telefone, com cadastro rápido em modal e o ponto do termômetro do crediário. Sem identificação, a venda vai para o cliente padrão configurado ou para Consumidor Final.
- **Cobrança em modal.** F4 abre o pagamento com formas, valores, recebido e troco, avançando com Enter até finalizar. Dinheiro, Pix, cartão de crédito e débito e fiado, conforme as formas ativas.
- **Importar pedido e OS.** Bipe ou digite o QR ou código da OS ou do pedido na pesquisa, ou use F3 para buscar por número ou cliente com prévia. Os itens entram identificados com a origem, o crédito de troca vira desconto sem duplicar, o pedido fica marcado faturado e a OS é faturada na própria base, sem criar venda duplicada.
- **Sangria e suprimento.** Retirada e entrada de dinheiro com valor e motivo. Por padrão exigem autenticação de administrador da Frente de Caixa no ato, sem trocar o usuário logado, o turno nem a venda em andamento.
- **Comprovante.** Imprimível em bobina de 58 ou 80 mm ao finalizar, com reimpressão nas últimas vendas do turno. O layout é editável nas configurações, com prévia ao vivo: empresa e logo, cabeçalho, campos exibidos, rodapé, fonte, vias, QR da venda ou OS e chave Pix.
- **Offline com fila.** Sem conexão, o caixa vende pelo cache de produtos, clientes e configurações, imprime o comprovante marcado OFFLINE e sincroniza sozinho ao reconectar, sem duplicar. Divergência de preço, estoque ou turno vira conflito para o administrador aceitar, ajustar ou descartar na Retaguarda, sem travar a fila.
- **Chamadas e mensagens.** F10 chama o cliente na TV escolhida, de forma educada; F11 chama o supervisor com motivos rápidos de troco, sangria, ajuda, gerente e situação com cliente; emergência avisa supervisão, caixas e Retaguarda. Mensagem do administrador aparece em faixa discreta, sem cobrir a venda, para confirmar, recusar ou fechar.
- **Retaguarda do dia a dia.** Turnos e caixas abertos, fechar caixa offline com motivo, sincronização e conflitos, conferência dos fechamentos com aprovação ou divergência com motivo e reimpressão da Redução Z, relatórios, mensagens e chamadas com diagnóstico de entrega.
- **Instalador do caixa.** Download genérico, por caixa ou por terminal, com as opções de iniciar com o Windows, atalho, tela cheia, impressora padrão e impressão silenciosa e automática. Gerar token novo de terminal invalida o instalador antigo dele. No PDV instalado há configurações locais e diagnóstico do aparelho: rede, impressora, banco local e registros.
- **Tela cheia, caixa direto e protetor.** Tela cheia só do PDV e endereço direto do caixa, sem os menus da base, para atalho próprio. Fundo configurável e protetor de tela por inatividade em tela cheia ou no caixa direto, inclusive com a programação da TV Corporativa, voltando com qualquer tecla sem perder a venda.
- **Relatórios.** Vendas do caixa, fechamentos e Redução Z, sincronização offline e chamadas e mensagens, também na área central de Relatórios se instalada.

## Casos de uso (passo a passo)

### Abrir, vender e fechar

1. Entre com seu ID e senha do PDV e abra o caixa com o fundo de troco.
2. Bipe ou busque os produtos; Enter insere e o foco volta à busca.
3. F4 abre a cobrança: informe as formas e o recebido e finalize.
4. No fim do turno, feche conferindo o contado e imprima a Redução Z se quiser.

### Receber uma OS pronta no caixa

1. Bipe o QR da etiqueta da OS na pesquisa, ou use F3 e busque pelo número.
2. Confira a prévia com cliente, itens e total e confirme a importação.
3. Cobre no modal: a OS é faturada na base, sem venda duplicada.

### Caiu a internet no meio do movimento

1. Continue vendendo: o caixa usa o cache e marca o comprovante como OFFLINE.
2. Acompanhe as pendências na barra de status.
3. Ao voltar a conexão, a fila sincroniza sozinha; conflito, se houver, o administrador resolve na Retaguarda.

### Precisou de troco ou de ajuda

1. Use F11 e escolha o motivo, como troco ou sangria.
2. O pedido aparece no destino do supervisor, sem travar a venda.
3. Sangria e suprimento pedem a senha de administrador no ato.

## Configurações e permissões

- Venda: nome padrão do caixa, exigir cliente, desconto máximo, cliente padrão e prazo do fiado
- Formas de pagamento ativas no caixa
- Quem pode dar desconto, cancelar item ou venda e fechar o caixa; sangria e suprimento exigindo administrador
- Comprovante: largura do papel, cabeçalho, rodapé, empresa, campos exibidos, QR e chave Pix, com prévia ao vivo
- Instalador e terminal: impressora padrão, impressão silenciosa e automática, iniciar com o Windows, atalho e tela cheia
- Comunicação: TV da chamada de clientes e destino do supervisor; aparência e protetor de tela
- Permissões: caixa, Retaguarda, desconto, cancelar venda, devolução e estorno, relatórios e exportar

## Atenção

- Cartão e Pix são registro manual do recebimento: sem TEF e sem gateway. Confira o comprovante da maquininha ou do Pix antes de finalizar.
- Fiado e crediário são bloqueados offline, e sangria e suprimento também; a venda continua.
- Offline exige primeiro acesso online para baixar o cache, no mesmo navegador e perfil: limpar os dados do site apaga cache e fila não sincronizada.
- A impressora é a impressão do navegador em 58 ou 80 mm, sem gaveta automática; confira o layout na sua bobina.
- Importar pedido exige o módulo Pedidos & Trocas instalado na base; o PDV funciona sozinho sem ele.
- Quem fechou o caixa não aprova o próprio fechamento havendo outro administrador; administrador único aprova com exceção registrada.

---

Esta página é gerada do bloco `wiki` do `mapos-module.json`, a mesma fonte que alimenta a Wiki do Painel, a Wiki nas configurações do módulo na base e o detalhe/Wiki automática da PM Store. Ao mudar um recurso, atualize o manifesto e esta página juntos.
