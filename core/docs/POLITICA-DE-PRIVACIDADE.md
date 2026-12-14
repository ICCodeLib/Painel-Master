# Política de privacidade — Painel Master e Master Entregas

Atualizado em 13/12/2026.

Esta página explica, sem juridiquês, quais dados o Painel Master e o
app Master Entregas usam, para quê, e o que **não** é coletado.

## Quem cuida dos seus dados

Quem manda nos dados é a **loja** que usa o Painel (a empresa para
quem você entrega, ou de quem você é cliente). O Painel roda no
servidor dessa loja: cadastro, entregas, mensagens e pagamentos
ficam lá, não num servidor do desenvolvedor do programa.

O app Master Entregas não manda nada para o desenvolvedor. Ele só
conversa com o Painel da loja onde você foi cadastrado.

Se a loja tiver uma política própria publicada (link no site ou
passado pela central), ela vale junto com esta. Em caso de dúvida
sobre um dado seu, fale com a loja — é ela que pode ver, corrigir e
apagar.

## Entregador: o que vai para o Painel da loja

Para você receber corridas e a loja conseguir operar, o app envia
ao Painel da loja:

- **Cadastro**: nome, CPF, data de nascimento, celular, e-mail e
  endereço, mais a senha (guardada embaralhada, ninguém vê a senha
  original) e o aceite dos termos com data e hora.
- **Documentos e veículo**: as fotos que a loja pede (por exemplo
  selfie, CNH e documento da moto) e os dados da moto (placa,
  modelo, cor e ano). Servem para a loja conferir quem você é antes
  de liberar as corridas.
- **Chave Pix de recebimento**: titular, CPF/CNPJ do titular, tipo
  e chave, e o banco se você informar. É para a loja te pagar
  (repasse e vale). Trocar a chave pode pedir aprovação da loja.
- **Trabalho do dia a dia**: se você está online ou offline, as
  corridas que aceitou/recusou (com o motivo da recusa), os horários
  de cada etapa (chegou na coleta, coletou, saiu, chegou no cliente),
  ocorrências que você registra (com a foto, se anexar) e a
  comprovação da entrega (código de confirmação, foto e/ou
  assinatura do cliente, conforme a loja exigir).
- **Ganhos e acertos**: valores das corridas, vales pedidos/
  aceitos/recusados, repasses e confirmações de recebimento. Quem
  calcula e fecha esses valores é o Painel da loja, não o app.
- **Acesso**: registros de entrada na conta (quando entrou, se foi
  cadastro, recuperação de senha ou exclusão), para a loja conseguir
  investigar uso indevido da sua conta. O código de acesso e a
  sessão do app ficam guardados só de forma embaralhada no Painel.

## Localização: só com você online

Sua localização **só é enviada enquanto você está online** — o tempo
todo online, com ou sem corrida. Ficou offline, para na hora: o app
não envia posição nenhuma, nem em segundo plano, nem "só um
pouquinho".

Enquanto está online, vai a posição do GPS (latitude/longitude),
precisão, velocidade, direção, nível de bateria e o horário — de
minuto em minuto sem corrida, e mais seguido quando você está indo
para a coleta ou em rota. É isso que permite a loja saber quem está
perto para passar a corrida, acompanhar a entrega, montar a rota e
avisar o cliente que você está chegando. No aparelho, a notificação
"Rastreamento ativo" mostra quando isso está acontecendo.

Detalhes honestos:

- Sem internet, mas ainda online, as posições ficam guardadas no
  aparelho e são enviadas quando a conexão voltar (com o horário
  original). Se você ficar offline, nada novo é coletado.
- O histórico de posições é apagado automaticamente depois do prazo
  configurado pela loja (o padrão é 30 dias).
- O cliente que acompanha pelo link de rastreio vê só o andamento,
  seu primeiro nome e, quando a entrega dele é a próxima da fila e
  você está a caminho, uma posição **aproximada** no mapa. Ele não
  vê seu telefone, placa, nome completo nem endereço.
- Se você desligar a localização do aparelho ou tirar a permissão
  do app, a loja para de acompanhar — e pode não conseguir te passar
  corridas, porque ela não sabe onde você está.

## Meu bolso: seus dados pessoais ficam com você

O **Meu bolso** (ganhos particulares, custos, combustível, meta,
gráficos, abastecimentos com odômetro e litros) é seu, pessoal.
Esses lançamentos ficam **só neste aparelho**, num banco de dados
local do app. Eles **não vão para a loja nem para o Painel** — nem
os valores, nem as anotações, nem o consumo da sua moto.

