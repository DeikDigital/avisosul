#!/usr/bin/env bash
# Prueba de humo: instala la app en el emulador, la abre como lo haría un usuario y falla si se cierra.
# La corre GitHub Actions antes de subir cualquier versión a Play (ver .github/workflows/android.yml).
set -u
APK="$1"
PKG=com.avisosul.app
OUT="${2:-prueba}"
mkdir -p "$OUT"

adb wait-for-device
adb shell settings put global window_animation_scale 0
adb shell settings put global transition_animation_scale 0
adb shell settings put global animator_duration_scale 0
adb install -r "$APK" || { echo "No se pudo instalar"; exit 1; }
adb logcat -c

fallas=0
for vuelta in 1 2; do
  echo "== Apertura $vuelta =="
  adb shell am force-stop "$PKG"
  adb shell monkey -p "$PKG" -c android.intent.category.LAUNCHER 1 >/dev/null
  sleep 25
  adb exec-out screencap -p > "$OUT/pantalla_$vuelta.png" || true
  adb logcat -d > "$OUT/logcat_$vuelta.txt"
  if grep -q "FATAL EXCEPTION" "$OUT/logcat_$vuelta.txt" && grep -A3 "FATAL EXCEPTION" "$OUT/logcat_$vuelta.txt" | grep -q "$PKG"; then
    echo "LA APP SE CERRÓ (apertura $vuelta):"
    grep -A25 "FATAL EXCEPTION" "$OUT/logcat_$vuelta.txt" | head -40
    fallas=1
  fi
  if grep -q "ANR in $PKG" "$OUT/logcat_$vuelta.txt"; then
    echo "LA APP SE TRABÓ (ANR, apertura $vuelta)"; fallas=1
  fi
  adb shell dumpsys activity activities | grep -E "topResumedActivity|mResumedActivity" | head -3 | tee "$OUT/actividad_$vuelta.txt"
done

if [ "$fallas" = 1 ]; then echo "PRUEBA FALLIDA: no subir esta versión"; exit 1; fi
echo "PRUEBA OK: la app abre sin cerrarse"
