# Site — backend no Core (1.7.2m)

Módulo **Site** (`mapos-site`, rota admin `site`, permissão
`pmSite`): o Painel guarda a configuração do site público de cada
instalação, serve a página pública sem login, a API pública p/
site hospedado em outro domínio e recebe pedidos de orçamento.
O módulo dentro da base só fala pelas rotas autenticadas `site/*`
da API de módulos (chave da instalação + HMAC, gate de slug
`site/` → `mapos-site`); nunca direto com a base.

## Rotas autenticadas (`api=modulos&route=...`)

### `GET site/estado`
```json
{
  "configurado": false,
  "config": { "...": "config salva ou padrão (ver abaixo)" },
  "tipos": [{"id": "assistencia_celulares", "nome": "...",
             "descricao": "...", "servicos_padrao": [{"titulo": "...",
             "texto": "...", "icone": "smartphone"}],
             "widgets": ["carrossel", "servicos", "..."],
             "tema_sugerido": "moderno_azul_dourado",
             "slogan_padrao": "...", "sobre_padrao": "..."}],
  "temas": [{"id": "moderno_azul_dourado", "nome": "...",
             "cor_primaria": "#0b2a5b", "cor_destaque": "#d4a017",
             "cor_fundo": "...", "cor_texto": "..."}],
  "empresa_base": {"nome": "...", "logo": "...", "telefone": "...",
                   "whatsapp": "...", "email": "...",
                   "endereco": "...", "cidade": "...", "uf": "...",
                   "url": "endereço da base/instalação"},
  "campanhas_site": [{"id": 1, "titulo": "...", "texto": "...",
                      "imagem": "...", "link": "",
                      "destino_site": true, "ativa": true,
                      "vigente": true}],
  "catalogo_base": {"produtos": [{"tipo": "produto", "ref_id": 10,
                      "titulo": "...", "preco_centavos": 14900,
                      "imagem": "..."}],
                    "servicos": [{"tipo": "servico", "ref_id": 3,
                      "titulo": "...", "preco_centavos": 8000,
                      "imagem": ""}]},
  "orcamentos": ["últimos 20: id, nome, telefone, email, servico, mensagem, origem, status, created_at"],
  "resumo": {"visitas_30d": 0, "orcamentos_30d": 0, "orcamentos_novos": 0},
  "url_publica": "https://painel.../site.php?s=loja",
  "api_publica": "https://painel.../index.php?api=site&route=dados&slug=loja",
  "chave_publica_mascarada": "pm-site-ab12••••••••",
  "area_cliente_url_padrao": "https://base.../ (endereço da instalação)"
}
```
- `empresa_base` vem da instalação + emitente da base (lidos pelo
  Painel, sem credencial/documento) p/ pré-preencher o assistente.
- `campanhas_site`: campanhas **ativas** da TV p/ escolher, com a
  marca `destino_site` exposta. Só aparece no site público a
  ativa + vigente + `destino_site=1` (e, se `campanhas_ids` não
  estiver vazio, só as escolhidas). **Sem campanha ativa p/ o
  site, a seção de campanhas nem é renderizada** (sem espaço vazio).
- `catalogo_base`: produtos/serviços da base p/ selecionar (só
  nome, preço de venda em centavos e imagem quando houver — sem
  custo/estoque). Limite 200 por tipo, ordenado por nome;
  `site/estado?busca=termo` filtra pelo nome.

### `POST site/configurar` (só admin da base)
Corpo `{config: {...}, usuario_id, usuario_admin}` —
`usuario_admin` já reconferido no banco da base antes do despacho;
sem admin = 403. Campo ausente mantém o salvo (assistente pode
salvar em etapas); campo presente, mesmo vazio, substitui. Na
primeira vez, `servicos`/`slogan`/`sobre`/`tema` ausentes nascem
do tipo de empresa escolhido.

