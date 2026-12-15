#!/usr/bin/env python3
"""Rayos del satélite europeo MTG-I1 (instrumento Lightning Imager, producto LI-2-LFL de EUMETSAT) sobre Sudáfrica,
que GOES-19 no ve. Escribe rayos_za.json con las mismas claves que rayos.json (mismo resumen de agente_rayos.py),
para las ciudades de Sudáfrica de ciudades_mundo.json.
EUMETSAT publica un archivo cada 10 min (todo el disco, ~1 min después de cerrar): con la ventana de 30 min entran 3-4.
Necesita la clave de la API de EUMETSAT en las variables EUMETSAT_KEY y EUMETSAT_SECRET (secretos del repositorio en
GitHub; la cuenta es la de Deik, api.eumetsat.int/api-key/). Sin clave no hace nada y termina bien.
Corre en GitHub Actions (necesita netCDF4). Uso: python3 agente_rayos_mtg.py salida_za.json"""
import sys, os, io, json, time, base64, zipfile, datetime, urllib.request, urllib.parse
import agente_rayos as ar

API = "https://api.eumetsat.int"
COLECCION = "EO:EUM:DAT:0691"            # MTG LI Level 2 Lightning Flashes (LFL), disco completo
CAJA_ZA = (-35.5, -21.5, 15.5, 33.5)     # Sudáfrica, Lesoto y Esuatini
FUENTE = "EUMETSAT MTG-I1 LI"


def pedir(url, datos=None, cab=None, timeout=60):
    req = urllib.request.Request(url, data=datos, headers=dict({"User-Agent": "HailAhead/1.0 (https://hailahead.com)"}, **(cab or {})))
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.read()


def token(clave, secreto):
    b = base64.b64encode(f"{clave}:{secreto}".encode()).decode()
    r = pedir(API + "/token", b"grant_type=client_credentials", {"Authorization": "Basic " + b,
                                                                 "Content-Type": "application/x-www-form-urlencoded"})
    return json.loads(r)["access_token"]


def buscar(desde):
    q = urllib.parse.urlencode({"format": "json", "pi": COLECCION, "dtstart": desde.strftime("%Y-%m-%dT%H:%M:%SZ"),
                                "c": 10, "si": 0, "sort": "start,time,1"})
    r = json.loads(pedir(f"{API}/data/search-products/1.0.0/os?{q}"))
    out = []
    for f in r.get("features", []):
        pid = f.get("id") or f.get("properties", {}).get("identifier")
        fecha = f.get("properties", {}).get("date", "")     # "inicio/fin"
        ini = fecha.split("/")[0] if fecha else ""
        if pid: out.append((pid, ini))
    return out


def bajar_producto(pid, tok):
    u = f"{API}/data/download/1.0.0/collections/{urllib.parse.quote(COLECCION, safe='')}/products/{urllib.parse.quote(pid, safe='')}"
    return pedir(u, cab={"Authorization": "Bearer " + tok}, timeout=180)


def segundos(var, t0):
    """Tiempos de la variable NetCDF en segundos epoch (si no se pueden leer, el inicio del archivo)."""
    import netCDF4
    try:
        v = var[:]
        d = netCDF4.num2date(v, var.units, only_use_cftime_datetimes=False, only_use_python_datetimes=True)
        return [x.replace(tzinfo=datetime.timezone.utc).timestamp() for x in d]
    except Exception:
        return None


def leer_zip(dato, t0):
    """Rayos (lat, lon, t) dentro de la caja de Sudáfrica de todos los NetCDF del producto."""
    import netCDF4
    o = []
    with zipfile.ZipFile(io.BytesIO(dato)) as z:
        for n in z.namelist():
            if not n.endswith(".nc"): continue
            try:
                ds = netCDF4.Dataset("x.nc", memory=z.read(n))
            except Exception as e:
                print("no se pudo abrir", n[-60:], e); continue
            vs = ds.variables
            if "latitude" not in vs or "longitude" not in vs: ds.close(); continue
            la = vs["latitude"][:]; lo = vs["longitude"][:]
            tv = next((vs[k] for k in ("flash_time", "time", "group_time") if k in vs), None)
            ts = segundos(tv, t0) if tv is not None else None
            for i in range(len(la)):
                try: a, b = float(la[i]), float(lo[i])
                except Exception: continue
                if ar.en_caja(a, b, CAJA_ZA):
                    o.append((a, b, ts[i] if ts and i < len(ts) else t0))
            ds.close()
    return o


def ciudades_za():
    m = json.load(open(os.path.join(ar.RAIZ, "ciudades_mundo.json"), encoding="utf-8"))
    return [c for c in m["ciudades"] if c.get("pais") == "za"]


def main():
    salida = sys.argv[1] if len(sys.argv) > 1 else "rayos_za.json"
    clave, secreto = os.environ.get("EUMETSAT_KEY", "").strip(), os.environ.get("EUMETSAT_SECRET", "").strip()
    if not clave or not secreto:
        print("MTG: sin clave de EUMETSAT (secretos EUMETSAT_KEY y EUMETSAT_SECRET): no se calculan rayos de Sudáfrica"); return 0
    ahora = time.time(); u = datetime.datetime.fromtimestamp(ahora, datetime.timezone.utc)
    tok = token(clave, secreto)
    prods = buscar(u - datetime.timedelta(minutes=ar.VENTANA_MOV + 10))
    todos, ultimo = [], 0
    for pid, ini in prods:
        try: t0 = datetime.datetime.fromisoformat(ini.replace("Z", "+00:00")).timestamp()
        except Exception: t0 = ahora
        try:
            todos += leer_zip(bajar_producto(pid, tok), t0)
            ultimo = max(ultimo, t0 + 600)
        except Exception as e:
            print("no se pudo bajar", pid[-60:], e)
    todos = [r for r in todos if r[2] >= ahora - ar.VENTANA_MOV * 60]
    print(f"MTG: productos {len(prods)} · rayos en Sudáfrica (30 min) {len(todos)} · último dato hace {int((ahora - ultimo) / 60) if ultimo else '?'} min")
    out = ar.resumir(todos, ciudades_za(), ahora, ultimo, len(prods), lambda a, b: None)
    out["fuente"] = FUENTE
    json.dump(out, open(salida, "w", encoding="utf-8"), separators=(",", ":"))
    return 0


if __name__ == "__main__":
    sys.exit(main())
