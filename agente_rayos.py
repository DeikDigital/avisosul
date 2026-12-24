#!/usr/bin/env python3
"""Rayos del satélite GOES-19 (instrumento GLM, datos públicos de NOAA) sobre toda Argentina y todo Brasil
(las ciudades de la app van primero cuando hay que recortar) y, si se pide, sobre Estados Unidos (Fase 2).
Baja los archivos de los últimos minutos, se queda con los rayos de cada zona y escribe rayos.json
(y rayos_us.json con las mismas claves, para las ciudades de EE.UU. de ciudades_mundo.json).
Los mismos archivos del satélite sirven para las dos zonas: se bajan una sola vez.
Corre en GitHub Actions (necesita la librería netCDF4, que el hosting no tiene).
Uso: python3 agente_rayos.py [salida.json] [salida_us.json]"""
import sys, os, json, re, time, math, tempfile, urllib.request, datetime
from concurrent.futures import ThreadPoolExecutor

BUCKET = "https://noaa-goes19.s3.amazonaws.com"
VENTANA_MIN = 15          # rayos que se muestran
VENTANA_MOV = 30          # rayos que se usan para ver hacia dónde se mueve cada tormenta
CAJA = (-56.0, 6.0, -82.0, -34.0)       # toda Argentina y todo Brasil, más Perú y Ecuador (13/12/2026): lat mín, lat máx, lon mín, lon máx
ZONA = (-42.0, -14.5, -74.0, -41.0)      # donde están las ciudades de la app y las de Chile de la sala: sus rayos y tormentas van primero en el archivo
CAJA_US = (24.0, 60.0, -135.0, -52.0)   # Estados Unidos continental y el sur de Canadá (el oeste queda en el borde de lo que ve GOES-19)
RADIO_KM = 40
# Filtro de granizo (24/12/2026): la palabra "granizo" sale solo con 20 rayos o más a 10 km o menos en 10 min y la cima de la nube
# a menos de 208 K (−65 °C). Probado del 14 al 23/12 en 76 ciudades de AR, BR, PY y UY: baja de 291 a 99 las ciudades-día con
# "granizo en vivo" y mantiene 5 de los 6 lugares con granizo en la prensa del 21/12 (los mismos que antes).
GZ_KM, GZ_RAYOS, GZ_NUBE = 10, 20, 208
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

def en_caja(a, b, caja):
    return caja[0] <= a <= caja[1] and caja[2] <= b <= caja[3]

def leer(clave, dato, cajas=(CAJA,)):
    """Lee un archivo ya bajado. Se llama de a uno: la librería HDF5 no admite varios hilos."""
    import netCDF4
    if not dato: return []
    try:
        ds = netCDF4.Dataset("x.nc", memory=dato)
        la = ds.variables["flash_lat"][:]; lo = ds.variables["flash_lon"][:]
        t = inicio(clave); o = []
        for i in range(len(la)):
            a, b = float(la[i]), float(lo[i])
            if any(en_caja(a, b, c) for c in cajas): o.append((a, b, t))
        ds.close(); return o
    except Exception as e:
        print("no se pudo leer", clave[-60:], e); return []

def km(a1, o1, a2, o2):
    p = math.pi / 180; x = (o2 - o1) * p * math.cos((a1 + a2) / 2 * p); y = (a2 - a1) * p
    return 6371 * math.hypot(x, y)

ZONA_NORTE = (-18.5, 1.6, -82.0, -71.0)  # ciudades de Perú y Ecuador: también van primero

def en_zona(a, b):
    return en_caja(a, b, ZONA) or en_caja(a, b, ZONA_NORTE)

