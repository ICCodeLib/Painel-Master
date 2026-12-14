# Módulos de expansão do Painel

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Expansão é módulo **do Painel**, não da base: a tela vive numa área
própria do Painel (Módulos → **Expansões do Painel**), nenhum arquivo
é gravado em base alguma e nenhum modal de instalação em base
aparece. Exemplo instalável: `painel-exemplo-expansao` ("Status do
Painel") no pacote de módulos.

## Manifesto

Mesmo `mapos-module.json` dos módulos de base (para o botão único de
importação reconhecer, com guarda de versão), mais:

```json
{
  "slug": "minha-expansao",
  "name": "Minha Expansão",
  "version": "1.0.0",
  "target": "painel",
  "minPanelVersion": "1.5.5",
  "minPhpVersion": "8.5.0",
  "requiredCapabilities": ["painel_expansions", "connection_api"],
  "painelScreens": [
    {"id": "main", "title": "Principal", "icon": "bx-extension", "file": "screens/main.html"}
  ],
  "apiScopes": ["read:status", "read:modules"],
  "permissions": {"panelRole": "admin"},
  "configSchema": [
    {"key": "mensagem", "label": "Mensagem", "type": "text", "defaultValue": "Olá"}
  ],
  "author": "Edgar Meireles",
  "license": "MIT"
}
```

- `"target": "painel"` é o campo canônico (alias aceito:
  `"targetArea": "painel"`). Ausente/`"base"` = módulo de base atual.
- `painelScreens`: telas HTML declarativas. Sem declaração, padrão
  `screens/main.html`.
- `apiScopes`: escopos da API de conexão que a tela pode usar
  (`read:status`, `read:installations`, `read:modules`,
  `read:billing`, `read:credits`, `write:credits` — este último só
  para expansão tipo gateway; ver `FATURAMENTO-MODULOS.md`).
- `permissions.panelRole`: `admin` (padrão) ou `auditor`.
- `configSchema`: mesmo formato da central de configurações; os
  valores ficam em `ext_painel_expansion_config` e o formulário fica
  na área da expansão (só admin, com auditoria). A tela lê os valores
  pela rota `expansion/config` da ponte.
- Renomear (nome de exibição) vale como nos demais módulos.

## Desenho seguro (declarativo, sem PHP do pacote)

- Instalação/atualização pelo **mesmo botão de importar**: o ZIP vai
  para o catálogo (`ext_modules` + `storage/modules/<slug>.zip`) e a
  expansão é extraída para `storage/modules/<slug>/`, com **backup**
  da pasta anterior em `storage/modules/.backups/`. Pacote com vários
  módulos também funciona (extração garantida ao abrir a expansão).
- Só extensões declarativas são extraídas: `html, htm, js, css,
  json, md, txt, svg, png, jpg, jpeg, gif, webp, ico, woff, woff2`.
  **PHP e qualquer executável do pacote são ignorados com aviso e
  nunca executados** — expansão não é plugin PHP; backend novo
  continua exigindo rota no Core (como nos módulos de base).
- A tela é servida pelo Painel (`?page=painel_expansion_asset`, só
  logado, `Content-Security-Policy: sandbox`) dentro de **iframe
  sandboxed** (`allow-scripts`, sem `allow-same-origin`): o JS da
  expansão não acessa DOM, cookies nem CSRF do Painel.
- Dados só pela **ponte**: a tela pede
  `parent.postMessage({pmApi:{id, route, query}}, '*')` e recebe
  `{pmApiResult:{id, route, data}}`. O Painel busca na API de conexão
  com a sessão do admin + `X-PM-Expansion: <slug>`, e o servidor só
  responde rotas dentro dos `apiScopes` declarados. A tela nunca vê
  chave nem credencial de base.
- Estado em `ext_painel_expansions` (versão instalada, telas,
  escopos, backup). Desinstalar move pasta/pacote para
  `storage/modules/.backups/`, apaga estado/configurações e,
  opcionalmente, o catálogo — sem tocar em base.
- Layout responsivo PC + celular é responsabilidade da tela da
  expansão (a área do Painel já é responsiva); rodapé de integração
  é exibido pelo Painel abaixo da tela.

## Limites

- Sem backend próprio: escrita só via rotas existentes da API de
  conexão (hoje, `POST credits/credit` com `write:credits`).
- Tema da tela é da expansão (não herda o tema do Painel dentro do
  iframe); use cores neutras que funcionem em claro/escuro.
- Gateway de pagamento futuro = expansão deste tipo (ver
  `FATURAMENTO-MODULOS.md`).
