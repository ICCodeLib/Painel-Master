# Equipamentos — backend no Core (rotas `equipamentos/*`)

Backend das rotas `equipamentos/*` da API de módulos
(`moduleApiEquipamentos()` em `lib.php`, despachado em
`api/modulos.php` junto a PDV e Pedidos/Bancada, sem alterá-los). A
tela do módulo Equipamentos é só apresentação: chama
`index.php?api=modulos&route=equipamentos/...` com a chave da
instalação. **Valores monetários são centavos (inteiro)** nas rotas e
nas tabelas próprias.

## Exceção documentada: escrita nas tabelas nativas de equipamentos

A regra do projeto é dado nativo só pela APIv2 da base, via Painel.
**A APIv2 não expõe equipamentos**: não há rota de
`equipamentos`, `marcas` nem `equipamentos_os`
(`application/libraries/Api/Modulos/` da base). Como o cadastro
precisa viver nas tabelas nativas que a própria base já usa —
inclusive para a OS nativa enxergar o equipamento associado — o
**Painel (nunca o módulo)** lê e grava **somente essas três tabelas**
direto no banco da base, de forma controlada:

- colunas detectadas via `INFORMATION_SCHEMA` antes de montar
  qualquer SQL (`equipColunas()`); coluna ausente nesta base vira
  `NULL` na leitura e é omitida na escrita;
- valores sempre por bind (prepared statements), nunca interpolados;
- nenhuma outra tabela nativa é escrita por este backend.

É o mesmo espírito da leitura controlada já existente, estendido à
escrita só onde não há API. **OS, vendas, clientes e produtos
continuam sempre pela APIv2 via Painel** (`maposApiRequest`): criar
OS/venda, verificar OS/venda ao associar, seletores e item de venda
não tocam tabela nativa. Se a APIv2 ganhar rotas de equipamentos,
esta exceção deve ser removida e as rotas passam a usar a API.

Schema nativo conferido no banco de teste (MapOS 6.0.0-rc.1):
`equipamentos` (`idEquipamentos`, `equipamento`, `num_serie`,
`modelo`, `cor`, `descricao`, `tensao`, `potencia`, `voltagem`,
`data_fabricacao`, `marcas_id` FK `marcas.idMarcas`, `clientes_id` FK
`clientes.idClientes`), `equipamentos_os` (`idEquipamentos_os`,
`defeito_declarado`, `defeito_encontrado`, `solucao`,
`equipamentos_id`, `os_id`) e `marcas` (`idMarcas`, `marca`,
`cadastro`, `situacao`). A OS da base usa `status_id` (sem coluna
`status`), o que só afeta a APIv2, não este backend.

## Tabelas próprias (criadas por `ensureEquipamentosSchema()`)

Prefixo configurável (`app_` padrão), criação idempotente com
migração de colunas faltantes, como PDV/Pedidos.

| Tabela | Conteúdo |
|---|---|
| `app_equipamentos_ext` | extensão do equipamento nativo (`equipamento_id` UNIQUE, FK lógica): `proprietario_tipo` (`empresa`/`cliente`), `tipo`, `imei`, `capacidade`, `estado_conservacao`, `acessorios`, `status`, `preco_venda_centavos`, `custo_centavos`, `garantia_ate`, `produto_id` opcional, `observacoes`, `criado_em`, `atualizado_em` |
| `app_equipamentos_vinculos` | `equipamento_id`, `vinculo_tipo` (`os`/`venda`), `vinculo_id`, `papel`, `usuario_id`, `criado_em`; UNIQUE por equipamento+tipo+id (associar de novo é idempotente) |
| `app_equipamentos_historico` | `equipamento_id`, `evento`, `detalhe`, `usuario_id`, `criado_em` |
| `app_equipamentos_config` | chave/valor (JSON) da configuração |

