# Fluxos e contrato — Equipamentos v1.0.3

Frontend (este módulo) só apresenta; todo dado transita pelo Painel
Master: `index.php?api=modulos&route=equipamentos/...`, com a chave da
instalação gravada no deploy (`application/cache/pm_mapos-equipamentos_painel.json`).
O controller `Equipamentos.php` repassa via `ajax_*` (CSRF renovado na
resposta JSON) e injeta o usuário da sessão da base — o navegador nunca
envia `usuario_id`/`usuario_admin`. Valores em **centavos**.

## Telas × rotas do Painel

| Tela (base) | Rota(s) do Painel |
|---|---|
| `equipamentos` (lista) | GET `equipamentos/listar`, GET `equipamentos/config` (tipos) |
| `equipamentos/detalhe/{id}` | GET `equipamentos/detalhe?id=`, GET `equipamentos/config` |
| `equipamentos/relatorios` | GET `equipamentos/relatorios?dias=` |
| `equipamentos/admin` | GET `equipamentos/config` |
| `equipamentos/os/{id}` (aba na OS) | GET `equipamentos/os_detalhe?os_id=`, GET `equipamentos/buscar?busca=&os_id=`, POST `equipamentos/associar_os`, `desassociar_os`, `criar_e_associar_os` |

## Contrato (backend no Core)

- `GET equipamentos/listar?busca=&status=&proprietario=&tipo=` →
  `{equipamentos:[{id, equipamento, marca, modelo, cor, num_serie, imei,
  capacidade, tipo, proprietario_tipo, cliente_id, cliente_nome, status,
  estado_conservacao, preco_venda_centavos, garantia_ate, criado_em}]}`
  (`proprietario` do filtro = `empresa`|`cliente`; `proprietario_tipo`
  do registro idem).
- `GET equipamentos/detalhe?id=` → `{equipamento:{...campos acima +
  acessorios, observacoes}, vinculos:[{tipo, id, rotulo, criado_em}],
  historico:[{evento, detalhe, criado_em}]}`.
- `POST equipamentos/criar` / `POST equipamentos/atualizar` (`id` no
  atualizar) com os campos do equipamento: `equipamento, tipo, marca,
  modelo, cor, imei` (só dígitos), `num_serie, capacidade,
  estado_conservacao, acessorios, proprietario_tipo, cliente_id|null,
  status, preco_venda_centavos, garantia_ate (Y-m-d)|null, observacoes`.
- `POST equipamentos/associar_os {equipamento_id, os_id, defeito_declarado}`.
- `POST equipamentos/criar_os {equipamento_id, cliente_id, defeito,
  data_final}` → `{os_id}` (cria a OS na base e vincula).
- `POST equipamentos/criar_venda {equipamento_id, cliente_id,
  preco_centavos}` → `{venda_id, total_centavos}` (cria a venda na base,
  vincula e marca o equipamento como vendido).
- `POST equipamentos/associar_venda {equipamento_id, venda_id}`.
- `GET equipamentos/clientes|os|vendas?busca=` → listas para os
  seletores (`{clientes:[...]}`, `{os:[...]}`, `{vendas:[...]}`; a tela
  também aceita array direto e campos alternativos de rótulo).
- `GET equipamentos/relatorios?dias=` → `{por_status, por_proprietario,
  por_tipo, em_manutencao, vendidos_periodo, garantia_vencendo,
  sem_vinculo, por_cliente}`. Contagens aceitas como mapa
  `{chave: total}` ou lista `[{status|tipo|cliente_nome, total}]`;
  listas de equipamentos com os campos do registro (+ `dias` em
  `em_manutencao` quando houver).
- `GET/POST equipamentos/config` → `{tipos, status_lista,
  garantia_meses, exigir_imei_celular}`.
- `GET equipamentos/os_detalhe?os_id=` → `{os:{id, cliente_id,
  cliente_nome, status, descricao_produto, defeito, data_final},
  associados:[equipamento + defeito_declarado/encontrado, associado_os],
  do_cliente:[equipamento + associado_os]}` (OS pela APIv2; associados
  de `equipamentos_os` ∪ vínculos; do cliente por `clientes_id`).
