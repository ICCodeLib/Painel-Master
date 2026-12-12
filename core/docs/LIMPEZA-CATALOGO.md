# Limpeza do catálogo — excluir módulos não associados

Botão **"Excluir módulos não associados (N)"** na barra fixa da tela de
Módulos do Painel, visível só para admin do Painel. Serve para limpar o
catálogo de módulos importados que nunca foram (ou não estão mais)
associados a nenhum módulo base.

## O que é "não associado" (órfão)

Módulo do catálogo (`ext_modules`) **sem nenhuma linha de implantação**
(`ext_module_deployments`) — nem ativa, nem desativada. Integradores e
extras entram igualmente se estiverem órfãos.

## O que nunca é excluído

- Módulo associado/implantado em qualquer base, ativo **ou desativado**
  (basta existir a implantação).
- Expansão do Painel (`"target": "painel"`), instalada/em uso ou não —
  ela pertence ao Painel, não a uma base; sai pela desinstalação da
  própria expansão.
- O Core (slug/manifesto de Core, incl. a central `painel-configuracoes`).
- Módulo exigido (`requiresModules`) por módulo implantado em alguma
  base, mesmo que ele próprio ainda não esteja implantado (vínculo,
  item 9 do `GUIA-NOVOS-MODULOS.md`).

Os protegidos aparecem no modal, recolhidos, com o motivo de cada um.

## Confirmação forte

O modal lista **exatamente** o que será excluído (nome de exibição,
versão, slug, categoria) com a contagem, e exige marcar a ciência e
digitar `EXCLUIR`. Os ids listados vão no formulário e a lista é
recalculada no servidor ao confirmar:

- quem ganhou associação/proteção entre abrir o modal e confirmar é
  pulado com aviso (a exclusão no banco é guardada por
  `NOT EXISTS` implantação);
- órfão novo que não estava na lista **não** é excluído nesta rodada —
  ele aparece na próxima abertura do modal.

Se não houver órfão, o botão mostra `(0)` e o modal informa que não há
nada para excluir.

## Backup e restauração manual

Antes de excluir cada módulo, o Painel grava em
`storage/modules/.backups/catalogo-orfaos-<AAAAMMDD_HHMMSS>/`:

- `<slug>-v<versão>.zip` — cópia do pacote do catálogo (se houver ZIP em
  `storage/modules/`; sem ZIP, aviso amarelo e backup só do registro);
- `<slug>-v<versão>.json` — registro completo do catálogo + valores de
  configuração e preços por slug + contagem de chaves removidas;
- pastas `<slug>_workspace/` e `<slug>_originals/`, quando existirem,
  movidas para dentro do lote;
- `_resumo.json` — quem excluiu, quando, o que saiu e os avisos.

Se o backup de um módulo falhar, **esse módulo não é excluído** (aviso
na tela e na auditoria). Para restaurar, reimporte o `.zip` do backup em
Módulos → Importar / Atualizar e associe às bases de novo; o JSON é a
referência do registro anterior (configurações/preços podem ser
reaplicados manualmente a partir dele).

## O que sai junto / o que fica

Saem com o módulo: a linha do catálogo, o ZIP de `storage/modules/`,
chaves de módulo órfãs, valores de configuração e preços por slug
(tudo registrado no JSON de backup). Ficam: histórico financeiro
(faturas/itens), auditoria e o backup do lote. Nenhuma base é tocada —
módulo órfão, por definição, não está implantado em base alguma.

## Auditoria

Ação `module.catalog_cleanup` (categoria `modulo`) em
`ext_audit_logs`: nível `SUCCESS` (verde) sem avisos ou `WARN` (amarelo)
com avisos; mensagem com quem (nome/e-mail), quando, slugs+versões
excluídos, pasta de backup e avisos; metadados JSON com a lista
completa, protegidos/associados preservados e `deleted_at`. Na tela:
verde = excluído sem avisos, amarelo = excluído com avisos ou
confirmação incompleta, vermelho só se nada pôde ser excluído por falha.
