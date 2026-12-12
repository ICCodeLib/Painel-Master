# Gateways de recebimento — ponto de extensão (preparado na v1.3.0)

**Autor/Criador:** Edgar Meireles · Licença MIT ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra

> **Estado: estrutura preparada, nenhum gateway implementado.**
> As formas atuais (dinheiro, Pix, cartão de crédito/débito e fiado)
> continuam sendo **registro manual do operador**, exatamente como
> antes. Módulos de gateway virão depois (para o Painel e para o
> MapOS) e vão plugar neste contrato **sem mudar a tela do caixa nem
> o formato da venda**.

## Registro declarativo de formas

O Core mantém o registro em `pdvFormasPagamento($config)`
(`lib.php` do Painel Master). Cada forma declara:

| Campo | Significado |
|---|---|
| `id` | slug da forma (`dinheiro`, `pix`, …) |
| `label` | nome exibido no caixa/relatórios |
| `base` | forma equivalente no faturamento da base (`Dinheiro`, `Pix`, `Cartão de Crédito`, `Cartão de Débito`, `Boleto`) |
| `provedor` | slug do módulo provedor; `manual` = registro do operador |
| `tipo` | `manual` ou `gateway` |
| `requer_cliente` | exige cliente identificado (ex.: fiado) |
| `permite_troco` | só dinheiro manual |

Um módulo de gateway declara suas formas na configuração do PDV
(`formas_gateway`, via `POST pdv/admin/config`), por exemplo:

```json
{ "formas_gateway": [
  { "id": "pix_gateway", "label": "Pix (gateway)", "base": "Pix",
    "provedor": "mapos-gateway-exemplo", "requer_cliente": false }
] }
```

O Core valida a declaração (id/provedor em slug, sem colidir com
forma manual, `base` conhecida) e a expõe em `pdv/estado`,
`pdv/cache` e `pdv/admin/config` (`formas_pagamento[]` com
`provedor`, `tipo`, `requer_cliente`, `permite_troco`, `estados`).
A forma só aparece no caixa se também estiver em `formas_ativas`.
Enquanto o módulo provedor não existir, a tela mostra a forma de
gateway **desabilitada** com aviso — ninguém cobra por um gateway
que não responde.

## Pagamento, estados e referência externa

`app_pdv_pagamentos` (tabelas próprias, só pelo Painel) ganhou:

- `provedor` (`manual` por padrão), `estado`
  (`pendente` → `aprovado` | `recusado` | `expirado`; manual é
  sempre `aprovado`), `referencia_externa` (id da cobrança no
  provedor; **única por provedor**), `conciliado_em` e
  `conciliacao` (JSON do fechamento com o extrato), além de
  `created_at`/`updated_at`. Migração idempotente em instalações
  existentes; pagamentos antigos ficam `manual`/`aprovado`.

Na finalização (`pdv/venda/finalizar`, e no sync offline pelo mesmo
caminho), cada pagamento pode declarar `provedor`, `estado` e
`referencia_externa`:

- forma manual com estado ≠ `aprovado` é recusada;
- forma de gateway exige `referencia_externa` (até 160 caracteres),
  provedor igual ao declarado e estado `pendente` ou `aprovado`
  (`recusado`/`expirado` não paga a venda);
- referência já registrada no provedor devolve **409**
  (`REFERENCIA_DUPLICADA`) — não duplica cobrança;
- `requer_cliente` e `permite_troco` valem pelo registro, não por
  nome de forma fixo no código.

## Conciliação e relatório

- `GET pdv/pagamentos?provedor=&estado=&forma=&conciliado=0|1&limite=`
  — lista p/ conciliação + `resumo_provedor_estado`
  (quantidade, total e conciliados por provedor/estado).
- `POST pdv/pagamentos/estado {pagamento_id | provedor +
  referencia_externa, estado, conciliado?, conciliacao?}` —
  transição de estado do webhook/conferência do provedor, sempre
  pelo Painel: `pendente` pode virar `aprovado`/`recusado`/
  `expirado`; os demais são terminais (409 em transição inválida);
  só `aprovado` concilia (`conciliado_em` + JSON). Toda mudança
  gera auditoria (`pagamento_estado`).
- `pdv/relatorios` e `pdv/admin/resumo` incluem
  `pagamentos_por_provedor_estado` no período.

## O que o módulo de gateway futuro ainda precisa fazer

1. Declarar as formas (`formas_gateway`) e ativá-las
   (`formas_ativas`) na instalação, via Painel.
2. Criar a cobrança no provedor (Pix/cartão), guardar a
   `referencia_externa` e finalizar a venda pelo PDV com
   `estado: pendente|aprovado`.
3. Receber webhook/consultar o provedor e atualizar o estado por
   `pdv/pagamentos/estado`; conciliar com o extrato pelo mesmo
   endpoint. Credenciais do provedor nunca vão para a tela do
   caixa nem para o módulo da base: ficam no Painel/módulo provedor.
4. Offline: forma de gateway **não vende offline** (como o fiado,
   exige conexão p/ cobrar/confirmar) — regra a aplicar na tela
   quando o primeiro gateway entrar.

Contrato do backend: `docs/PDV-BACKEND.md` no Core (Painel Master).
