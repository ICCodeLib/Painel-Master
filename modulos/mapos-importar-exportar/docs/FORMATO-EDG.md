# Formato .edg — pacote de transferência do Painel Master

O `.edg` é o arquivo que transfere **objetos completos** — uma OS,
uma venda ou um pedido, ou um **lote** deles — de um MapOS para
outro (ambos com o módulo Importar / Exportar instalado e ativo,
gerido pelo Painel Master). É um **ZIP com extensão própria**,
montado e validado **pelo Painel** (a tela do módulo é só apresentação
e transporta o arquivo). Versão atual do formato: **1.2** (pacote
com senha/criptografia); lote e pedido saem em **1.1** e pacote
unitário de OS/venda sem senha continua saindo em **1.0**, para
Painel antigo ainda ler.

## Senha, criptografia e expiração (1.2)

Com senha na exportação (mín. 6 caracteres): `dados.json` vira
`dados.enc` e cada anexo vira `anexos/<nome>.enc`, cifrados com
**AES-256-GCM**; a chave vem da senha por **PBKDF2-SHA256**
(200 mil iterações, salt no manifesto em `criptografia`, IV/tag por
arquivo em `arquivos`). O manifesto aberto fica **mínimo** (formato,
UUID, tipo, expiração, checksums) — cliente, valores, resumo e
módulos necessários vão dentro do conteúdo cifrado (`_meta`). Sem a
senha, a prévia responde `SENHA_NECESSARIA`; senha errada,
`SENHA_INVALIDA`. A senha **nunca** é guardada no Painel.

`expira_em` (opcional, validade em dias na exportação ou padrão nas
configurações): pacote vencido é recusado com `PACOTE_EXPIRADO`,
mesmo sem senha, antes de qualquer gravação.

## Objeto completo (regra do Edgar)

Cada OS/venda/pedido é **um objeto coeso**, nunca dados soltos:
registro + cliente + itens (produtos/serviços com cadastro de
origem) + equipamentos vinculados + financeiro + anexos + histórico
viajam **juntos** dentro do objeto. O lote é uma **lista de
objetos**; prévia, de/para, resultado da importação, auditoria e
relatórios são sempre **por objeto** (chave `tipo:id` de origem).

## Estrutura do pacote

```text
os-123-20261210-101500.edg        (ZIP; lote: lote-3-registros-....edg)
├── manifesto.json                metadados + checksums
├── manifesto.sha256              SHA-256 (hex) do manifesto.json
├── dados.json                    registro completo
└── anexos/                       arquivos da OS (quando houver)
    ├── 001-foto.jpg
    └── 002-laudo.pdf
```

Nenhum outro caminho é aceito na importação: nomes fora dessa lista,
caminhos absolutos ou com `..` (path traversal) recusam o pacote.
Não há XML no formato (sem superfície XXE).

## manifesto.json

```json
{
  "formato": "edg",
  "formato_versao": "1.1",
  "pacote_uuid": "550e8400-e29b-41d4-a716-446655440000",
  "gerado_em": "2026-12-10T10:15:00-03:00",
  "gerador": {
    "modulo": "mapos-importar-exportar",
    "modulo_versao": "1.1.0",
    "painel_versao": "1.0.1"
  },
  "origem": {
    "instalacao_id": 1,
    "instalacao_nome": "Empresa Exemplo — Matriz",
    "instalacao_url": "https://exemplo.com.br/mapos",
    "registro_tipo": "os",
    "registro_id": 123
  },
  "tipo": "os",
  "modulos_necessarios": [
    { "slug": "mapos-importar-exportar", "nome": "Importar / Exportar",
      "versao_minima": "1.0.0", "motivo": "ler e importar pacotes .edg" },
    { "slug": "mapos-equipamentos", "nome": "Equipamentos",
      "versao_minima": "1.0.0",
      "motivo": "o registro tem 1 equipamento(s) vinculado(s)" }
  ],
  "arquivos": {
    "dados.json":        { "sha256": "…", "tamanho": 12345 },
    "anexos/001-foto.jpg": { "sha256": "…", "tamanho": 67890 }
  },
  "resumo": {
    "cliente_nome": "…", "status": "Em Andamento",
    "total_centavos": 45990, "itens_produtos": 2, "itens_servicos": 1,
    "equipamentos": 1, "anexos": 2, "tem_financeiro": true
  }
}
```

