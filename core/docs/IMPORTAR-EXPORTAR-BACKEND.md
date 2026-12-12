# Importar / Exportar (.edg) — backend no Core (rotas `transferir/*`)

Backend das rotas `transferir/*` da API de módulos
(`moduleApiTransferir()` em `lib.php`, despachado em
`api/modulos.php` junto a PDV, Equipamentos e Pedidos/Bancada, sem
alterá-los). A tela do módulo Importar / Exportar
(`mapos-importar-exportar`, rota `importar_exportar` no Extras) é só
apresentação: chama `index.php?api=modulos&route=transferir/...` com
a chave da instalação. **Valores monetários são centavos (inteiro)**
nas rotas e nas tabelas próprias. Formato do pacote:
`docs/FORMATO-EDG.md` do módulo; fluxos/limites: `docs/FLUXOS.md`.

## Rotas

| Rota | Método | O que faz |
|---|---|---|
| `transferir/buscar` | GET | Busca OS/venda/pedido (`tipo`, `busca`, `status`) p/ selecionar e exportar |
| `transferir/exportar` | POST | Monta o `.edg` unitário (`tipo`,`id`) ou **lote** (`registros:[{tipo,id}]`, até 50) e devolve em base64 + objetos/falhas/avisos |
| `transferir/previa` | POST | Valida o `.edg` e devolve prévia **por objeto** + de/para consolidado (idêntico sem de/para), **sem gravar nada** |
| `transferir/importar` | POST | Importa após o de/para, **resultado por objeto** (falha não derruba o lote; retomada sem duplicar) |
| `transferir/excluir_apos_exportar` | POST | Apaga objeto(s) **após exportar**: só admin + confirmação forte (EXCLUIR + ciência) + exportação registrada no UUID; auditoria completa |
| `transferir/historico` | GET | Últimos pacotes exportados/importados |
| `transferir/relatorios` | GET | Totais/recusas por período (`dias`), direção/status, tipo, origem/destino |
| `transferir/config` | GET | Config efetiva (central Extras → Configurações do Painel) |

O arquivo viaja em base64 no JSON porque a tela é só apresentação e
quem monta/valida o pacote é o Painel (mesma regra de dados só pelo
Painel). Decisões do de/para consolidado:
`{clientes:{indice:{acao,id}}, produtos:{...}, servicos:{...},
equipamentos:{...}}` (unitário legado `{cliente:{...},...}` também
aceito) com `acao` = `incluir` | `vincular`; sem decisão vale a
sugestão automática recalculada no Painel. Item **idêntico**
(sugestão `identico`: documento/e-mail, EAN, nome de serviço,
IMEI/série) é vinculado automaticamente e a decisão da tela é
ignorada — a tela nem mostra opções.

Telas do módulo são **separadas**: `importar_exportar/exportar` e
`importar_exportar/importar`. Cada OS/venda/pedido é um **objeto
completo e coeso** (registro+cliente+itens+vínculos+financeiro+
anexos+histórico); lote é lista de objetos e tudo (prévia, de/para,
resultado, auditoria, relatórios) é por objeto.

## Tabelas próprias (banco da base, via Painel)

- `app_transferir_pacotes`: uma linha **por objeto**; UUID + direção
  + `registro_chave` (`tipo:id` de origem) únicos = idempotência
  por objeto (migração automática da unique antiga), tipo,
  instalação de origem, número original/novo, cliente, valor em
  centavos, status (`exportado`/`importado`/`exportado_e_excluido`),
  detalhe, usuário, data.
- `app_transferir_auditoria`: exportar/prévia/importar/
  **excluir_apos_exportar** com status (`sucesso`,
  `sucesso_com_avisos`, `recusado`), UUID, tipo, referência,
  usuário e motivo — alimenta relatórios (inclusive exclusões) e
  histórico de recusas.

## Regras implementadas

- **Validação do pacote** (`transferirValidarPacote`): tamanho
  (config, padrão 25 MB; descompactado ≤ 4×), ZIP com 3–300
  entradas e só caminhos do formato (sem path traversal), checksum
  do manifesto, versão maior do formato compatível, UUID válido,
  SHA-256 de cada arquivo, estrutura mínima dos dados. Sem XML
  (sem XXE).
- **Módulo necessário ausente** (manifesto `modulos_necessarios`,
  conferido contra deployments ativos da instalação no banco do
  Painel, com versão mínima): recusa 409
  `MODULO_NECESSARIO_AUSENTE` listando o que falta e pedindo a
  instalação pelo Painel (Extras), **sem gravar nada**. Equipamento
  no pacote exige `mapos-equipamentos` mesmo se o manifesto não
  declarar (defesa em profundidade).
- **Idempotência/objeto idêntico**: objeto já importado (mesmo UUID
  + chave, mesma origem já importada em outro pacote, ou pacote
  desta própria base com o original ainda presente —
  `transferirRegistrosIdenticos`) aparece na prévia como já
  existente, **sem de/para**, e é pulado sem duplicar; todos
  idênticos → 409 `PACOTE_JA_IMPORTADO`. Semelhança de conteúdo
  não é idêntico.