Config:
```json
{
  "tipo_empresa": "assistencia_celulares|tecnico_refrigeracao|mecanico|atelie_costura_personalizacao",
  "tema": "moderno_azul_dourado|verde|escuro|claro",
  "cor_primaria": "#0b2a5b", "cor_destaque": "#d4a017",
  "nome_empresa": "...", "slogan": "...", "logo_url": "https://...",
  "telefone": "...", "whatsapp": "...", "email": "...",
  "endereco": "...", "cidade": "...", "uf": "SP", "horario": "...",
  "sobre": "...",
  "servicos": [{"titulo": "...", "texto": "...", "icone": "smartphone"}],
  "destaques": [{"titulo": "...", "texto": "...", "preco": "a partir de R$ 149",
                 "imagem": "...", "link": "..."}],
  "carrossel": [{"titulo": "...", "texto": "...", "imagem": "...", "link": "..."}],
  "itens_site": [{"tipo": "produto|servico", "ref_id": 10,
                  "titulo": "...", "descricao": "...", "imagem": "...",
                  "preco_centavos": 14900, "mostrar_preco": true,
                  "ordem": 0, "ativo": true}],
  "campanhas_ids": [1, 2],
  "dominio_publico": "www.suaempresa.com.br", "slug": "loja",
  "publicado": true, "seo_titulo": "...", "seo_descricao": "...",
  "mapa_endereco": "...", "mostrar_precos": true,
  "area_cliente_url": "https://base.../area-do-cliente"
}
```
- `slug` vazio deriva do nome da empresa; slug/domínio são únicos
  entre instalações (conflito = 409). Publicar exige nome da empresa.
- `itens_site`: produtos/serviços **selecionados** p/ o site, com
  imagem/descrição próprias (não mexe no cadastro da base).
  `ref_id` é o id na base (opcional, item manual não tem). Público
  só mostra `ativo`, na `ordem`; preço só se `mostrar_preco` do
  item **e** `mostrar_precos` geral estiverem ligados. Mesmo
  `tipo+ref_id` selecionado duas vezes entra uma vez só.
- `area_cliente_url`: link do botão **Área do cliente** (destaque
  no topo e no hero do site público). Vazio = padrão, o endereço
  da base/instalação cadastrado no Painel
  (`area_cliente_url_padrao` no estado); sem nenhum dos dois, o
  botão não aparece. O JSON público devolve o link **efetivo**.
- Retorna `{config, url_publica, api_publica,
  chave_publica_mascarada}` e, **só na vez em que a chave pública
  é gerada**, `chave_publica` inteira (no banco fica só o hash;
  depois só a mascarada — guarde a chave se for usar a API pública
  por chave; por slug não precisa).

### `POST site/orcamento_status`
`{id, status: novo|atendido|arquivado}` → `{orcamento}`.
Orçamento de outra instalação = 404.

### `GET site/relatorios`
`{por_dia: [{dia, visitas, orcamentos}] (30 dias, zerado onde não
houve), por_origem: [{origem, total}] (orçamentos 30d), resumo}`.
Visita é contador agregado por dia — sem IP/UA, por isso não tem
origem de visita.

## Público (sem login)

- **`site.php?s=slug`** ou **Host = `dominio_publico`** (com ou
  sem `www.`): site completo e responsivo — topo com logo/menu e
  botão **Área do cliente**, hero com carrossel/destaque e preço,
  serviços com ícones, destaques, **produtos e serviços
  selecionados** (`itens_site` ativos, na ordem), campanhas
  (**só se houver campanha ativa p/ o site**), sobre + formulário
  de orçamento sem compromisso, mapa embutido pelo endereço
  (iframe `maps?q=endereço&output=embed`, sem chave),
  contato/horário, rodapé e botão WhatsApp flutuante. SEO
  título/descrição/OG, cores do tema via CSS variables
  (configuradas sobrescrevem o tema). Animações leves só com
  CSS (`transform`/`opacity`, revelar ao rolar) respeitando
  `prefers-reduced-motion` (sem animação e sem carrossel
  automático p/ quem pediu menos movimento). Formulário funciona
  sem JS (POST na própria página, redirect com aviso).
  Não configurado/não publicado = página curta "site em
  preparação" (slug/domínio desconhecido = 404). Visita conta
  1x por sessão/dia via cookie, agregada por dia.
