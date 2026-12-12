@echo off
rem Desinstalar o PDV deste computador: abre as configuracoes
rem locais no card Manutencao/desinstalar (confirmacao digitada,
rem opcao de preservar fila offline/logs). Sem admin.
setlocal
cd /d %~dp0..
if exist PDV-Caixa.exe (
  start "" PDV-Caixa.exe --desinstalar
  exit /b
)
echo PDV-Caixa.exe nao encontrado na pasta acima de "dados".
pause
