@echo off
rem Reserva: abre o caixa pelo lancador (que le dados\pdv-caixa.json,
rem normaliza https, confirma a impressora padrao e grava logs sem
rem senha/token). Nao duplicar flags de navegador aqui: uma copia
rem antiga ja divergiu do .exe (impressao/login diferentes).
setlocal
cd /d %~dp0..
if exist PDV-Caixa.exe (
  start "" PDV-Caixa.exe
  exit /b
)
echo PDV-Caixa.exe nao encontrado. Baixe o instalador de novo na
echo Retaguarda do PDV e extraia o ZIP inteiro, mantendo "dados"
echo junto do .exe.
pause
