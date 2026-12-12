@echo off
rem Excluir a fila de impressao pendente da impressora do caixa
rem (ou da padrao do Windows). Sem admin p/ trabalhos do usuario.
setlocal
cd /d %~dp0..
PDV-Caixa.exe --limpar-fila
