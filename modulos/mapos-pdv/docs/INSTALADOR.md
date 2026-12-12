# Instalador do PDV Caixa (pacote do PC) — contrato

Pacote gerado no servidor por `Pdv::instalador()`
(`files/application/controllers/Pdv.php`), baixado na Retaguarda/central
(genérico, por caixa `?caixa_id=` ou logo após criar/renovar terminal,
com o token de identificação dele). Sem senha nem credencial: o login é
ID/crachá (leitor), CPF ou e-mail + senha, na tela do PDV.

## Estrutura do ZIP (limpa)

```
PDV-Caixa.exe                  ← só o .exe solto na pasta instalada
dados/
  pdv-caixa.json               ← URL do caixa/login + opções locais
  instalar.ps1                 ← aplica opções; detecta impressoras/logs
  configuracoes-locais.html    ← página local do terminal (file://)
  Configuracoes-Locais.bat     ← abre a página local servida pelo .exe (127.0.0.1)
  Teste-Impressao.bat          ← página de teste real na impressora do caixa
  Diagnostico.bat              ← diagnóstico em dados/logs/diagnostico.txt
  Limpar-Fila-Impressao.bat    ← exclui a fila pendente (impressora do caixa/padrão)
  PM-Impressao.exe             ← Gerenciador de Impressões (bandeja): etiquetas
                                 sem confirmação; dados/pm-impressao.json inicial
                                 + Gerenciador-Impressoes.bat/Configuracoes-Impressao.bat
  Desinstalar-PDV.bat          ← abre Manutenção/desinstalar (confirmação digitada)
  impressoras.js               ← GERADO no PC pelo instalar.ps1 (vai vazio)
  logs-locais.js               ← GERADO no PC pelo instalar.ps1 (vai vazio)
  logs/                        ← pdv-caixa.log do lançador (rotação no .exe)
```

Saíram as duplicatas do pacote antigo: `LEIA-ME.txt`, `PDV-Caixa.url`,
`pdv-caixa.desktop`, `instalar.html`, `configuracao.json`,
`pdv-local.json`, `PDV-Caixa.bat`, `Instalar-PDV.bat`,
`logs/LEIA-ME-LOGS.txt` e `pdv-caixa.ico` (o ícone vai embutido no
`.exe`; o atalho usa o ícone do próprio `.exe`). Linux/Android não vão
mais neste pacote — é o pacote do aplicativo do PC (Windows).

## `dados/pdv-caixa.json`

Chaves lidas pelo `PDV-Caixa.exe` (contrato — não renomear):
`url` (entrada do caixa, com `pm_app=1` e `terminal=TOKEN` quando
vinculado), `nome`, `tela_cheia`, `impressora_padrao`,
`impressao_silenciosa`, `impressao_automatica`, `iniciar_com_windows`,
`atalho_area_trabalho`, `cache_atualizacao_minutos`, `logs_pasta`.
Informativas (página local/diagnóstico): `login_url`, `base_url`,
`caixa_nome`, `terminal_nome`, `terminal_vinculado`, `login`,
`largura_bobina_mm`, `offline_ativo`.

## `dados/instalar.ps1` (sem admin, perfil do usuário)

- `instalar.ps1 -SomenteDetectar` — só grava os arquivos gerados:
  `impressoras.js` (`window.PDV_IMPRESSORAS=[{nome,padrao,offline}]` via
  `Win32_Printer`, fallback `Get-Printer`) e `logs-locais.js`
  (`window.PDV_LOGS` = últimas 200 linhas de `logs/pdv-caixa.log`,
  completando com `pdv-caixa.1.log`), ambos com `*_EM` (data/hora).
- `instalar.ps1` — aplica o `pdv-caixa.json`: atalho na Área de
  Trabalho (cria/remove), iniciar com o Windows (Startup, cria/remove),
  impressora escolhida como padrão do Windows (`SetDefaultPrinter`),
  registra a aplicação em `logs/pdv-caixa.log`, grava o marcador
  `dados/.instalado` e atualiza os arquivos gerados.

## Página local do terminal (`configuracoes-locais.html`)

