#!/bin/bash
# Prepara (o actualiza) ~/tv en el sandbox de videos: código desde el repo y recursos (mapa, fuente, nube, música, voces).
# Uso: bash <(curl -s -H 'Accept: application/vnd.github.raw' 'https://api.github.com/repos/DeikDigital/avisosul/contents/tools/video_vivo/setup.sh?ref=main')
set -e
REF=${REF:-main}
ASSETS=https://d2ol7oe51mr4n9.cloudfront.net/user_33h5AZLdkj2tq9AyvEhhwMdU66V/5c38b8d6-980e-42fa-b203-0e78ef74eef6.gz
mkdir -p ~/tv && cd ~/tv
g(){ curl -sf -H 'Accept: application/vnd.github.raw' -o "$2" "https://api.github.com/repos/DeikDigital/avisosul/contents/$1?ref=$REF"; }
for f in tpl.html build.py render.js run.sh elegir.py paginas.txt; do g tools/video_vivo/$f $f; done
g ciudades.json ciudades.json
[ -s geo2.json ] && [ -d vo ] || { curl -sf -o /tmp/a.tgz "$ASSETS" && tar xzf /tmp/a.tgz; }
echo "tv listo: $(ls vo | wc -l) voces"
