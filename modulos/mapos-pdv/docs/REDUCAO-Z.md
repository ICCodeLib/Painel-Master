# Redução Z + verificação dos fechamentos (PDV v1.6.16)

Contrato do backend no Core: `docs/PDV-BACKEND.md` (Painel Master).
Dados sempre pelo Painel; a tela do módulo é só apresentação.

## Redução Z

- Ao **fechar o caixa/turno** o Painel gera a **Redução Z** do turno
  e devolve `reducao_z` + `perguntar_imprimir` na resposta do
  fechamento. Vale para os três caminhos:
  1. operador fecha no caixa (`pdv/caixa/fechar`);
  2. **fechamento remoto pela Retaguarda** (caixa offline,
     `pdv/admin/turno/fechar_offline`);
  3. **fechamento offline sincronizado** (fila `pdv/sync` →
     `pdv/caixa/fechar` ao reconciliar).
- **Numeração sequencial geral da base** (1, 2, 3… por instalação,
  não por caixa/terminal; caixa, terminal e operador vão impressos
  na Z). Fechamentos antigos (antes da v1.6.16) recebem a Z no
  primeiro acesso, em ordem cronológica de fechamento, antes de uma
  Z nova ser numerada.
- **Idempotente**: uma Z por turno (`UNIQUE turno_id` em
  `app_pdv_reducoes_z`). Fechar de novo, reenviar a fila ou listar
  fechamentos devolve a mesma Z, sem duplicar nem trocar o número.
- **Snapshot congelado** (`dados` JSON): operador/caixa/terminal,
  abertura e fechamento (data/hora), quem fechou e o tipo/motivo,
  fundo de troco, totais por forma de pagamento (quantidade, vendas,
  esperado × contado × diferença), vendas e descontos,
  cancelamentos, sangrias/suprimentos, esperado × contado ×
  diferença total e ajustes pós-fechamento existentes na geração.
  Ajuste que sincroniza **depois** da Z não altera o snapshot:
  aparece à parte no detalhe da conferência
  (`ajustes_apos_reducao_z`).
- **Imprimir?** No caixa, modal pós-fechamento **Imprimir / Não
  imprimir** (Esc/fechar = não, sem travar; depois segue para a tela
  de caixa fechado). Na Retaguarda, o fechamento remoto oferece
  Imprimir/Não do mesmo jeito. A impressão usa o **layout da bobina
  configurado** (58/80 mm, fonte, empresa — mesmo renderizador do
  comprovante, `htmlReducaoZ`). **Reimprimir** é na Retaguarda, na
  conferência de fechamentos, a partir do snapshot (fiel ao papel).
- A Redução Z é documento **interno** do caixa, não é documento
  fiscal (vai escrito no papel).

## Verificação dos fechamentos (Retaguarda)

- Primeira aba da Retaguarda: **Conferência de fechamentos**, com os
  **pendentes em destaque** (contador na aba e aviso no topo) e a
  lista do período com **filtros** (período, caixa, operador,
  estado).
- Estados: `pendente` → `conferido` (aprovar) ou `divergente`
  (**motivo obrigatório**); divergente pode ser aprovado depois e
  conferido pode virar divergente. Repetir o mesmo estado é
  idempotente (avisa, sem nova trilha).
- **Detalhe**: snapshot da Z por forma, fundo, sangrias/
  suprimentos, cancelamentos, ajustes pós-fechamento e **trilha de
  auditoria** (quem/quando/o quê: fechamento, geração da Z,
  conferência/divergência) em `app_pdv_auditoria`.
- **Permissão**: só `pmPdvAdmin` lista, detalha, confere e
  reimprime — a rota da base barra (`permissions_map`) e o Painel
  confere a permissão do usuário da sessão contra a base.
- **Autoaprovação**: quem fechou **não aprova o próprio fechamento**
  se houver outro admin `pmPdvAdmin` ativo na base (403 com
  explicação; marcar divergência continua permitido). Se for o
  **único admin ativo**, aprova com **exceção auditada**
  (`autoaprovacao=1`, selo na tela e registro na trilha).
- **Relatório**: a fonte `pdv/relatorios` traz o bloco
  `fechamentos` (pendentes/conferidos/divergentes, Z do período,
  diferença total) e o manifesto declara o relatório
  `pdv-fechamentos` para a área central de relatórios
  (`relatorios_ativos` continua valendo).

## Rotas (Painel, chave do módulo)

| Rota | Uso |
|---|---|
| `GET pdv/admin/fechamentos?inicio&fim&caixa_id&operador_id&estado&usuario_id` | lista + pendentes + resumo de estados + caixas/operadores p/ filtro |
| `GET pdv/admin/fechamentos/detalhe?turno_id&usuario_id` | snapshot + trilha + ajustes atuais |
| `GET pdv/admin/reducao_z?turno_id\|numero&usuario_id` | dados p/ reimprimir a Z |
| `POST pdv/admin/fechamentos/conferir` `{turno_id, acao: aprovar\|divergencia, motivo}` | conferir (motivo obrigatório na divergência) |

Na base: `pdv/ajax_fechamentos`, `pdv/ajax_fechamento_detalhe`,
`pdv/ajax_conferir_fechamento` (só `pmPdvAdmin`).


## Conferência na Retaguarda (v1.6.22)

A lista informa `pode_aprovar`/`motivo_nao_aprovar` (sem autoaprovação havendo outro admin; admin único aprova com exceção auditada) e a divergência pede motivo inline na tela.
