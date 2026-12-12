# Site — fluxos e contrato

## Peças

| Peça | Onde |
|---|---|
| Configuração, orçamentos, relatórios, API pública | Core (backend `site/*` + `api=site`, geração 1.0.1) |
| Tela de montar (assistente + abas) | módulo `mapos-site` (controller `Site`, view `site/site`, `assets/js/pm_site.js`, `assets/css/pm_site.css`) |
| Página do cliente | `files/site/index.php` + `.htaccess`, visual em `assets/css/pm_site_publico.css` + `assets/js/pm_site_publico.js` |

A tela da base é só apresentação: tudo transita pelo Painel com o
helper compartilhado (`pm_painel_helper`, HMAC, usuário da sessão —
`usuario_id`/`usuario_admin` no corpo/query como nos demais
módulos; a chave da instalação fica em
`application/cache/pm_mapos-site_painel.json` e nunca vai ao
navegador). JS servido em `site/asset_js` (CSP `script-src 'self'`),
arquivo em `assets/` como reserva, guarda anti-dupla execução.

## Rotas da tela (via Painel, slug `mapos-site`)

- `GET site/estado` — `{configurado, config, empresa_base,
  campanhas_site[], produtos[], servicos_base[], orcamentos[],
  url_publica, slug, dominio_publico, publicado}`.
  - `produtos[]`/`servicos_base[]`: catálogo da base p/ selecionar
    na aba Produtos e serviços — `{id, nome, descricao,
    imagem_url, preco_centavos}` (a tela aceita também
    `catalogo[]`/`itens_disponiveis[]` com `tipo`).
  - `configurado=false` abre o assistente; `empresa_base`
    (`nome, logo_url, telefone, whatsapp, email, endereco, cidade,
    horario`) pré-preenche o passo 2.
  - `campanhas_site[]`: `{id, titulo, texto, imagem_url}` — a tela
    marca as escolhidas em `config.campanhas_ids[]`.
  - `orcamentos[]`: `{id, nome, contato, assunto, mensagem,
    status: novo|atendido|arquivado, criado_em}`.
- `POST site/configurar` — `{config: {...}}` (campos abaixo).
  Resposta pode trazer o estado novo (`config`, `url_publica`…);
  a tela mescla e reabre nas abas.
- `POST site/orcamento_status` — `{id, status}`.
- `GET site/relatorios` — `{resumo: {visitas, visitas_30d,
  orcamentos, orcamentos_novos, por_dia[]: {dia, visitas,
  orcamentos}}}` (a tela aceita também os números na raiz).

A leitura na tela é tolerante a apelidos (`whatsapp|telefone`,
`assunto|servico`, `criado_em|data`…), mas o contrato acima é o
combinado.

## Campos de `config`

`tipo_empresa` (`assistencia_celulares|tecnico_refrigeracao|
mecanico|atelie_costura_personalizacao`; a lista vem do backend
em `site/estado.tipos_empresa` e a tela usa a dela, com estes 4
só de reserva),
`nome`, `slogan`, `logo_url`, `telefone`, `whatsapp`, `email`,
`endereco`, `cidade`, `horario`, `tema`
(`azul-dourado|verde|vermelho|roxo|grafite|claro`),
`cor_primaria`, `cor_destaque`, `hero_titulo`, `hero_texto`,
`hero_imagem_url`, `hero_preco_texto`,
`servicos[] {titulo, texto, icone}`,
`destaques[] {titulo, texto, preco, imagem_url}`,
`carrossel[] {titulo, texto, imagem_url, link}`,
`campanhas_ids[]`, `dominio_publico`, `slug`, `mapa_query`,
`itens_site[] {tipo: produto|servico, ref_id, titulo, descricao,
imagem, preco_centavos, mostrar_preco, ordem, ativo}` (só o
selecionado aparece no site; público mostra só `ativo`, na
`ordem`, preço só com `mostrar_preco`), `instagram`, `facebook`,
`area_cliente_url` (link do botão de
destaque "Área do cliente" no topo/hero da página pública; vazio
esconde o botão), `publicado`.

