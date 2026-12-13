<div align="center">

# 🖥️ Painel Master

**Os recursos que faltavam no seu MapOS, sem mexer no MapOS.**

[![Versão](https://img.shields.io/badge/vers%C3%A3o-1.0.1-blue.svg)](https://github.com/ICCodeLib/Painel-Master)
[![Licença MIT](https://img.shields.io/badge/licen%C3%A7a-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white)](https://getbootstrap.com)
[![Stars](https://img.shields.io/github/stars/ICCodeLib/Painel-Master?style=social)](https://github.com/ICCodeLib/Painel-Master/stargazers)
[![Forks](https://img.shields.io/github/forks/ICCodeLib/Painel-Master?style=social)](https://github.com/ICCodeLib/Painel-Master/forks)
[![Issues](https://img.shields.io/github/issues/ICCodeLib/Painel-Master)](https://github.com/ICCodeLib/Painel-Master/issues)
[![Último commit](https://img.shields.io/github/last-commit/ICCodeLib/Painel-Master)](https://github.com/ICCodeLib/Painel-Master/commits/main)

</div>

---

## 📑 Índice

- [Por que eu fiz isso](#-por-que-eu-fiz-isso)
- [Como funciona](#-como-funciona)
- [O que o Painel faz](#-o-que-o-painel-faz)
- [Os módulos](#-os-módulos)
- [Os módulos trabalhando juntos](#-os-módulos-trabalhando-juntos)
- [Instalação (autoinstalação)](#-instala%C3%A7%C3%A3o-autoinstala%C3%A7%C3%A3o)
- [Requisitos](#-requisitos)
- [Capturas de tela](#-capturas-de-tela)
- [Segurança](#-seguran%C3%A7a)
- [Roadmap](#-roadmap)
- [Como contribuir](#-como-contribuir)
- [Suporte](#-suporte)
- [Histórico de versões](#-hist%C3%B3rico-de-vers%C3%B5es)
- [Licença e créditos](#-licen%C3%A7a-e-cr%C3%A9ditos)

---

## 💡 Por que eu fiz isso

Eu uso o MapOS na minha loja todo dia. Ele resolve bem o básico — OS, venda, cliente, produto — mas sempre faltava alguma coisa: um PDV de verdade no balcão, uma bancada pro técnico trabalhar com câmera, crediário pro cliente de confiança, etiqueta impressa sem gambiarra...

O problema é que mexer direto no código do MapOS é pedir dor de cabeça: na próxima atualização, perde tudo.

Então eu fiz o **Painel Master**: um painel separado, instalado ao lado do MapOS, que cuida de instalar e atualizar **módulos de recursos extras** dentro dele. Cada recurso vira um módulo independente — instala só o que você usa, atualiza sem tocar no resto, desinstala sem deixar rastro. E quando o MapOS atualizar, seus módulos continuam lá.

> Um único painel. Várias instalações. Só os módulos que você precisa.

## 🔌 Como funciona

A ideia é simples e eu não abro mão dela:

- O **Painel é o Core** (o cérebro), o **MapOS é o módulo base** e cada recurso extra é um **módulo**.
- **Módulo nunca fala direto com o MapOS.** Tudo passa pelo Painel: dados, arquivos, banco e API. O módulo nem sabe a senha do seu MapOS.
- Quando um módulo precisa alterar algum arquivo do MapOS, quem altera é o Painel — **sempre com backup antes** e com restauração se algo der errado.
- Importar é um botão só: você manda o ZIP, o Painel descobre se é atualização dele mesmo, módulo novo ou pacote com vários, e pergunta em quais instalações aplicar.

Funciona no PC e no celular, dá pra instalar como aplicativo (PWA) do lado do app do MapOS e roda em hospedagem compartilhada comum, dessas de cPanel mesmo.

## ✨ O que o Painel faz

| Recurso | Na prática |
|---|---|
| 🖥️ **Instalações** | Cadastra e gerencia vários MapOS num lugar só (loja, filial, cliente...) |
| 🧩 **Módulos** | Importa, atualiza, ativa e desinstala por um botão único |
| 🔗 **Integração conferida** | O card de cada módulo mostra versões, estado, credencial, backup e último teste com a base |
| ⚙️ **Configurações centrais** | Configuração e permissão de todos os módulos numa tela só, no padrão do MapOS |
| 💰 **Financeiro SaaS** | Pra quem vende o acesso ao sistema como serviço: preço por módulo, cobrança por dia, créditos e extrato — e **desativa automaticamente o módulo ou o módulo base de quem não pagou ou ficou sem créditos**. Pagou, volta. Quem usa só na própria loja pode desligar |
| 💾 **Backup antes de mexer** | Nenhum arquivo da base é alterado sem backup registrado |
| 📋 **Auditoria** | Quem instalou, alterou e faturou o quê, com histórico |
| 👥 **Usuários e permissões** | Técnico não abre o PDV, caixa não abre a administração |
| 📱 **PWA** | Instalável como app, ao lado do app do MapOS |

## 🧩 Os módulos

São **18 módulos**, todos na versão **1.0.1**, cada um com documentação própria dentro da pasta dele. Instala só o que fizer sentido pra sua loja.

### 🕐 Relógio & Previsão do Tempo
Hora e temperatura direto na barra superior do MapOS, em qualquer tela — sem ocupar espaço e sem poluir. Clicou, abre a previsão completa da sua região: sensação térmica, mínima/máxima, umidade e chance de chuva. Parece detalhe bobo, mas quem passa o dia no sistema sente falta quando não tem.

### 📦 Pedidos, Insumos & Trocas
Pra encomenda e troca pararem de viver no papelzinho e no WhatsApp. Pedido do cliente, pedido de estoque e troca do cliente, com aprovação (ou aprova na hora), conversão em venda/OS uma única vez e o crédito da troca abatido sem duplicar. Importa pra venda/OS existente deixando tudo registrado nas observações.

### 🔧 Bancada do Técnico
A tela de trabalho do técnico: ele vê as OS dele, importa outras e trabalha sem sair da bancada. Laudo com itens pré-definidos, anotações, anexos e **câmera de verdade** — microscópio USB, webcam ou celular, com tela cheia, zoom, congelar imagem e desenhar na foto antes de anexar na OS. Vídeo de até 2 minutos enviado em pacotes, pra não travar o aparelho.

### 🛒 PDV / Frente de Caixa
Caixa de balcão pensado pra quem vende o dia inteiro — **e funciona off-line**: caiu a internet ou o servidor, o caixa continua registrando venda e pedido normalmente, e sincroniza tudo sozinho quando a conexão volta. A fila não pode parar porque a rede parou. Tela isolada (pode abrir num navegador só pra isso), total gigante, busca por código/nome/EAN com leitor de código de barras, pagamento dividido, sangria, suprimento e fechamento com conferência do que era pra ter no caixa. Bipou o QR da OS ou do pedido, os itens caem na grade. Sem mouse, só teclado e leitor, se quiser.

E o caixa não trabalha sozinho: com a **TV Corporativa** instalada, o operador chama ajuda sem sair do lugar — atalhos rápidos na tela (F12) pra pedir **troco, sangria, ajuda, gerente, fechamento, suprimento ou avisar que vai ao banheiro**, e a solicitação aparece na TV ou na tela da supervisão que você escolher. Tem **chamada de emergência** discreta, que avisa a supervisão e os outros caixas, e **chamada do cliente** na TV, com voz, quando o aparelho dele fica pronto. Mensagem do administrador também cai no caixa, com confirmar/recusar, sem travar a venda.

### 📱 Equipamentos
Cadastro dos aparelhos da empresa e dos clientes, com IMEI/série, estado, acessórios e garantia. Dentro da OS tem aba própria de equipamentos: lista os do cliente, pesquisa ou cadastra novo já vinculado, e transfere de um cliente pra outro com um clique (o celular que era da mãe e foi pro filho, sabe?). Equipamento da empresa vendido pra cliente passa a ser dele automaticamente.

### 🔄 Importar / Exportar
Mover OS, venda ou pedido de um MapOS pra outro sem redigitar nada: exporta um arquivo `.edg` com tudo dentro (cliente, itens, laudo, anotações, equipamentos, financeiro e anexos) e importa do outro lado com tela de de/para pra vincular ou cadastrar cliente e produtos. Ganha número novo no destino, com o histórico inteiro nas observações. Se faltar módulo no destino, não importa nada e avisa o que instalar.

### 📊 Relatórios Avançado
Os números que a loja precisa pra decidir: produtos mais vendidos, vendas por período e forma de pagamento com comparativo, OS por status e tempo médio de reparo por técnico, estoque parado com valor imobilizado e clientes que mais compram (e os que sumiram, pra reativar). Exporta CSV/XLS e imprime em PDF pelo navegador.

### 💳 Crediário do Cliente
O famoso "pagar depois", mas controlado: cada cliente tem limite próprio (com limite padrão configurável), saldo usado/disponível e histórico de tudo. Ao faturar, usa o limite ou registra só o pagamento no ato. E tem o **termômetro discreto** — pontinho verde, amarelo ou vermelho ao selecionar o cliente, pra equipe saber com quem está lidando sem o cliente perceber. Nunca sai em comprovante.

### 📺 TV Corporativa
Bem mais que uma TV com promoção rodando — é a tela de comunicação da loja inteira:

- **Campanhas** com vigência, prioridade e destino (todas as TVs, um grupo ou um aparelho só). Marcou "mostrar também no site", a mesma campanha **atualiza o Site na hora**: criou a promoção uma vez, ela aparece na TV da loja e no site, sem retrabalho.
- **Mensagem rápida pra equipe**: o administrador escreve e escolhe onde aparece — numa TV, num grupo, no caixa do PDV ou num dispositivo específico — com som, voz e confirmar/recusar quando precisa de resposta.
- **Chamadas do caixa**: pedido de auxílio do PDV (troco, sangria, ajuda, gerente...) e **emergência** aparecem em destaque na tela escolhida, com som, e somem sozinhos voltando à programação.
- **Chamada do cliente** com voz quando a OS fica pronta, sem expor motivo interno na TV do salão.

Associa a TV por QR ou código, organiza por grupos, tem editor de imagem e layout arrastando com o mouse, e a mesma playlist serve de protetor de tela do PDV. Funciona até em TV antiga, pelo navegador dela.

### 🛍️ Compras
Entrada de mercadoria sem digitar nota na mão: importa o XML da NF-e (ou cola o texto), faz o de/para item a item uma vez e o sistema lembra nas próximas notas do mesmo fornecedor. Confirmou, entrou no estoque, atualizou o custo e gerou a conta a pagar. Troca e devolução pro fornecedor também moram aqui, com crédito pra próxima compra.

### 📋 Inventário e Auditoria
Balanço de estoque contando com leitor, câmera do celular ou digitando — produtos e equipamentos. Mostra as divergências em quantidade e em valor **antes** de mexer em qualquer coisa; deu divergência, dá pra fazer a **recontagem (remontagem)** daqueles itens antes de decidir, pra não ajustar estoque por erro de contagem. O ajuste só acontece depois da aprovação do administrador (divergência grande pede uma segunda aprovação, de outro admin). Exporta e importa contagem em CSV/XLS/TXT, inclusive formato de coletor.

> 📱 **Aplicativo de inventário (produto pago):** pra quem trabalha fazendo inventário — na própria loja ou prestando serviço pra outras — eu tenho um aplicativo pago para **Android e Windows CE** (coletores de dados), feito pra contar em campo, inclusive off-line, e gerenciar esses dados com o módulo de Inventário: a contagem feita no aparelho sobe pro sistema e entra no mesmo fluxo de divergência, recontagem e aprovação. É um produto separado, exclusivo pra esse trabalho — o módulo aqui no GitHub funciona sem ele, com leitor, câmera ou digitação.

### 🖨️ Gerenciador de Impressões
Etiqueta e impressão sem sofrimento: modelos por situação (produto/preço, código de barras, OS/equipamento, prateleira, envio) e editor visual arrastando os campos com o mouse ou o dedo. O pulo do gato é o **botão rápido de impressão**: você escolhe uma vez o que imprime e em qual impressora sai cada coisa, e depois é um clique só — **sem tela de confirmação de impressora** no meio do atendimento. Exemplo do dia a dia: abriu a OS, clicou, e sai junto a **etiqueta pra colar no aparelho**, a **impressão térmica pra anexar ao aparelho** e a **folha A4 pro cliente assinar as 2 vias numa folha só** — cortar no meio também é economia. Impressora padrão por tipo, log de impressão e reimprimir quando der problema.

### 🛵 Entregas e Delivery
Quadro do dia em kanban: aguardando, atribuída, a caminho, entregue. Botão de motinha na OS, na venda e no pedido gera a entrega já preenchida; agrupa em viagens, calcula taxa, cobra na porta, guarda comprovante com foto e faz o acerto e o pagamento dos entregadores, com app próprio pra eles acompanharem.

### 💰 Financeiro
O dinheiro da loja sob controle num lugar só: gerencia o **pagamento de funcionários** (holerite por competência, com férias, 13º, recorrentes e vales descontados), **entregadores** e **prestadores de serviço/terceirizados** (recibo e histórico de cada pagamento). E na hora de faturar no MapOS, ele **inclui os extras** — fatura várias vendas, OS e pedidos de uma vez, controla pagamento parcial (adiantamento agora e o restante parcelado no cartão ou boleto, pra receita e pra despesa) e acompanha parcelas e saldo na tela, sem planilha paralela.

### 🌐 Site
O site da sua empresa montado de dentro do sistema, em poucos passos: serviços, destaques, produtos selecionados com foto, **preço e estoque vivos da base** (mudou no sistema, mudou no site), botão de WhatsApp e pedido de orçamento que cai direto no módulo, com protocolo e status pra acompanhar. E ele conversa com o resto: **campanha criada na TV Corporativa aparece no site** marcando uma opção, então a promoção da loja e a do site andam juntas. Tem **layout rápido**: ele lista os modelos disponíveis e você troca o visual do site entre eles em poucos cliques, sem começar do zero. Salvar é rascunho; publicar é outro botão — você só põe no ar quando estiver pronto.

### 📡 DDNS
Pra quem quer usar **servidor local**, na própria loja/rede, e poder acessar de fora — pelo celular ou de um PC fora da rede. Como o IP da internet muda toda hora, cada loja/filial ganha um **endereço fixo** (domínio com chave própria): o roteador atualiza o IP sozinho, você sempre entra pelo mesmo endereço, e o Painel mostra IP atual, última atualização e alerta se algum lugar parar de atualizar.

### 🎓 Tutorial
Ensina a equipe a usar sem você precisar parar pra explicar: a tela escurece, destaca o botão de verdade e um balão curto explica o passo, igual jogo de celular. Tem tour do PDV, Pedidos, Financeiro, Entregas, TV, Inventário e configurações — e ele lembra quem já fez.

### 🧪 Status do Painel (exemplo de expansão)
Não é recurso de loja: é o exemplo mínimo e funcional de como criar uma expansão do Painel do zero, usando a API de conexão. Se você quer desenvolver seu próprio módulo, comece por ele e pelo guia em `core/docs/GUIA-NOVOS-MODULOS.md`.

## 🤝 Os módulos trabalhando juntos

Sozinho, cada módulo já resolve um problema. Juntos, eles fecham o ciclo da loja — porque todos conversam pelo Painel, um sabe o que o outro fez:

- **📺 TV ↔ 🛒 PDV ↔ 🌐 Site** — campanha criada uma vez aparece na TV e no site; o caixa pede troco, ajuda ou emergência e a TV/supervisão recebe na hora; o cliente é chamado na TV quando a OS fica pronta; mensagem do administrador cai no caixa com confirmar/recusar. A playlist da TV ainda vira o protetor de tela do PDV.
- **📦 Pedidos ↔ 🔧 Bancada ↔ 🛒 PDV** — o técnico pede a peça de dentro da Bancada, o pedido entra no fluxo de aprovação e, quando o cliente vem buscar, o PDV importa o pedido ou a OS pelo QR/código e fatura sem redigitar item nenhum. Crédito de troca é respeitado no caixa.
- **💳 Crediário ↔ 🛒 PDV e 💰 Financeiro** — o limite e o termômetro do cliente aparecem onde se fatura; vendeu no "pagar depois", o saldo baixa do limite e o recebimento libera de novo, com histórico completo.
- **💰 Financeiro ↔ equipe e faturamento** — funcionário, entregador e prestador de serviço pagos pelo mesmo módulo que fatura venda, OS e pedido com os extras; vale adiantado desconta no holerite e o acerto do entregador fecha com as entregas do período.
- **📱 Equipamentos ↔ OS e venda** — o aparelho vinculado aparece na aba da OS, o equipamento da empresa vendido vira do cliente automaticamente e o histórico acompanha o aparelho, não a pessoa.
- **🛵 Entregas ↔ OS, venda e pedido** — botão de motinha gera a entrega já preenchida a partir de qualquer um deles; o acerto do entregador fecha com o que foi cobrado na porta.
- **🛍️ Compras ↔ estoque e financeiro** — a nota que entra atualiza estoque e custo e já gera a conta a pagar; troca com fornecedor vira crédito pra próxima compra.
- **📊 Relatórios centralizando tudo** — cada módulo com fluxo de dados declara seus relatórios e eles aparecem juntos no módulo de Relatórios, sem caçar número em tela separada.
- **🔄 Importar/Exportar entre instalações** — OS, venda ou pedido sai de um MapOS e entra em outro com tudo dentro, inclusive os dados dos outros módulos (equipamento, laudo, financeiro). Se faltar módulo no destino, ele avisa em vez de importar pela metade.
- **💰 Financeiro ↔ módulos e módulo base** — pra quem presta serviço vendendo o acesso ao sistema: o cliente compra créditos ou paga o período, e se o pagamento não vem ou os créditos acabam, o Painel **desativa automaticamente** o módulo (ou a base inteira) daquele cliente. Regularizou, reativa. Sem ficar ligando pra cobrar acesso na mão.
- **🛒 PDV off-line ↔ sincronização** — o caixa vende e registra pedido mesmo sem internet; quando a conexão volta, as vendas sobem, o estoque baixa e o financeiro recebe, sem duplicar e sem o operador fazer nada.
- **📋 Inventário ↔ aplicativo Android/Windows CE** — a contagem feita no coletor ou no celular (inclusive off-line) entra no módulo, que aponta divergência, permite recontagem e só ajusta com aprovação.
- **🖨️ Impressões ↔ OS** — o botão rápido dentro da OS imprime etiqueta do aparelho, térmica de anexo e A4 de assinatura num clique só, cada uma na sua impressora, sem tela de confirmação.
- **⚙️ Configurações e permissões num lugar só** — módulo novo aparece automaticamente na central de configurações e nas permissões; técnico, caixa e administrador veem só o que é deles.

É esse o ponto do Painel: módulo não é ilha. Você instala só o que usa, e o que estiver instalado trabalha em conjunto.

## 🚀 Instalação (autoinstalação)

O Painel se instala sozinho: basta extrair o ZIP numa pasta **dentro do mesmo servidor onde estiver o MapOS** e abrir pelo navegador — o instalador faz o resto.

1. Baixe o código-fonte deste repositório: botão **Code → Download ZIP** ou clone com `git clone https://github.com/ICCodeLib/Painel-Master.git`.
2. No mesmo servidor do MapOS, extraia o conteúdo da pasta `core/` (o Painel) numa subpasta ao lado do MapOS — por exemplo `/app/` ou `/painel/` (pelo Gerenciador de Arquivos do cPanel ou FTP).
3. Acesse o endereço dessa pasta no navegador (ex.: `https://seudominio.com.br/app/`) e siga o instalador na tela: ele verifica os requisitos, cria a configuração e o banco local.
4. Crie o primeiro usuário administrador.
5. Cadastre sua instalação MapOS e importe os módulos da pasta `modulos/` pelo botão **Importar / Atualizar** — o Painel identifica o que é Core, módulo ou pacote e pede confirmação para atualizar as bases.

## 🛠️ Requisitos

- PHP **8.2 ou superior**
- Extensões: `curl`, `zip`, `pdo_sqlite`, `mysqli`
- SQLite local (PDO) e MySQL/MariaDB (MySQLi)
- Apache/cPanel ou ambiente PHP compatível, inclusive hospedagem compartilhada
- HTTPS recomendado (a câmera da Bancada e o app instalável precisam dele)

## 📸 Capturas de tela

> 🚧 Em breve. Vou adicionar capturas reais do Painel e dos módulos aqui — prefiro deixar o espaço vazio do que colocar imagem montada.

## 🔐 Segurança

- Módulo fala só com o Painel, por chave de instalação que dá pra revogar; a credencial do MapOS nunca chega ao módulo.
- Senha com hash seguro, proteção CSRF, sessão protegida e cabeçalhos de segurança.
- Segredo fora do código e mascarado nas telas.
- Nenhum arquivo da base é modificado sem backup registrado — e dá pra restaurar o original.

## 🗺️ Roadmap

Curto e honesto, sem promessa mirabolante:

- [ ] Capturas de tela reais neste README
- [ ] Mais relatórios no módulo de Relatórios
- [ ] Melhorias de uso conforme o retorno de quem instalar
- [ ] Correções e ajustes de compatibilidade com novas versões do MapOS

## 🤝 Como contribuir

Achou um bug, teve uma ideia ou quer criar um módulo? Chega mais:

1. Abra uma [Issue](https://github.com/ICCodeLib/Painel-Master/issues) contando o que aconteceu (print ajuda muito).
2. Pra mexer no código: faça um fork, crie uma branch e mande um Pull Request.
3. Módulo novo segue o guia em `core/docs/GUIA-NOVOS-MODULOS.md` — ele existe justamente pra ninguém tropeçar nos mesmos erros que eu já tropecei.

## 💬 Suporte

- 🐛 **Bug ou dúvida:** abra uma [Issue](https://github.com/ICCodeLib/Painel-Master/issues)
- 💡 **Ideia de módulo ou melhoria:** também na Issue, sem cerimônia
- ⭐ **Gostou do projeto?** Deixa uma estrela — ajuda outros donos de loja a encontrarem

## 📜 Histórico de versões

### 1.0.1 — Primeira publicação

- Painel Core com gestão de instalações base e módulos de recursos extras.
- 18 módulos na versão 1.0.1.
- Central de configurações e permissões, financeiro SaaS com créditos e PWA instalável.

## 📄 Licença e créditos

Licença **MIT** — use, modifique e distribua, só mantenha os créditos. Detalhes no arquivo [LICENSE](LICENSE).

Criado e mantido por **Edgar Meireles**, com o uso diário na própria loja como teste de verdade. Obrigado a quem testar, reportar bug e sugerir melhoria — é assim que o projeto anda.

---

<div align="center">

**Painel Master** · Gestão inteligente, integração e controle centralizado.<br>
© Edgar Meireles

</div>
