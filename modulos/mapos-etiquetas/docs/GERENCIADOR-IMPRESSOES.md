# Gerenciador de Impressões — app Windows e protocolo navegador → app

Módulo `mapos-etiquetas` v2.1.0 (Gerenciador de Impressões).
Backend no Painel: `docs/IMPRESSOES-BACKEND.md` do Core
(`etiquetas/*` + `impressoes/*`). Este documento é o contrato do
**PM-Impressao.exe** (fonte em `servidor-impressao-windows/`,
binário implantado em `files/assets/impressao/PM-Impressao.exe` e
copiado para o instalador do PDV).

## O app

- Bandeja do Windows (ao lado do relógio): duplo clique abre as
  configurações locais (`http://127.0.0.1:17890/`), botão direito
  tem Configurações / Teste / Excluir fila / Sair. Uma instância
  por terminal (porta ocupada = já está aberto).
- Recebe etiqueta/documento do navegador **sem confirmação** e
  imprime direto no spool do Windows (datatype RAW, ESC/POS,
  CP850) na impressora da situação **neste terminal**.
- Cada terminal configura/seleciona a impressora por situação
  (tipos do Gerenciador: `produto_preco`, `codigo_barras`,
  `os_equipamento`, `prateleira`, `envio_retirada`, `lote_balanco`,
  `troca_devolucao`, `pedido`, `equipamento`, `pdv_comprovante`,
  `pdv_reducao_z`, `documento_a4`, `termo`, + `documento` e o
  fallback `padrao`). Situação sem impressora própria cai no
  `padrao`; sem nenhum, na padrão do Windows.
- Nome da impressora pode mudar no Windows: resolução exato →
  caixa alta/baixa → **trecho configurado** (`impressora_busca`) →
  erro nomeando a gravada e listando as disponíveis (nunca imprime
  na errada em silêncio).
- Perfis: `argox_80`, `generica_58`, `generica_80`,
  `epson_t20x_80`, `etiqueta_rolo`, `a4`. **Colunas 2/3 no 80 mm**
  (etiquetas lado a lado; 58 mm força 1), largura/altura da
  etiqueta, margem esquerda/topo (mm), espaço entre colunas,
  avanço final, corte e cópias — por situação, com **teste e
  limpeza de fila por impressora** na página local e no menu.
- Configuração local: `dados/pm-impressao.json` (backup `.bak` a
  cada salvar); log local em `dados/logs/pm-impressao.log` +
  fila `dados/logs-impressao-pendentes.json`.

## Protocolo (127.0.0.1:17890, JSON, CORS + Private Network Access)

| Rota | Método | O quê |
|---|---|---|
| `/` | GET | Página local de configurações (só este PC) |
| `/api/estado` | GET | Terminal, situações resolvidas, perfis, impressoras do Windows, logs pendentes (sem token/chave) |
| `/api/imprimir` | POST | Imprime sem confirmação (payload abaixo) |
| `/api/teste` | POST | `{situacao}` — página de teste na impressora da situação |
| `/api/limpar-fila` | POST | `{situacao}` ou `{impressora}` — exclui trabalhos pendentes |
| `/api/config` | POST | Salva a configuração local (só origem local) |
| `/api/logs-pendentes` | GET | Log aguardando sincronizar (itens no formato `impressoes/log`) |
| `/api/logs-confirmar` | POST | `{uuids}` — tira da fila o que o Painel aceitou |
| `/api/sincronizar-direto` | POST | Envia o log ao Painel (se `painel_url`+`module_key`+`servidor_token` configurados) |

Payload de impressão:

```json
{"situacao": "produto_preco", "tipo": "etiqueta", "origem": "produtos",
 "documento_tipo": "produto", "documento_ref": "123",
 "modelo_nome": "Produto e preço 60×40", "copias": 1,
 "itens": [{"linhas": ["Café 500g", {"texto": "R$ 19,90", "estilo": "negrito"}],
            "codigo": {"valor": "7890000000017", "tipo": "barras",
                       "formato": "ean13", "texto": "7890000000017", "qr": "PMOS1:os=7"},
            "quantidade": 2}]}
```

Documento: `{"situacao": "termo", "tipo": "documento",
"linhas": [{"texto": "Título", "estilo": "titulo"}, "linha",
{"estilo": "separador"}], "codigo": {...}}`. Estilos:
`normal|titulo|negrito|centro|direita|grande|separador`.
`raw_base64` (bytes ESC/POS prontos) só com `permitir_raw` ligado
no terminal. Limites: 500 etiquetas/trabalho, 20 cópias, corpo
2 MB. Resposta: `{ok, mensagem, log}` ou `{ok:false, erro, log}`
(erro também entra no log).

Segurança local: `token` opcional (cabeçalho
`X-PM-Impressao-Token`) e `origens_permitidas` (hosts da base);
sem os dois, qualquer site aberto no PC poderia pedir impressão —
a página local recomenda configurar. `/api/config` só aceita
origem local.

## Sincronização com o módulo via Painel

1. **Pelo navegador logado (padrão, sem chave no PC):**
   `assets/js/pm_impressao_local.js` (`PMImpressaoLocal`) lê
   `/api/estado` + `/api/logs-pendentes`, posta em
   `etiquetas/ajax_impressao_local_sincronizar` (CSRF serializado,
   renovação em 403) e confirma os uuids aceitos no app. O
   controller registra cada item no Painel por
   `impressoes/log/registrar` (origem `servidor_windows`,
   idempotente por `uuid`) e devolve o snapshot de configuração
   do terminal p/ a tela conferir.
2. **Direta (opcional):** com `painel_url`, `module_key` e
   `servidor_token` (token gerado no Gerenciador, aba Servidor)
   nas configurações locais, o app envia o lote a
   `impressoes/log/sincronizar` após imprimir — mesmo contrato do
   `Servidor-Impressoes.ps1` do ZIP.

## Distribuição

- ZIP do servidor (configurações/Gerenciador →
  `etiquetas/servidor_zip`): `PM-Impressao.exe`, `exemplo.html`,
  `exemplo-payload.json`, `.bat` de abrir/configurar +
  PowerShell/config de exemplo. Sem credencial embutida.
- Instalador do PDV: leva o `.exe`, `dados/pm-impressao.json`
  inicial (situação/perfil/colunas/impressora/porta da central,
  seção “Instalador do caixa” do PDV) e os `.bat`; as opções
  também editam nas configurações locais do PDV-Caixa.

## Limites honestos

Argox só-PPLA/EPL sem emulação ESC/POS não imprime este fluxo
(teste mostra no terminal); em 2/3 colunas o código sai em texto;
A4 de verdade é pela página do navegador. Bandeja/spool só foram
provados por compilação cruzada + testes do protocolo/renderização
— a confirmação em Windows real é do Edgar (roteiro na entrega).
