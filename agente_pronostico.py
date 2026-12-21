#!/usr/bin/env python3
"""Pronóstico propio de granizo, lluvia y viento para Argentina y Brasil con 4 modelos públicos y gratis:
  - ECMWF IFS (centro europeo, datos abiertos CC-BY-4.0: se puede usar comercialmente nombrando la fuente)
  - ECMWF AIFS (el modelo del mismo centro hecho con inteligencia artificial, misma licencia)
  - NOAA GFS (EE. UU., dominio público)
  - DWD ICON (servicio meteorológico alemán, opendata.dwd.de: uso comercial libre nombrando "Deutscher Wetterdienst")
Baja solo los campos necesarios (por rangos de bytes del índice) y calcula, por ciudad y en una grilla de 1°,
un nivel de granizo de 0 a 3 por modelo y el combinado (el nivel al que llega al menos la mitad de los modelos).
Corre en GitHub Actions cada hora (los modelos salen cada 6 horas; si no hay corrida nueva, no hace nada).
Uso: python3 agente_pronostico.py salida.json [anterior.json]"""
import sys, os, json, math, time, datetime, urllib.request, tempfile
from concurrent.futures import ThreadPoolExecutor

RAIZ = os.path.dirname(os.path.abspath(__file__))
CAJA = (-56.0, 6.0, -75.0, -34.0)          # lat mín, lat máx, lon mín, lon máx
UA = {"User-Agent": "AvisoSul/1.0 https://avisosul.com"}
ECMWF = "https://data.ecmwf.int/forecasts"
NOMADS = "https://nomads.ncep.noaa.gov/cgi-bin/filter_gfs_0p25.pl"
DWD = "https://opendata.dwd.de/weather/nwp/v1/m/icon/p"   # estructura nueva de DWD (la vieja /icon/grib/ ya no existe)
HORAS = list(range(0, 73, 3)) + list(range(78, 121, 6))   # pasos de pronóstico (horas desde ahora, aprox.)

def bajar(url, rango=None, timeout=60, intentos=3):
    for k in range(intentos):
        try:
            h = dict(UA)
            if rango: h["Range"] = "bytes=%d-%d" % rango
            with urllib.request.urlopen(urllib.request.Request(url, headers=h), timeout=timeout) as r:
                return r.read()
        except urllib.error.HTTPError as e:
            if e.code == 404: return None
            time.sleep(2 + 3 * k)
        except Exception:
            time.sleep(2 + 3 * k)
    return None

# ---------- puntos: ciudades + grilla de 1° ----------
CIUDADES = json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8"))
GLAT = [CAJA[0] + i for i in range(int(CAJA[1] - CAJA[0]) + 1)]
GLON = [CAJA[2] + i for i in range(int(CAJA[3] - CAJA[2]) + 1)]
PUNTOS = [(c["lat"], c["lon"]) for c in CIUDADES] + [(a, b) for a in GLAT for b in GLON]

def valores(msg):
    """Del mensaje GRIB, los valores en cada punto (el más cercano de la grilla del modelo)."""
    import eccodes
    g = eccodes.codes_new_from_message(msg)
    try:
        ni = eccodes.codes_get(g, "Ni"); nj = eccodes.codes_get(g, "Nj")
        la1 = eccodes.codes_get(g, "latitudeOfFirstGridPointInDegrees"); lo1 = eccodes.codes_get(g, "longitudeOfFirstGridPointInDegrees")
        di = eccodes.codes_get(g, "iDirectionIncrementInDegrees"); dj = eccodes.codes_get(g, "jDirectionIncrementInDegrees")
        sube = eccodes.codes_get(g, "jScansPositively") == 1
        v = eccodes.codes_get_values(g); miss = eccodes.codes_get(g, "missingValue")
        out = []
        for a, b in PUNTOS:
            j = round((a - la1) / dj) if sube else round((la1 - a) / dj)
            i = round(((b - lo1) % 360) / di)
            x = v[j * ni + i] if 0 <= j < nj and 0 <= i < ni else None
            out.append(None if x is None or x == miss else float(x))
        return out
    finally:
        eccodes.codes_release(g)