Só existem três jeitos de esses dados saírem do aparelho, e todos
dependem de você:

1. **Você exportar ou compartilhar** o backup (arquivo JSON/CSV)
   para onde quiser — por exemplo, salvar na pasta do seu Google
   Drive pelo seletor de arquivos do Android, ou enviar uma cópia
   para você mesmo.
2. **Backup automático do Android** na sua conta Google, se ele
   estiver ligado nos ajustes do aparelho. Esse backup inclui só o
   banco do Meu bolso: sua sessão do app, senha e fila de envios
   pendentes ficam de fora.
3. **Troca de aparelho** pelo recurso de transferência do Android,
   que também leva só o banco do Meu bolso.

O app não tem login do Google embutido e não guarda senha da sua
conta Google. Se você apagar o app sem exportar o backup e sem o
backup do Android ligado, os lançamentos do Meu bolso se perdem —
a loja não tem cópia para te devolver.

Um cuidado: a corrida concluída pela empresa entra sozinha no Meu
bolso como "a receber", com o valor que a loja informou. Isso é só
uma cópia local para você controlar; editar ou apagar esse
lançamento no Meu bolso não muda nada no Painel da loja.

## Mensagens

As mensagens que você troca com a central pelo app ficam gravadas
no Painel da loja, ligadas à sua conta (e à corrida, quando for o
caso). O pedido de vale também vai por esse canal. A loja pode ler
essas conversas — é o canal de trabalho entre você e a central, não
é conversa privada.

A conversa com o cliente pelo app só existe durante a corrida ativa
e também fica registrada na loja. Avisos para o cliente (saiu para
entrega, código de confirmação, próxima da fila, entregue) podem ir
por WhatsApp quando a loja tem esse envio ligado, usando o telefone
que o cliente já deu para a loja.

Não mande por essas mensagens o que não tem a ver com o trabalho:
senha de banco, documento de outra pessoa, esse tipo de coisa.

## Pagamentos e Pix

Na entrega, o app mostra como cobrar: dinheiro (com troco), Pix da
loja (chave, QR e copia-e-cola), cartão na maquininha ou link de
pagamento, conforme a loja tiver configurado. Ao concluir, o app
informa ao Painel a forma de pagamento, o valor recebido, o troco e
a confirmação de recebimento quando você confirma que o Pix caiu.

O que o app **não** faz:

- Não guarda número de cartão do cliente, nem senha de banco de
  ninguém. Pagamento em cartão é na maquininha ou no link da
  empresa de pagamento que a loja contratou.
- Não guarda chave secreta nem senha de empresa de pagamento. Quem
  cria a cobrança Pix/link é o Painel da loja, com a conta dela; o
  app só mostra o QR/código que o Painel mandou.
- Não decide sozinho que um pagamento caiu. Vale a confirmação do
  Painel/banco da loja; a sua confirmação manual fica registrada
  como "confirmado pelo entregador".

Sua chave Pix de recebimento (a do Perfil) aparece para a loja
poder te pagar e, na sua tela, para você copiar/mostrar o QR. Ela
não é mostrada para os clientes das entregas.

## Dados do cliente que aparecem para você

Durante a corrida, o app mostra o que você precisa para entregar:
nome do cliente, endereço, telefone, itens/valor a cobrar e
observações. Isso é dado da loja, emprestado para a entrega. Use só
para entregar: não copie para agenda, não chame o cliente depois
para assunto particular e não passe esses dados para ninguém.

## O que NÃO é coletado

- Nada do Meu bolso (ver acima).
- Localização com você offline.
- Contatos, fotos da galeria, arquivos ou outros apps do aparelho.
  A câmera só abre quando você toca para tirar selfie, foto de
  documento, foto de ocorrência ou foto de comprovação — e só essa
  foto é enviada.
- Gravação de áudio ou de tela. O app não ouve você.
- Publicidade e rastreamento de marketing. Não há anúncio nem
  venda de dados. Seus dados não são vendidos para ninguém.

## Site da loja e rastreio do cliente

Para quem visita o site público da loja:

- **Visita**: o site conta visitas de forma agrupada por dia (um
  cookie simples para não contar a mesma visita várias vezes no
  mesmo dia). Não grava seu IP nem identifica você.
