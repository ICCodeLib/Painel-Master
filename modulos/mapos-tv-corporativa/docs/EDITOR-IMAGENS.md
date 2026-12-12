# Editor de imagens da TV Corporativa (tipo Paint)

Editor de banners no navegador, na aba **Mídia/Editor** da tela da TV
Corporativa. Canvas 2D puro, **sem biblioteca externa** (código próprio,
MIT — a CSP da base bloqueia CDN, script inline e `style=`).

## Arquivos

- `files/assets/js/pm_tv_editor.js` — lógica do editor (externo,
  versionado `?v=` na view, declarado em `files[]` do manifesto).
- `files/assets/css/pm_tv_editor.css` — visual escopado
  `#pm-tv-app .pm-paint-*`, tema da base via `--mapos-*`/`--pm-*`,
  layout contido PC + celular (grade `minmax(0,1fr)`, palco com
  rolagem própria no zoom, sem sobreposição).
- A view `tv_corporativa.php` só carrega os dois assets e traz a
  seção do editor; biblioteca de mídia e imagem padrão continuam as
  mesmas, logo abaixo.

## O que faz

- **Modelos de banner prontos** (Promoção, Novidade, Preço/destaque,
  Horário, Aviso, Boas-vindas): fundo + formas + textos como camadas
  editáveis. Aplicar substitui as camadas (com confirmação e
  desfazer).
- **Ferramentas**: mover/selecionar, pincel (espessura, ponta
  redonda/quadrada, opacidade), borracha (apaga desenho; em
  imagem/forma selecionada rasteriza e apaga nela), preenchimento
  (balde com tolerância), conta-gotas, texto (clique no quadro) e
  forma (arraste no quadro).
- **Formas**: retângulo, arredondado, faixa/pílula, elipse,
  triângulo, losango, seta, estrela e linha; preencher e/ou contorno
  com a cor secundária.
- **Texto**: fontes do sistema (Rubik do tema, Arial, Helvetica,
  Verdana, Tahoma, Trebuchet, Segoe UI, Georgia, Times, Garamond,
  Courier, Impact, Arial Black, Comic Sans, sistema), tamanho,
  negrito, itálico, alinhamento, cor, contorno e sombra. Fonte que o
  aparelho não tem cai para a reserva da pilha.
- **Camadas simples**: lista com selecionar, mostrar/ocultar,
  subir/descer, nome, duplicar, excluir, centralizar, escala,
  rotação e opacidade. Desenho livre é camada raster própria.
- **Importar imagem**: arquivo do aparelho, URL, botão "Abrir no
  editor" da biblioteca, colar (Ctrl+V) e arrastar para o quadro.
  Remover fundo por cor (chroma) mantido para imagem selecionada.
- **Formato/fundo**: presets 16:9, 9:16, quadrado, faixa larga e
  tamanho personalizado (redimensiona as camadas proporcionalmente);
  fundo gradiente, cor sólida ou transparente. Zoom ajustar/50–200%.
- **Desfazer/refazer** (botões, Ctrl+Z/Ctrl+Y, até 40 passos),
  rascunho no navegador (salvar/abrir, Ctrl+S), setas movem a camada,
  Delete exclui.
- **Exportar**: baixar PNG (ou JPG) e **salvar na biblioteca de
  mídia** pela rota existente `tv_corporativa/ajax_upload`
  (base64, `origem=editor`, título), com atalhos para usar em item
  de playlist/campanha e copiar a URL. CSRF serializado com renovação
  pela rota de estado (guia itens 58/60).

## Limites honestos

- Imagem de URL de outro site sem CORS entra no quadro, mas bloqueia
  exportar/salvar/conta-gotas/chroma — importe o arquivo nesses casos.
- Preenchimento e borracha trabalham na camada de desenho (ou na
  imagem/forma rasterizada), não "atravessam" camadas de texto/forma
  vetoriais.
- Rascunho é local ao navegador (localStorage); arte grande pode não
  caber — salve na biblioteca.
- Sem remoção de fundo por IA: chroma por cor + borracha.
