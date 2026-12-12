# Gerenciador de Impressões — v1.0.1

Etiquetas e impressões por situação/tipo, via Painel Master (Core
com rotas `etiquetas/*` + `impressoes/*`). Autor: Edgar Meireles ·
Licença MIT.

Menu **Extras → Impressões**: **Imprimir avulso** (lote p/
remarcação de prateleira: buscar/bipar, lista com quantidades,
conferir app/impressora do terminal e imprimir; permissão
`pmEtiquetas`) e **Gerenciador de Impressões** (modelos
pré-definidos, impressora padrão por tipo com ícones, perfis,
servidor Windows e log com filtro por status/terminal, resumo por
terminal e **reimprimir** por linha — `pmEtiquetasAdmin`/
`pmEtiquetasLog`). O Gerenciador também é subitem/aba em **Extras →
Config. do Painel**. Bipar etiqueta de **equipamento/troca** abre o
registro no leitor de QR. Na central ficam só ajustes rápidos e
ações. Impressão acionada de onde faz sentido —
ícone na linha de **produtos**, 1 botão só-ícones dentro da **OS**
(sem bloco nas listas), inventário, pedidos,
trocas e equipamentos pela rota reutilizável.

## O que faz

- **Situações**: produto/preço, código de barras, OS/equipamento do
  cliente, prateleira e envio/retirada — um modelo padrão (★) por
  situação, semeado na primeira abertura e editável.
- **Modelos salvos por situação** com **editor visual** no
  Gerenciador: arraste cada campo, o código, texto livre e imagem
  com mouse ou dedo (alça redimensiona; setas do teclado movem),
  alinhe/centralize, ajuste fonte e negrito, traga para a frente.
  Imagem do aparelho é reduzida/comprimida no navegador (data URL
  ≤ ~350 KB) ou entra por URL https. O palco na proporção real do
  modelo **é a prévia** e a impressão (folha/rolo) segue as mesmas
  posições (% da etiqueta, fonte em pt). Layout salvo no modelo
  (`layout.elementos`); modelo antigo ganha layout padrão ao abrir.
  Tamanho em mm e código de barras/QR/ambos/nenhum seguem no
  formulário; ajustes finos recolhidos.
- **"Quando usar" na central**: ligar/desligar os botões em produtos,
  OS e inventário e a situação padrão de cada contexto; formato
  (folha A4/rolo) e cópias padrão.
- **Código do produto**: EAN ou código individual do cadastro; **sem
  código no cadastro, usa o ID do produto** (com aviso na impressão).
  EAN-13/EAN-8/UPC-A saem no formato próprio; código individual e ID
  saem em Code 128. QR da OS no formato `PMOS1:os=<id>` que o PDV já
  lê. Barras/QR gerados na base (bibliotecas que ela já tem), sem
  CDN — CSP da base respeitada.
- **Imprimir**: ícone na linha do produto (modal com quantidade e
  impressora). Dentro da OS, os botões originais **Imprimir/Cupom
  ficam intactos** e entra **só 1 botão novo, sem texto**, com os
  ícones das impressões automáticas escolhidas na central (seção
  **Botão da OS**: térmica/etiqueta da OS/A4/código de barras/envio
  + ordem; padrão térmica + etiqueta + A4 = 3 ícones, 3 impressões
  num clique). Nada escolhido = botão não aparece. Ícone/impressora
  de cada tipo: aba Impressora padrão (com prévia do botão).
- **Relatórios** (área central + rota própria): etiquetas impressas
  por situação, modelo e origem.

## Arquitetura

Tela é só apresentação: contextos e editor chamam
`index.php?api=modulos&route=etiquetas/...` do Painel com a chave da
instalação (`application/cache/pm_mapos-etiquetas_painel.json`).
Modelos/histórico em `app_etiquetas_*` (só o Painel acessa);
produto/OS/cliente pela APIv2 da base, sempre via Painel. Patches
leves e reversíveis injetam o ícone em `produtos/produtos.php` e
o botão em `os/visualizar.php` (`os/os.php` só limpa o bloco
antigo) — sem
permissão (`pmEtiquetas`) ou com o botão desligado na central, a
tela nativa não muda. Contrato completo: `docs/ETIQUETAS-BACKEND.md`
do Core e `docs/FLUXOS.md` deste módulo (inclui a rota reutilizável
para o inventário).

## Limites honestos

- Excluir o último modelo de uma situação faz o modelo padrão dela
  voltar na próxima abertura.
- A prévia do editor usa dados de exemplo; a impressão usa os dados
  reais resolvidos pelo Painel.
- Sem as bibliotecas de código da base (mpdf), EAN ainda é desenhado
  pelo módulo; Code 128/QR saem só com o código em texto (aviso na
  tela, nunca quebra a impressão).
- Edição de modelos só no Gerenciador (JS pela rota do controller +
  arquivo como reserva).

## Instalação