- **`api/site.php`** (ou `index.php?api=site`), CORS aberto de
  propósito p/ site em outro domínio consumir:
  - `GET route=dados&slug=loja` (ou `&chave=pm-site-...`) →
    `{slug, config (pública: cores resolvidas, itens só ativos/
    ordenados com `preco_formatado`, `area_cliente_url` efetiva,
    sem `campanhas_ids`), campanhas, url_publica}`; cache curto
    (`max-age=60`). Não publicado = 404 `SITE_NAO_PUBLICADO`.
  - `POST route=orcamento` `{slug|chave, nome, telefone, email?,
    servico, mensagem, website, anexo?}` → 201
    `{ok, protocolo, duplicado, anexos, mensagem}`. Anexo opcional
    (até 3, imagem JPG/PNG/GIF/WEBP ou PDF, 10 MB cada/15 MB no
    total): multipart `anexo[]` ou JSON `anexo{nome,base64}` /
    `anexos[]`. Validado pelo conteúdo (finfo + imagem/PDF de
    verdade; SVG/executável recusado), guardado só no Painel
    (`storage/site-anexos/`, nome aleatório, **sem URL pública**) e
    vinculado em `ext_site_orcamento_anexos`. Mesmo texto com anexo
    diferente não é duplicado (hash inclui o arquivo). O formulário
    do `site.php` tem o campo de arquivo e mostra o erro específico.
    Anti-spam: honeypot `website` (preenchido = responde ok sem
    gravar nem guardar anexo), validação/tamanho e limite de 5
    pedidos/hora por telefone (hash, sem IP cru). Excesso = 429.
  - Conversão (`site/orcamento_converter`, mesma regra na aba
    **Do site** do Pedidos): `cliente`/`produto` são cadastros
    idempotentes (produto aceita `produto{descricao, unidade,
    preco_compra, preco_venda, estoque}` e **não fecha** o pedido);
    `pedido`/`os`/`venda` têm **conversão única** entre si. Pedido
    nasce `origem_tipo=site` (+ produto vinculado/preço se já
    cadastrado); OS recebe os anexos pela APIv2 via Painel
    (`os_enviado_em`; repetir retoma o que faltou); venda recebe o
    produto cadastrado como item.

## Campanhas da TV no site

Coluna `destino_site` (0/1, idempotente) em
`app_tv_campanhas` (prefixo da base). Como marcar:
`tv/campanha/salvar` aceita `destino_site: true|false` e a leitura
(`tvCampanhaNormalizar`) expõe o campo — a tela da TV pode ganhar
o checkbox "Mostrar também no site" sem mudar o contrato.
Salvamento antigo sem o campo **preserva** a marca. O site lê
ativa + vigente + `destino_site=1`, filtrada por `campanhas_ids`
quando a seleção não está vazia.

## Armazenamento (banco do Painel, SQLite e MySQLi)

- `ext_site_config` — 1 por instalação (`installation_id`, `slug`
  e `dominio` únicos, `chave_publica_hash` + prefixo p/ máscara,
  `config_json`, `configurado`, `publicado`, timestamps).
- `ext_site_orcamentos` — o que a pessoa digitou + `origem`
  (`site`|`api`|`manual`), `status`, `telefone_hash` (anti-spam),
  ids gerados (`cliente_id`, `produto_id`, `pedido_id`, `os_id`,
  `venda_id`). Sem IP.
- `ext_site_orcamento_anexos` — metadados do anexo (nome original,
  mime, tamanho, hash, `os_enviado_em`); arquivo em
  `storage/site-anexos/` no Painel, sem acesso público. Conteúdo só
  sai p/ usuário logado (`pedidos/site_anexo`) ou p/ a OS.
- `ext_site_visitas` — `(installation_id, dia, total)` agregado.

## Galeria, biblioteca de imagens e layout (1.7.6m)

- `POST site/midia/upload` (só admin): `{nome, conteudo_base64}` —
  imagem JPG/PNG/GIF/WEBP até 10 MB, mime conferido contra a
  extensão. Arquivo fica em `storage/site-media/` no Painel (nome
  pelo hash do conteúdo: importar de novo reaproveita) e o registro
  em `ext_site_midia`. Também registra na biblioteca única da TV
  quando a base responde. Resposta: `{midia: {id, arquivo, nome,
  url, tamanho_bytes}, reutilizada}`.
- `POST site/midia/excluir` (só admin): apaga registro + arquivo.
- `site/estado` traz `midia_biblioteca` e `secoes_layout`.
- Imagem pública: `index.php?api=site&route=midia&arquivo=...`
  (só arquivo conhecido da biblioteca; cache longo, nosniff).
  A URL devolvida no upload já é absoluta no endereço do Painel,
  então serve no site em outro domínio também.
- Config nova: `galeria` [{imagem, legenda, ordem, ativo,
  destaque}] (capa única; público só ativa, na ordem),
  `depoimentos` [{nome, texto, nota 1-5, detalhe}] (sem dado, a
  seção some) e `layout` [{id, ativo, titulo, subtitulo, fundo
  padrao|claro|escuro|destaque, cor_fundo}] na ordem das seções
  (hero, carrossel, servicos, destaques, itens, galeria,
  campanhas, depoimentos, sobre, orcamento, mapa, contato).
  Seção desconhecida/duplicada sai; seção nova entra no fim ligada.