Equipamento nativo pré-existente sem linha em `app_equipamentos_ext`
aparece na lista com padrões derivados (proprietário `cliente` se tem
`clientes_id`, senão `empresa`; status `em_manutencao`/`em_estoque`;
tipo `outro`) e ganha a linha ext na primeira escrita.

Status válidos: `em_estoque`, `reservado`, `em_manutencao`,
`aguardando_retirada`, `vendido`, `entregue`, `inativo`. Tipos
padrão: `celular`, `tablet`, `notebook`, `computador`, `console`,
`tv`, `outro` (lista trocável na config).

## Rotas

Todas exigem chave de módulo válida e deployment ativo/conectado
(mesma guarda das demais rotas). `usuario_id` vem no body (POST) ou
na query (GET), como em PDV/Pedidos. Erros seguem o padrão
`[status, {code, message}]` (`VALIDATION` 422, `CONFLICT` 409,
`NOT_FOUND` 404, `MAPOS_API_ERROR` com `base_error`).

- `GET equipamentos/listar?busca=&status=&proprietario=&tipo=&limite=`
  → `{equipamentos:[{id, equipamento, marca, marca_id, modelo, cor,
  num_serie, imei, capacidade, tipo, proprietario_tipo, cliente_id,
  cliente_nome, status, estado_conservacao, preco_venda_centavos,
  custo_centavos, garantia_ate, produto_id, criado_em, ...}]}`.
  `busca` casa equipamento, modelo, nº de série, marca, IMEI e nome
  do cliente. `proprietario_tipo` é aceito como alias de
  `proprietario`. Limite padrão 200, máx. 500, mais recentes primeiro.
- `GET equipamentos/detalhe?id=` → `{equipamento:{...todos os campos,
  acessorios, observacoes, defeito_declarado, defeito_encontrado,
  solucao}, vinculos:[{tipo, id, rotulo, papel, criado_em}],
  historico:[{evento, detalhe, criado_em}]}`. Defeitos vêm da
  associação nativa `equipamentos_os` mais recente; vínculos nativos
  de OS sem linha em `app_equipamentos_vinculos` também aparecem
  (com `origem:"nativo"`).
- `POST equipamentos/criar {equipamento, marca, modelo, cor,
  num_serie, imei, capacidade, tipo, proprietario_tipo, cliente_id,
  estado_conservacao, acessorios, observacoes, preco_venda_centavos,
  custo_centavos, garantia_ate, status, produto_id?, descricao?,
  tensao?, potencia?, voltagem?, data_fabricacao?, usuario_id?}` →
  201 `{equipamento, id}`. Grava a nativa (marca buscada pelo nome
  sem diferenciar caixa ou criada em `marcas`) + ext + histórico, em
  transação. **IMEI duplicado → 409** (comparado só pelos dígitos) e
  **nº de série duplicado quando preenchido → 409** (sem diferenciar
  caixa). Equipamento de cliente exige `cliente_id`; status padrão
  `em_estoque` (empresa) / `em_manutencao` (cliente).
- `POST equipamentos/atualizar {id, ...campos}` → `{equipamento, id}`.
  Mescla com o cadastro atual, atualiza nativa+ext em transação e
  registra histórico (`status` com "antes → depois" quando o status
  muda, senão `atualizado`). Mesmas validações de duplicidade,
  excluindo o próprio equipamento. Passar `proprietario_tipo:"empresa"`
  sem `cliente_id` limpa o cliente nativo.
- `POST equipamentos/associar_os {equipamento_id, os_id,
  defeito_declarado, defeito_encontrado?, solucao?, transferir?}` →
  `{equipamento_id, os_id, status, equipamento, transferido,
  transferencia_origem, ja_associado}`. Confere a OS pela APIv2, grava
  `equipamentos_os` (se ainda não houver a dupla; se houver, atualiza
  os defeitos informados) + vínculo + histórico; equipamento de
  cliente vai para `em_manutencao`. **Proprietário (aba da OS,
  v1.0.3)**: equipamento da **empresa** associado a OS de cliente
  **passa a ser do cliente automaticamente**; equipamento de **outro
  cliente** só associa com `transferir:true` (confirmação de um
  clique na tela) — sem isso responde **409
  `TRANSFERENCIA_NECESSARIA`** com cliente atual/da OS e nada grava.
  Os dois casos registram o evento `transferido` no histórico
  (`equipPassarParaCliente()`), que alimenta o relatório de
  transferências. Idempotente.
