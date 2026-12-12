# Restauração em lote "modo de fábrica" dos arquivos da base

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Complementa a restauração de arquivo individual pela tag do GitHub
(botão no card da base + Central Técnica → Restaurar original).
Aqui o lote inteiro dos arquivos alterados pelos módulos volta ao
estado de fábrica de uma vez, sempre pelo Painel (Core), com backup
prévio e restauração possível. Vale para qualquer módulo base cujo
plugin declare a capacidade `github_restore`
(`baseIntegrationPlugins()`); hoje, o MapOS.

## Onde fica

- **Card da base** (tela de Módulos → Informações da base) e
  **Ambientes**: botão "Modo de fábrica", só admin.
- **Central Técnica → Modo de fábrica (lote)**: explicação do que
  faz/não faz, análise (lista antes de executar), confirmação forte
  e relatório arquivo a arquivo da última execução. Layout
  responsivo PC + celular (tabelas rolam dentro do card).

## O que é detectado (só arquivo conhecido do Painel)

1. Alvos de patch declarados nos manifestos (`codePatches[].targetFile`
   e `fallbackFiles`) dos módulos implantados naquela base.
2. Arquivos implantados dos ZIPs salvos (`files/` de
   `storage/modules/<slug>.zip`) que existem na base.
3. Arquivos da central de configurações/ajuda do Core
   (`Painel_configuracoes.php`, view, `pm_painel_configuracoes.js`,
   `pm_ajuda.js/css`).
4. Varredura de marcadores do Painel (`MAPOS_MODULE:`,
   `MAPOS_EXTRA_ITEM:`, `MAPOS_EXTRAS_MENU`) nas pastas de código da
   base (`application/{views,config,controllers,core,helpers,libraries}`,
   PHP até 2 MB) — pega snippet/menu órfão de módulo que já saiu do
   catálogo ou da implantação.

Na análise, cada arquivo nativo é comparado (SHA-256) com o original
da **tag exata** da versão da base (`v<mapos_version>`, ex.:
`v6.0.0-rc.1`). Arquivo de outra referência (master/main) **nunca** é
usado. A lista mostra arquivo, ação, origem/motivo e estado do
original antes de qualquer execução; a execução recalcula o plano
(não confia na lista da tela).

## Decisão por arquivo

| Situação | Ação |
|---|---|
| Nativo, difere do original da tag | **Restaurar** o original da tag (valida sintaxe; confere o hash gravado) |
| Nativo, igual ao original | **Ignorar** (já está de fábrica) |
| Nativo com trecho marcado, sem original utilizável (sem rede/tag) | **Restaurar** removendo só os trechos marcados, preservando o restante |
| Só de módulo/Core, sem original na base | **Remover** (arquivo implantado conhecido, com backup) |
| Sem original e sem marcador | **Ignorar** — não é seguro afirmar que é alteração de módulo |
| Protegido ou link simbólico | **Ignorar**, com o motivo na lista/relatório |

## O que nunca é tocado

`.env` (e variantes), `application/config/database.php` e
`config.php`, banco de dados (arquivos `.sqlite/.db/.sql` e as
tabelas — inclusive as `app_` dos módulos), `uploads/` e
`application/uploads/` (anexos), `application/cache/` (inclusive
`pm_<slug>_painel.json` e flags `.disabled`), `application/backups/`,
`application/logs/`, `vendor/`, `storage/` e `install/`.
Catálogo, configurações dos módulos e dados também ficam intactos.

## Execução

- Só **admin** do Painel; confirmação forte digitando **FABRICA** +
  ciência expressa na tela. Recusa (não-admin/palavra errada) é
  auditada e nada muda.
- **Backup prévio de tudo** que será alterado/removido em
  `application/backups/painel-modo-fabrica/<data_hora>_<sufixo>/`
  dentro da base, preservando os caminhos, com `manifest.json`
  (base, tag, ator, módulos, ação e SHA-256 de cada arquivo). Se
  qualquer cópia do backup falhar, **aborta antes de tocar em
  qualquer arquivo**.
- Falha num arquivo não derruba o lote: o relatório mostra
  **restaurado / removido / falhou / ignorado** arquivo a arquivo,
  com o método usado; escrita que falha tenta voltar do backup.
- **Auditoria completa** (`base.factory_restore`, com contadores e
  itens nos metadados) e registro no console de cada módulo.
- Estado no Painel reflete a realidade: implantações da base viram
  `inactive`/`disconnected` com nota explicativa e as chaves dos
  módulos (e da central) são revogadas. **Para voltar**, reimplante
  cada módulo pelo Painel (Instalar / Associar ou Reativar), que
  reaplica arquivos/patches com backup — catálogo, configurações e
  tabelas já estão lá.

## Limites honestos

- Sem rede ou sem a tag da versão no GitHub, arquivo nativo com
  marcador é limpo dos trechos marcados (edições manuais fora dos
  trechos permanecem); arquivo nativo sem marcador e sem original é
  mantido e listado como ignorado.
- Edição manual em arquivo nativo **conhecido** (alvo de patch/menu/
  permissões) sai ao restaurar o original — está no backup prévio e
  o aviso aparece na análise e na confirmação.
- Arquivo de módulo cujo ZIP salvo sumiu do catálogo e que não tem
  marcador nem implantação registrada não é rastreável e não é
  removido (nada de adivinhar arquivo do usuário).
- Permissões concedidas aos grupos da base e tabelas `app_` não são
  desfeitas (dado/configuração, não arquivo); reimplantar reaplica o
  restante.
- A pasta da base precisa ser o caminho salvo da instalação
  (sem fallback para outra pasta); caminho inválido recusa a análise.

## Funções (Core, `lib.php`)

`baseFactoryRestorePlan($db, $installationRow, $compareOriginal)`,
`baseFactoryRestoreExecute($db, $installationRow, $actor, $confirmWord, $compareOriginal)`,
`baseFactoryProtectedReason()`, `baseFactoryStripModuleSnippets()`,
`baseFactoryScanMarkers()`, `baseFactoryModuleZipFiles()`.
Reusa `fetchBaseOriginalFileFromGitHub()`/`baseIntegrationPlugins()`
da restauração individual.