- **Lote/pedido (formato 1.1)**: `registros[]` no manifesto/dados;
  de/para consolidado deduplicado; resultado por objeto com
  desfazer só do objeto que falhou; pedido exige
  `mapos-pedidos-trocas` ativo, entra em `app_pedidos*` com código
  novo e **não nasce convertido** (conversão única).
- **Apagar após exportar**: `transferir/excluir_apos_exportar` só
  com `usuario_admin` (da sessão, via controller), confirmação
  digitada `EXCLUIR` + `ciente`, e linha de exportação do objeto
  naquele UUID nesta base; OS/venda pela APIv2 DELETE (+ vínculos
  de equipamentos/Bancada), pedido pelas tabelas `app_pedidos*`;
  resultado e auditoria por objeto.
- **De/para automático** só com correspondência clara e única:
  cliente por documento/e-mail, produto por EAN/descrição, serviço
  por nome, equipamento por IMEI/nº de série. Candidatos vão na
  prévia para o usuário escolher incluir/vincular item a item.
- **Número novo + histórico**: registro criado pela APIv2 com itens/
  preços/descontos originais, desconto geral, laudo, datas e
  garantia; bloco de histórico completo
  (`transferirHistoricoTexto`) nas observações e, na OS, anotações
  originais regravadas em pedaços de 240 caracteres (limite da
  APIv2 é 250) + anotação-resumo.
- **Status**: config `status_importado` = `original` (padrão) reaplica
  o status quando existe/está ativo no destino — faturado via
  refaturamento do financeiro, cancelado após os itens — ou
  `aberto` para retrabalho.
- **Financeiro**: lançamento original lido pela APIv2
  (`lancamentos/{id}`) e refaturado no destino
  (`os|vendas/{id}/faturar`) com vencimento/forma/baixa originais,
  se a config permitir; falha vira aviso amarelo, não desfaz a
  importação.
- **Anexos da OS**: download autenticado na origem
  (`GET os/{id}/anexos/{anexo}`) para dentro do pacote e upload no
  destino (`maposApiUploadAnexoOs`), se a config permitir.
- **Equipamentos**: lidos/recriados/vinculados pelo mesmo caminho
  controlado do módulo Equipamentos (tabelas nativas
  `equipamentos`/`marcas`/`equipamentos_os` + `app_equipamentos_*`,
  exceção já documentada em `docs/EQUIPAMENTOS-BACKEND.md` — a
  APIv2 não expõe equipamentos).
- **Desfazer em falha**: exceção num objeto apaga o registro e os
  cadastros criados só para ele (melhor esforço, nunca
  pré-existentes nem compartilhados em uso); unitário responde 502
  `IMPORTACAO_DESFEITA` com a prévia, lote segue com os demais e
  devolve `resultados[]`.
- **Configuração**: `configSchema` no manifesto (tamanho máximo,
  anexos, financeiro, status ao importar, tema); valores no banco
  do Painel via central, lidos por `transferirConfig()` com os
  padrões do manifesto como fallback.

## Limites honestos da APIv2 (verificado na base 6.0.0-rc.1)

- Expõe OS/venda completas, cliente/produto/serviço, download/upload
  de anexo de OS e lançamentos/faturar — o pacote leva tudo isso.
- Não expõe equipamentos (caminho do módulo Equipamentos, acima),
  anexos/anotações de venda (histórico vai nas observações),
  cobrança de gateway (financeiro refaturado sem gateway) nem o
  termo de garantia além do id (só os dias são recriados).
- Técnico/vendedor casam por nome exato; sem correspondência única
  fica o usuário da credencial do Painel (nome original no
  histórico). Produto incluído nasce com estoque igual à
  quantidade do item (saldo zero após lançar); produto vinculado
  baixa o estoque do destino como um lançamento manual.

## Futuro

O `.edg` é a unidade planejada da sincronização offline/
multiempresas: fila local de pacotes, transporte qualquer
(arquivo/pasta/API Painel↔Painel), aplicação idempotente por UUID e
de/para reaproveitado por instalação. Detalhes em
`docs/FLUXOS.md` do módulo.

## Limites do apagar após exportar (verificado em teste)

- Cobrança ativa associada bloqueia OS/venda; OS com fatura já
  baixada bloqueia (mensagem da base na íntegra, por objeto).
- Venda/OS faturada só bloqueia com o controle de edição da base
  ligado; com ele desligado, o admin da credencial do Painel
  consegue excluir (comportamento da APIv2, não do módulo).
- Equipamentos vinculados não são apagados (só o vínculo); pedidos
  que tinham o registro como origem são mantidos com aviso;
  financeiro nativo vai junto pela exclusão da API (fatura), sem
  tocar em cobrança/gateway já cancelada.