## API pública (página do cliente)

Sem login e sem credencial interna — só slug + **chave pública**:

- `GET {painel}?api=site&route=dados&slug=&chave=` →
  `{ok, data: {config, campanhas[]}}` (só campanhas ativas p/ o
  site; a área de campanhas só aparece se vier alguma — sem
  campanha ativa, nem o bloco nem espaço vazio, na página e na
  prévia). `config.publicado=false` mostra a página
  "em preparação".
- `POST {painel}?api=site&route=orcamento` (JSON) —
  `{slug, chave, nome, contato, assunto, mensagem}`. Quem posta é
  o servidor da página pública (o navegador posta nela mesma,
  `?acao=orcamento`), com honeypot `website_hp` conferido antes
  de repassar.

## Permissões e menu

`pmSite` (admin/vendedor de fábrica) em todas as rotas, patch
`php_config` no `permissions_map.php` como nos demais módulos;
Extras → Site direto (ícone `globe`, sem submenu). Configurações
do Painel → Site: `publicado` e `dominio_publico` (mesmos valores
da aba Site — o backend mantém um só). Relatório centralizado
declarado no manifesto (`site-visitas-orcamentos`, fonte
`site/relatorios`, rota `site`).

## Tutorial

O registro de tours é central no Core (não há declaração de tour
no manifesto — conferido nos módulos atuais). A tela já nasce com
`data-pm-tutorial-tela="site"` e âncoras `data-pm-tour`:
`st-proximo`, `st-publicar`, `st-aba-site`, `st-aba-itens`, `st-aba-carrossel`,
`st-aba-orcamentos`, `st-aba-relatorios`, `st-salvar`,
`st-publicado`, `st-ver-site`. Passos sugeridos p/ o registro
central (texto curto, 3–4 passos):

1. `st-aba-itens` — "Escolha os produtos e serviços que aparecem no site."
2. `st-aba-site` — "Aqui você monta o site: nome, logo, contato e cores."
3. `st-aba-carrossel` — "Fotos do topo e campanhas da TV no site."
4. `st-aba-orcamentos` — "Pedidos de orçamento do cliente caem aqui."
5. `st-ver-site` — "Confira como o cliente vê o site."

## Limites

- Logo/fotos por link (URL) com prévia: não há seletor de
  biblioteca de mídia padrão entre os módulos hoje; quando houver,
  plugar no mesmo campo.
- A tela real só prova com o backend 1.0.1 junto (rotas `site/*`
  e `api=site`); sem ele, a tela abre com o erro do Painel.

## Imagem padrão, rascunho e empresa local (v3.1.4 / Core 1.0.1)

- `site/estado` traz `imagens_padrao` {tipo: url} (foto gerada
  do tipo, servida pelo Painel em `api=site&route=padrao`;
  cópia local em `files/site/img/` p/ standalone), `publicado`,
  `tem_rascunho` e `historico[]`. Tela edita o rascunho;
  público só vê o publicado.
- `POST site/configurar` com `acao`: `rascunho` | `publicar` |
  `despublicar` | `descartar_rascunho` (sem ação = legado,
  aplica já). Todo campo de foto tem importar/biblioteca/link/
  **Usar imagem padrão do tema** (limpa o campo; vazio = padrão
  do tipo, prévia mostra a padrão).
- Config nova: `horario_inicio/fim`, `dias_funcionamento`,
  `formas_pagamento`, `area_atendimento`, `garantia_texto`,
  `faq[]`, `sobre`, `seo_titulo/descricao`, `privacidade_url`,
  `uf`. Público ganha `aberto_agora`, seção `faq` no layout,
  preço/estoque vivos e `protocolo` no orçamento.
