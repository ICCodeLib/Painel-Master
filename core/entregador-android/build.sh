#!/usr/bin/env bash
# Build manual sem Gradle (ambiente sem Flutter/Java de sistema):
# aapt2 compile/link -> javac -> d8 -> zipalign -> apksigner (debug)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
JAVA_HOME="${JAVA_HOME:-$HOME/workspace/tools/jdk17}"
ANDROID_HOME="${ANDROID_HOME:-$HOME/workspace/tools/android}"
export PATH="$JAVA_HOME/bin:$PATH"
BT="$ANDROID_HOME/build-tools/34.0.0"
ANDROID_JAR="$ANDROID_HOME/platforms/android-34/android.jar"
OUT="$ROOT/build"
# Módulo Entregas: caminho do workspace ou repositório irmão no Git
# (MODULO_DIR=/caminho/mapos-entregas ./build.sh sobrescreve).
MODULO_DIR="${MODULO_DIR:-}"
if [ -z "$MODULO_DIR" ]; then
  for cand in "$(cd "$ROOT/../.." && pwd)/painel-master-todos-modulos-v2.0.1/repositorios-github/mapos-entregas" \
              "$ROOT/../../mapos-entregas" "$ROOT/../mapos-entregas"; do
    [ -f "$cand/mapos-module.json" ] && MODULO_DIR="$(cd "$cand" && pwd)" && break
  done
fi
[ -n "$MODULO_DIR" ] && [ -f "$MODULO_DIR/mapos-module.json" ] \
  || { echo "Módulo Entregas não encontrado: defina MODULO_DIR=/caminho/mapos-entregas" >&2; exit 1; }
APK_DIR="$MODULO_DIR/files/assets/instalador"
mkdir -p "$OUT/compiled" "$OUT/classes" "$OUT/dex" "$APK_DIR"

