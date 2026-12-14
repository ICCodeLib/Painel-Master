# Tutorial interativo — motor, registro e módulo

Core **1.8.0m** + módulo **Tutorial v3.2.0** (`mapos-tutorial`,
`minPanelVersion` 1.8.0 — motor/rotas nasceram nesta geração).

## Desenho (pedido do Edgar)

Tipo jogo de celular: tela escurecida, retângulo neutro em volta do
recurso **de verdade** (recorte no overlay, sem moldura colorida),
balão de 1–2 linhas em português de loja. Anterior/Próximo/Pular,
progresso "3 de 8", sair sempre (✕/Esc), setas/Enter, rola até o
recurso, reposiciona em resize/rotação/rolagem, PC + celular.
Passo cujo elemento não existe/está oculto é pulado sem travar —
inclusive recurso escondido por permissão. O tour nunca executa
nada sozinho; passo `clique: true` espera o clique ou avança no
Próximo.

## Onde mora

- **Core `lib/tutorial.php`**: registro declarativo dos tours
  (`tutorialToursRegistro()`), motor JS/CSS
  (`painelTutorialJsSource/CssSource`, tours embutidos), progresso
  por usuário (`ext_tutorial_progresso` no banco do Painel) e API
  `tutorial/lista|estado|marcar|equipe|resetar` (gate de slug
  `mapos-tutorial`, permissão do tour reconferida no banco da base;
  equipe/resetar só admin da base).
- **Distribuição**: deploy da central grava
  `assets/js/pm_tutorial.js` + `assets/css/pm_tutorial.css` na base
  (mesmo padrão da ajuda "?"); módulo Tutorial também serve o motor
  em `tutorial/asset_js`. CSP `script-src 'self'`, sem JS inline nas
  telas da base. Na tela do Painel, motor embutido pelo `index.php`.
- **Módulo `mapos-tutorial`**: Extras → Tutorial (lista resumida,
  estado, ver/ver de novo abrindo a tela real com
  `?pm_tutorial=<id>`), ajax estado/marcar, configuração
  `oferecer_primeira_vez` na central (subitem Tutorial).
- **Âncoras**: `data-pm-tour="..."` nos recursos e raiz da tela com
  `data-pm-tutorial-tela="<tour>"` +
  `data-pm-tutorial-url="<?= site_url('tutorial') ?>"`, mais os
  includes do motor. Telas anotadas (22 tours): PDV caixa, Pedidos,
  Faturamento, Entregas, TV, Inventário, Etiquetas (avulso e
  gerenciador), Relatórios, Importar/Exportar (exportar e importar,
  raiz muda com a página), Bancada (`ban-fila/busca/os`), Compras
  (`cmp-busca/nova/lista`), Equipamentos (`eqp-busca/novo/lista`),
  Crediário (`crd-busca/lista/receber` — a lista é a fila de
  cobrança criada pelo JS), Site, lista do Tutorial, central de
  configurações, Painel (importar/menu) e DDNS. `painel-menu` e
  `relogio` não têm raiz de propósito (disputariam a oferta da tela
  de Módulos/configurações): abrem por `?pm_tutorial=<id>`.
  `tests/run.php` seção 10 falha se tour ficar sem âncora/raiz.

## Entradas e andamento

1. **"?" da tela** → "Ver tutorial desta tela" (ajuda do Core,
   quando a tela tem tour e o motor carregou).
2. **Primeira visita**: oferta com **Ver tutorial / Lembrar depois /
   Não mostrar** — "lembrar depois" volta a oferecer na próxima
   visita, "não mostrar" nunca mais; `pulado`/`concluido` por
   instalação+usuário, sem insistir. Desligável na configuração do
   módulo.
3. **Extras → Tutorial**: rever quando quiser; admin vê o
   **andamento da equipe** (resumo por tour) e pode **resetar** um
   usuário, um tour ou tudo.

Tour só entra na lista/estado para quem tem a permissão do recurso
(reconferida no banco da base; admin/cSistema sempre). Tour do
Painel (importar/aplicar) guarda andamento no navegador.

## Tour novo

Entrada no registro + âncoras na tela + raiz anotada + includes.
Texto até 90 caracteres (`tutorialRegistroErros()` valida).
