# PM-Impressao.exe — Gerenciador de Impressões (Windows)

Autor: Edgar Meireles · Licença MIT · Painel Master / módulo
Etiquetas (Gerenciador de Impressões).

App Go (só biblioteca padrão, sem CGO) que fica na **bandeja do
Windows, ao lado do relógio**, e recebe do navegador
(`http://127.0.0.1:17890`) trabalhos de **etiqueta e documento sem
confirmação do usuário**, imprimindo direto no spool (RAW/ESC-POS)
na **impressora configurada para a situação neste terminal**.

## Como chega ao terminal

- **ZIP do servidor de impressões** (configurações/Gerenciador):
  `PM-Impressao.exe` + `exemplo.html` + `exemplo-payload.json` +
  PowerShell de exemplo.
- **Instalador do PDV**: o pacote do caixa leva o `.exe`, o
  `dados/pm-impressao.json` inicial (opções da central) e os `.bat`
  de abrir/configurar.

## Uso

1. Abra o `PM-Impressao.exe` (ícone ao lado do relógio; duplo clique
   abre as configurações, botão direito abre o menu).
2. Em **Configurações**, cada situação (produto/preço, OS,
   prateleira, pedido, comprovante do PDV…) escolhe a impressora
   deste terminal — o nome pode mudar no Windows: há **busca por
   trecho** e aviso de “não encontrada” sem trocar sozinho —,
   perfil (**Argox 80 mm, genérica 58 mm, genérica 80 mm, Epson
   T20X 80 mm**, etiqueta em rolo, A4), **colunas 1/2/3 no 80 mm**,
   margens/posicionamento (esquerda, topo, espaço entre colunas,
   avanço, corte, cópias), com **botão de teste e limpeza de fila
   por impressora**.
3. `--instalar-iniciar` faz abrir com o Windows; `--configuracoes`,
   `--teste-impressao [situacao]`, `--limpar-fila [situacao]` e
   `--listar-impressoras` funcionam por linha de comando.

## Protocolo navegador → app

Contrato completo em `../docs/GERENCIADOR-IMPRESSOES.md`. Resumo:
`POST /api/imprimir {situacao, tipo: etiqueta|documento, itens|linhas,
codigo, copias, origem, documento_tipo/ref, modelo_nome}` →
`{ok, log}`; `GET /api/estado`, `POST /api/teste`,
`POST /api/limpar-fila`, `GET /api/logs-pendentes`,
`POST /api/logs-confirmar`, `POST /api/sincronizar-direto`.
No navegador da base, use o relay `assets/js/pm_impressao_local.js`
(`PMImpressaoLocal.imprimir/sincronizar`).

## Sincronização com o módulo (via Painel)

Sem chave da base neste PC por padrão: o **log de impressão**
(fila local com uuid) e o snapshot de configuração sincronizam
**pelo navegador logado** — o JS posta no controller da base, que
registra no Painel (`impressoes/log/registrar`, idempotente por
uuid). Opcional: preencher `painel_url` + `module_key` +
`servidor_token` (gerado no Gerenciador) nas configurações locais
para sincronizar direto (`impressoes/log/sincronizar`), mesmo
contrato do `Servidor-Impressoes.ps1`.

## Limites honestos

- Argox só-PPLA/EPL (sem emulação ESC/POS no driver) não imprime
  este fluxo; o botão de teste mostra isso no terminal real.
- Em 2/3 colunas o código sai em texto (barras ESC/POS ocupam a
  linha toda); em 1 coluna, barras EAN/Code 128 e QR saem gráficos.
- Documento A4 de verdade continua pela página de impressão do
  navegador; o perfil A4 aqui é texto RAW.
- Sem token/origens configurados, qualquer site aberto neste PC
  poderia pedir impressão: configure as origens permitidas (host da
  base) e/ou o token nas configurações locais.

## Compilar

`./build.sh` (requer Go): testes + `go vet` (Linux e Windows) +
`PM-Impressao.exe` em `files/assets/impressao/`.
