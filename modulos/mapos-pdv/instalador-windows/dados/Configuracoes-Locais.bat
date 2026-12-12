@echo off
rem Configuracoes locais do PDV Caixa (sem login): impressora,
rem diagnostico e logs carregados automaticamente. A pagina e
rem servida pelo proprio PDV-Caixa.exe em 127.0.0.1 (file:// nao
rem lista impressoras nem le os logs).
setlocal
cd /d %~dp0..
if exist PDV-Caixa.exe (
  start "" PDV-Caixa.exe --configuracoes
  exit /b
)
echo PDV-Caixa.exe nao encontrado na pasta acima de "dados".
echo Extraia o instalador inteiro e mantenha a subpasta dados junto do .exe.
pause
