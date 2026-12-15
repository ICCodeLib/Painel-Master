<div align="center">

# 🖥️ Painel Master

**Os recursos que faltavam no seu MapOS — sem mexer no MapOS, sem perder nada na próxima atualização.**

[![Versão](https://img.shields.io/badge/vers%C3%A3o-1.0.2-blue.svg)](https://github.com/ICCodeLib/Painel-Master)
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

- [Isso é pra você?](#-isso-é-pra-você)
- [O que você ganha](#-o-que-você-ganha)
- [Como funciona](#-como-funciona)
- [Os módulos](#-os-módulos)
- [Os módulos trabalhando juntos](#-os-módulos-trabalhando-juntos)
- [Instalação (autoinstalação)](#-instalação-autoinstalação)
- [Requisitos](#-requisitos)
- [Capturas de tela](#-capturas-de-tela)
- [Segurança](#-segurança)
- [Roadmap](#-roadmap)
- [Como contribuir](#-como-contribuir)
- [Suporte](#-suporte)
- [Histórico de versões](#-histórico-de-versões)
- [Licença e créditos](#-licença-e-créditos)

---

## 🎯 Isso é pra você?

Você usa o MapOS na sua loja ou assistência e ele resolve o básico. Mas aí vem o dia a dia:

- O caixa para porque a internet caiu — e a fila não espera.
- O técnico trabalha no improviso, sem câmera, sem laudo organizado, anotando em papel.
- Encomenda e troca vivem no WhatsApp e no papelzinho. Some um, perde a venda.
- O cliente de confiança quer "pagar depois" e você controla no caderno — quando controla.
- Chega a nota do fornecedor e alguém perde meia hora digitando item por item.
- Você não sabe quanto tem parado no estoque, quem são seus melhores clientes, nem quanto tempo cada reparo leva.
- Pagar funcionário, entregador e prestador vira planilha, recibo solto e dor de cabeça no fim do mês.

Você já pensou em mandar alguém programar isso direto no MapOS. E aí vem o medo: **na próxima atualização do MapOS, perde tudo.**

O **Painel Master** nasceu exatamente aí. Eu uso o MapOS na minha loja todo dia, senti cada uma dessas dores e construí a solução que eu queria comprar: um painel instalado ao lado do MapOS que adiciona **módulos de recursos extras** — PDV, bancada, crediário, entregas, site, TV da loja e muito mais — **sem tocar no código do MapOS**.

> Instala só o que você usa. Atualiza sem medo. Desinstala sem deixar rastro.

## 💰 O que você ganha

| Dor de hoje | Com o Painel Master |
|---|---|
| Medo de atualizar o MapOS e perder as customizações | Os módulos vivem fora do MapOS: atualizou a base, seus recursos continuam lá |
| Caixa parado sem internet | O PDV vende off-line e sincroniza sozinho quando a conexão volta |
| Tempo perdido digitando nota de fornecedor | Importa o XML — ou só manda a foto da notinha e a IA monta a entrada pra você conferir |
| Dinheiro parado sem você saber onde | Relatórios de estoque parado, mais vendidos, clientes que sumiram e tempo de reparo |
| "Pagar depois" no caderno | Crediário com limite por cliente, histórico e o cliente pagando pelo Pix na área dele |
| Equipe dependendo de você pra tudo | Wiki com manual completo dentro do Painel e nas configurações de cada módulo, tutorial na tela e permissões por função |
| Várias lojas ou clientes pra gerenciar | Um painel só pra todas as instalações, com financeiro que desativa quem não pagou |

E o melhor: é **código aberto, licença MIT**. Sem mensalidade pra mim, sem ficar refém de ninguém. O código é seu pra usar, estudar e adaptar.

## 🔌 Como funciona

Simples de entender, difícil de quebrar:

- O **Painel é o Core** (o cérebro), o **MapOS é o módulo base** e cada recurso extra é um **módulo**.
- **Módulo nunca fala direto com o MapOS.** Tudo passa pelo Painel — o módulo nem sabe a senha do seu sistema.
- Precisou alterar algum arquivo do MapOS, quem altera é o Painel, **sempre com backup antes** e restauração se algo der errado.
- Importar é um botão só: manda o ZIP, o Painel descobre o que é e pergunta onde aplicar.

Funciona no PC e no celular, instala como aplicativo do lado do app do MapOS e roda na hospedagem compartilhada que você já tem, dessas de cPanel mesmo. Sem servidor caro, sem complicação.

## 🧩 Os módulos

São **20 módulos**. Nesta versão **1.0.2**, o Painel, o PDV, o Pedidos e o Entregas foram atualizados; os códigos dos demais módulos vão sendo atualizados aos poucos, nas próximas versões. Você não precisa de todos: instala só os que resolvem o seu problema hoje e adiciona os outros quando a loja pedir.

### 🕐 Relógio & Previsão do Tempo
Hora e temperatura na barra do MapOS, em qualquer tela. Parece bobagem — até você passar o dia inteiro no sistema e perceber que não precisa mais pegar o celular pra saber se vai chover na hora da entrega.

### 📦 Pedidos, Insumos & Trocas
Acaba a encomenda no papelzinho. Pedido do cliente, pedido de estoque e troca ficam registrados, aprovados e viram venda ou OS sem redigitar — e sem converter duas vezes por engano. O crédito da troca é abatido certo, sem você fazer conta de cabeça no balcão.

### 🔧 Bancada do Técnico
O técnico ganha uma tela de trabalho de verdade: vê as OS dele, registra laudo, anexa foto e vídeo do defeito com a câmera que tiver — microscópio, webcam ou celular. Prova do serviço feito, menos discussão com cliente e um histórico que fica na OS, não na memória de ninguém.

### 🛒 PDV / Frente de Caixa
Caixa rápido pra quem vende o dia inteiro — e que **não para quando a internet cai**: registra venda e pedido off-line e sincroniza sozinho depois. Leitor de código de barras, pagamento dividido, fechamento conferido. E o operador pede troco, ajuda ou emergência sem sair do caixa: a solicitação aparece na TV ou pra supervisão na hora. Fila andando, loja vendendo.

### 📱 Equipamentos
Cada aparelho da empresa e do cliente cadastrado com IMEI, estado, acessórios e garantia. Vendeu, virou do cliente automaticamente. Chegou pra consertar, o histórico dele está na OS. Nada de aparelho "sumido" ou garantia discutida no achismo.

### 🔄 Importar / Exportar
Precisa mover uma OS ou venda de uma loja pra outra? Exporta um arquivo com tudo dentro — cliente, itens, laudo, anexos, financeiro — e importa do outro lado sem redigitar nada. Ideal pra quem tem filial ou atende cliente de outra unidade.

### 📊 Relatórios Avançado
Você passa a enxergar a loja: o que mais vende, o que está parado comendo seu dinheiro, quanto tempo cada reparo leva, quem são os clientes que mais compram — e os que sumiram e vale a pena chamar de volta. Decisão com número, não com achismo.

### 💳 Crediário do Cliente
O "pagar depois" do cliente de confiança, mas sob controle: limite por cliente, saldo e histórico de tudo. O cliente vê quanto deve na área dele e manda o comprovante do Pix sem precisar ligar pra loja. E a equipe sabe com quem está lidando por um sinal discreto, que o cliente nunca vê.

### 📺 TV Corporativa
A TV da loja vira sua vendedora e sua central de comunicação: promoção rodando na tela e no site ao mesmo tempo, mensagem rápida pra equipe no dispositivo que você escolher, chamada do cliente quando o aparelho fica pronto e os pedidos de ajuda do caixa aparecendo em destaque. Loja com cara de loja grande.

### 🛍️ Compras
Entrada de mercadoria sem digitação: importa o XML da nota ou manda a **foto da notinha e a IA lê pra você**, montando tudo pra você só conferir e confirmar. Entrou no estoque, atualizou o custo e gerou a conta a pagar. Meia hora de digitação vira dois minutos de conferência.

### 📋 Inventário e Auditoria
Balanço de estoque sem fechar a loja e sem ajustar no escuro: conta com leitor ou celular, vê a divergência em quantidade e em valor, reconta o que deu diferença e só ajusta com aprovação. Você descobre o rombo — e prova onde ele está.

> 📱 Pra quem trabalha fazendo inventário, inclusive prestando serviço pra outras lojas, eu tenho um **aplicativo pago para Android e Windows CE** (coletores de dados) que conta em campo, off-line, e entrega os dados direto neste módulo. O módulo funciona sem ele; o app é pra quem vive disso.

### 🖨️ Gerenciador de Impressões
Etiqueta e impressão num clique, sem tela de confirmação no meio do atendimento: abriu a OS, sai a etiqueta do aparelho, a via térmica pra anexar e a folha de assinatura do cliente — cada uma na sua impressora, do jeito que você configurou uma vez. Menos tempo imprimindo, mais tempo atendendo.

### 🛵 Entregas e Delivery
Entrega organizada do pedido até a porta: quadro do dia, taxa calculada, cobrança na entrega, comprovante com foto e acerto do entregador sem planilha. Você sabe onde cada entrega está e quanto cada entregador tem pra receber.

### 📱 Master Entregas (app do entregador)
O entregador acompanha as corridas pelo celular, você vê o mapa ao vivo, o cliente segue a entrega por um link e o vale sai pelo Pix sem telefonema. Mensagem do entregador chama atenção dentro do sistema, não se perde no WhatsApp.

### 💰 Financeiro
Funcionário, entregador e prestador de serviço pagos pelo mesmo lugar onde você fatura — com holerite, recibo, vale descontado e histórico de cada pagamento. Fatura várias vendas e OS de uma vez, controla adiantamento e parcelado, e aposenta a planilha paralela do fim do mês.

### 🌐 Site
Sua loja na internet sem contratar agência: site montado de dentro do sistema, com preço e estoque sempre atualizados, botão de WhatsApp e pedido de orçamento caindo direto na sua fila. A promoção que você põe na TV da loja aparece no site junto. Cliente te acha, pede orçamento, você vende.

### 📡 DDNS
Usa servidor na própria loja, sem pagar hospedagem? Com o DDNS você acessa seu sistema de fora — pelo celular ou de casa — sempre pelo mesmo endereço, mesmo com o IP da internet mudando toda hora.

### 🎓 Tutorial
Funcionário novo aprende sozinho, dentro do sistema, com a tela destacando o botão certo e explicando o passo — igual jogo de celular. Menos tempo seu treinando, menos erro da equipe.

### 📖 Wiki — manual completo dentro do sistema
Funcionário novo não precisa te chamar pra perguntar como faz: a Wiki é o manual completo do Painel e de todos os módulos, com busca, casos de uso passo a passo e capturas marcadas mostrando onde clicar. Fica no menu do Painel e também dentro das configurações de cada módulo, bem onde a dúvida aparece. Equipe se vira sozinha, você volta pro que importa.

### 🧾 Orçamentos
Orçamento do site, do balcão, do telefone e do WhatsApp caindo numa fila única, sem nenhum esquecido. Atendeu, vira venda, OS ou pedido com um clique. Orçamento respondido rápido é orçamento fechado.

### 🌐 Integrações Externas
Google, Facebook, WooCommerce e WhatsApp oficial conectados num lugar só, configurados uma vez e prontos pros módulos usarem. É daqui que vem a IA que lê a foto da notinha no Compras. Sem cada módulo pedir um login diferente.

### 🧪 Status do Painel (exemplo de expansão)
Esse não é pra loja: é o exemplo pra quem quer desenvolver o próprio módulo e vender ou usar na sua operação. Comece por ele e pelo guia de criação — o caminho das pedras já está mapeado.

## 🤝 Os módulos trabalhando juntos

Sozinho, cada módulo já se paga. Juntos, eles fecham o ciclo da loja, porque todos conversam pelo Painel:

- **A promoção nasce uma vez** e aparece na TV da loja e no site. O caixa pede ajuda e a TV avisa. O cliente é chamado quando o aparelho fica pronto.
- **O técnico pede a peça** na Bancada, o pedido é aprovado e, quando o cliente chega, o caixa fatura sem redigitar nada.
- **O cliente compra no crediário**, o limite baixa, ele paga pelo Pix na área dele e o limite volta — sem telefonema, sem caderno.
- **A nota do fornecedor entra** e já atualiza estoque, custo e conta a pagar. O relatório mostra o que parou de girar.
- **A entrega sai da OS ou da venda**, o entregador acompanha pelo app, o cliente segue pelo link e o acerto fecha no Financeiro.
- **Pra quem vende o acesso ao sistema**: o cliente não pagou ou ficou sem créditos, o Painel desativa o módulo ou a base dele automaticamente. Pagou, volta. Cobrança sem constrangimento e sem trabalho manual.

É esse o ponto: módulo aqui não é ilha. Você instala só o que usa — e o que estiver instalado trabalha em conjunto.

## 🚀 Instalação (autoinstalação)

Sem técnico, sem linha de comando: o Painel se instala sozinho no mesmo servidor do seu MapOS.

1. Baixe o código deste repositório: botão **Code → Download ZIP** ou clone com `git clone https://github.com/ICCodeLib/Painel-Master.git`.
2. Extraia a pasta `core/` (o Painel) numa subpasta ao lado do MapOS, no mesmo servidor — por exemplo `/app/` ou `/painel/` — pelo Gerenciador de Arquivos do cPanel ou FTP.
3. Abra o endereço dessa pasta no navegador e siga o instalador: ele confere os requisitos e prepara tudo.
4. Crie seu usuário administrador.
5. Cadastre seu MapOS e importe os módulos da pasta `modulos/` pelo botão **Importar / Atualizar**. Pronto: sua loja ganhou os recursos que faltavam.

## 🛠️ Requisitos

- PHP **8.2 ou superior**
- Extensões: `curl`, `zip`, `pdo_sqlite`, `mysqli`
- SQLite local (PDO) e MySQL/MariaDB (MySQLi)
- Apache/cPanel ou ambiente PHP compatível, inclusive hospedagem compartilhada
- HTTPS recomendado (a câmera da Bancada e o app instalável precisam dele)

## 📸 Capturas de tela

Uma tela de cada módulo, do jeito que você vai usar todo dia:

**Painel Master** — todas as lojas e módulos num lugar só.
![Painel Master](capturas/painel.svg)

**Relógio & Previsão do Tempo** — hora e clima na barra; clicou, previsão completa.
![Relógio & Previsão do Tempo](capturas/relogio.svg)

**Pedidos, Insumos & Trocas** — encomenda e troca sob controle, nada no papelzinho.
![Pedidos, Insumos & Trocas](capturas/pedidos.svg)

**Bancada do Técnico** — microscópio ligado, OS e laudo na mesma tela.
![Bancada do Técnico](capturas/bancada.svg)

**PDV / Frente de Caixa** — caixa rápido, com ou sem internet.
![PDV / Frente de Caixa](capturas/pdv.svg)

**Equipamentos** — aparelho da loja e do cliente com histórico e garantia.
![Equipamentos](capturas/equipamentos.svg)

**Importar / Exportar** — OS e venda completas de um MapOS para outro.
![Importar / Exportar](capturas/importar-exportar.svg)

**Relatórios Avançado** — decisão com número, não com achismo.
![Relatórios Avançado](capturas/relatorios.svg)

**Crediário do Cliente** — pagar depois com limite, histórico e cobrança.
![Crediário do Cliente](capturas/crediario.svg)

**TV Corporativa** — promoção, aviso pra equipe e chamada do caixa na tela da loja.
![TV Corporativa](capturas/tv-corporativa.svg)

**Editor de layout da TV** — monte a tela arrastando os blocos e veja o resultado na hora, antes de ir pra TV da loja.
![Editor de layout da TV Corporativa](capturas/tv-layout-editor.svg)

**Compras** — nota do fornecedor virando estoque sem digitar tudo.
![Compras](capturas/compras.svg)

**Inventário e Auditoria** — contagem com divergência apontada e recontagem.
![Inventário e Auditoria](capturas/inventario.svg)

**Gerenciador de Impressões** — etiqueta e impressão do jeito da sua loja.
![Gerenciador de Impressões](capturas/impressoes.svg)

**Editor de etiquetas** — arraste cada campo, preço e código até a etiqueta ficar do seu jeito; o que você vê é o que imprime.
![Editor de etiquetas](capturas/etiquetas-editor.svg)

**Entregas e Delivery** — o quadro do dia: o que sai, o que volta e quanto receber.
![Entregas e Delivery](capturas/entregas.svg)

**Master Entregas (app do entregador)** — telas reais do app: online aguardando corrida, com clima e atalhos.
![App do entregador — início](capturas/app-entregador-inicio.svg)

**Master Entregas** — corrida em andamento, com a rota no mapa e o botão de finalizar.
![App do entregador — corrida](capturas/app-entregador-corrida.svg)

**Master Entregas** — cliente recusou? O app registra a ocorrência e guia a devolução pra loja.
![App do entregador — devolução](capturas/app-entregador-devolucao.svg)

**Master Entregas** — perfil do entregador, com ganhos, bolso e chave Pix pra receber da loja.
![App do entregador — perfil](capturas/app-entregador-perfil.svg)

**Rastreio do cliente** — o cliente acompanha a entrega em tempo real, sem ligar pra loja.
![Rastreio do cliente](capturas/rastreio.svg)

**Financeiro** — funcionário, entregador e prestador pagos sem planilha.
![Financeiro](capturas/financeiro.svg)

**Site** — a vitrine da loja com os modelos prontos pra trocar.
![Site](capturas/site.svg)

**DDNS** — servidor na loja, acesso de fora pelo celular.
![DDNS](capturas/ddns.svg)

**Tutorial** — a equipe aprende usando, passo a passo na tela.
![Tutorial](capturas/tutorial.svg)

**Wiki** — o manual completo dentro do Painel: busca, guias curtos e capturas marcadas.
![Wiki](capturas/wiki.svg)

**Orçamentos** — pedido do site e do balcão na mesma fila.
![Orçamentos](capturas/orcamentos.svg)

**Integrações Externas** — Google, Facebook, WooCommerce e WhatsApp num lugar só.
![Integrações Externas](capturas/integracoes.svg)

## 🔐 Segurança

Seu sistema, seus dados, sob seu controle:

- Módulo fala só com o Painel, por chave que dá pra revogar; a senha do seu MapOS nunca chega ao módulo.
- Senha com hash seguro, proteção contra ataques comuns e sessão protegida.
- Segredo fora do código e mascarado nas telas.
- Nenhum arquivo do seu MapOS é alterado sem backup — e dá pra restaurar o original.

## 🗺️ Roadmap

Curto e honesto, sem promessa mirabolante:

- [x] Capturas de tela reais neste README
- [ ] Mais relatórios no módulo de Relatórios
- [ ] Melhorias conforme o retorno de quem instalar
- [ ] Compatibilidade com novas versões do MapOS

## 🤝 Como contribuir

Achou um bug, teve uma ideia ou quer criar um módulo? Chega mais:

1. Abra uma [Issue](https://github.com/ICCodeLib/Painel-Master/issues) contando o que aconteceu (print ajuda muito).
2. Pra mexer no código: faça um fork, crie uma branch e mande um Pull Request.
3. Módulo novo segue o guia em `core/docs/GUIA-NOVOS-MODULOS.md` — ele existe pra ninguém tropeçar nos mesmos erros que eu já tropecei.

## 💬 Suporte

- 🐛 **Bug ou dúvida:** abra uma [Issue](https://github.com/ICCodeLib/Painel-Master/issues)
- 💡 **Ideia de módulo ou melhoria:** também na Issue, sem cerimônia
- ⭐ **Gostou do projeto?** Deixa uma estrela — ajuda outros donos de loja a encontrarem

## 📜 Histórico de versões

### 1.0.2 — Correções e melhorias

- **Novos módulos:** Orçamentos e Integrações Externas.
- **Compras com IA:** foto da notinha do fornecedor lida e montada pra conferência.
- **Master Entregas:** app do entregador com mapa ao vivo, vale via Pix e rastreio pro cliente.
- **Wiki:** manual completo do Painel e dos módulos, no Painel e nas configurações de cada módulo, com capturas marcadas.
- **Área do cliente:** saldo a pagar e comprovante Pix pelo Crediário.
- Correções e melhorias de uso em todo o Painel.

### 1.0.1 — Primeira publicação

- Painel Core com gestão de instalações base e módulos de recursos extras.
- 18 módulos na versão 1.0.1.
- Central de configurações e permissões, financeiro SaaS com créditos e PWA instalável.

## 📄 Licença e créditos

Licença **MIT** — use, modifique e distribua, só mantenha os créditos. Detalhes no arquivo [LICENSE](LICENSE).

Criado e mantido por **Edgar Meireles**, testado todo dia na própria loja. Se o Painel Master economizar seu tempo ou seu dinheiro, uma estrela no repositório já paga o café. ☕

---

<div align="center">

**Painel Master** · Os recursos que faltavam no seu MapOS.<br>
© Edgar Meireles

</div>