def agrupar(rayos, ahora):
    """Junta los rayos en tormentas (celdas de 0,2° pegadas entre sí) y calcula hacia dónde se mueve cada una:
    compara el centro de los rayos de los últimos 10 minutos con el de los 10 minutos del principio de la ventana."""
    G = 0.2; celdas = {}
    for a, b, t in rayos: celdas.setdefault((int(math.floor(a / G)), int(math.floor(b / G))), []).append((a, b, t))
    vistos, grupos = set(), []
    for k in celdas:
        if k in vistos: continue
        pila, g = [k], []; vistos.add(k)
        while pila:
            i, j = pila.pop(); g += celdas[(i, j)]
            for di in (-1, 0, 1):
                for dj in (-1, 0, 1):
                    v = (i + di, j + dj)
                    if v in celdas and v not in vistos: vistos.add(v); pila.append(v)
        grupos.append(g)
    out = []
    for g in grupos:
        nue = [r for r in g if r[2] >= ahora - 600]; vie = [r for r in g if r[2] <= ahora - (VENTANA_MOV - 10) * 60]
        if len(nue) < 5: continue          # tormenta apagada o demasiado chica
        ca = sum(r[0] for r in nue) / len(nue); co = sum(r[1] for r in nue) / len(nue)
        radio = sorted(km(ca, co, r[0], r[1]) for r in nue)[int(len(nue) * .8)]
        t = {"lat": round(ca, 2), "lon": round(co, 2), "n10": len(nue), "n": len(g), "radio": round(radio)}
        # salto de rayos: si en los últimos 5 min caen el doble por minuto que en los 10 min anteriores, la tormenta se está
        # intensificando (es una señal conocida que suele anticipar granizo y viento fuerte)
        tref = max(r[2] for r in g); n5 = sum(1 for r in g if r[2] >= tref - 300); np_ = sum(1 for r in g if tref - 900 <= r[2] < tref - 300)
        if n5 >= 15 and n5 / 5 >= 2 * max(np_, 1) / 10: t["salto"] = 1
        if len(vie) >= 8:
            va = sum(r[0] for r in vie) / len(vie); vo = sum(r[1] for r in vie) / len(vie)
            dt = (sum(r[2] for r in nue) / len(nue) - sum(r[2] for r in vie) / len(vie)) / 3600
            dist = km(va, vo, ca, co)
            if dt > 0.1 and 8 <= dist / dt <= 130:      # entre 8 y 130 km/h: lo demás es ruido o una tormenta que crece en el lugar
                t["vel"] = round(dist / dt); t["dlat"] = round((ca - va) / dt, 4); t["dlon"] = round((co - vo) / dt, 4)
                ang = math.degrees(math.atan2((co - vo) * math.cos(math.radians(ca)), ca - va)) % 360
                t["hacia"] = ["N", "NE", "E", "SE", "S", "SO", "O", "NO"][int((ang + 22.5) // 45) % 8]
        out.append(t)
    out.sort(key=lambda t: -t["n10"])
    return out

def llegada(c, tormentas):
    """Si alguna tormenta en movimiento pasa a menos de 25 km de la ciudad en las próximas 2 horas, devuelve en cuántos minutos."""
    mejor = None
    for t in tormentas:
        if "vel" not in t or t["radio"] > 60: continue      # un sistema muy grande no se mueve como un punto: sin estimación
        d0 = km(c["lat"], c["lon"], t["lat"], t["lon"])
        if d0 > 250: continue
        if d0 <= max(15, t["radio"]): continue           # ya está encima: eso lo dicen los rayos cercanos
        p = math.cos(math.radians(c["lat"]))
        vx, vy = t["dlon"] * 111 * p, t["dlat"] * 111       # km/h hacia el este y hacia el norte
        rx, ry = (c["lon"] - t["lon"]) * 111 * p, (c["lat"] - t["lat"]) * 111
        tc = (rx * vx + ry * vy) / (vx * vx + vy * vy)      # horas hasta el punto de mayor acercamiento
        if tc <= 0 or tc > 2: continue
        dmin = math.hypot(rx - vx * tc, ry - vy * tc)
        if dmin > 25 + t["radio"] * .5: continue
        borde = max(0.0, tc - t["radio"] / t["vel"])       # el frente llega antes que el centro
        x = {"min": int(round(borde * 60 / 5) * 5), "km": round(d0), "vel": t["vel"], "hacia": t["hacia"], "rayos": t["n10"]}
        if "gr" in t: x["gr"] = t["gr"]
        if mejor is None or x["min"] < mejor["min"]: mejor = x
    return mejor

PRONOSTICO_URL = "https://raw.githubusercontent.com/DeikDigital/avisosul/pronostico-datos/pronostico.json"

def entorno(pro, ahora):
    """Del pronóstico propio (3 modelos), una función que da el nivel de granizo del ambiente (0-3) en un punto ahora."""
    if not pro or not pro.get("pasos"): return lambda a, b: None
    k = min(range(len(pro["pasos"])), key=lambda i: abs(pro["pasos"][i] - ahora))
    if abs(pro["pasos"][k] - ahora) > 3 * 3600: return lambda a, b: None
    gr = pro["grilla"]; fila = gr["g"][k]
    def f(a, b):
        i = round((a - gr["lat0"]) / gr["d"]); j = round((b - gr["lon0"]) / gr["d"])
        if not (0 <= i < gr["nlat"] and 0 <= j < gr["nlon"]): return None
        vals = [int(fila[x * gr["nlon"] + y]) for x in (i - 1, i, i + 1) for y in (j - 1, j, j + 1) if 0 <= x < gr["nlat"] and 0 <= y < gr["nlon"]]
        return max(vals) if vals else None                     # la celda y sus vecinas: la tormenta pudo moverse
    return f

def granizo_vivo(t, env):
    """Granizo estimado en vivo para una tormenta (0 bajo · 1 moderado · 2 alto · 3 muy alto): intensidad de rayos,
    salto de rayos y el ambiente que pronostican los modelos en ese lugar."""
    base = 0 if t["n10"] < 20 else 1 if t["n10"] < 80 else 2
    if t.get("salto"): base += 1
    e = env(t["lat"], t["lon"])
    if e is None: return min(base, 2)
    n = min(base, e + 1)
    if base >= 2 and e >= 2: n = 3
    return max(0, min(3, n))

def nube_fria():
    """Función que da la temperatura mínima (K) de la cima de la nube a 15 km o menos de un punto, según la última imagen
    infrarroja (canal 13) de GOES-19. None si no hay imagen de menos de 45 min. Corrige el corrimiento con que el satélite
    ve las nubes altas (a unos 13 km de altura)."""
    import numpy as np, netCDF4, agente_lluvia as al
    clave = al.ultimo_archivo()
    if not clave or time.time() - al.inicio(clave) > 45 * 60: return None
    ds = netCDF4.Dataset("c13.nc", memory=al.bajar_c13(clave)); v = ds.variables["CMI"]
    xs = ds.variables["x"][:].astype("float64"); ys = ds.variables["y"][:].astype("float64"); p = ds.variables["goes_imager_projection"]
    re_, rp = float(p.semi_major_axis), float(p.semi_minor_axis); H = float(p.perspective_point_height) + re_
    l0 = float(p.longitude_of_projection_origin); e2 = (re_ ** 2 - rp ** 2) / re_ ** 2
    yy, xx = np.mgrid[-20:21, -20:21] * 1.0
    def f(la, lo):
        g = math.acos(math.cos(math.radians(la)) * math.cos(math.radians(lo - l0)))
        d = 13 * math.tan(math.atan(math.sin(g) / (math.cos(g) - re_ / H)))                # km que hay que correrse, alejándose del satélite
        dy, dx = la, (lo - l0) * math.cos(math.radians(la)); n = math.hypot(dx, dy) or 1
        a, o = math.radians(la + d / 111.2 * dy / n), math.radians(lo + d / 111.2 * dx / n / math.cos(math.radians(la)) - l0)
        pc = math.atan((rp / re_) ** 2 * math.tan(a)); rc = rp / math.sqrt(1 - e2 * math.cos(pc) ** 2)
        sx, sy, sz = H - rc * math.cos(pc) * math.cos(o), -rc * math.cos(pc) * math.sin(o), rc * math.sin(pc)
        i = round((math.asin(-sy / math.sqrt(sx * sx + sy * sy + sz * sz)) - xs[0]) / (xs[1] - xs[0]))
        j = round((math.atan(sz / sx) - ys[0]) / (ys[1] - ys[0]))
        if not (20 <= i < v.shape[1] - 20 and 20 <= j < v.shape[0] - 20): return None
        q = np.ma.filled(v[j - 20:j + 21, i - 20:i + 21].astype("float32"), np.nan)
        # tamaño real del píxel (2 km bajo el satélite, más hacia el borde)
        px = np.hypot(xx * 2 / max(.3, math.cos(math.radians(abs(lo - l0)))), yy * 2 / math.cos(math.radians(abs(la) * 1.15)))
        q = q[px <= 15]; q = q[np.isfinite(q)]
        return float(q.min()) if len(q) else None
    return f

def pasa_filtro(n, k):
    """¿Alcanza para decir granizo? n = rayos a GZ_KM o menos en 10 min; k = temperatura de la nube (None = sin imagen: decide solo la cantidad de rayos)."""
    return n >= GZ_RAYOS and (k is None or k < GZ_NUBE)

def nucleos(rayos10, tormentas, nube):
    """Los lugares donde el filtro se cumple (para pintarlos en el mapa en vez de la tormenta entera, que puede medir 300 km)."""
    import numpy as np
    if len(rayos10) < GZ_RAYOS: return []
    P = np.array([(r[0], r[1]) for r in rayos10]); cos = np.cos(np.radians(P[:, 0]))
    cerca = lambda a, o: np.hypot((P[:, 0] - a) * 111.2, (P[:, 1] - o) * 111.2 * cos)
    cta = np.array([(cerca(a, o) <= GZ_KM).sum() for a, o in P]); out = []
    while len(out) < 200 and cta.max() >= GZ_RAYOS:
        i = int(cta.argmax()); a, o = P[i]; n = int(cta[i]); d = cerca(a, o); cta[d <= 1.5 * GZ_KM] = 0
        en = [t for t in tormentas if t["gr"] >= 2 and km(a, o, t["lat"], t["lon"]) <= t["radio"] + 15]
        if not en: continue
        k = nube(a, o) if nube else None
        if not pasa_filtro(n, k): continue
        t = max(en, key=lambda t: t["gr"])
        out.append({"lat": round(float(a), 2), "lon": round(float(o), 2), "n10": n, "gr": t["gr"], "radio": GZ_KM, **({"k": round(k)} if k else {}),
                    **{x: t[x] for x in ("vel", "hacia", "dlat", "dlon") if x in t}})
    return out

def ciudades_us():
    m = json.load(open(os.path.join(RAIZ, "ciudades_mundo.json"), encoding="utf-8"))
    return [c for c in m["ciudades"] if c.get("pais") in ("us", "ca")]

def resumir(todos, ciudades_lista, ahora, ultimo, n_archivos, env, primero=lambda a, b: True, filtrar=False, nube=None):
    """Arma el resumen de una zona: rayos de los últimos 15 min, tormentas con su movimiento y el dato de cada ciudad.
    Con filtrar, gv >= 2 (granizo) sale solo si se cumple pasa_filtro sobre la ciudad; si no, queda gv 1 con "f" = el nivel de la
    tormenta: tormenta fuerte con rayos, encima o llegando, sin señal clara de granizo (la usa api/granizo_vivo.php)."""
    rayos = [r for r in todos if r[2] >= ahora - VENTANA_MIN * 60]
    tormentas = agrupar(todos, ahora)
    for t in tormentas: t["gr"] = granizo_vivo(t, env)
    ciudades = {}
    for c in ciudades_lista:
        n15 = n10 = c10 = 0; cerca = None
        for a, b, t in rayos:
            d = km(c["lat"], c["lon"], a, b)
            if d <= RADIO_KM:
                n15 += 1; n10 += t >= ahora - 600; c10 += t >= ahora - 600 and d <= GZ_KM
                cerca = d if cerca is None else min(cerca, d)
        info = {"n15": n15, "n10": n10, "km": round(cerca)} if n15 else {}
        ll = llegada(c, tormentas)
        if ll: info["llega"] = ll
        enc = [t["gr"] for t in tormentas if km(c["lat"], c["lon"], t["lat"], t["lon"]) <= t["radio"] + 15]   # tormentas encima de la ciudad
        gv = max(enc) if enc else (ll.get("gr") if ll else None)
        if gv: info["gv"] = {"n": gv, "min": 0 if enc else ll["min"]}
        if filtrar:
            sobre = max(enc) if enc else 0; viene = (ll or {}).get("gr", 0)
            if max(sobre, viene) >= 2:
                k = nube(c["lat"], c["lon"]) if nube else None
                x = {"c10": c10, **({"k": round(k)} if k else {})}
                if sobre >= 2 and pasa_filtro(c10, k): info["gv"].update(x)
                else: info["gv"] = {"n": 1, "f": sobre if sobre >= 2 else viene, "min": 0 if sobre >= 2 else ll["min"], **x}
        if info: ciudades[c["slug"]] = info
    rayos.sort(key=lambda r: -r[2])
    out = {"t": int(ahora), "ultimo": int(ultimo), "ventana_min": VENTANA_MIN, "radio_km": RADIO_KM, "archivos": n_archivos, "total": len(rayos),
           "fuente": "NOAA GOES-19 GLM", "ciudades": ciudades,
           "tormentas": [{k: t[k] for k in ("lat", "lon", "n10", "n", "radio", "vel", "hacia", "salto", "gr", "dlat", "dlon") if k in t} for t in (sorted(tormentas, key=lambda t: not primero(t["lat"], t["lon"])))[:120]],
           "rayos": [[round(a, 2), round(b, 2), max(0, int((ahora - t) / 60))] for a, b, t in sorted(rayos, key=lambda r: not primero(r[0], r[1]))[:MAX_PUNTOS]]}
    if filtrar:
        out["filtro"] = "rayos+nube" if nube else "rayos"
        out["granizo"] = nucleos([r for r in rayos if r[2] >= ahora - 600], tormentas, nube)
        print(f"filtro {out['filtro']} · núcleos de granizo {len(out['granizo'])} · ciudades con granizo {sum(1 for v in ciudades.values() if v.get('gv', {}).get('n', 0) >= 2)} · solo tormenta fuerte {sum(1 for v in ciudades.values() if 'f' in v.get('gv', {}))}")
    print(f"rayos en la zona {len(rayos)} · tormentas {len(tormentas)} (con movimiento {sum(1 for t in tormentas if 'vel' in t)}) · ciudades con dato {len(ciudades)} · llegadas {sum(1 for v in ciudades.values() if 'llega' in v)}")
    return out

def main():
    salida = sys.argv[1] if len(sys.argv) > 1 else os.path.join(RAIZ, "rayos.json")
    salida_us = sys.argv[2] if len(sys.argv) > 2 else None
    ahora = time.time(); u = datetime.datetime.fromtimestamp(ahora, datetime.timezone.utc)
    claves = []
    for dt in (u - datetime.timedelta(hours=1), u):
        claves += listar(f"GLM-L2-LCFA/{dt:%Y}/{dt:%j}/{dt:%H}/")
    claves = sorted({c for c in claves if (inicio(c) or 0) >= ahora - VENTANA_MOV * 60})
    with ThreadPoolExecutor(8) as ex: bajados = list(ex.map(traer, claves))
    cajas = (CAJA, CAJA_US) if salida_us else (CAJA,)
    todos = [r for c, d in bajados for r in leer(c, d, cajas)]
    try: pro = json.loads(bajar(PRONOSTICO_URL, timeout=15))
    except Exception: pro = None
    env = entorno(pro, ahora)
    ultimo = max([inicio(c) for c in claves], default=0)
    print(f"archivos {len(claves)} · último dato hace {int((ahora - ultimo) / 60) if ultimo else '?'} min")
    try: nube = nube_fria()
    except Exception as e: print("sin imagen de nubes, el filtro de granizo usa solo rayos:", type(e).__name__, e); nube = None
    sur = [r for r in todos if en_caja(r[0], r[1], CAJA)]
    out = resumir(sur, json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8")), ahora, ultimo, len(claves), env, en_zona, filtrar=True, nube=nube)
    json.dump(out, open(salida, "w", encoding="utf-8"), separators=(",", ":"))
    if salida_us:
        us = [r for r in todos if en_caja(r[0], r[1], CAJA_US)]
        # sin filtro de granizo: se probó solo en Sudamérica
        # el pronóstico propio cubre solo el sur de Sudamérica: en EE.UU. el granizo en vivo sale solo de los rayos
        out = resumir(us, ciudades_us(), ahora, ultimo, len(claves), lambda a, b: None)
        json.dump(out, open(salida_us, "w", encoding="utf-8"), separators=(",", ":"))

if __name__ == "__main__":
    main()