# ---------- ECMWF (IFS y AIFS): índice JSON por paso, se bajan solo los campos pedidos ----------
def ultima_corrida(base, modelo, paso_max):
    ahora = datetime.datetime.now(datetime.timezone.utc)
    for atras in range(0, 36, 6):
        t = ahora - datetime.timedelta(hours=atras); h = (t.hour // 6) * 6
        if modelo == "ifs" and h in (6, 18) and paso_max > 90: h -= 6      # las corridas 06 y 18 llegan solo a 90 h
        d = t.strftime("%Y%m%d")
        url = f"{base}/{d}/{h:02d}z/{modelo}/0p25/oper/{d}{h:02d}0000-{paso_max}h-oper-fc.index"
        if bajar(url, timeout=20): return datetime.datetime(t.year, t.month, t.day, h, tzinfo=datetime.timezone.utc)
    return None

def ecmwf_paso(corr, modelo, paso, pedidos):
    d = corr.strftime("%Y%m%d"); h = corr.hour
    pre = f"{ECMWF}/{d}/{h:02d}z/{modelo}/0p25/oper/{d}{h:02d}0000-{paso}h-oper-fc"
    idx = bajar(pre + ".index", timeout=30)
    if not idx: return {}
    res = {}
    for l in idx.decode().splitlines():
        j = json.loads(l); clave = (j["param"], str(j.get("levelist", "")))
        if clave in pedidos:
            m = bajar(pre + ".grib2", (j["_offset"], j["_offset"] + j["_length"] - 1))
            if m: res[clave] = valores(m)
    return res

# ---------- GFS: filtro de NOMADS (recorte de la región, pocos KB por paso) ----------
def gfs_corrida():
    ahora = datetime.datetime.now(datetime.timezone.utc)
    for atras in range(3, 36, 6):
        t = ahora - datetime.timedelta(hours=atras); h = (t.hour // 6) * 6; d = t.strftime("%Y%m%d")
        u = f"{NOMADS}?dir=%2Fgfs.{d}%2F{h:02d}%2Fatmos&file=gfs.t{h:02d}z.pgrb2.0p25.f120&var_CAPE=on&lev_surface=on&subregion=&toplat=7&leftlon=284&rightlon=327&bottomlat=-57"
        if bajar(u, timeout=30): return datetime.datetime(t.year, t.month, t.day, h, tzinfo=datetime.timezone.utc)
    return None

def gfs_paso(corr, paso):
    d = corr.strftime("%Y%m%d"); h = corr.hour
    u = (f"{NOMADS}?dir=%2Fgfs.{d}%2F{h:02d}%2Fatmos&file=gfs.t{h:02d}z.pgrb2.0p25.f{paso:03d}&var_CAPE=on&lev_surface=on&var_HGT=on"
         f"&lev_0C_isotherm=on&var_CPRAT=on&var_GUST=on&var_PRATE=on&subregion=&toplat=7&leftlon=284&rightlon=327&bottomlat=-57")
    dato = bajar(u, timeout=60)
    if not dato: return {}
    import eccodes
    res = {}; f = tempfile.TemporaryFile(); f.write(dato); f.seek(0)
    while True:
        g = eccodes.codes_grib_new_from_file(f)
        if g is None: break
        n = eccodes.codes_get(g, "shortName"); lv = eccodes.codes_get(g, "typeOfLevel")
        m = eccodes.codes_get_message(g); eccodes.codes_release(g)
        res[(n, lv)] = valores(m)
    return res

# ---------- DWD ICON global: grilla de triángulos (no regular), un archivo GRIB2 por campo y paso ----------
# Se baja una vez la latitud y longitud de cada celda (CLAT/CLON) y se busca la celda más cercana a cada punto.
ICON_IDX = None
import threading
ICON_LOCK = threading.Lock()      # eccodes no es seguro con varios hilos decodificando grillas grandes: se baja en paralelo, se decodifica de a uno
ICON_HASTA = None                 # tope de tiempo para ICON: si DWD está lento, se sigue con los otros 3 modelos

def icon_url(corr, campo, paso=0):
    return f"{DWD}/{campo.upper()}/r/{corr.strftime('%Y-%m-%dT%H:%M')}/s/PT{paso:03d}H00M.grib2"   # CLAT y CLON van en el paso 0

def icon_corrida():
    ahora = datetime.datetime.now(datetime.timezone.utc)
    for atras in range(3, 30, 6):
        t = ahora - datetime.timedelta(hours=atras); h = (t.hour // 6) * 6
        c = datetime.datetime(t.year, t.month, t.day, h, tzinfo=datetime.timezone.utc)
        if bajar(icon_url(c, "cape_ml", 120), timeout=30, intentos=1): return c   # 00/12 llegan a 180 h y 06/18 a 120 h
    return None

def icon_campo(url):
    import eccodes
    if ICON_HASTA and time.time() > ICON_HASTA: return None
    dato = bajar(url, timeout=90, intentos=2)
    if not dato: return None
    with ICON_LOCK:
        g = eccodes.codes_new_from_message(dato)
        try: return eccodes.codes_get_values(g)
        finally: eccodes.codes_release(g)

def icon_indices(corr):
    """Índice de la celda ICON más cercana a cada punto (solo se miran las celdas de la caja, con margen)."""
    import numpy as np
    la = icon_campo(icon_url(corr, "clat")); lo = icon_campo(icon_url(corr, "clon"))
    if la is None or lo is None: return None
    la = np.asarray(la); lo = np.asarray(lo)
    if np.abs(la).max() < 3.2: la = np.degrees(la); lo = np.degrees(lo)     # por si vinieran en radianes
    lo = (lo + 180) % 360 - 180
    sel = np.where((la > CAJA[0] - 1) & (la < CAJA[1] + 1) & (lo > CAJA[2] - 1) & (lo < CAJA[3] + 1))[0]
    sla, slo = la[sel], lo[sel]; co = np.cos(np.radians(sla))
    print("icon: celdas en la caja", len(sel), flush=True)
    return [int(sel[np.argmin((sla - a) ** 2 + ((slo - b) * co) ** 2)]) for a, b in PUNTOS]

def icon_paso(corr, paso):
    t0 = time.time(); res = {}
    for campo in ("cape_ml", "rain_con", "hzerocl"):
        v = icon_campo(icon_url(corr, campo, paso))
        if v is not None: res[campo] = [None if x == 9999 else float(x) for x in (v[i] for i in ICON_IDX)]   # 9999 = sin dato
    print(f"icon: paso {paso} en {time.time() - t0:.0f} s", flush=True)
    return res

# ---------- índices de granizo (0 bajo, 1 moderado, 2 alto, 3 muy alto) ----------
def nivel_cape(cape, fzl, conv):
    if cape is None: return None
    n = 0 if cape < 500 else 1 if cape < 1500 else 2 if cape < 2500 else 3
    if fzl is not None and fzl > 4800 and n > 0: n -= 1          # congelamiento muy alto: la piedra se derrite antes de llegar
    if conv is not None and conv < 0.3: n = min(n, 1)             # sin lluvia convectiva el modelo no dispara tormentas
    return n

AIFS_MULT = 1   # AIFS da la lluvia convectiva acumulada en mm (kg/m²), IFS en metros

def nivel_aifs(cp3):
    if cp3 is None: return None
    return 0 if cp3 < 0.5 else 1 if cp3 < 3 else 2               # AIFS no da energía (CAPE): solo convección, tope en 2

def fzl_de(t7, t5, z7, z5):
    """Altura aproximada de 0 °C entre 700 y 500 hPa (geopotencial en m²/s² → metros)."""
    if None in (t7, t5, z7, z5): return None
    t7 -= 273.15; t5 -= 273.15; h7 = z7 / 9.80665; h5 = z5 / 9.80665
    if t7 <= 0: return h7 - (0 - t7) * 150                       # ya bajo cero a 700 hPa: congelamiento bajo
    if t5 >= 0: return h5 + 500
    return h7 + (h5 - h7) * t7 / (t7 - t5)

def main():
    global ICON_IDX, ICON_HASTA
    salida = sys.argv[1]; ant = json.load(open(sys.argv[2])) if len(sys.argv) > 2 and os.path.exists(sys.argv[2]) else {}
    ifs = ultima_corrida(ECMWF, "ifs", 120); aifs = ultima_corrida(ECMWF, "aifs-single", 120); gfs = gfs_corrida(); icon = icon_corrida()
    corr = {"ifs": ifs.isoformat() if ifs else None, "aifs": aifs.isoformat() if aifs else None, "gfs": gfs.isoformat() if gfs else None,
            "icon": icon.isoformat() if icon else None}
    print("corridas", corr, flush=True); T0 = time.time()
    if ant.get("corridas") == corr and "--forzar" not in sys.argv:
        print("sin corridas nuevas"); json.dump(ant, open(salida, "w"), separators=(",", ":")); return
    base = max([x for x in (ifs, aifs, gfs) if x] or [datetime.datetime.now(datetime.timezone.utc)])
    validos = [base + datetime.timedelta(hours=h) for h in HORAS]
    NP = len(PUNTOS)
    def paso_de(c, v, maxh):
        if not c: return None
        p = int((v - c).total_seconds() // 3600)
        return p if 3 <= p <= maxh and p % 3 == 0 else None

    # IFS: campos instantáneos + acumulados (lluvia convectiva cp y total tp, en metros desde el inicio)
    PED = {("mucape", ""), ("cp", ""), ("tp", ""), ("10fg", ""), ("t", "700"), ("t", "500"), ("gh", "700"), ("gh", "500")}
    def tarea_ifs(v):
        p = paso_de(ifs, v, 120)
        if p is None: return v, None, None
        a = ecmwf_paso(ifs, "ifs", p, PED); b = ecmwf_paso(ifs, "ifs", p - 3, {("cp", ""), ("tp", "")}) if p > 3 else {}
        return v, a, b
    def tarea_aifs(v):
        p = paso_de(aifs, v, 120)
        if p is not None and p % 6: p += 3                     # AIFS sale cada 6 h: el paso intermedio usa el bloque de 6 h que lo contiene
        if p is not None and p > 120: p = None
        if p is None: return v, None, None
        return v, ecmwf_paso(aifs, "aifs-single", p, {("cp", "")}), (ecmwf_paso(aifs, "aifs-single", p - 6, {("cp", "")}) if p > 6 else {})
    def tarea_gfs(v):
        p = paso_de(gfs, v, 120)
        return v, (gfs_paso(gfs, p) if p is not None else None)
    I_cache = {}
    def icon_de(p):
        if p not in I_cache: I_cache[p] = icon_paso(icon, p) if p > 0 else {}
        return I_cache[p]
    def tarea_icon(v):
        p = paso_de(icon, v, 120)
        if p is None: return v, None, None
        return v, icon_de(p), icon_de(p - 3)
    with ThreadPoolExecutor(8) as ex:
        R_ifs = {v: (a, b) for v, a, b in ex.map(tarea_ifs, validos)}
        R_aifs = {v: (a, b) for v, a, b in ex.map(tarea_aifs, validos)}
        R_gfs = {v: a for v, a in ex.map(tarea_gfs, validos)}
    print("listos ifs/aifs/gfs %.0f s" % (time.time() - T0), flush=True)
    if icon:
        t0 = time.time()
        try: ICON_IDX = icon_indices(icon)
        except Exception as e: print("icon: sin grilla", e)
        print(f"icon: grilla en {time.time() - t0:.0f} s", flush=True)
        if not ICON_IDX: icon = None
    ICON_HASTA = time.time() + 600
    with ThreadPoolExecutor(6) as ex:
        R_icon = {v: (a, b) for v, a, b in ex.map(tarea_icon, validos)} if icon else {}

    def dif(a, b, k, i, horas, mult=1000):
        x = (a or {}).get(k); y = (b or {}).get(k) if b is not None else None
        if not x or x[i] is None: return None
        y0 = y[i] if y and y[i] is not None else 0.0
        return max(0.0, (x[i] - y0) * mult) * 3 / horas          # mm cada 3 h
    pasos = []
    for v in validos:
        a, b = R_ifs.get(v) or (None, None); c, d = R_aifs.get(v) or (None, None); g = R_gfs.get(v); e, f = R_icon.get(v) or (None, None)
        if not a and not c and not g and not e: continue
        Li, La, Lg, Ln, Lc, Ll, Lv = [], [], [], [], [], [], []
        for i in range(NP):
            ni = na = ng = nn = None; mm = vv = None
            if a:
                cape = a.get(("mucape", ""), [None] * NP)[i]
                fz = fzl_de(*(a.get(k, [None] * NP)[i] for k in (("t", "700"), ("t", "500"), ("gh", "700"), ("gh", "500"))))
                ni = nivel_cape(cape, fz, dif(a, b, ("cp", ""), i, 3)); mm = dif(a, b, ("tp", ""), i, 3); vv = a.get(("10fg", ""), [None] * NP)[i]
            if c: na = nivel_aifs(dif(c, d, ("cp", ""), i, 6, AIFS_MULT))
            if g:
                cpr = g.get(("cprat", "surface"), [None] * NP)[i]
                ng = nivel_cape(g.get(("cape", "surface"), [None] * NP)[i], g.get(("gh", "isothermZero"), [None] * NP)[i], cpr * 10800 if cpr is not None else None)
                if mm is None and g.get(("prate", "surface")): x = g[("prate", "surface")][i]; mm = x * 10800 if x is not None else None
                if vv is None and g.get(("gust", "surface")): vv = g[("gust", "surface")][i]
            if e and e.get("cape_ml"):
                nn = nivel_cape(e["cape_ml"][i], (e.get("hzerocl") or [None] * NP)[i], dif(e, f, "rain_con", i, 3, 1))
            ls = sorted(x for x in (ni, na, ng, nn) if x is not None)
            comb = ls[len(ls) // 2] if len(ls) >= 3 else (max(ls) if len(ls) == 2 and ls[1] - ls[0] <= 1 and ls[0] > 0 else (ls[0] if ls else 0))
            Lc.append(str(comb)); Li.append("-" if ni is None else str(ni)); La.append("-" if na is None else str(na)); Lg.append("-" if ng is None else str(ng)); Ln.append("-" if nn is None else str(nn))
            Ll.append(None if mm is None else round(mm, 1)); Lv.append(None if vv is None else round(vv * 3.6))
        pasos.append({"t": int(v.timestamp()), "g": "".join(Lc), "i": "".join(Li), "a": "".join(La), "f": "".join(Lg), "n": "".join(Ln), "mm": Ll, "vk": Lv})
    nc = len(CIUDADES)
    out = {"t": int(time.time()), "corridas": corr, "fuentes": "ECMWF IFS y AIFS (CC-BY-4.0), NOAA GFS, DWD ICON (Deutscher Wetterdienst)",
           "pasos": [p["t"] for p in pasos],
           "ciudades": {c["slug"]: {"g": "".join(p["g"][k] for p in pasos), "i": "".join(p["i"][k] for p in pasos), "a": "".join(p["a"][k] for p in pasos),
                                    "f": "".join(p["f"][k] for p in pasos), "n": "".join(p["n"][k] for p in pasos), "mm": [p["mm"][k] for p in pasos], "vk": [p["vk"][k] for p in pasos]}
                        for k, c in enumerate(CIUDADES)},
           "grilla": {"lat0": GLAT[0], "lon0": GLON[0], "d": 1, "nlat": len(GLAT), "nlon": len(GLON), "g": [p["g"][nc:] for p in pasos]}}
    json.dump(out, open(salida, "w"), separators=(",", ":"))
    print(f"pasos {len(pasos)} · ciudades {nc} · puntos {NP}")

if __name__ == "__main__":
    main()
