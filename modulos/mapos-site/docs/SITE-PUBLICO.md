# Site público — onde a página do cliente mora

A página é `files/site/index.php` (+ `.htaccess`), com o visual em
`files/assets/css/pm_site_publico.css` e
`files/assets/js/pm_site_publico.js`. Ela busca os dados no Painel
(`api=site&route=dados`) e devolve o orçamento pelo servidor
(`api=site&route=orcamento`). Só a **chave pública** do site é
usada — nunca credencial interna.

## Na mesma base (padrão)

Aplicado o módulo, a página abre em `/site` (e `/site/<slug>`).
Ela lê a configuração gravada pelo deploy em
`application/cache/pm_mapos-site_painel.json` (ou
`pm_mapos-site_site.json`): endereço do Painel, slug e chave
pública. Nada para preencher à mão.

## Em outro domínio

1. Copie a pasta `site/` (com `img/`, as imagens padrão do tema)
   e os arquivos
   `assets/css/pm_site_publico.css` e
   `assets/js/pm_site_publico.js`, mantendo o caminho relativo
   (`site/` ao lado de `assets/`).
2. No topo de `site/index.php`, preencha as três constantes:
   - `PM_SITE_PAINEL_URL` — endereço do Painel, ex.:
     `https://painel.suaempresa.com.br/index.php`
   - `PM_SITE_SLUG` — o nome curto do site (campo slug na aba Site)
   - `PM_SITE_CHAVE_PUBLICA` — a chave pública do site
3. Aponte o domínio para a pasta `site/` (ou deixe em
   `seudominio.com.br/site`). Pronto: o conteúdo continua sendo
   editado na tela Extras → Site, sem tocar no servidor do site.

Requisitos do servidor do site: PHP 8.2+ com cURL e saída HTTPS
para o Painel. Sem os arquivos de `assets/`, a página abre sem o
visual completo — copie os três juntos.

## Comportamento

- Site desligado (`publicado=false`) ou Painel fora do ar: página
  curta "em preparação" com botão de WhatsApp, sem erro cru.
- Formulário de orçamento com honeypot: robô que preenche o campo
  escondido recebe "ok" e nada é gravado.
- Carrossel gira sozinho (5s) e tem pontinhos para trocar; mapa
  pelo endereço ou link configurado; WhatsApp flutuante.
- Sem foto própria, hero/galeria/destaques/sobre usam a imagem
  padrão do tipo de empresa da cópia local `site/img/` (sem ela,
  a URL que o Painel manda em `imagens_padrao`). Aberto agora,
  pagamento, atendimento, garantia e perguntas frequentes vêm
  da configuração publicada — rascunho nunca aparece aqui.
