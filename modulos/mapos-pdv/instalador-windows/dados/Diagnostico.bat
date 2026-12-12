@echo off
rem Diagnostico local (navegador, perfil, rede/HTTPS, relogio,
rem impressoras) gravado em dados\logs\diagnostico.txt.
setlocal
cd /d %~dp0..
PDV-Caixa.exe --diagnostico
