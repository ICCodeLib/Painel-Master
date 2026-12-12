# PDV Caixa — aplicar opções locais (Painel Master, Edgar Meireles)
# Lê dados\pdv-caixa.json (mesma pasta deste script) e aplica, só no
# perfil do usuário do Windows (sem admin, sem senha):
#   - atalhos na Área de Trabalho: "PDV Caixa" e
#     "PDV Caixa - Configuracoes" (--configuracoes);
#   - iniciar com o Windows (atalho na pasta Inicializar);
#   - impressora escolhida como padrão do Windows (+ desliga o
#     "Windows gerenciar a impressora padrão", que troca sozinho e
#     manda a impressão silenciosa para a impressora errada/PDF).
# Chamado pelo PDV-Caixa.exe na primeira abertura e ao salvar as
# configurações locais; também pode rodar na mão (Instalar-PDV.bat).
# Registra em dados\logs\instalador.log (sem senha/token).
param([switch]$Silencioso)

$ErrorActionPreference = 'Continue'
$dados = Split-Path -Parent $MyInvocation.MyCommand.Path
$raiz  = Split-Path -Parent $dados
$exe   = Join-Path $raiz 'PDV-Caixa.exe'
$ico   = Join-Path $dados 'pdv-caixa.ico'
$logs  = Join-Path $dados 'logs'
New-Item -ItemType Directory -Force $logs | Out-Null
function Registrar($msg) {
    Add-Content -LiteralPath (Join-Path $logs 'instalador.log') `
        -Value ("{0} {1}" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $msg)
}
try {
    $cfg = Get-Content -LiteralPath (Join-Path $dados 'pdv-caixa.json') -Raw | ConvertFrom-Json
} catch {
    Registrar "ERRO: pdv-caixa.json ilegivel: $($_.Exception.Message)"
    if (-not $Silencioso) { Write-Host "pdv-caixa.json ilegível: $($_.Exception.Message)" }
    exit 1
}
function Atalho($destino, $argumentos) {
    $s = (New-Object -ComObject WScript.Shell).CreateShortcut($destino)
    $s.TargetPath = $exe
    $s.Arguments = $argumentos
    $s.WorkingDirectory = $raiz
    if (Test-Path $ico) { $s.IconLocation = $ico }
    $s.Description = 'PDV Caixa (Painel Master)'
    $s.Save()
}
if ($cfg.atalho_area_trabalho) {
    $desktop = [Environment]::GetFolderPath('Desktop')
    Atalho (Join-Path $desktop 'PDV Caixa.lnk') ''
    Atalho (Join-Path $desktop 'PDV Caixa - Configuracoes.lnk') '--configuracoes'
    Registrar 'atalhos criados na Area de Trabalho (caixa + configuracoes)'
}
$startup = Join-Path ([Environment]::GetFolderPath('Startup')) 'PDV Caixa.lnk'
if ($cfg.iniciar_com_windows) {
    Atalho $startup ''
    Registrar 'iniciar com o Windows: ligado'
} elseif (Test-Path $startup) {
    Remove-Item $startup -Force
    Registrar 'iniciar com o Windows: desligado'
}
if ($cfg.impressora_padrao) {
    $nome = [string]$cfg.impressora_padrao
    $imp = Get-CimInstance Win32_Printer -Filter ("Name='" + ($nome -replace "'", "''") + "'")
    if ($imp) {
        $r = Invoke-CimMethod -InputObject $imp -MethodName SetDefaultPrinter
        if ($r.ReturnValue -eq 0) {
            Set-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows NT\CurrentVersion\Windows' `
                -Name LegacyDefaultPrinterMode -Value 1 -ErrorAction SilentlyContinue
            Registrar "impressora padrao definida: $nome"
        } else {
            Registrar "ERRO: SetDefaultPrinter retornou $($r.ReturnValue) para $nome"
        }
    } else {
        Registrar "ERRO: impressora nao encontrada neste Windows: $nome (escolha em --configuracoes)"
        if (-not $Silencioso) { Write-Host "Impressora não encontrada: $nome — abra PDV-Caixa.exe --configuracoes e escolha." }
    }
}
Set-Content -LiteralPath (Join-Path $dados '.instalado') (Get-Date -Format o)
Registrar 'opcoes do instalador aplicadas'
if (-not $Silencioso) { Write-Host 'Opções do PDV aplicadas. Abra o PDV-Caixa.exe na pasta acima.' }