# Regra do Edgar: APK na MESMA versão do módulo Entregas.
# FONTE ÚNICA da versão: "version" do manifesto do módulo
# (mapos-module.json). NUNCA editar versão na mão no APK: o build
# sincroniza AndroidManifest.xml e a linha de versão do README a
# partir do manifesto, e gera Painel-Entregador.json/.sha256 junto
# do APK. Subiu a versão do módulo -> rode ./build.sh e suba p/ o
# Git TODOS juntos (manifesto do módulo, AndroidManifest, README,
# APK, .sha256 e .json); o Painel lê a versão do manifesto do
# pacote, então metadado atrasado não esconde mais a atualização,
# mas o APK do pacote precisa ser o novo.
# versionCode derivado (maior*1.000.000 + meio*1.000 + menor),
# sempre crescente entre gerações do módulo e maior que os códigos
# antigos do app (1.3.4 = 9), p/ atualizar por cima sem perder
# dados/login.
VERSION_NAME=$(sed -n 's/.*"version"[[:space:]]*:[[:space:]]*"\([0-9][0-9.]*\)".*/\1/p' "$MODULO_DIR/mapos-module.json" | head -n 1)
[ -n "$VERSION_NAME" ] || { echo "Versão não encontrada no manifesto do módulo" >&2; exit 1; }
IFS=. read -r V_MAIOR V_MEIO V_MENOR <<< "$VERSION_NAME"
VERSION_CODE=$((10#$V_MAIOR * 1000000 + 10#$V_MEIO * 1000 + ${V_MENOR:-0}))
# Sincroniza (não só confere): manifesto do Android e README.
sed -i.bak -E "s/android:versionCode=\"[0-9]+\"/android:versionCode=\"$VERSION_CODE\"/; s/android:versionName=\"[^\"]*\"/android:versionName=\"$VERSION_NAME\"/" "$ROOT/AndroidManifest.xml"
rm -f "$ROOT/AndroidManifest.xml.bak"
sed -i.bak -E "s/Versão \*\*[0-9][0-9.]*\*\* \(\`versionCode [0-9]+\`\)/Versão **$VERSION_NAME** (\`versionCode $VERSION_CODE\`)/" "$ROOT/README.md"
rm -f "$ROOT/README.md.bak"
grep -q "android:versionName=\"$VERSION_NAME\"" "$ROOT/AndroidManifest.xml" \
  && grep -q "android:versionCode=\"$VERSION_CODE\"" "$ROOT/AndroidManifest.xml" \
  || { echo "AndroidManifest fora da versão do módulo ($VERSION_NAME / $VERSION_CODE)" >&2; exit 1; }
echo "Master Entregas $VERSION_NAME (versionCode $VERSION_CODE) = módulo Entregas $VERSION_NAME"

"$BT/aapt2" compile --dir "$ROOT/res" -o "$OUT/compiled/res.zip"
"$BT/aapt2" link -o "$OUT/app-unsigned.apk" -I "$ANDROID_JAR" \
  --manifest "$ROOT/AndroidManifest.xml" \
  --min-sdk-version 26 --target-sdk-version 34 \
  --version-code "$VERSION_CODE" --version-name "$VERSION_NAME" \
  "$OUT/compiled/res.zip"

find "$ROOT/src" -name '*.java' > "$OUT/sources.txt"
"$JAVA_HOME/bin/javac" -source 8 -target 8 -encoding UTF-8 \
  -classpath "$ANDROID_JAR" \
  -d "$OUT/classes" @"$OUT/sources.txt"

"$BT/d8" --lib "$ANDROID_JAR" --min-api 26 --output "$OUT/dex" \
  $(find "$OUT/classes" -name '*.class')

cd "$OUT"
cp app-unsigned.apk app-with-dex.apk
# adiciona classes.dex ao APK (zip)
"$JAVA_HOME/bin/jar" uf app-with-dex.apk -C dex classes.dex

"$BT/zipalign" -f 4 app-with-dex.apk app-aligned.apk

KEYSTORE="$ROOT/debug.keystore"
if [ ! -f "$KEYSTORE" ]; then
  "$JAVA_HOME/bin/keytool" -genkeypair -keystore "$KEYSTORE" -storepass android \
    -keypass android -alias androiddebugkey -keyalg RSA -keysize 2048 -validity 10000 \
    -dname "CN=Painel Master Entregador Debug, O=Painel Master, C=BR"
fi
"$BT/apksigner" sign --ks "$KEYSTORE" --ks-pass pass:android --key-pass pass:android \
  --out "$APK_DIR/Painel-Entregador.apk" app-aligned.apk
"$BT/apksigner" verify --verbose "$APK_DIR/Painel-Entregador.apk"
"$BT/aapt" dump badging "$APK_DIR/Painel-Entregador.apk" | head -n 8
(cd "$APK_DIR" && sha256sum Painel-Entregador.apk > Painel-Entregador.apk.sha256 && ls -lh Painel-Entregador.apk* && cat Painel-Entregador.apk.sha256)
# Metadado p/ o app saber que há versão nova no módulo (atualização pelo app)
SHA=$(cut -d' ' -f1 "$APK_DIR/Painel-Entregador.apk.sha256")
printf '{"versionName":"%s","versionCode":%s,"sha256":"%s"}\n' "$VERSION_NAME" "$VERSION_CODE" "$SHA" > "$APK_DIR/Painel-Entregador.json"
cat "$APK_DIR/Painel-Entregador.json"
# Confere o conjunto que vai p/ o Git/pacote (nada divergente).
grep -q "\"versionName\":\"$VERSION_NAME\"" "$APK_DIR/Painel-Entregador.json" \
  && grep -q "\"versionCode\":$VERSION_CODE" "$APK_DIR/Painel-Entregador.json" \
  && (cd "$APK_DIR" && sha256sum -c Painel-Entregador.apk.sha256 >/dev/null) \
  || { echo "Metadado/sha256 divergente da versão do módulo" >&2; exit 1; }
echo "OK: suba juntos p/ o Git — mapos-module.json, AndroidManifest.xml, README.md, Painel-Entregador.apk/.sha256/.json ($VERSION_NAME)"
