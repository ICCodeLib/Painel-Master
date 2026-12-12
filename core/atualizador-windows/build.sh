#!/bin/sh
# Compila o Painel-Atualizador.exe (Windows 64 bits) com ICONE e
# metadados embutidos. O icone/metadados vao no
# rsrc_windows_amd64.syso versionado nesta pasta (gerado de
# painel-atualizador.ico + versioninfo.json); se o goversioninfo
# estiver no PATH, o .syso e regenerado.
# Requer Go (https://go.dev/dl/) no PATH ou em $GO. Sem CGO.
set -eu
cd "$(dirname "$0")"
GO="${GO:-go}"
if command -v goversioninfo >/dev/null 2>&1; then
  goversioninfo -64 -icon painel-atualizador.ico -o rsrc_windows_amd64.syso versioninfo.json
elif command -v rsrc >/dev/null 2>&1; then
  rsrc -ico painel-atualizador.ico -o rsrc_windows_amd64.syso
elif [ ! -f rsrc_windows_amd64.syso ]; then
  echo "AVISO: sem goversioninfo/rsrc e sem rsrc_windows_amd64.syso: .exe sai SEM icone" >&2
fi
"$GO" test ./...
GOOS=windows GOARCH=amd64 CGO_ENABLED=0 "$GO" vet ./...
mkdir -p ../assets/atualizador
GOOS=windows GOARCH=amd64 CGO_ENABLED=0 "$GO" build -trimpath \
  -ldflags "-s -w -H windowsgui" -o ../assets/atualizador/Painel-Atualizador.exe .
(cd ../assets/atualizador && sha256sum Painel-Atualizador.exe > Painel-Atualizador.exe.sha256) 2>/dev/null || true
echo "Gerado: assets/atualizador/Painel-Atualizador.exe (+ .sha256)"