- Site público redesenhado no padrão do exemplo (azul escuro +
  dourado): barra de informações, topo com menu e botão Área do
  cliente, hero grande com foto/capa à direita (sem foto, arte do
  tema com ícone do tipo de empresa — nunca vazio), preço em card
  flutuante, card Área do cliente em destaque, serviços em cards,
  galeria com ampliar (lightbox), depoimentos, sobre com foto,
  orçamento, mapa, contato e rodapé. O standalone
  (`files/site/`) segue o mesmo desenho e o mesmo layout.

## Imagem padrão, rascunho e informações da empresa (1.7.7m)

- `GET api=site&route=padrao&tipo=<tipo>`: foto gerada do tipo
  (whitelist, `assets/site-padrao/padrao-*.jpg`, 150–214 KB,
  cache imutável, sem banco). `site/estado` traz
  `imagens_padrao` {tipo: url} e `tipos[].imagem_padrao`; a
  config pública traz `imagens_padrao` {hero, galeria[3 recortes
  com foco/aspecto]} calculado — nada gravado: campo de foto
  vazio = padrão do tipo, foto própria vence, trocar o tipo
  troca a padrão. Standalone usa a cópia local `site/img/`.
- `POST site/configurar` ganha `acao`: `rascunho` (grava em
  `rascunho_json`, público não muda), `publicar` (aplica e põe
  no ar, limpa o rascunho, gera a chave na 1ª vez),
  `despublicar` (só tira do ar), `descartar_rascunho` e
  `salvar` (legado, aplica já). Estado: `config` = rascunho se
  houver, `publicado`, `tem_rascunho`, `historico` (últimos 10
  de `ext_site_historico`). Só admin configura/publica; atender
  orçamento continua p/ quem tem `pmSite`.
- Config nova: `horario_inicio`/`horario_fim` (HH:MM) +
  `dias_funcionamento` [1..7] (público ganha `aberto_agora`
  bool|null, fuso America/Sao_Paulo, vira-noite aceito),
  `formas_pagamento` (whitelist), `area_atendimento`,
  `garantia_texto`, `faq` [{pergunta, resposta}] (seção `faq`
  no layout, antes do orçamento; layout antigo ganha a seção
  nessa posição), `privacidade_url`.
- Público: módulo desativado na base (`ext_module_deployments`
  status != active) = dados/orçamento 404; preço/estoque dos
  itens relidos da base (produto que sumiu sai, estoque <= 0
  vira "Sob encomenda"); orçamento devolve `protocolo`;
  relatórios ganham `resumo.conversao_pct`.

## 1.8.7m — só configurações, tema do tipo, fotos por seção

- Módulo sem tela/menu (`extraMenu:false`); editor agrupado na
  central via `centralPreview` (seção "Editor do site"). Rota
  `/site` da base redireciona p/ `painel_configuracoes?modulo=mapos-site`.
- `siteTemaEfetivo()`: sem `tema_personalizado` e com cores
  automáticas do tema gravado, vale o tema sugerido do tipo.
  `siteConfigParaTela()` mostra o tema efetivo e cor só se própria.
- Imagens padrão por seção: `siteImagensPadrao()` devolve
  hero/sobre/galeria[]/destaques[]; `api/site.php?route=padrao&img=`
  serve a seção (whitelist). Estado ganha `imagens_padrao_secoes`.
- Área do cliente: padrão `/index.php/mine`; raiz da base corrigida.
- Campanhas públicas: só `destino_site=1` da TV, sem filtro de ids.
- Orçamento: aliases `contato`/`assunto`, dedupe 10 min, limites
  5/hora por telefone e 60/hora por instalação.

## Política de privacidade do site

Texto canônico: `docs/POLITICA-DE-PRIVACIDADE.md` (13/12/2026). O
rodapé do site público **sempre** mostra "Política de privacidade":
se a loja configurou `privacidade_url`, aponta p/ ela; senão, p/ a
página padrão do Painel, `site.php?privacidade=1&s=slug`
(`siteRenderPrivacidade()`, nome/contato da loja, sem contar visita).
O site do módulo na base (`files/site/index.php`) faz o mesmo com
`?privacidade=1` local. Conteúdo: visita agregada sem IP/UA,
orçamento, compra/entrega, rastreio (posição aproximada, entregador
só online), mensagens/WhatsApp, pagamentos/Pix, mapa (OpenStreetMap),
prazos, direitos LGPD e contato da loja.