- `pacote_uuid`: identidade do pacote. O destino registra o UUID em
  `app_transferir_pacotes` ao importar; importar o mesmo arquivo de
  novo **não duplica** (avisa e mostra o registro já criado).
- `modulos_necessarios`: módulos que o destino precisa ter **ativos**
  (com versão mínima) para importar. Se faltar algum, o Painel recusa
  **sem gravar nada** e pede a instalação pelo Painel (Extras). Hoje:
  sempre o próprio Importar/Exportar e, quando há equipamento
  vinculado, também o Equipamentos.
- `arquivos`: SHA-256 e tamanho de cada arquivo do pacote (menos o
  manifesto e seu checksum). Arquivo fora do manifesto, arquivo do
  manifesto ausente ou hash divergente = pacote recusado.
- `manifesto.sha256`: hash do próprio `manifesto.json`, para detectar
  adulteração dos metadados/checksums.

## dados.json

Valores monetários sempre em **centavos (inteiro)** nos campos
`*_centavos`; o registro cru da APIv2 vai em `registro` como veio da
base (decimais em string), para o histórico ser fiel à origem.

| Campo | Conteúdo |
|---|---|
| `tipo` | `os` ou `venda` |
| `registro` | OS/venda completa da APIv2: status/etapa, datas, garantia, descrição do produto, defeito, observações, laudo técnico, faturado, totais, itens, anexos (metadados), anotações e histórico de status (OS) |
| `cliente` | Cadastro completo do cliente (nome, documento, contato, e-mail, telefones, endereço, fornecedor) |
| `produtos[]` | Item + cadastro de origem: descrição, código de barras (EAN), unidade, preços de compra/venda, quantidade, preço e desconto do item, subtotal |
| `servicos[]` | Item + cadastro de origem: nome, descrição, preço de cadastro, quantidade, preço e desconto do item, subtotal (só OS) |
| `totais` | Produtos/serviços/bruto/desconto/total em centavos + desconto geral (tipo/valor) |
| `equipamentos[]` | Equipamentos vinculados: dados nativos + extensão do módulo (tipo, IMEI, capacidade, estado, acessórios, status, preços, garantia) e o vínculo (papel, defeito declarado/encontrado, solução) |
| `financeiro` | Lançamento do faturamento quando a APIv2 o expõe: descrição, valor/desconto/líquido, vencimento, pago/data de pagamento, forma, observações — ou `null` |
| `anexos[]` | Metadados de cada anexo: nome original, caminho dentro do pacote, tamanho, SHA-256 e `conteudo_incluido` |

## Validação na importação (Painel)

Antes de qualquer gravação (prévia e importação repetem a validação):

1. tamanho do arquivo ≤ limite configurado (Extras → Configurações
   do Painel, padrão 25 MB) e conteúdo descompactado ≤ 4× o limite;
2. ZIP legível, 3–300 entradas, só caminhos do formato, sem path
   traversal;
3. `manifesto.sha256` confere com `manifesto.json`;
4. `formato = edg` e versão maior do formato compatível com o Painel;
5. UUID válido, tipo `os`/`venda`;
6. SHA-256 de `dados.json` e de cada anexo confere com o manifesto;
7. estrutura mínima de `dados.json` (tipo, registro, cliente com nome);
8. módulos necessários ativos no destino (senão recusa clara);
9. UUID ainda não importado nesta base (senão avisa, sem duplicar).

## Compatibilidade e evolução

- Mudança incompatível sobe a versão **maior** do formato
  (`2.0`); Painel antigo recusa pacote novo com mensagem clara
  pedindo atualização do módulo pelo Painel.
