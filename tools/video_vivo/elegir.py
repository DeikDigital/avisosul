"""Elige la ciudad para el próximo video "tormenta en vivo" (o ninguna).

Uso: python3 elegir.py            -> imprime el slug elegido, o nada
     python3 elegir.py --marcar <slug> <estado> [url]   -> anota el video en publicados.json

Reglas (aprobadas por Deik el 15/12/2026):
- solo tormenta viva AHORA: riesgo de granizo en vivo (gv) >= 2 con rayos a 15 km o menos,
  o una celda con granizo >= 2 que llega en 45 min o menos; nunca una tormenta que ya pasó;
- datos de rayos de menos de 20 min;
- de 8 a 24 h, hora local de la ciudad;
- máximo 3 videos por día (hora de Argentina), 1 por ciudad por día y 90 min entre uno y otro;
- solo países con mapa (AR, BR, PY, UY, CL).
"""
import json, sys, time
from datetime import datetime
from zoneinfo import ZoneInfo

PAISES = {"ar", "br", "py", "uy", "cl"}
TZ = {"ar": "America/Argentina/Buenos_Aires", "br": "America/Sao_Paulo", "py": "America/Asuncion", "uy": "America/Montevideo", "cl": "America/Santiago"}
TZ_UF = {"MS": "America/Campo_Grande", "MT": "America/Cuiaba"}
MAX_DIA, ENTRE_MIN = 3, 90
AR = ZoneInfo("America/Argentina/Buenos_Aires")


def cargar_pub():
    try:
        return json.load(open("publicados.json", encoding="utf-8"))
    except Exception:
        return []


def hoy_ar(t):
    return datetime.fromtimestamp(t, AR).strftime("%Y-%m-%d")


if len(sys.argv) > 2 and sys.argv[1] == "--marcar":
    pub = cargar_pub()
    pub.append({"slug": sys.argv[2], "t": int(time.time()), "estado": sys.argv[3], "url": sys.argv[4] if len(sys.argv) > 4 else None})
    json.dump(pub[-200:], open("publicados.json", "w", encoding="utf-8"), ensure_ascii=False, indent=1)
    sys.exit(0)

ahora = time.time()
R = json.load(open("rayos.json", encoding="utf-8"))
if R.get("viejo") or ahora - R.get("t", 0) > 20 * 60:
    print("datos viejos", file=sys.stderr); sys.exit(0)

pub = cargar_pub()
del_dia = [p for p in pub if hoy_ar(p["t"]) == hoy_ar(ahora)]
if len(del_dia) >= MAX_DIA:
    print("tope del día", file=sys.stderr); sys.exit(0)
if pub and ahora - max(p["t"] for p in pub) < ENTRE_MIN * 60:
    print("muy pronto", file=sys.stderr); sys.exit(0)
ya = {p["slug"] for p in del_dia}
try:
    PAG = set(open("paginas.txt").read().split())
except Exception:
    PAG = set()

cand = []
for c in json.load(open("ciudades.json", encoding="utf-8")):
    if c["pais"] not in PAISES or c["slug"] in ya: continue
    i = (R["ciudades"] or {}).get(c["slug"])
    if not i: continue
    tz = c.get("tz") or TZ_UF.get(c.get("uf", "")) or TZ[c["pais"]]
    h = datetime.fromtimestamp(ahora, ZoneInfo(tz)).hour
    if h < 8: continue
    gv = (i.get("gv") or {}).get("n", 0)
    encima = gv >= 2 and i.get("n15", 0) > 0 and i.get("km", 99) <= 15
    ll = i.get("llega") or {}
    llega = ll.get("gr", 0) >= 2 and ll.get("min", 99) <= 45
    if not (encima or llega): continue
    cand.append(((1 if encima else 0), gv, (1 if c["slug"] in PAG else 0), i.get("n15", 0), c["slug"]))

if cand:
    cand.sort(reverse=True)
    print(cand[0][-1])
