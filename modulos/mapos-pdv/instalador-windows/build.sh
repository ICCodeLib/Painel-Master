#!/bin/sh
# Compila o PDV-Caixa.exe (Windows 64 bits) com ICONE embutido.
# O icone vai no rsrc_windows_amd64.syso versionado nesta pasta
# (gerado de pdv-caixa.ico); se a ferramenta `rsrc` estiver no PATH,
# o .syso e regenerado. Sem download de ferramenta nao fixada.
# Requer Go (https://go.dev/dl/) no PATH ou em $GO. Sem CGO.
set -eu
cd "$(dirname "$0")"
GO="${GO:-go}"
if command -v goversioninfo >/dev/null 2>&1; then
  goversioninfo -64 -icon pdv-caixa.ico -o rsrc_windows_amd64.syso versioninfo.json
elif command -v rsrc >/dev/null 2>&1; then
  rsrc -ico pdv-caixa.ico -o rsrc_windows_amd64.syso
elif [ ! -f rsrc_windows_amd64.syso ]; then
  echo "AVISO: sem rsrc e sem rsrc_windows_amd64.syso: .exe sai SEM icone" >&2
fi
"$GO" test ./...
GOOS=windows GOARCH=amd64 CGO_ENABLED=0 "$GO" vet ./...
GOOS=windows GOARCH=amd64 CGO_ENABLED=0 "$GO" build -trimpath \
  -ldflags "-s -w -H windowsgui" -o ../files/assets/instalador/PDV-Caixa.exe .
(cd ../files/assets/instalador && sha256sum PDV-Caixa.exe > PDV-Caixa.exe.sha256) 2>/dev/null || true
echo "Gerado: files/assets/instalador/PDV-Caixa.exe (com icone, se o .syso existir)"