- Campos novos opcionais podem entrar em versão menor (`1.1`):
  quem lê ignora o que não conhece.
- O pacote é **autossuficiente e offline**: não depende de rede nem
  de os dois Painéis se falarem. É a base planejada para a futura
  **sincronização offline/multiempresas**: fila de pacotes .edg
  gerados localmente (um por registro alterado, com UUID + hash do
  conteúdo), transporte por qualquer meio (arquivo, pasta
  sincronizada, API do Painel quando houver rede), aplicação
  idempotente no destino pelo UUID e de/para assistido na primeira
  vez que um cadastro aparece. Ver `docs/FLUXOS.md`.

## Lote e pedido (formato 1.1)

- `manifesto.tipo = "lote"` e `manifesto.registros[]` lista cada
  objeto (`tipo`, `id_origem`, `codigo`, `cliente_nome`, `status`,
  `total_centavos`, contagens de itens/equipamentos/anexos).
- `dados.json` do lote: `{ "tipo": "lote", "registros": [ <objeto>, ... ] }`,
  onde cada `<objeto>` tem exatamente a estrutura unitária da tabela
  acima. Anexos de OS do lote vão em `anexos/r<indice>-001-<nome>`.
- Pedido unitário: `tipo = "pedido"` (formato 1.1). O objeto leva
  `registro` = linha de `app_pedidos` + `itens[]` + `trocas[]`,
  cliente (pode ser `null` em pedido de estoque), produtos dos itens
  com EAN para o de/para e totais em centavos. Exige o módulo
  **Pedidos / Trocas** ativo no destino (`modulos_necessarios`).
- **Conversão única do pedido**: destino/conversão/faturamento da
  origem **não** são copiados (o destino original não existe no
  outro sistema). Pedido convertido/faturado na origem entra como
  **Aprovado**, pronto para converter no destino, com a conversão
  original no histórico. Troca já aplicada/concluída não é recriada
  (crédito já usado); troca disponível é recriada disponível.
- Pacote unitário antigo (1.0) importa igual: o Painel normaliza
  para lista de 1 objeto. Painel antigo recusa lote/pedido com
  mensagem clara (tipo desconhecido), sem gravar nada.

## Objeto idêntico já existente (sem de/para, sem duplicar)

"Idêntico" é só correspondência **forte**, documentada:

1. mesmo pacote (UUID) + mesma chave `tipo:id` já importado;
2. mesma **origem** já importada nesta base em outro pacote (mesma
   instalação de origem + tipo + nº de origem);
3. pacote gerado **nesta própria base** e o registro original ainda
   existe aqui.

Objeto idêntico aparece na prévia como **já existente/idêntico**,
**sem de/para** (se todos forem idênticos, a prévia não mostra
de/para nenhum) e é **pulado** na importação — nunca duplica.
Semelhança de conteúdo (mesmo cliente/valor/itens) **não** é
idêntico: segue o fluxo normal. Item de cadastro idêntico também
não pergunta: cliente com documento/e-mail igual, produto com EAN
igual, serviço com nome igual e equipamento com IMEI/nº de série
igual são **vinculados automaticamente** (a tela mostra "já
existente · idêntico", sem opções; decisão contrária é ignorada
pelo Painel).

## Resultado por objeto e retomada

Importar lote devolve `resultados[]` por objeto
(`sucesso`/`sucesso_com_avisos`/`erro`/`ja_existente_identico`).
Um objeto falhar **não derruba o lote**: os demais entram, o que
falhou é desfeito (registro e cadastros criados só para ele) e
reimportar o mesmo pacote **retoma só os que faltam**
(idempotência por objeto em `app_transferir_pacotes.registro_chave`).
O de/para é **consolidado**: cliente/produtos/serviços/equipamentos
repetidos entre objetos aparecem uma vez (deduplicados por
documento/e-mail, EAN/descrição, nome, IMEI/série).
