# Documentação do Painel Master

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

## Comece aqui
- [MODULO-EXTERNO.md](MODULO-EXTERNO.md) — criar um módulo do zero
  (manifesto, API, patches, menu, config, rodapé, exemplo, checklist).
- [GUIA-NOVOS-MODULOS.md](GUIA-NOVOS-MODULOS.md) — lições/checklist
  obrigatório de módulo novo e diagnóstico rápido.
- [CONFIGURACOES-MODULOS.md](CONFIGURACOES-MODULOS.md) — central de
  configurações (`configSchema`, rota `config`/`config/central`).
- [SEGURANCA-MODULOS.md](SEGURANCA-MODULOS.md) — análise estática
  do pacote na importação (acessos fora da API do Painel, risco,
  ciência no risco alto, diff de brecha nova entre versões).
- [PERMISSOES-MODULOS.md](PERMISSOES-MODULOS.md) — permissões por
  módulo/ação, padrões, ajuste na central e ícones do menu Extras.
- [EXPANSOES-PAINEL.md](EXPANSOES-PAINEL.md) — módulos de expansão do
  Painel (`"target": "painel"`, tela declarativa sandboxed, ponte
  para a API de conexão; exemplo `painel-exemplo-expansao`).
- [PAINEL-MASTER-V1.7.2M.md](PAINEL-MASTER-V1.7.2M.md) — backend do
  módulo Site: `site/*`, página pública, API pública, área do
  cliente, itens selecionados e campanhas da TV no site.
- [PAINEL-MASTER-V1.7.1M.md](PAINEL-MASTER-V1.7.1M.md) — confirmação
  de risco na instalação: padrão não perguntar, configurável em
  Administração (nunca/leva/sempre).
- [PAINEL-MASTER-V1.7.0M.md](PAINEL-MASTER-V1.7.0M.md) — fechamento
  do sprint 1.7.0m: Core 1.7.0, módulos todos em 3.1.0, rodapé
  fixo, DDNS, atualização por GitHub e inadimplência.
- [PAINEL-MASTER-V1.8.1M.md](PAINEL-MASTER-V1.8.1M.md) — geração 1.8.1m: versão real do Painel na compatibilidade e pendência reavaliada após atualizar o Core.
- [PAINEL-MASTER-V1.8.0M.md](PAINEL-MASTER-V1.8.0M.md) — geração 1.8.0m: essenciais de todos os módulos (3.2.0), permissões por ação, funcionário vinculado ao usuário e central sincronizada ao subir o Core.
- [CORE-ESSENCIAIS.md](CORE-ESSENCIAIS.md) — essenciais do Core: backup criar/conferir/restaurar/retenção, recuperar senha, 2FA, sessões ativas, menu por perfil, alertas do dashboard, auditoria paginada e Documentação com busca.
- [CENTRALIZACAO.md](CENTRALIZACAO.md) — o que tem um lugar só
  (auditoria, mídia, impressão, financeiro, comunicação, tutorial,
  cadastro rápido) e o que não foi mexido, com o motivo.
- [EXECUTAVEIS.md](EXECUTAVEIS.md) — ícone, metadados, SHA-256 e
  o que falta para assinar os `.exe`.
- [TUTORIAL.md](TUTORIAL.md) — tutorial interativo: motor/registro no Core, módulo Tutorial, âncoras e andamento por usuário.
- [TELEMETRIA.md](TELEMETRIA.md) — telemetria anônima com
  consentimento (padrão desligado, payload, endpoint, receptor
  `api=telemetria&route=ping` e dashboard `telemetria/dashboard`).
- [API-CONEXAO.md](API-CONEXAO.md) — API de conexão somente-leitura
  com chave escopada (instalações, módulos, status, faturamento,
  créditos; `POST credits/credit` p/ gateway futuro).
- [FATURAMENTO-MODULOS.md](FATURAMENTO-MODULOS.md) — preço por
  módulo (diário/mensal/anual/único), fatura discriminada, baixa
  manual, créditos por empresa com débito diário idempotente e
  ponto de extensão p/ gateway.

