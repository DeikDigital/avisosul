#!/bin/bash
# Tarea programada de Hostinger: corre los agentes cada 10 minutos.
# Escribe en vivo/ (fuera de git), que es de donde lee la pagina.
# Cada paso tiene tiempo maximo y queda registrado (datos_privados/agentes.log); al final api/agentes_control.php
# revisa el registro y manda un mail al administrador si algun paso lleva mucho sin funcionar.
cd "$(dirname "$0")" || exit 1
RAIZ=$(pwd); PRIV="$(dirname "$RAIZ")/datos_privados"; mkdir -p "$PRIV"
# Python: el 24/12/2026 python3 desapareció del PATH del cron de Hostinger (código 127 en todos los agentes).
# Se busca en el PATH y, si no está, en las rutas conocidas (sistema y alt-python de CloudLinux).
export PATH="/usr/local/bin:/usr/bin:/bin:$PATH"
PY=$(command -v python3 2>/dev/null)
if [ -z "$PY" ]; then
  for c in /usr/bin/python3 /usr/local/bin/python3 /usr/bin/python3.1[0-9] /usr/bin/python3.[6-9] /opt/alt/python3[0-9][0-9]/bin/python3 /opt/alt/python3[0-9]/bin/python3 /usr/libexec/platform-python; do
    [ -x "$c" ] && { PY="$c"; break; }
  done
fi
[ -z "$PY" ] && PY=python3
echo "carpeta: $RAIZ"; echo "python: $PY"; "$PY" --version 2>&1
# si la vuelta anterior sigue corriendo, no arrancar otra encima
exec 9>"$PRIV/agentes.lock"
if command -v flock >/dev/null 2>&1 && ! flock -n 9; then echo "la vuelta anterior sigue corriendo"; echo "$(date +%s)	_solapada	1	0" >> "$PRIV/agentes.log"; exit 0; fi
mkdir -p vivo && cd vivo || exit 1
TO=""; command -v timeout >/dev/null 2>&1 && TO="timeout"
# paso NOMBRE SEGUNDOS_MAX LINEAS comando...
paso() {
  local n="$1" max="$2" lin="$3"; shift 3
  local t0=$(date +%s) sal cod
  if [ -n "$TO" ]; then sal=$($TO "$max" "$@" 2>&1); cod=$?; else sal=$("$@" 2>&1); cod=$?; fi
  echo "$sal" | tail -"$lin"
  [ "$cod" -ne 0 ] && echo "  [$n terminó con código $cod]"
  echo "$t0	$n	$cod	$(( $(date +%s) - t0 ))" >> "$PRIV/agentes.log"
}
# primero los avisos oficiales y lo que se manda a la gente (WhatsApp, push, mails); lo lento (estaciones) al final
paso inmet     120 2 "$PY" ../agente_inmet.py nuevos
paso smn       120 2 "$PY" ../agente_smn.py nuevos
paso nws        90 1 "$PY" ../agente_nws.py
paso eccc       90 1 "$PY" ../agente_eccc.py
paso inumet     60 1 "$PY" ../agente_inumet.py
paso dmh        60 1 "$PY" ../agente_dmh.py
paso saws       60 1 "$PY" ../agente_saws.py
paso meteoalarm 90 1 "$PY" ../agente_meteoalarm.py
paso granizo   120 1 php ../api/granizo_vivo.php
paso whatsapp  120 2 "$PY" ../agente_whatsapp.py
paso seguimiento 90 1 php ../api/wa_seguir.php
paso push      120 2 php ../api/push.php enviar
paso anuncios   90 3 php ../api/anuncios_auto.php
paso campanas   90 4 php ../api/campanas_granizo.php
paso historial  60 1 php ../api/historial.php
paso empresas   30 1 php ../api/empresas.php sincronizar
paso bienvenida 120 1 php ../api/bienvenida.php
paso abandono   90 1 php ../api/mail_abandono.php
paso mail7dias  90 1 php ../api/mail_7dias.php
paso mailprem   90 1 php ../api/mail_premium.php
paso retener    60 1 php ../api/mail_retener.php
paso disparo    60 1 php ../api/rayos_disparo.php
paso techos     90 1 php ../api/techos.php --precalcular
# el tiempo por ciudad tarda ~3 min: va después de los avisos para no demorar WhatsApp y push
paso tiempo    180 2 "$PY" ../agente_tiempo.py
paso estaciones 300 3 "$PY" ../agente_estaciones.py
paso respaldo  120 1 php ../api/respaldo.php
php ../api/agentes_control.php 2>&1 | tail -4
ls datos | wc -l; date