- `POST equipamentos/desassociar_os {equipamento_id, os_id}` →
  `{desassociado, equipamento}`: remove a linha de `equipamentos_os`
  e o vínculo, histórico `desassociado_os`; cadastro/proprietário
  não mudam.
- `GET equipamentos/os_detalhe?os_id=` → `{os:{id, cliente_id,
  cliente_nome, status, descricao_produto, defeito, data_final},
  associados, do_cliente}` para a aba Equipamentos da OS: OS pela
  APIv2, associados de `equipamentos_os` ∪ vínculos (com defeitos,
  `associado_os:true`) e equipamentos do cliente da OS
  (`clientes_id`, com `associado_os` marcando os desta OS).
- `GET equipamentos/buscar?busca=&os_id=&limite=` → `{equipamentos,
  cliente_os_id}`: pesquisa da aba (nome/modelo/série/marca/IMEI —
  IMEI só dígitos também casa —/nome do cliente), cada item com
  `relacao_os` (`associado|cliente_os|outro_cliente|empresa`).
- `POST equipamentos/criar_e_associar_os {os_id, ...campos,
  defeito_declarado?, defeito_encontrado?}` → 201 `{equipamento, id,
  os_id}`: novo equipamento a partir da aba, proprietário forçado =
  cliente da OS (venha o que vier da tela), status padrão
  `em_manutencao`, cadastro+associação+vínculo+histórico numa
  transação. Mesmas validações de duplicidade de `criar`.
- `POST equipamentos/criar_os {equipamento_id, cliente_id?,
  descricao/defeito, data_final?}` → 201 `{os_id, equipamento_id,
  equipamento}`. Cria a OS pela APIv2 (`POST os` com `cliente_id`,
  `data_final` obrigatória na base — padrão hoje+7 dias —,
  `descricao_produto` padrão = rótulo do equipamento com IMEI/nº de
  série, `defeito`, `tecnico_id` = `usuario_id` quando informado,
  observações de rastreio), associa na nativa + vínculo, marca
  proprietário `cliente`/`em_manutencao` e grava o cliente no
  equipamento. Sem `cliente_id` no body usa o do equipamento.
- `POST equipamentos/criar_venda {equipamento_id, cliente_id,
  preco_centavos?}` → 201 `{venda_id, equipamento_id,
  total_centavos, garantia_ate, avisos, equipamento}`. Cria a venda
  pela APIv2 (`POST vendas`, status `Aberto`, observações
  identificando equipamento/IMEI/valor/garantia, `garantia_dias` =
  `garantia_meses`×30). Preço padrão: `preco_venda_centavos` do
  equipamento. Marca `vendido`, proprietário `cliente`, cliente
  nativo atualizado, vínculo de venda e `garantia_ate` = hoje +
  `garantia_meses` da config (padrão 3) se ainda não definido.
  Equipamento já `vendido`/`entregue` → 409 (sem venda duplicada).
  - **Com `produto_id` vinculado**: lança o item
    (`POST vendas/{id}/produtos`, quantidade 1, preço do
    equipamento) — baixa o estoque do produto e dá total à venda;
    `total_centavos` é o total que a base calculou. Se a base
    recusar o item (ex.: estoque insuficiente), a venda criada é
    cancelada pela API e o equipamento **não** é marcado vendido.
  - **Sem `produto_id`**: a APIv2 não aceita item avulso nem total
    manual (desconto só reduz item existente, e faturar sem itens é
    recusado). A venda fica `Aberta`, identificada nas observações,
    com total zero na base; a resposta traz o aviso e
    `total_centavos` é o valor combinado. Para faturar, vincule um
    produto ao equipamento ou lance o item na venda pela base/PDV.
  - A venda **não é faturada automaticamente** (forma de pagamento
    não faz parte deste contrato); faturar é pela base/PDV.
