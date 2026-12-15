#!/bin/bash
# Video "tormenta en vivo" de una ciudad: bash run.sh <slug> [dur]
# Baja rayos y reportes, arma la página, saca los cuadros y codifica out_<slug>.mp4 (voz grabada de la ciudad si existe en vo/).
set -e
cd "$(dirname "$0")"
export NODE_PATH=${NODE_PATH:-/usr/local/lib/node_modules}
V=$1; D=${2:-15}
[ -s rayos.json ] && [ $(( $(date +%s) - $(stat -c %Y rayos.json) )) -lt 300 ] || curl -sf -o rayos.json https://avisosul.com/api/rayos.php
read LAT LON < <(python3 -c "import json;c={x['slug']:x for x in json.load(open('ciudades.json'))}['$V'];print(c['lat'],c['lon'])")
curl -sf -o rep_$V.json "https://avisosul.com/api/reportes.php?lat=$LAT&lon=$LON&r=30" || echo '{}' > rep_$V.json
python3 build.py $V $D
node render.js $V $D
VO=vo/$V.mp3
if [ -s "$VO" ]; then
  ffmpeg -y -v error -framerate 30 -i f_$V/%04d.jpg -i $VO -ss 6 -t $D -i bed.ogg \
   -filter_complex "[1:a]adelay=1500:all=1,loudnorm=I=-14:TP=-1.5,apad=whole_dur=$D[vo];[2:a]volume=0.30,afade=t=in:d=0.6,afade=t=out:st=$(python3 -c "print($D-1.2)"):d=1.2[bed];[vo][bed]amix=inputs=2:duration=longest:normalize=0,alimiter=limit=0.95,atrim=0:$D[a]" \
   -map 0:v -map "[a]" -c:v libx264 -preset medium -crf 20 -pix_fmt yuv420p -r 30 -movflags +faststart -c:a aac -b:a 160k -t $D out_$V.mp4
else
  ffmpeg -y -v error -framerate 30 -i f_$V/%04d.jpg -ss 6 -t $D -i bed.ogg \
   -filter_complex "[1:a]volume=0.8,afade=t=in:d=0.6,afade=t=out:st=$(python3 -c "print($D-1.2)"):d=1.2,alimiter=limit=0.95[a]" \
   -map 0:v -map "[a]" -c:v libx264 -preset medium -crf 20 -pix_fmt yuv420p -r 30 -movflags +faststart -c:a aac -b:a 160k -t $D out_$V.mp4
fi
rm -rf f_$V
ffprobe -v error -show_entries format=duration,size -of csv=p=0 out_$V.mp4