Importe o ZIP pelo Painel Master e instale na base pelo modal
(backup prévio, permissões `pmEtiquetas`/`pmEtiquetasAdmin`, sem item
de menu). Depois: Extras → Config. do Painel → Gerenciador de
Impressões (aba principal do módulo) para abrir o Gerenciador e
ajustar modelos e "quando usar" nas demais abas.

## Executável Windows — hash, fonte e assinatura

Conferido em 2026-12-12. O `PM-Impressao.exe` é um dos únicos dois
executáveis de todos os módulos (o outro é o `PDV-Caixa.exe` do
PDV; varredura por extensão e por assinatura `MZ` em
`repositorios-github/`). PE32+ x86-64 (Windows 64 bits), GUI,
app v1.0.0 (`versaoApp` no fonte).

| Arquivo (no pacote) | Tamanho | SHA-256 | Versão do módulo |
|---|---|---|---|
| `files/assets/impressao/PM-Impressao.exe` | 6.222.848 bytes | `5ee9c769281609bf0bc1f7ec6cdb0081e2f1dcedcae8bc0507ead3a02b1e754e` | Gerenciador de Impressões v3.1.3 (app v1.0.0) |

Conferir no Windows antes de executar:
`Get-FileHash .\PM-Impressao.exe -Algorithm SHA256` e comparar com
a tabela. Hash diferente = não execute; baixe o ZIP do servidor de
impressões de novo nas configurações.

**Fonte e correspondência com o binário.** Fonte Go em
`servidor-impressao-windows/` (módulo `pmimpressao`, `go 1.23` no
`go.mod`; build por `servidor-impressao-windows/build.sh`: testes
+ `go vet` + `GOOS=windows GOARCH=amd64 CGO_ENABLED=0 go build
-trimpath -ldflags "-s -w -H windowsgui"`). O que foi conferido em
2026-12-12: metadados de build embutidos no `.exe` (`go1.23.4`,
`-trimpath=true`, `CGO_ENABLED=0`, `GOOS=windows`, `GOARCH=amd64`,
`path pmimpressao`, nomes dos arquivos `.go` do fonte), os nomes
das 58 funções do fonte presentes no binário, a versão embutida
`1.0.0` (= `versaoApp`) e as strings características
(`pm-impressao`, `X-PM-Impressao-Token`, porta `17890`,
`/api/imprimir`, `--configuracoes`); o `.exe` é posterior à última
edição do fonte no repositório. **Limite honesto:** não há
toolchain Go neste ambiente, então **não foi feito rebuild** e não
se afirma que o binário é bit a bit o resultado do fonte atual —
a conferência acima é de metadados/strings/versão/data/tamanho.
Com Go 1.23.4 no PATH, `./servidor-impressao-windows/build.sh`
regenera o `.exe` (e copia para o instalador do PDV); se o SHA-256
mudar, atualize esta tabela e a do PDV na mesma geração.

**Duplicação do `PM-Impressao.exe` (mantida de propósito).** Este
módulo é o dono do binário; uma cópia idêntica (SHA-256 igual,
conferido) vive em
`mapos-pdv/files/assets/instalador/PM-Impressao.exe`. Não dá para
remover nenhuma das duas sem quebrar instalação avulsa: o ZIP do
servidor de impressões daqui é gerado da cópia local
(`Etiquetas.php`, `assets/impressao/PM-Impressao.exe`) e o ZIP do
instalador do caixa do PDV, da cópia de lá — e o PDV não depende
deste módulo (sem `requiresModules`), então caixa só com PDV
perderia o servidor de impressão sem a cópia dele. Baixar do outro
módulo em tempo de instalação exigiria os dois instalados (ou
rede/URL pública, que não é premissa dos instaladores). O
`build.sh` daqui já mantém as duas cópias iguais ao recompilar.

**Assinatura digital: não há.** Conferido no cabeçalho PE: o
diretório de segurança (Authenticode) está zerado — o `.exe` não é
assinado, e não há recurso de versão (FileVersion/CompanyName)
embutido. Consequência prática: o Windows SmartScreen pode avisar
"editor desconhecido" na primeira execução; a conferência
disponível hoje é o SHA-256 da tabela acima. Processo pronto para
quando houver certificado de code signing (OV/EV; chave privada
fora do repositório — nenhum certificado existe hoje, nada foi
inventado):

```bat
:: Windows (SDK), depois do build e antes de empacotar:
signtool sign /fd SHA256 /tr <URL-de-timestamp-da-AC> /td SHA256 /a PM-Impressao.exe
signtool verify /pa /v PM-Impressao.exe
```

```sh
# Linux, alternativa com osslsigncode:
osslsigncode sign -pkcs12 <certificado.pfx> -pass <senha> -h sha256 \
  -t <URL-de-timestamp-da-AC> -in PM-Impressao.exe -out PM-Impressao-assinado.exe
osslsigncode verify PM-Impressao-assinado.exe
```

Assinar muda o SHA-256: ao assinar, atualize esta tabela e a do
PDV (cópia) na mesma geração e só então gere os ZIPs. Reputação no
SmartScreen se constrói com downloads do binário assinado;
assinatura nova ainda pode avisar no início.
