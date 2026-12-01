#!/usr/bin/env python3
"""Rayos del satélite GOES-19 (instrumento GLM, datos públicos de NOAA) sobre el sur de Brasil y el centro de Argentina.
Baja los archivos de los últimos minutos, se queda con los rayos de la zona y escribe rayos.json.
Corre en GitHub Actions (necesita la librería netCDF4, que el hosting no tiene).
Uso: python3 agente_rayos.py [salida.json]"""
import sys, os, json, re, time, math, tempfile, urllib.request, datetime
from concurrent.futures import ThreadPoolExecutor

BUCKET = "https://noaa-goes19.s3.amazonaws.com"
VENTANA_MIN = 15
CAJA = (-41.0, -19.0, -72.0, -44.0)      # lat mín, lat máx, lon mín, lon máx
RADIO_KM = 40
MAX_PUNTOS = 5000
RAIZ = os.path.dirname(os.path.abspath(__file__))

def bajar(url, timeout=30):
    req = urllib.request.Request(url, headers={"User-Agent": "AvisoSul/1.0 https://avisosul.com"})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.read()

def listar(prefijo):
    claves, token = [], None
    while True:
        u = f"{BUCKET}/?list-type=2&prefix={prefijo}" + (f"&continuation-token={urllib.request.quote(token, safe='')}" if token else "")
        x = bajar(u).decode("utf-8", "replace")
        claves += re.findall(r"<Key>([^<]+)</Key>", x)
        m = re.search(r"<NextContinuationToken>([^<]+)</NextContinuationToken>", x)
        if not m: break
        token = m.group(1)
    return claves

def inicio(clave):
    m = re.search(r"_s(\d{4})(\d{3})(\d{2})(\d{2})(\d{2})", clave)
    if not m: return None
    a, d, h, mi, s = map(int, m.groups())
    return (datetime.datetime(a, 1, 1, h, mi, s, tzinfo=datetime.timezone.utc) + datetime.timedelta(days=d - 1)).timestamp()

def traer(clave):
    try: return clave, bajar(f"{BUCKET}/{clave}")
    except Exception as e:
        print("no se pudo bajar", clave[-60:], e); return clave, None

def leer(clave, dato):
    """Lee un archivo ya bajado. Se llama de a uno: la librería HDF5 no admite varios hilos."""
    import netCDF4
    if not dato: return []
    try:
        ds = netCDF4.Dataset("x.nc", memory=dato)
        la = ds.variables["flash_lat"][:]; lo = ds.variables["flash_lon"][:]
        t = inicio(clave); o = []
        for i in range(len(la)):
            a, b = float(la[i]), float(lo[i])
            if CAJA[0] <= a <= CAJA[1] and CAJA[2] <= b <= CAJA[3]: o.append((a, b, t))
        ds.close(); return o
    except Exception as e:
        print("no se pudo leer", clave[-60:], e); return []

def km(a1, o1, a2, o2):
    p = math.pi / 180; x = (o2 - o1) * p * math.cos((a1 + a2) / 2 * p); y = (a2 - a1) * p
    return 6371 * math.hypot(x, y)

def main():
    salida = sys.argv[1] if len(sys.argv) > 1 else os.path.join(RAIZ, "rayos.json")
    ahora = time.time(); u = datetime.datetime.fromtimestamp(ahora, datetime.timezone.utc)
    claves = []
    for dt in (u - datetime.timedelta(hours=1), u):
        claves += listar(f"GLM-L2-LCFA/{dt:%Y}/{dt:%j}/{dt:%H}/")
    claves = sorted({c for c in claves if (inicio(c) or 0) >= ahora - VENTANA_MIN * 60})
    with ThreadPoolExecutor(8) as ex: bajados = list(ex.map(traer, claves))
    partes = [leer(c, d) for c, d in bajados]
    rayos = [r for p in partes for r in p]
    ultimo = max([inicio(c) for c in claves], default=0)
    ciudades = {}
    for c in json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8")):
        n15 = n10 = 0; cerca = None
        for a, b, t in rayos:
            d = km(c["lat"], c["lon"], a, b)
            if d <= RADIO_KM:
                n15 += 1; n10 += t >= ahora - 600
                cerca = d if cerca is None else min(cerca, d)
        if n15: ciudades[c["slug"]] = {"n15": n15, "n10": n10, "km": round(cerca)}
    rayos.sort(key=lambda r: -r[2])
    out = {"t": int(ahora), "ultimo": int(ultimo), "ventana_min": VENTANA_MIN, "radio_km": RADIO_KM, "archivos": len(claves), "total": len(rayos),
           "fuente": "NOAA GOES-19 GLM", "ciudades": ciudades,
           "rayos": [[round(a, 2), round(b, 2), max(0, int((ahora - t) / 60))] for a, b, t in rayos[:MAX_PUNTOS]]}
    json.dump(out, open(salida, "w", encoding="utf-8"), separators=(",", ":"))
    print(f"archivos {len(claves)} · rayos en la zona {len(rayos)} · ciudades con rayos {len(ciudades)} · último dato hace {int((ahora - ultimo) / 60) if ultimo else '?'} min")

if __name__ == "__main__":
    main()
