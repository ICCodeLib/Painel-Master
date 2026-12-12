# Tutorial — módulo do Painel Master

Tutorial interativo tipo jogo de celular: a tela escurece, um
retângulo neutro destaca o recurso **de verdade** e um balão curto
explica o passo. Versão **1.0.1** · Autor: **Edgar Meireles** ·
Licença MIT.

## Como funciona

- **Extras → Tutorial**: lista resumida dos tutoriais que o usuário
  pode ver (permissão conferida no Painel), com estado
  (Novo/Feito/Pulado) e botão para ver ou ver de novo. O tour abre
  na tela real (`?pm_tutorial=<id>`).
- **Na tela**: o botão **?** oferece "Ver tutorial desta tela".
  Na primeira visita, o tutorial é oferecido uma vez (aceitar ou
  agora não) e não insiste.
- **No tour**: Anterior/Próximo/Pular, progresso "3 de 8", sair
  sempre (✕ ou Esc), setas/Enter no teclado, rola até o recurso e
  reposiciona ao girar/redimensionar. Passo sem o recurso na tela
  (ex.: sem permissão) é pulado sem travar. Nada é executado
  sozinho: o tour só mostra.
- **Andamento** por usuário (concluído/pulado/ofertado) fica no
  banco do Painel (`ext_tutorial_progresso`), via Painel — o módulo
  não grava nada direto na base.

## Tours

PDV (caixa), Pedidos e troca, Faturamento em lote, Entregas,
TV Corporativa, Inventário, Configurações e permissões — e, na tela
do Painel, Importar e aplicar módulo. Curtos (3–4 passos), texto de
loja, 1–2 linhas por passo.

## Arquitetura

Motor (JS/CSS) e registro declarativo dos tours são do **Core**
(`lib/tutorial.php`), distribuídos no deploy da central como
`assets/js/pm_tutorial.js` + `assets/css/pm_tutorial.css` (mesmo
padrão da ajuda "?"); o módulo também serve o motor em
`tutorial/asset_js` (CSP `script-src 'self'`, sem JS inline).
Âncoras estáveis `data-pm-tour="..."` nas telas dos módulos.
Configuração (oferecer na primeira vez) em Extras → Configurações
do Painel → Tutorial. Detalhes: `docs/FLUXOS.md`.

## Instalação

Importar o ZIP no Painel Master e aplicar na base (backup prévio
automático). Requer Painel da geração em curso (motor/rotas
`tutorial/*` nascem nela; `minPanelVersion` equalizada no
fechamento) e PHP 8.2.0+.
