# Equipamentos — módulo extra (Painel Master)

**Autor/Criador:** Edgar Meireles · Licença MIT · https://github.com/ICCodeLib/-Map-OS---Painel-Extra

Módulo do menu **Extras → Equipamentos** da base (MapOS, rota
`equipamentos`, sem prefixo). Versão **1.0.1**, PHP 8.2+, Painel
Master 1.0.1+.

**Módulo independente, sem `requiresModules`**: o cadastro de
equipamentos (da empresa e de clientes) conversa só com o Painel e,
por ele, com OS/vendas nativas da base — não usa telas nem dados dos
módulos Pedidos, Bancada ou PDV. Instalar/desinstalar Equipamentos não
exige nenhum outro módulo, e vice-versa; por isso não há vínculo
declarado (vínculo só quando um módulo realmente depende do outro).

## O que faz

### Lista (`equipamentos`)
- **Busca** (nome, marca, modelo, IMEI, nº de série, cliente…) com
  **filtros por status, proprietário (empresa/cliente) e tipo**.
- Cards responsivos (PC + celular) com selo de status colorido, IMEI/
  série, proprietário, garantia e preço de venda; toque abre o detalhe.
- **Novo equipamento** em modal com formulário completo: tipo, nome,
  marca, modelo, cor, IMEI, nº de série, capacidade, estado de
  conservação, acessórios, proprietário empresa/cliente (com **seletor
  de cliente com busca ajax**), status, preço de venda, garantia até e
  observações.

### Aba Equipamentos na OS (`equipamentos/os/{id}`)
- Depois de criar a OS, a tela da OS ganha a aba **Equipamentos**
  (depois de Serviços, padrão Produtos/Serviços). A aba lista os
  equipamentos **associados a esta OS** (destacados, com defeito
  declarado/encontrado) e os **já vinculados ao cliente da OS**.
- **Pesquisar equipamento** em modal (IMEI, nº de série, modelo,
  marca ou cliente), com a relação de cada resultado com a OS.
  **Novo equipamento** em modal já nasce vinculado ao cliente da OS e
  associado a ela.
- Equipamento de **outro cliente**: **Transferir e associar** com
  confirmação de um clique (ex.: celular da mãe dado ao filho),
  registrado no histórico, sem bloquear o fluxo. Equipamento da
  **empresa** associado a OS/venda de cliente **passa a ser do
  cliente automaticamente** (histórico registra).
- **Associar/desassociar** da OS com defeito declarado/encontrado.
- Injeção mínima e reversível: patch em `os/visualizar.php` logo após
  a faixa de abas, com backup pelo Painel; o JS move o link para a
  faixa de abas. Desativar/desinstalar remove a injeção.

### Detalhe (`equipamentos/detalhe/{id}`)
- Todos os dados do equipamento e **Editar / mudar status** (mesmo
  formulário completo).
- Ações coloridas: **Criar OS** (cliente + defeito + data final),
  **Associar OS existente**, **Criar venda** (cliente + preço) e
  **Associar venda** — seletores de cliente/OS/venda com busca ajax.
  Criar gera o registro na base pelo Painel e já vincula; associar liga
  um registro existente.
- **Vínculos** (OS/vendas ligadas) e **histórico em linha do tempo**.

### Relatórios (`equipamentos/relatorios`)
- Período selecionável (7/30/90/180/365 dias) e cartões-resumo: em
  manutenção agora, vendidos no período, garantia vencendo e sem
  vínculo.
- Tabelas: **por status, por proprietário, por tipo, por cliente**,
  **em manutenção há X dias**, **vendidos no período**, **garantia
  vencendo**, **sem vínculo** (sem OS/venda) e **transferências de
  proprietário no período** (de→para, da aba da OS e de vendas).

### Administração (`equipamentos/admin`)
- **Tipos** de equipamento (um por linha), **garantia padrão em meses**
  (sugerida no cadastro), **exigir IMEI para celular** e status ativos.

### Status
`em_estoque` (Em estoque) · `reservado` (Reservado) ·
`em_manutencao` (Em manutenção) · `aguardando_retirada` (Aguardando
retirada) · `vendido` (Vendido) · `entregue` (Entregue) ·
`inativo` (Inativo).