- `GET equipamentos/buscar?busca=&os_id=&limite=` → `{equipamentos:
  [equipamento + relacao_os: associado|cliente_os|outro_cliente|empresa
  + associado_os], cliente_os_id}` — pesquisa da aba (IMEI só dígitos
  também casa).
- `POST equipamentos/associar_os {equipamento_id, os_id,
  defeito_declarado, defeito_encontrado, transferir}` → `{...,
  transferido, transferencia_origem: empresa|outro_cliente|null,
  ja_associado}`. Empresa→cliente da OS é automático; outro cliente
  sem `transferir` → **409 `TRANSFERENCIA_NECESSARIA`** (nada grava).
  Associar de novo atualiza os defeitos informados.
- `POST equipamentos/desassociar_os {equipamento_id, os_id}` →
  `{desassociado, equipamento}` (remove `equipamentos_os` + vínculo,
  histórico `desassociado_os`; proprietário não muda).
- `POST equipamentos/criar_e_associar_os {os_id, ...campos do
  equipamento, defeito_declarado, defeito_encontrado}` → 201
  `{equipamento, id, os_id}`; proprietário forçado = cliente da OS,
  status padrão `em_manutencao`, uma transação.
- Relatórios ganham `transferencias_periodo:[{id, equipamento,
  detalhe, criado_em}]` e `total_transferencias_periodo` (evento
  `transferido` do histórico dentro da janela).

## Status
`em_estoque`, `reservado`, `em_manutencao`, `aguardando_retirada`,
`vendido`, `entregue`, `inativo` — validados no controller antes de
repassar; rótulos PT na tela.

## Fluxos principais
1. **Cadastrar aparelho de cliente p/ manutenção**: Novo equipamento →
   proprietário Cliente (seletor com busca) → status Em manutenção →
   detalhe → Criar OS (defeito + data final) → vínculo + histórico.
2. **Vender aparelho do estoque**: lista (filtro Em estoque) → detalhe →
   Criar venda (cliente + preço) → equipamento vendido, venda vinculada.
3. **Ligar registro existente**: detalhe → Associar OS/venda (busca por
   número/cliente) → vínculo + histórico.
4. **Acompanhar**: Relatórios (manutenção há X dias, garantia vencendo,
   sem vínculo, transferências no período) para cobrar retorno/retirada.
5. **Na OS criada**: aba Equipamentos → equipamentos do cliente já
   listados → Associar (defeito declarado/encontrado); ou Pesquisar
   (IMEI/serial/modelo/cliente) → outro cliente transfere com um
   clique confirmado, empresa vira do cliente; ou Novo equipamento já
   vinculado ao cliente e associado à OS. Desassociar remove da OS sem
   apagar o cadastro.

## Injeção da aba na tela da OS (escolha e como desfazer)
A base monta as abas em `application/views/os/partes/abas.php`
(componente `tabs`, links `?aba=`) incluído por `os/visualizar.php`;
`Os::visualizar()` só aceita as abas nativas (`OS_ABAS`), então uma
aba nativa nova exigiria editar controller+view da base — invasivo e
frágil a atualização. Escolha: **patch mínimo do manifesto**
(`patch_aba_equipamentos_os`, alvo `application/views/os/visualizar.php`,
âncora = a linha que inclui `os/partes/abas`) injetando só um link
para `equipamentos/os/{id}` (tela do módulo, layout/tema da base,
dados pelo Painel) + `assets/js/pm_equipamentos_os_aba.js`, que move
o link para dentro da faixa de abas (`[data-abas-lista]`), depois de
Serviços, com as mesmas classes das abas nativas. Sem JS/faixa, o
link fica visível abaixo das abas. O Painel faz backup prévio do
arquivo, envolve o bloco em guard fail-safe (erro no snippet desativa
só o snippet) e marca o bloco (`MAPOS_MODULE:mapos-equipamentos`):
**desativar ou desinstalar remove o bloco** e a aba some; reativar/
reimplantar reaplica. Nenhum outro arquivo da base é tocado por esta
funcionalidade (além do patch de permissões já existente).

## Erros e degradação
Sem as rotas `equipamentos/*` no Core (ou Painel inacessível), as telas
abrem e mostram o erro com a URL chamada (sem a chave) — sem tela
quebrada. Sucesso verde, aviso amarelo, falha vermelho.