Funciona aberta do disco (`file://`), sem dados da base:
URL do caixa/login, nome, **impressora escolhida entre as detectadas
neste PC** (`impressoras.js`; opção "Outra" para digitar o nome exato),
largura da bobina 58/80 mm, impressão silenciosa/automática, iniciar
com o Windows, atalho, tela cheia, cache do banco local, diagnóstico
de rede/internet até a base, **teste de impressão real**
(`window.print()` com `@page{size:58mm|80mm auto}` — sai na impressora
padrão do Windows; salvar+fechar torna a escolhida padrão) e **logs
carregados automaticamente ao abrir** (últimos eventos, botão Atualizar
relê `logs-locais.js`/`impressoras.js`, Exportar baixa `.txt`).
Grava o `pdv-caixa.json` pela File System Access API (Edge/Chrome);
sem ela, baixa o JSON novo para substituir o da pasta `dados`.

Limite do navegador: página `file://` não enumera impressoras, não lê
o `.log` e não executa `.ps1` — por isso o `Configuracoes-Locais.bat`
roda `instalar.ps1 -SomenteDetectar` **antes** de abrir a página (lista
e logs frescos) e `instalar.ps1` **ao fechar** (reaplica as opções).
Abrir o `.html` direto mostra o último snapshot gerado.

## Contrato com os outros lados (não alterados aqui)

- **`instalador-windows/main.go` (.exe)**: continua lendo
  `dados/pdv-caixa.json` (fallback ao lado do `.exe`), gravando
  `dados/logs/pdv-caixa.log` e rodando `dados/instalar.ps1` uma vez
  (marcador `dados/.instalado`) — agora esse script também gera
  `impressoras.js`/`logs-locais.js`. Pedido futuro ao .exe: ao abrir,
  refrescar o snapshot de logs (ou chamar `instalar.ps1
  -SomenteDetectar`) para a página local aberta direto do `.html`
  também nascer com logs atuais, e oferecer abrir
  `dados/Configuracoes-Locais.bat`.
- **`Pdv_caixa.php` (entrada)**: o botão "Configurações locais e
  diagnóstico" aparece **somente no PDV instalado** (`pm_app`/
  terminal/PWA standalone) e a rota barra a web comum; a página
  local do `.exe` (`--configuracoes`) é a via no PC com a lista de
  impressoras do Windows. Layout das três superfícies em grade
  compacta sem rolagem no PC; botão de um clique ativa a impressão
  sem confirmação mostrando o estado; tempo de sincronização
  autopreenchido pelo padrão da central; testar a rede atualiza o
  banco local (web do app) e exibe logs na própria tela.
- Impressão silenciosa continua exigindo a impressora como padrão do
  Windows + `--kiosk-printing` do lançador; navegador comum pode pedir
  confirmação e escolher outra impressora no diálogo.

Créditos: Painel Master · © Edgar Meireles ·
https://github.com/ICCodeLib/-Map-OS---Painel-Extra


## Excluir fila de impressão e desinstalar (sem admin)

Na página local do `.exe` (card **Manutenção e desinstalar**, ou
`dados/Desinstalar-PDV.bat` / `--desinstalar`) e no botão **Excluir
fila de impressão** do card da impressora (`dados/
Limpar-Fila-Impressao.bat` / `--limpar-fila`):

- **Fila**: `Get-PrintJob | Remove-PrintJob` na impressora do
  caixa (ou padrão do Windows), com contagem antes/depois; trabalho
  de outro usuário/sistema pode exigir administrador — o resultado
  diz quantos sobraram, nunca finge que limpou.
- **Desinstalar** (confirmação digitada `DESINSTALAR`): remove os
  atalhos da Área de Trabalho, o iniciar com o Windows
  (Inicializar + eventual `HKCU\...\Run`), a impressora padrão
  forçada (`LegacyDefaultPrinterMode` removido — o Windows volta a
  gerenciar a padrão) e, conforme as opções marcadas, o perfil do
  aplicativo (`%LOCALAPPDATA%\PDV-Caixa`), as configurações locais
  e os arquivos conhecidos do app (removidos ao fechar a janela,
  pois o `.exe` em execução não se apaga). Opção **preservar fila
  offline e logs** mantém `Default/IndexedDB` + `Default/Local
  Storage` do perfil e `dados/logs` p/ reinstalar sem perder
  operação pendente. Caixa aberto impede apagar o perfil (aviso,
  sem forçar). Na tela web de configurações locais do app, o botão
  correspondente delega a esta página (o navegador não acessa fila,
  atalhos nem perfil do Windows).
