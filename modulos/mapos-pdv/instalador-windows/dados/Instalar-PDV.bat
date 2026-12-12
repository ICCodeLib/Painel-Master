@echo off
rem Aplica atalhos / iniciar com Windows / impressora padrao
rem gravados em dados\pdv-caixa.json (sem admin, sem senha).
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0instalar.ps1"
pause
