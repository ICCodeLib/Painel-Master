# Executáveis — ícone, metadados, hash e assinatura

| Executável | Onde | Ícone | Metadados | SHA-256 |
|---|---|---|---|---|
| PDV-Caixa.exe | PDV, `files/assets/instalador/` | Sim, `pdv-caixa.ico` no `.syso` | `versioninfo.json` pronto no fonte | `PDV-Caixa.exe.sha256` ao lado |
| Painel-Atualizador.exe | Painel, `assets/atualizador/` (fonte em `atualizador-windows/`) | Sim, `painel-atualizador.ico` no `.syso` | `versioninfo.json` no fonte | `Painel-Atualizador.exe.sha256` ao lado |
| PM-Impressao.exe | Gerenciador de Impressões e instalador do PDV | `pm-impressao.ico` pronto no fonte | `versioninfo.json` pronto no fonte | `PM-Impressao.exe.sha256` ao lado |

Hash atual dos arquivos distribuídos:

- PDV-Caixa.exe:
  `11bac5085f0739bd72764861a181c9362ae9988382e8dfdeb7d9906acd972c4b`
- PM-Impressao.exe:
  `5ee9c769281609bf0bc1f7ec6cdb0081e2f1dcedcae8bc0507ead3a02b1e754e`

O entregador não tem executável: é app web em `/entregador/`.

## Limite desta leva

Este ambiente não tem Go, então **não houve rebuild**. Os `.exe`
distribuídos são os mesmos de antes: PDV-Caixa já com ícone;
PM-Impressao ainda sem ícone/metadados novos no binário. O fonte
ficou pronto: `build.sh` dos dois usa `goversioninfo` (ícone +
`versioninfo.json` com empresa, descrição e versão 3.1.0) se a
ferramenta estiver no PATH, senão `rsrc` só para o ícone, e gera
o `.sha256` ao lado. Na próxima compilação com Go, os dois saem
com ícone e metadados.

## Assinatura digital: o que falta do Edgar

Sem certificado não dá para assinar. Para assinar de verdade:

1. Certificado de assinatura de código (code signing) em nome da
   empresa, de uma autoridade reconhecida. O tipo EV costuma
   liberar a reputação no Windows mais rápido; o OV também serve,
   com aviso no começo.
2. O certificado com a chave privada, no formato que a
   certificadora entregar (token USB, nuvem ou arquivo protegido).
   A senha/chave não vai para o repositório.
3. Com isso, o passo no build é assinar os dois `.exe` com
   `signtool` e carimbo de tempo (timestamp), e gerar o SHA-256
   depois de assinar.

Enquanto isso, o SHA-256 ao lado de cada `.exe` é a conferência
de que o arquivo é o mesmo que saiu daqui.