- **Pedido de orçamento**: fica guardado o que você digitou no
  formulário (nome, telefone/WhatsApp, e-mail, serviço e mensagem),
  para a loja te responder. Um código embaralhado do telefone é
  usado só para barrar spam e pedidos repetidos.
- **Rastreio de entrega**: o link que a loja envia mostra andamento
  e posição aproximada do entregador a caminho (ver "Localização").
  O link tem um código secreto; quem tiver o link consegue ver o
  andamento, então não repasse para estranhos. Não aparecem
  endereço, valor, telefone nem código de confirmação nessa página.
- Para montar o mapa e achar o endereço de uma entrega, o Painel
  pode consultar o serviço público de mapas OpenStreetMap
  (Nominatim) com o endereço da entrega. Nenhum dado seu de cadastro
  vai nessa consulta.
- Ao tocar em "Navegar", o app abre o Google Maps ou o Waze que
  você escolheu, com o endereço da entrega. A partir daí vale a
  política desses aplicativos.

## Telemetria do Painel (só com permissão do administrador)

O Painel tem uma telemetria opcional, desligada por padrão: só
funciona se o administrador da loja aceitar, e leva apenas dados
técnicos da instalação (identificador aleatório local, versões e
tipo de sistema/servidor). Sem empresa, sem usuário, sem cliente,
sem endereço do site e sem IP. Dá para desligar a qualquer hora em
Administração. Detalhes em `docs/TELEMETRIA.md`.

## Por quanto tempo fica guardado

- **Posições**: apagadas automaticamente após o prazo configurado
  pela loja (padrão: 30 dias).
- **Cadastro, documentos, entregas, mensagens e valores**: ficam
  enquanto sua conta existir e pelo tempo que a loja precisar para
  fechar contas, comprovar entregas e cumprir obrigações fiscais e
  trabalhistas. Isso varia de loja para loja.
- **Meu bolso**: fica no seu aparelho até você apagar os
  lançamentos, limpar os dados do app ou desinstalar (respeitado o
  backup que você mesmo fez).

## Seus direitos e como falar com a loja

Pela LGPD (Lei Geral de Proteção de Dados), você pode pedir à loja:

- saber quais dados seus ela tem e pedir uma cópia;
- corrigir dado errado ou desatualizado (nome, telefone, Pix etc.
  você mesmo corrige no Perfil do app);
- apagar dados que não são mais necessários;
- saber com quem seus dados foram compartilhados (por exemplo,
  empresa de pagamento ou envio de WhatsApp);
- reclamar se achar que algo foi usado errado — primeiro com a
  loja, e se não resolver, com a ANPD (Autoridade Nacional de
  Proteção de Dados).

Para pedir, fale com a central da loja pelos canais que você já usa
(mensagem no app, telefone ou WhatsApp da loja; no site, o contato
que aparece no rodapé). A loja pode pedir uma confirmação de
identidade antes de entregar ou apagar dados — é para não entregar
seu cadastro para outra pessoa.

## Excluir sua conta de entregador

No app, em Perfil → "Excluir minha conta" (pede sua senha e não pode
haver corrida ativa). Ao excluir:

- seu cadastro é apagado/anonimizado no Painel da loja: nome,
  telefone, CPF, e-mail, endereço, documentos, fotos de ocorrência,
  chave Pix e acessos somem;
- o histórico de entregas e valores já fechados pode continuar
  existindo de forma anonimizada ("Entregador excluído"), porque a
  loja precisa fechar a contabilidade — sem os seus dados pessoais;
- o Meu bolso continua no seu aparelho, porque ele nunca foi da
  loja. Para apagar ele também, limpe os dados do app ou desinstale.

## Segurança, em palavras simples

Senha e código de acesso ficam guardados de forma embaralhada
(hash), a sessão do app tem prazo de validade e pode ser revogada
pela loja, e o link de rastreio do cliente usa código secreto
guardado também de forma embaralhada. Mesmo assim, cuide do seu
aparelho: use bloqueio de tela, não passe seu código de acesso para
outra pessoa e avise a central se perder o celular, para ela
revogar seu acesso.

## Mudanças nesta política

Se algo mudar de verdade (um dado novo coletado, um uso novo), esta
página é atualizada e a data no topo muda. Mudança que afete você
deve ser avisada pela loja nos canais normais (app, mensagem ou
site) antes de valer.

---

*Texto padrão do Painel Master/Master Entregas. Cada loja é
responsável pelos dados que guarda no Painel dela e pode complementar
esta política com as regras e prazos próprios.*
