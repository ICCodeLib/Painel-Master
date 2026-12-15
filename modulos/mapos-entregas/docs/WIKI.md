# Wiki — Entregas e Delivery

Organiza entregas e retiradas do dia: quadro do dia, viagens, entregadores próprios e externos, rota, comprovante, app do entregador, rastreio para o cliente e acerto dos valores.

**Onde fica:** Menu Extras → Entregas e Delivery, na base. O botão de moto na OS, na venda e no pedido gera a entrega ou retirada já preenchida. O entregador usa o app dele, no endereço /entregador.

![Master Entregas: corrida em andamento e finalizar (captura real do app, modo escuro, sem dados pessoais)](wiki/app-entregador-corrida.png)

*Master Entregas: corrida em andamento e finalizar (captura real do app, modo escuro, sem dados pessoais)*

**Marcações da imagem:** 1. Corrida em andamento no app, 2. Finalizar com código e foto, 3. Valores e rota do entregador

## Recursos

- **Quadro do dia (kanban).** Colunas Aguardando, Atribuída, A caminho, Entregue, Não entregue e Cancelada, com total a receber por coluna e selo de atrasada. Arraste o card ou use os botões dele: os dois fazem a mesma coisa, o que ajuda no celular.
- **Nova entrega ou retirada.** Escolha Entregar ou Retirar. A origem pode ser venda, OS, pedido, compra ou PDV: informe o número e o cliente e o valor a receber vêm preenchidos. Avulsa busca o cliente cadastrado ou preenche na mão. Retirada pede só cliente, valor, prazo e observações, sem endereço, taxa nem entregador.
- **Taxa de entrega.** Sai do bairro, da faixa de distância ou do valor padrão, com prévia no formulário e gratuidade acima de um valor. Dá para digitar outra taxa; zero é sem taxa. O valor a receber é o que o entregador cobra na porta; zero é já pago.
- **Botão de moto.** Na OS, na venda e no pedido ou troca, o botão só com o ícone de moto gera a entrega ou retirada com cliente, endereço, itens e valor. Também dá para vincular a origem depois.
- **Viagens.** Agrupa entregas abertas de entrega, OS, pedido e compra na mesma saída: cria a viagem, vincula e remove entregas, atribui o entregador e conclui, cancela ou reabre. O selo da viagem aparece no card e na lista.
- **Entregadores próprios e externos.** Cadastro com veículo, placa, disponibilidade e aplicativo de navegação preferido. Externo de Uber, 99, iFood ou outro guarda a plataforma, quem pediu (loja ou cliente) e o código da corrida, com selo no card. Quem tem histórico não é excluído, é desativado.
- **Rota do dia.** Paradas do entregador na ordem de entrega, reordenáveis com as setas e salvas. Cada parada e a rota completa abrem no Google Maps, Waze ou Apple Maps; o Waze abre a primeira parada.
- **Comprovante de entrega.** Ao confirmar, registra quem recebeu ou retirou, o código de confirmação do cliente, foto e o recebimento com forma, valor e troco. Não entregue e Cancelar pedem o motivo.
- **WhatsApp com mensagem pronta.** Botão abre a conversa com o texto configurado de saiu para entrega, pronto para retirada, entregue ou código. Nada é enviado automaticamente por esse botão.
- **App do entregador.** Acesso instalável só para Entregas, com login e senha ou código de acesso gerado no cadastro. O entregador vê só a fila dele: rota no mapa, aceitar, iniciar, concluir com código e foto, valores a receber e pagos, perfil, histórico e mensagens com a loja. Revogar a sessão ou trocar a senha derruba o acesso na hora.
- **Mapa ao vivo e rastreio do cliente.** Com entrega a caminho, o app envia a posição de tempos em tempos e a aba Mapa ao vivo mostra quem está em rota e há quanto tempo atualizou, com alerta de atraso ou sem sinal. No detalhe da entrega, o link de rastreio abre sem login para o cliente acompanhar; gerar de novo invalida o anterior e, depois da entrega, a página avisa que finalizou e mostra o contato da loja com botão de WhatsApp.
- **Mensagens dos entregadores.** Conversa com cada entregador na aba Mensagens, com contador e aviso de mensagem nova e de vale pedido. Responder vai para o app dele e marca como lida.
- **Acerto e pagamento do entregador.** Acerto por entregador e dia, com o esperado em dinheiro e o fechamento informando o que foi entregue ao caixa. A aba Pagamentos tem a tabela de valores por modalidade, bairro, distância e urgência, os entregues a pagar e pagos por período e a geração do pagamento com conta a pagar, sem pagar a mesma entrega duas vezes.
- **Relatórios.** Por entregador, tempo médio, atrasadas, não entregues com motivo, por bairro, por forma de recebimento e valores a acertar. Também entram na área central de Relatórios, se instalada.

## Casos de uso (passo a passo)

### Mandar uma OS para entrega

1. Na OS, toque no botão de moto e confira cliente, endereço e valor.
2. No quadro do dia, atribua o entregador.
3. Quando ele sair, marque Saiu p/ entrega e avise o cliente pelo WhatsApp.
4. Na volta, confirme Entregue com quem recebeu, código, foto e recebimento.

### Organizar a saída da tarde

1. Crie uma viagem na aba Viagens.
2. Vincule as entregas abertas que vão na mesma saída.
3. Atribua o entregador e confira a ordem na Rota do dia.
4. Acompanhe pelo quadro e pelo Mapa ao vivo.

### Cliente retirando na loja

1. Crie a retirada a partir da venda, OS ou pedido.
2. Avise pelo WhatsApp de pronto para retirada.
3. Quando o cliente chegar, confirme com o botão Retirado, com quem retirou e o recebimento.

### Fechar o dia do entregador

1. Abra o acerto do entregador no dia.
2. Confira o esperado em dinheiro e o que ele entregou ao caixa.
3. Feche o acerto: a diferença fica registrada e gera os lançamentos configurados.

## Configurações e permissões

- Comprovante: exigir código de confirmação, nome de quem recebeu e foto, dígitos do código e tamanho máximo da foto
- Taxas: padrão, por bairro, por distância e grátis acima de um valor; prazo padrão e endereço da loja como origem da rota
- Textos de WhatsApp de saiu, pronto para retirada, entregue e código, e aviso de próxima da fila
- Rastreamento: ligar, intervalo da posição e alerta sem sinal; mostrar ou não o valor da entrega ao entregador
- Acerto: conferência do recebido, vale do entregador, lançamentos no fechamento e forma e vencimento do pagamento ao entregador
- Permissões: operação do dia e administração (cadastro de entregador, acesso ao app, fechar acerto, pagamentos e relatórios)

## Atenção

- A rota é a ordem manual das paradas: não há otimização automática de trajeto, e o Mapa ao vivo é esquemático, sem ruas; o ponto de verdade abre no Maps.
- A localização só vai com o app aberto, online e com permissão: tela bloqueada ou app fechado pode pausar o envio e o mapa marca atrasado ou sem sinal.
- A distância é informada na mão ou vem da origem: sem o km preenchido, a taxa por distância não vale.
- A foto do comprovante precisa de internet na hora de confirmar; sem ela, confirme sem foto se a configuração permitir.
- O código de acesso do entregador aparece uma única vez ao gerar; gerar outro derruba a sessão dele.

---

Esta página é gerada do bloco `wiki` do `mapos-module.json`, a mesma fonte que alimenta a Wiki do Painel, a Wiki nas configurações do módulo na base e o detalhe/Wiki automática da PM Store. Ao mudar um recurso, atualize o manifesto e esta página juntos.
