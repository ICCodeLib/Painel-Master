# Bancada do Técnico — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → Bancada** da base (MapOS). Versão **1.0.1**,
PHP 8.2+, Painel Master 1.0.1+.

## O que faz
- Lista as OS **em aberto/em andamento** associadas ao **usuário
  logado** na base e permite **importar outras OS** (busca por
  número/cliente/produto). OS **encerrada** (etapas finalizada,
  faturada ou cancelada de `os_status`) não aparece na Bancada: a
  busca avisa quando encontra uma, importar é recusado com mensagem
  clara e abrir pelo número é só consulta com aviso.
- Ao abrir uma OS: **laudo técnico** em texto livre com itens
  pré-definidos (defeito, causa, solução, peças, testes, garantia…),
  salvo no campo nativo `laudo_tecnico` da OS; **anotações** registradas
  na OS; **anexos com miniaturas** (imagem/vídeo/documento) e
  visualização ampliada em lightbox sem sair do fluxo, na tela normal
  e na tela cheia; **fazer pedido** vinculado à OS.
- **Câmera do dispositivo** (microscópio USB, webcam, celular):
  seletor de câmera, **tela cheia**, **zoom** (do dispositivo quando
  houver, senão digital), **congelar imagem**, **desenhar/marcar na
  foto** (mouse/toque, cor configurável) e foto como anexo da OS.
- **Vídeo até 2 minutos** gravado e enviado **em pacotes** (chunks de
  ~5 s durante a gravação): o dispositivo não segura o vídeo inteiro na
  memória. Os pacotes são montados em arquivo temporário dentro da
  base e, ao finalizar, o Painel anexa à OS pela APIv2 (anexo fica
  dentro da base) e o temporário é apagado.
- **Bancada em tela cheia** (botão na tela normal): sem menus da base;
  topo no tema da base "Bancada Técnica" (seletor de câmera, **Ligar Câmera**,
  zoom com slider, **Espelhar**), vídeo grande escuro com estado vazio
  ("Nenhuma câmera ativa no momento") e painel direito com cards de
  títulos coloridos em caixa alta (ORDEM DE SERVIÇO / CONTROLE DE
  BANCADA / LAUDO / ANOTAÇÕES TÉCNICAS), **cronômetro** grande
  centralizado, Iniciar Serviço verde e Finalizar Serviço laranja;
  no celular câmera em cima e painel embaixo. O `<html>` standalone
  leva os atributos de tema da base (`dark`/`data-tema`/preferência do
  usuário), então claro/escuro e a cor do sistema acompanham a base.
- Layout **responsivo PC + celular**.

## Arquitetura (regras do projeto)
Tela somente apresentação: nenhum dado é lido/gravado direto na base
pelo módulo. Tudo transita pelo **Painel Master** (`api/modulos.php`,
rotas `bancada/*` e `pedidos/criar`) com a chave da instalação gravada
pelo Painel no deploy em `application/cache/pm_mapos-bancada_painel.json`
(a chave nunca vai ao navegador). Dados nativos pela APIv2 via Painel;
dado próprio (OS importadas por técnico) em `app_bancada_os_importadas`,
lido/gravado só pelo Painel. Edição de arquivos da base só pelo Painel,
com backup. Câmera exige HTTPS ou localhost (regra do navegador). A base
bloqueia câmera/microfone via `Permissions-Policy`; as telas da Bancada
liberam `camera=(self), microphone=(self)` só nelas (e `media-src blob:`
na CSP) — sem isso o `getUserMedia` nem pede permissão.

## Instalação/atualização/desinstalação
Pelo botão único **Importar / Atualizar** do Painel (aceita vários
arquivos); ao atualizar, o modal confirma em quais bases aplicar.
Desativar oculta tudo na base e revoga a chave; desinstalar exclui os
arquivos (tabelas só se marcado). Confira a **URL pública do Painel**
configurada (Sistema) para a tela alcançar a API de módulos.

Detalhes em `docs/BANCADA.md`. Licença MIT.

## v1.0.16 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel na tela principal.
