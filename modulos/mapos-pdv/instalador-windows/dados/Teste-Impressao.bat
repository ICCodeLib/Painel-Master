@echo off
rem Imprime pagina de teste REAL na impressora escolhida do caixa
rem (dados\pdv-caixa.json) e mostra sucesso/erro na tela.
setlocal
cd /d %~dp0..
PDV-Caixa.exe --teste-impressao
