#!/bin/sh
# Compila o PM-Impressao.exe (Windows 64 bits, sem CGO, só stdlib).
# Requer Go (https://go.dev/dl/) no PATH ou em $GO.
# Saída: files/assets/impressao/PM-Impressao.exe (implantado com o
# módulo Etiquetas/Gerenciador de Impressões e copiado p/ o
# instalador do PDV em mapos-pdv/files/assets/instalador/).
set -eu
cd "$(dirname "$0")"
GO="${GO:-go}"
# Ícone + metadados (versioninfo.json): entram se goversioninfo/rsrc
# estiverem no PATH; sem eles, avisa e compila sem (não baixa nada).
if command -v goversioninfo >/dev/null 2>&1; then
  goversioninfo -64 -icon pm-impressao.ico -o resource_windows_amd64.syso versioninfo.json
elif command -v rsrc >/dev/null 2>&1; then
  rsrc -ico pm-impressao.ico -o resource_windows_amd64.syso
else
  echo "AVISO: sem goversioninfo/rsrc: .exe sai sem icone/metadados novos" >&2
fi
"$GO" test ./...
GOOS=windows GOARCH=amd64 CGO_ENABLED=0 "$GO" vet ./...
mkdir -p ../files/assets/impressao
GOOS=windows GOARCH=amd64 CGO_ENABLED=0 "$GO" build -trimpath \
  -ldflags "-s -w -H windowsgui" -o ../files/assets/impressao/PM-Impressao.exe .
cp ../files/assets/impressao/PM-Impressao.exe \
  ../../mapos-pdv/files/assets/instalador/PM-Impressao.exe 2>/dev/null || true
(cd ../files/assets/impressao && sha256sum PM-Impressao.exe > PM-Impressao.exe.sha256) 2>/dev/null || true
echo "Gerado: files/assets/impressao/PM-Impressao.exe (+ cópia no instalador do PDV)"
