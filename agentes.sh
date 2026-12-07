#!/bin/bash
# Tarea programada de Hostinger: corre los agentes cada 10 minutos.
# Escribe en vivo/ (fuera de git), que es de donde lee la pagina.
cd "$(dirname "$0")" || exit 1
echo "carpeta: $(pwd)"; python3 --version 2>&1
mkdir -p vivo && cd vivo || exit 1
python3 ../agente_inmet.py nuevos 2>&1 | tail -2
python3 ../agente_smn.py nuevos 2>&1 | tail -2
python3 ../agente_nws.py 2>&1 | tail -1
python3 ../agente_eccc.py 2>&1 | tail -1
python3 ../agente_inumet.py 2>&1 | tail -1
python3 ../agente_tiempo.py 2>&1 | tail -2
python3 ../agente_whatsapp.py 2>&1 | tail -2
php ../api/push.php enviar 2>&1 | tail -2
php ../api/anuncios_auto.php 2>&1 | tail -3
php ../api/historial.php 2>&1 | tail -1
php ../api/bienvenida.php 2>&1 | tail -1
php ../api/rayos_disparo.php 2>&1 | tail -1
python3 ../agente_estaciones.py 2>&1 | tail -3
ls datos | wc -l; date
