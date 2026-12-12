# Telemetria simples, com consentimento

O Painel avisa **uma vez só** que foi instalado, para quem distribui
saber quantas instalações existem e em qual sistema operacional.
Nada de acompanhamento de uso, nada escondido: o código é aberto e
esta página descreve exatamente o que acontece.

## Consentimento

- Na primeira vez, um administrador vê um banner curto com
  **Aceitar** / **Não, obrigado**. Até aceitar, **nada é enviado**.
- Recusar não insiste. A opção continua em
  **Administração → Telemetria anônima**.
- Aceitando, vai **um aviso só**. Depois disso, nada mais é
  enviado — sem ping diário, sem lista de módulos.

## O que é enviado (uma vez)

```json
{
  "evento": "instalacao",
  "painel_id": "ID único desta instalação do Painel",
  "server_os": "linux | windows | other",
  "panel_version": "1.0.1"
}
```

O `painel_id` serve só para não contar a mesma instalação duas
vezes. Não deriva de empresa, usuário nem domínio.

## O que NUNCA é enviado nem gravado

URL/domínio, IP, empresa, usuários, clientes, dados da base,
módulos instalados e user-agent.

## Endereço do aviso (um lugar só)

Por enquanto o padrão é **localhost**, só para testar:

```
http://localhost/index.php?api=telemetria&route=ping
```

Quando o receptor for para um serviço (Google/Amazon), troca-se um
lugar só, sem mexer no resto, nesta ordem:

1. campo **Endereço do aviso** em Administração → Telemetria;
2. chave `'telemetry_endpoint'` no `config.php`;
3. constante `TELEMETRY_ENDPOINT_DEFAULT` em `lib/telemetria.php`.

Fora da rede local, o endereço precisa ser `https://`.

## Receptor e tela de números

`POST index.php?api=telemetria&route=ping` só grava se o módulo
privado de exibição (`mapos-uso-painel-privado`, fora do pacote
público) estiver instalado/ativo naquela instalação do Painel.
Sem ele: HTTP 403 e nada gravado. Instalação que já avisou não
conta de novo.

A tela do módulo privado mostra só duas coisas: **total de
instalações** e **divisão por sistema operacional**.