## Configurações

As configurações gerais de Equipamentos ficam em **Extras →
Configurações do Painel** (central de configurações, padrão das
Configurações do MapOS), declaradas no `configSchema` do manifesto:
garantia padrão em meses (`garantia_meses`, padrão 3) e exigência de IMEI
para celular (`exigir_imei_celular`), na seção "Garantia e IMEI".
O tema segue a escolha do MapOS (sem campo de tema). Ao salvar na central, o Painel sincroniza a
configuração legada (`app_equipamentos_config`), que as telas continuam
lendo via Painel.

**Continuam na administração** (`equipamentos/admin`), por serem listas:
**tipos de equipamento** e **status ativos**. O formulário da
administração segue funcionando e aponta para a central.

## Arquitetura (regras do projeto)
Tela somente apresentação: nenhum dado é lido/gravado direto na base
pelo módulo (nunca SQL, nunca credencial da API da base). Tudo transita
pelo **Painel Master** (`index.php?api=modulos&route=equipamentos/...`)
com a chave da instalação gravada pelo Painel no deploy em
`application/cache/pm_mapos-equipamentos_painel.json` (a chave nunca vai
ao navegador; erro de comunicação mostra a URL chamada, sem a chave).
Valores monetários sempre em **centavos** (inteiros). O usuário vai da
sessão da base — o navegador não forja `usuario_id`/`usuario_admin`.
Dados nativos (cliente, OS, venda) pela APIv2 via Painel; dados
próprios do módulo (equipamentos, vínculos, histórico, configuração)
em tabelas `app_equipamentos_*`, lidas/gravadas só pelo Painel (backend
do Core). Edição de arquivos da base só pelo Painel, com backup.
CSS embutido nas views com nonce CSP (`segurancaNonceAtual()`) + arquivo
externo idêntico versionado `?v=103`, tema `--mapos-*` com fallback,
wrapper `#pm-equipamentos-app` como escopo do CSS, rodapé discreto de
conexão/versões e CSRF da base renovado nas respostas ajax. Fluxos e
contrato detalhados em `docs/FLUXOS.md`.

## Dados / tabelas (backend no Core)
O frontend não cria tabelas; espera do Painel (contrato em
`docs/FLUXOS.md`): equipamentos com os campos do formulário, vínculos
equipamento ↔ OS/venda, histórico de eventos e a configuração
(tipos, status, garantia padrão, exigir IMEI). Sugestão de nomes:
`app_equipamentos`, `app_equipamentos_vinculos`,
`app_equipamentos_historico` (prefixo `app_`, acesso só pelo Painel).

## Instalação/atualização/desinstalação
Pelo botão único **Importar / Atualizar** do Painel (aceita vários
arquivos); ao importar, o modal confirma em quais bases instalar.
Desativar oculta tudo na base e revoga a chave; desinstalar exclui os
arquivos (tabelas só se marcado). Confira a **URL pública do Painel**
configurada (Sistema) para a tela alcançar a API de módulos. Requer
Painel com as rotas `equipamentos/*` do Core; sem elas a tela abre e
mostra o erro de comunicação com a URL (degradação honesta, sem tela
quebrada).

## Limites honestos
- **Sem fotos/anexos** do equipamento nesta versão (cadastro é textual:
  IMEI/série/estado/acessórios/observações).
- **Garantia** é uma data por equipamento; a garantia padrão em meses é
  só sugestão no cadastro — quem calcula/aplica é o Painel.
- **Exigir IMEI** é conferido na tela e deve ser conferido de novo pelo
  Painel (backend) ao gravar.
- Criar venda/OS depende das regras da base via Painel (estoque,
  faturamento e financeiro seguem a base); o módulo só vincula e
  registra o histórico.
- Sem leitura de código de barras/IMEI por câmera nesta versão (digitar
  ou colar o IMEI; a tela guarda só os dígitos).

Licença MIT.

## v1.0.9 — Ajuda embutida

Botão "?" de ajuda (objetivo, ações, permissões, limites) declarado no manifesto e servido pelo Painel na tela principal.