## Backends no Core (rotas da API de módulos)
- [ENTREGAS-BACKEND.md](ENTREGAS-BACKEND.md) — `entregas/*` (entregadores próprios/externos, entrega/retirada de venda/OS/PDV/pedido/compra/avulsa, viagens, rota do dia c/ navegação, comprovante, acerto com o caixa, taxa, WhatsApp, Kanban, relatórios).
- [APP-ENTREGADOR.md](APP-ENTREGADOR.md) — backend do APK do entregador: `index.php?api=entregador&route=<rota>&base=<id>` sem chave de módulo (config/cadastro/documentos/oferta/eventos/ganhos/mensagens/ocorrência/posição em lote/Pix/excluir conta/baixar APK), correspondência com `entregas/app/*` e limites.
- [FATURAMENTO-BACKEND.md](FATURAMENTO-BACKEND.md) — `faturamento/*` (lote de vendas/OS/pedidos, fatura parcial adiantamento + restante parcelado, configurações financeiras fora da central).
- [COMPRAS-BACKEND.md](COMPRAS-BACKEND.md) — `compras/*` (NF-e/XML, comprovante/OCR, manual, estoque, conta a pagar, devolução ao fornecedor) e [PADRAO-FINANCEIRO-MODULOS.md](PADRAO-FINANCEIRO-MODULOS.md) — padrão financeiro p/ todos os módulos.
- [PDV-BACKEND.md](PDV-BACKEND.md) — `pdv/*` (caixa, turnos, vendas,
  caixas/terminais, relatórios).
- [EQUIPAMENTOS-BACKEND.md](EQUIPAMENTOS-BACKEND.md) — `equipamentos/*`.
- [IMPORTAR-EXPORTAR-BACKEND.md](IMPORTAR-EXPORTAR-BACKEND.md) —
  `transferir/*` (pacote `.edg`).
- [RELATORIOS-BACKEND.md](RELATORIOS-BACKEND.md) — `relatorios/*`
  (Relatórios Avançado: registro declarativo + 5 relatórios).
- [PAGAR-DEPOIS-BACKEND.md](PAGAR-DEPOIS-BACKEND.md) — `crediario/*`
  (Pagar Depois: limite/termômetro do cliente, uso no PDV, relatórios).
- [CLIENTE-PAGAMENTOS-BACKEND.md](CLIENTE-PAGAMENTOS-BACKEND.md) —
  `cliente/*` (área do cliente: pendências a pagar, Pix com
  comprovante imagem/link, conferência da equipe, baixa só após
  aprovar).
- [PEDIDOS-BACKEND.md](PEDIDOS-BACKEND.md) — `pedidos/*` e `trocas/*`
  (cliente obrigatório, origem opcional, crédito da troca no
  crediário ou abatendo na conversão única venda/OS).
- [SITE-BACKEND.md](SITE-BACKEND.md) — `site/*` (Site: config por
  tipo de empresa/tema, página pública `site.php`, API pública
  `api/site.php`, orçamentos, visitas agregadas, área do cliente,
  itens selecionados e campanhas da TV com `destino_site`).
- [INTEGRACOES-EXTERNAS-BACKEND.md](INTEGRACOES-EXTERNAS-BACKEND.md) —
  `integracoes/*` (Integrações Externas só nas configurações: Google
  Gemini/Calendário, Facebook página, WooCommerce + plugin WP).
- [TV-CORPORATIVA-BACKEND.md](TV-CORPORATIVA-BACKEND.md) — `tv/*`
  (TV Corporativa: playlists por destino/agenda, fundo, exibições,
  upload de mídia; PDV consome no protetor) e `comunicacao/*`
  (chamada do caixa PDV para a TV + mensagens do administrador).

## Produto e operação
- [PAINEL-MASTER-V1.5.2M.md](PAINEL-MASTER-V1.5.2M.md) — definição da
  geração atual do Core.
- [PWA-PAINEL.md](PWA-PAINEL.md) — Painel instalável como app.
- [RESTAURACAO-FABRICA.md](RESTAURACAO-FABRICA.md) — modo de
  fábrica: restauração em lote dos arquivos da base alterados pelos
  módulos (lista prévia, backup, confirmação forte, relatório).
- [GUIA-NOVOS-MODULOS.md](GUIA-NOVOS-MODULOS.md) — itens 27–29:
  colisão com arquivo nativo, renomear módulo, modal pós-importação
  (atualizar pré-marcado no topo) e cards resumidos.
- Módulos: cada um tem README/CHANGELOG/docs próprios no pacote de
  módulos (ex.: PDV `docs/ACESSO-DIRETO.md`, caixa direto e instalador).