- `POST equipamentos/associar_venda {equipamento_id, venda_id}` →
  mesmo formato de `criar_venda` (200). Confere a venda pela APIv2,
  vincula e marca `vendido`/proprietário `cliente`/garantia como
  acima; preço vem do body, do equipamento ou do total da venda.
  Nas duas rotas de venda, se o proprietário muda (empresa ou outro
  cliente → cliente da venda), o evento `transferido` é registrado
  no histórico (relatório de transferências).
- `GET equipamentos/clientes?busca=&limite=` →
  `{clientes:[{id, nome, documento}]}` via APIv2.
- `GET equipamentos/os?busca=&limite=` → `{os:[{id, numero,
  cliente_id, cliente_nome, status, etapa, descricao_produto,
  data_final, rotulo}], ordens:[...mesma lista]}` via APIv2 (busca
  numérica sem resultado tenta o número da OS).
- `GET equipamentos/vendas?busca=&limite=` → `{vendas:[{id, numero,
  cliente_id, cliente_nome, status, total_centavos, data_venda,
  rotulo}]}` via APIv2.
- `GET equipamentos/relatorios?dias=30` → `{periodo_dias,
  total_equipamentos, por_status:[{status,total}] (todos os status,
  com zero), por_proprietario:[{proprietario_tipo,total}],
  por_tipo:[{tipo,total}], em_manutencao:[{id, equipamento,
  cliente_nome, dias, os_id}], vendidos_periodo:[{id, equipamento,
  cliente_nome, preco_venda_centavos, venda_id, criado_em}],
  garantia_vencendo:[{id, equipamento, garantia_ate,
  dias_restantes}], sem_vinculo:[{id, equipamento, status}],
  por_cliente:[{cliente_nome, total}],
  transferencias_periodo:[{id, equipamento_id, equipamento, detalhe,
  criado_em}], total_transferencias_periodo}` — transferências de
  proprietário (evento `transferido`: empresa→cliente ao associar
  OS/venda e cliente→cliente confirmado na aba) dentro da janela. `dias` (padrão 30, 1–365)
  é a janela de `vendidos_periodo` (data do vínculo de venda) e de
  `garantia_vencendo`. `em_manutencao.dias` conta do vínculo de OS
  mais recente (ou da última atualização). Varredura dos 2.000
  equipamentos mais recentes.
- `GET|POST equipamentos/config` → `{tipos, status_lista,
  garantia_meses, exigir_imei_celular, config:{...mesmo}}`. POST
  aceita os campos soltos ou dentro de `config` e persiste em
  `app_equipamentos_config`. `status_lista` só aceita status
  válidos; `garantia_meses` 0–120; com `exigir_imei_celular`, criar/
  atualizar celular sem IMEI é recusado (422).

## Limites honestos

- A exceção de escrita nativa cobre só `equipamentos`, `marcas` e
  `equipamentos_os`; qualquer outra tabela nativa continua fora do
  alcance deste backend.
- Venda de equipamento sem `produto_id` não gera total nem
  faturamento na base (limite da APIv2, ver acima) — o valor fica
  nas observações da venda, no ext e no histórico.
- `garantia_dias` enviado à venda é `garantia_meses`×30 (aproximação
  que a base usa para `garantia_ate` da venda); o `garantia_ate` do
  equipamento é calculado por meses de calendário.
- Não há rota de exclusão de equipamento (inativar pelo status
  `inativo`), nem de foto/anexo — fora deste contrato.
- Relatórios varrem até 2.000 equipamentos; acima disso os totais
  refletem os mais recentes.
