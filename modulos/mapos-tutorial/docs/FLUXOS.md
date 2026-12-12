# Tutorial — fluxos e contrato

## Peças

| Peça | Onde |
|---|---|
| Registro dos tours + motor JS/CSS + progresso + API `tutorial/*` | Core `lib/tutorial.php` |
| Distribuição do motor na base | deploy da central: `assets/js/pm_tutorial.js`, `assets/css/pm_tutorial.css` |
| Lista/refazer + `asset_js` + ajax estado/marcar | módulo `mapos-tutorial` (controller `Tutorial`) |
| Âncoras nas telas | `data-pm-tour="..."` + raiz `data-pm-tutorial-tela="<tour>" data-pm-tutorial-url="<site_url tutorial>"` |
| Botão no "?" | ajuda do Core (`pm_ajuda.js`): "Ver tutorial desta tela" quando a tela tem tour e o motor carregou |

## Tour declarativo (registro central)

`{id, titulo, modulo, rota, permissao, passos:[{seletor, texto, clique?}]}`
— seletor sempre `[data-pm-tour="..."]`, texto até 90 caracteres
(1–2 linhas). `clique: true` espera o clique no recurso (ou avança
no Próximo). Tour novo = entrada no registro + âncoras na tela +
raiz anotada + includes do motor; sem código novo de motor.

## Regras

- Passo com elemento ausente/oculto é pulado (ida e volta); se
  nenhum passo aparece, o tour não abre.
- Lista/estado/marcar conferem a permissão do tour no banco da
  base (admin/cSistema sempre). Recurso sem permissão nem entra.
- Oferta da primeira vez: uma só (`ofertado` não rebaixa
  concluído/pulado; "agora não" grava `pulado`). Desligável em
  Configurações do Painel → Tutorial (`oferecer_primeira_vez`).
- Progresso: `ext_tutorial_progresso` (instalação + usuário + tour)
  no banco do Painel. Tour do Painel (importar) guarda andamento no
  navegador (tela do Painel, sem usuário da base).
- Nada destrutivo: o tour nunca clica, salva ou apaga sozinho.

## Rotas (via Painel, slug `mapos-tutorial`)

- `GET tutorial/lista` — tours visíveis + estado do usuário.
- `GET tutorial/estado?tour=` — estado + `oferecer`.
- `POST tutorial/marcar` — `{tour, estado}`
  (concluido|pulado|lembrar_depois|nao_mostrar).
- `GET tutorial/equipe` — andamento da equipe (só admin da base,
  reconferido no banco).
- `POST tutorial/resetar` — `{usuario_id_alvo?, tour?}` (só admin;
  vazio = tudo da instalação).
