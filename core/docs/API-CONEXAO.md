# API de conexão do Painel

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

API **somente leitura** do Painel (instalações, módulos, status,
faturamento e créditos), com uma única escrita: creditar saldo
(gateway futuro). Consolida/completa o `api/v1.php` existente: as
rotas mobile (`auth/login`, `dashboard`, `installations`, `modules`
com token de usuário) seguem intactas; a API de conexão entra por:

- `index.php?api=conexao&route=status` (hospedagem que não serve `/api/`)
- `api/conexao.php?route=status`
- `api/v1.php?route=conexao/status`

## Autenticação

Chave criada em **Administração → API de conexão — chaves** (só
admin), mostrada **uma única vez**; no banco (`ext_connection_keys`)
fica só o hash SHA-256, prefixo, escopos, expiração opcional,
revogação e auditoria de uso (`ext_connection_key_usage` +
`last_used_at`/contador). Rate-limit simples: **120 req/min por
chave** (`RATE_LIMITED`, HTTP 429).

```
X-API-Key: pmc_...            (ou Authorization: Bearer pmc_...)
```

Ponte de expansão: sessão do Painel (admin) + `X-PM-Expansion: <slug>`
— escopos vêm do manifesto da expansão (ver `EXPANSOES-PAINEL.md`).
**Nunca** são expostos credencial/token/login de base nem caminho no
servidor.

Escopos: `read:status`, `read:installations`, `read:modules`,
`read:billing`, `read:credits`, `write:credits` (só creditar saldo).

## Rotas (GET, exceto onde indicado)

| Rota | Escopo | Retorna |
|---|---|---|
| `health` | — | serviço, versão, lista de rotas |
| `me` | qualquer chave | tipo de autenticação e escopos |
| `status` | `read:status` | versões, financeiro ligado?, contagens, avisos de inadimplência/saldo baixo, capacidades |
| `installations` · `installations/{id}` | `read:installations` | bases (nome, URL, tipo, versão, estado, último teste) |
| `modules` · `modules/{slug}` | `read:modules` | catálogo (nome de exibição, versão, `target`, tier, dependências) + implantados por instalação (versão/estado/conexão) |
| `expansions` | `read:modules` | expansões do Painel instaladas (telas, escopos, estado) |
| `expansion/config` | só a própria expansão (ponte) | valores do `configSchema` da expansão |
| `billing/prices` | `read:billing` | preços por módulo (padrão e sobrescritas) |
| `billing/invoices` · `billing/invoices/{id}` | `read:billing` | faturas com itens, pagamentos, saldo, dias de atraso (filtros `status`, `installation_id`, `period`, `limit`) |
| `billing/reports` | `read:billing` | relatórios + registro (`from`/`to` AAAA-MM) |
| `credits/balances` | `read:credits` | saldo por empresa + limite de saldo baixo |
| `credits/statement` | `read:credits` | extrato (`installation_id`, `limit`) |
| `credits/reports` | `read:credits` | saldos, consumo módulo/dia, recargas + registro |
| `POST credits/credit` | `write:credits` | credita saldo — corpo JSON abaixo |
| `errors/{code}` | qualquer chave | tratativa do código |

Financeiro desligado: `billing/*` e `credits/*` respondem
`FINANCIAL_DISABLED` (403).

### POST credits/credit (gateway/webhook)

```json
{"installation_id": 1, "amount_cents": 5000, "source": "gateway",
 "reason": "Recarga PIX", "external_key": "pagamento-123-do-gateway"}
```

`external_key` é obrigatória e é a **idempotência**: repetir a
chamada devolve `{"duplicate": true, ...}` sem creditar de novo.
Resposta: `duplicate`, `ledgerId`, `balanceCents`. 1 crédito =
1 centavo (ver `FATURAMENTO-MODULOS.md`).

## Erros

`{"ok": false, "error": {"code", "message", "treatment"}}`, onde
`treatment` segue o padrão `integrationErrorTreatment()`
(`severity`, `retryable`, `message`, `action`). Códigos desta API:
`UNAUTHORIZED` (401), `KEY_EXPIRED` (401), `SCOPE_DENIED` (403),
`FINANCIAL_DISABLED` (403), `NOT_FOUND` (404),
`METHOD_NOT_ALLOWED` (405), `VALIDATION` (422), `RATE_LIMITED` (429).

Implementação: `connectionApiHandle()` em `lib.php` (núcleo testável
sem HTTP), entrada fina em `api/conexao.php`.
