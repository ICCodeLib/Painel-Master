# Site — módulo do Painel Master

O site da sua empresa, montado em poucos passos dentro do sistema:
o cliente vê serviços, destaques e campanhas, chama no WhatsApp e
pede orçamento sem compromisso. Versão **1.0.1** · Autor:
**Edgar Meireles** · Licença MIT.

## Como funciona

- **Extras → Site** (permissão `pmSite`), tela única.
- **Primeira vez**: assistente curto em 4 passos — tipo de empresa
  (assistência de celulares, técnico de refrigeração, mecânico,
  ateliê de costura e personalização),
  nome/logo/contato/WhatsApp/endereço (já vem preenchido com os
  dados da empresa), tema e cor (azul escuro e dourado de fábrica)
  e serviços/destaques. **Salvar e publicar** já põe no ar.
- **Depois**, abas simples:
  - **Site**: empresa e contato, chamada principal com foto e preço,
    tema/cor, serviços, destaques, domínio público/slug e o
    liga/desliga **Site publicado**, com prévia resumida e **Ver site**.
  - **Produtos e serviços**: busca no que vem da base e seleciona
    o que aparece no site, com foto e descrição por item, preço
    mostrar/ocultar, ordem (subir/descer) e ativar/desativar.
    Só o selecionado ativo aparece, na ordem definida.
  - **Carrossel e campanhas**: fotos do topo e as campanhas da TV
    que também aparecem no site (marcar/desmarcar).
  - **Orçamentos**: pedidos recebidos, com status
    novo/atendido/arquivado e botão para chamar no WhatsApp.
  - **Relatórios**: visitas e orçamentos resumidos.
- Logo e fotos por **importar, biblioteca, link da imagem ou
  imagem padrão do tema** (foto gerada do tipo de empresa,
  embutida no módulo em `files/site/img/`): sem foto própria o
  site já abre bonito no hero, na galeria, nos destaques e no
  sobre; a prévia mostra a padrão e trocar o tipo troca a foto.
- **Rascunho e publicar**: salvar não muda o site no ar;
  Publicar aplica, Tirar do ar despublica sem apagar, com
  histórico na aba Relatórios. Compartilhar: copiar link ou
  mandar no WhatsApp.
- **Empresa local completa**: aberto agora (abre/fecha + dias),
  formas de pagamento, área de atendimento, garantia, perguntas
  frequentes, sobre/SEO editáveis, exportar/importar
  configurações, preço/estoque vivos da base.
- **Área do cliente**: link configurável na aba Site vira botão de
  destaque no topo e na chamada da página pública, para o cliente
  acompanhar os dados dele.
- Configurações → Site guarda o liga/desliga e o domínio público
  (os mesmos campos da aba Site).

## Página pública

`files/site/index.php` (+ `.htaccess` e `img/` com as
imagens padrão) é a página do cliente:
topo com logo, menu e botão Área do cliente, chamada com produto
e preço, carrossel, campanhas (só quando há campanha ativa),
serviços com ícones, destaques, orçamento sem compromisso, mapa,
contato e botão de WhatsApp, com animações leves que respeitam
quem prefere menos movimento. Funciona **na mesma base** (`/site`,
lendo a configuração gravada pelo deploy) ou **em outro domínio**
(copiar a pasta e preencher 3 constantes no topo do arquivo —
passo a passo em `docs/SITE-PUBLICO.md`). Só a **chave pública**
do site vai nela; nenhuma credencial interna.

## Arquitetura

Só apresentação na base: configuração, orçamentos e relatórios
transitam pelo Painel Master (rotas `site/*`, helper compartilhado
com HMAC; a chave da instalação nunca vai ao navegador). A página
pública busca os dados no Painel (`api=site&route=dados`, slug +
chave pública) e o formulário volta pelo servidor
(`api=site&route=orcamento`, com honeypot contra robô). Contrato
completo em `docs/FLUXOS.md`.

## Instalação

Importar o ZIP no Painel Master e aplicar na base (backup prévio
automático). Requer Painel **1.0.1+** (imagem padrão, rascunho e
informações da empresa) e PHP **8.2.0+**.
