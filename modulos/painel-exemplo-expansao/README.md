# Status do Painel — exemplo de expansão do Painel

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Expansão mínima e funcional do **Painel Master** (não da base): mostra
saúde do Painel, instalações, módulos e saldos de créditos usando a
API de conexão pela ponte `postMessage`. Serve de modelo para criar
uma expansão do zero. Contrato completo no Core:
`docs/EXPANSOES-PAINEL.md` e `docs/API-CONEXAO.md`.

## Como instalar

1. Compacte esta pasta em `.zip` (manifesto na raiz ou numa pasta raiz).
2. No Painel: **Módulos → Importar / Atualizar** (botão único, com
   guarda de versão). A expansão instala na hora — nada é gravado em
   nenhuma base e nenhum modal de base aparece.
3. Abra em **Módulos → Expansões do Painel → Abrir expansão**.

## Como funciona

- Manifesto com `"target": "painel"`, `painelScreens` (telas HTML),
  `apiScopes` (escopos da API de conexão) e `configSchema`
  (configurações na área da expansão).
- Só arquivos declarativos (HTML/JS/CSS/JSON/imagens): PHP do pacote
  é ignorado, nunca executado.
- A tela roda em iframe sandboxed e pede dados ao Painel por
  `postMessage({pmApi:{id, route, query}})`; recebe
  `{pmApiResult:{id, route, data}}`. Veja `screens/main.html`.
- Só admin do Painel por padrão (`permissions.panelRole`).

## Arquivos

- `mapos-module.json` — manifesto (mesmo nome dos módulos de base,
  para a importação única reconhecer).
- `screens/main.html` — tela declarativa.
- `docs/COMO-FOI-FEITO.md` — passo a passo.
- `CHANGELOG.md`, `LICENSE`.
