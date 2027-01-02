#!/usr/bin/env python3
"""Aviso Sul - agente 3: condiciones de ahora y de la proxima hora para la pagina.

Lee el pronostico por coordenadas de MET Norway (Locationforecast 2.0, licencia CC BY 4.0,
uso comercial permitido con atribucion) y escribe datos/<ciudad>_tiempo.json.
Es un MODELO de pronostico, no una medicion de estacion: la pagina lo dice.

[M] Estructura leida el 24/11/2026: properties.timeseries[].time (UTC), .data.instant.details
    (air_temperature, relative_humidity, wind_speed en m/s), .data.next_1_hours.summary.symbol_code
    y .details.precipitation_amount.
[M] MET Norway exige un User-Agent con datos de contacto; sin eso responde 403.
    PENDIENTE: poner el correo real de Aviso Sul en AVISOSUL_CONTACTO.
"""
import datetime as dt, json, os, sys, urllib.request

import invierno

API = "https://api.met.no/weatherapi/locationforecast/2.0/complete?lat={lat}&lon={lon}"   # complete = compact + probabilidad de lluvia
CONTACTO = os.environ.get("AVISOSUL_CONTACTO") or "https://avisosul.com"
_RUTA = os.path.join(os.path.dirname(os.path.abspath(__file__)), "ciudades.json")
CIUDADES = {c["slug"]: (c["lat"], c["lon"], c.get("tz") or ("America/Argentina/Buenos_Aires" if c["pais"] == "ar" else "America/Sao_Paulo"))
            for c in json.load(open(_RUTA, encoding="utf-8"))}
# Proximas 24 horas con probabilidad de lluvia y rafagas. [M] El plan gratuito de Open-Meteo es solo para uso
# no comercial: hay que contratar su licencia antes de cobrar o pautar. Si falla, la pagina oculta la tira.
OM = ("https://avisosul.com/api/om.php?latitude={lat}&longitude={lon}&hourly=temperature_2m,"
      "precipitation_probability,precipitation,wind_gusts_10m,weather_code&forecast_hours=168&timezone={tz}")
WMO = [((95, 96, 99), "⛈️"), ((80, 81, 82, 61, 63, 65, 66, 67), "🌧️"), ((51, 53, 55, 56, 57), "🌦️"), ((71, 73, 75, 77, 85, 86), "🌨️"),
       ((45, 48), "🌫️"), ((3,), "☁️"), ((2,), "⛅"), ((1,), "🌤️"), ((0,), "☀️")]


def horas(doc):
    h = doc["hourly"]
    ico = lambda c: next((i for cs, i in WMO if c in cs), "")
    return [{"h": t[11:13] + "h", "temp": round(h["temperature_2m"][n]), "prob": h["precipitation_probability"][n],
             "racha": round(h["wind_gusts_10m"][n]), "ico": ico(h["weather_code"][n])} for n, t in enumerate(h["time"][:24])]


def horas7(doc):
    """7 días hora a hora (hora local, probabilidad de lluvia, temperatura, ícono, mm): la vista en vivo lo muestra al tocar un día.
    18/12/2026: faltaban los mm. om.php es MET Norway, que no da probabilidad fuera de Escandinavia (llega None): sin mm la
    vista no marcaba ninguna lluvia en el hora a hora. Ahora la vista estima la probabilidad con estos mm."""
    h = doc["hourly"]
    ico = lambda c: next((i for cs, i in WMO if c in cs), "")
    pr = h.get("precipitation") or [None] * len(h["time"])
    return [[t[:13], h["precipitation_probability"][n], None if h["temperature_2m"][n] is None else round(h["temperature_2m"][n]), ico(h["weather_code"][n]),
             None if pr[n] is None else round(pr[n], 1)]
            for n, t in enumerate(h["time"])]
LOCAL = dt.timezone(dt.timedelta(hours=-3))

# (clave dentro del symbol_code, texto pt, texto es, icono) - se evalua en orden
TABLA = [
    ("thunder", "Trovoadas", "Tormenta eléctrica", "⛈️"), ("heavyrain", "Chuva forte", "Lluvia fuerte", "🌧️"),
    ("lightrain", "Chuva fraca", "Lluvia débil", "🌦️"), ("rain", "Chuva", "Lluvia", "🌧️"),
    ("sleet", "Chuva com neve", "Aguanieve", "🌨️"), ("snow", "Neve", "Nieve", "🌨️"), ("fog", "Nevoeiro", "Niebla", "🌫️"),
    ("partlycloudy", "Parcialmente nublado", "Parcialmente nublado", "⛅"), ("cloudy", "Nublado", "Nublado", "☁️"),
    ("fair", "Poucas nuvens", "Algo nublado", "🌤️"), ("clearsky", "Céu limpo", "Despejado", "☀️"),
]


def describir(code):
    noche = (code or "").endswith("_night")
    for clave, pt, es, ico in TABLA:
        if clave in (code or ""):
            if noche and ico in ("☀️", "🌤️", "⛅"):
                ico = "🌙"
            return {"code": code, "pt": pt, "es": es, "ico": ico}
    return {"code": code or "", "pt": "", "es": "", "ico": ""}


def leer(origen):
    if os.path.exists(origen):
        return json.load(open(origen, encoding="utf-8"))
    req = urllib.request.Request(origen, headers={"User-Agent": f"AvisoSul/0.1 {CONTACTO}"})
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.load(r)


def resumen(doc, ahora):
    serie = doc["properties"]["timeseries"]
    hora = ahora.astimezone(dt.timezone.utc).replace(minute=0, second=0, microsecond=0)
    i = next((n for n, p in enumerate(serie) if dt.datetime.fromisoformat(p["time"].replace("Z", "+00:00")) >= hora), None)
    if i is None or i + 1 >= len(serie):
        return None
    act, sig = serie[i]["data"], serie[i + 1]["data"]
    d = act["instant"]["details"]
    n1 = lambda x: x.get("next_1_hours") or {}
    # horas desde ahora (0 = esta hora) con tormenta eléctrica en el pronóstico, en las próximas 6: la usa
    # api/anuncios_auto.php para prender campañas por pronóstico donde no hay rayos del satélite (Australia)
    tormenta = [k for k in range(6) if i + k < len(serie) and "thunder" in (n1(serie[i + k]["data"]).get("summary", {}).get("symbol_code") or "")]
    return {
        "actualizado": ahora.isoformat(timespec="seconds"), "fuente": "MET Norway", "tormenta": tormenta,
        "temp": round(d["air_temperature"]), "humedad": round(d.get("relative_humidity", 0)),
        "viento_kmh": round(d.get("wind_speed", 0) * 3.6), "viento_dir": round(d.get("wind_from_direction", 0)),
        "ahora": describir(n1(act).get("summary", {}).get("symbol_code")),
        "prox": dict(describir(n1(sig).get("summary", {}).get("symbol_code")),
                     mm=n1(sig).get("details", {}).get("precipitation_amount", 0),
                     temp=round(sig["instant"]["details"]["air_temperature"])),
    }


# Proximos 7 dias, del mismo documento de MET Norway: maxima y minima, lluvia del dia y el peor tiempo del dia
# (si hay tormenta a la noche, el dia lleva rayo). [M] La serie es horaria unos 2-3 dias y despues cada 6 horas.
PEOR = [("thunder", "tormenta"), ("heavyrain", "lluvia"), ("lightrain", "llovizna"), ("drizzle", "llovizna"),
        ("rain", "lluvia"), ("sleet", "nieve"), ("snow", "nieve"), ("fog", "niebla"), ("partlycloudy", "solnube"),
        ("cloudy", "nube"), ("fair", "solnube"), ("clearsky", "sol")]


RANGO = ["tormenta", "lluvia", "llovizna", "nieve", "niebla", "nube", "solnube", "sol"]  # de peor a mejor


def _peor(code):
    k = next((k for clave, k in PEOR if clave in (code or "")), None)
    return RANGO.index(k) if k else len(RANGO)


def dias(doc, ahora, LOCAL=LOCAL):
    hoy = ahora.astimezone(LOCAL).date()
    out = {}
    for p in doc["properties"]["timeseries"]:
        t = dt.datetime.fromisoformat(p["time"].replace("Z", "+00:00")).astimezone(LOCAL)
        d = p["data"]
        if t.date() < hoy:
            continue
        x = out.setdefault(t.date(), {"t": [], "mm": 0.0, "peor": len(RANGO)})
        x["t"].append(d["instant"]["details"]["air_temperature"])
        bloque = d.get("next_1_hours") or d.get("next_6_hours") or {}
        x["mm"] += bloque.get("details", {}).get("precipitation_amount", 0) or 0
        x["peor"] = min(x["peor"], _peor(bloque.get("summary", {}).get("symbol_code")))
    res = []
    for f in sorted(out)[:7]:
        x = out[f]
        if len(x["t"]) < 2 or x["peor"] >= len(RANGO):
            continue
        res.append({"f": f.isoformat(), "k": RANGO[x["peor"]], "mx": round(max(x["t"])), "mn": round(min(x["t"])),
                    "mm": round(x["mm"], 1)})
    return res



def h7_met(doc, LOCAL):
    """7 días por hora (por 6 h más adelante) con MET Norway: [hora local, % de lluvia o None, temp, ícono, mm].
    Respaldo de horas7() cuando Open-Meteo no contesta (límite diario)."""
    out = []
    lim = dt.datetime.now(LOCAL) - dt.timedelta(hours=1)
    for p in doc["properties"]["timeseries"]:
        t = dt.datetime.fromisoformat(p["time"].replace("Z", "+00:00")).astimezone(LOCAL)
        if t < lim or t > lim + dt.timedelta(days=7):
            continue
        d = p["data"]
        b = d.get("next_1_hours") or d.get("next_6_hours") or {}
        det = b.get("details", {})
        prob = det.get("probability_of_precipitation")
        if prob is None and d.get("next_6_hours"):
            prob = d["next_6_hours"].get("details", {}).get("probability_of_precipitation")
        out.append([t.strftime("%Y-%m-%dT%H"), None if prob is None else round(prob), round(d["instant"]["details"]["air_temperature"]),
                    describir(b.get("summary", {}).get("symbol_code"))["ico"], round(det.get("precipitation_amount", 0) or 0, 1)])
    return out


# [M] 24/12/2026: con 217 ciudades, una por una, el paso pasaba los 180 s del cron (código 124) cada vez que
# había muchas vencidas (por ejemplo después de una caída). Ahora se piden de a varias a la vez, primero las más
# viejas, y se deja de arrancar ciudades nuevas al llegar a PRESUPUESTO segundos (110, con margen para los pedidos en curso, que esperan hasta 30 s): las que faltan quedan para la
# vuelta siguiente y el paso termina bien. MET Norway acepta hasta 20 pedidos por segundo por cliente.
HILOS = int(os.environ.get("AVISOSUL_TIEMPO_HILOS") or 4)
PRESUPUESTO = int(os.environ.get("AVISOSUL_TIEMPO_SEG") or 110)


def _previo(slug):
    """Bloque "esc" de la vuelta anterior: guarda la nieve de las horas de esta noche que ya pasaron."""
    try: return json.load(open(os.path.join("datos", slug + "_tiempo.json"), encoding="utf-8")).get("esc")
    except (OSError, ValueError): return None


def una(slug, lat, lon, tz, prueba, ahora):
    from zoneinfo import ZoneInfo
    zl = ZoneInfo(tz)
    au = not tz.startswith(("America/Argentina", "America/Sao_Paulo"))   # fuera de AR/BR (Australia, EE.UU., Canadá, Sudáfrica): sin la tira de Open-Meteo, para no pasar su límite diario
    try:
        doc = leer(prueba or API.format(lat=lat, lon=lon))
        if prueba:
            ahora = dt.datetime.fromisoformat(doc["properties"]["timeseries"][0]["time"].replace("Z", "+00:00")).astimezone(LOCAL)
        r = resumen(doc, ahora)
        if r:
            r["dias"] = dias(doc, ahora, zl)
            r["h7"] = h7_met(doc, zl)
            if invierno.corresponde(float(lat), ahora):   # nieve, hielo y frío (Hail Ahead, 2/1/2027)
                r["inv"] = invierno.resumen(doc, zl, ahora)
                r["esc"] = invierno.escuela(doc, zl, ahora, _previo(slug))
    except Exception as e:  # si falla una ciudad no se escribe nada: la pagina oculta el bloque
        return f"{slug}: sin datos ({e})"
    nota = ""
    if r and not prueba and not au:
        try:
            om = leer(OM.format(lat=lat, lon=lon, tz=urllib.request.quote(tz, safe="")))
            r["horas"] = horas(om)
            r["h7"] = horas7(om)
        except Exception as e:
            nota = f"{slug}: sin proximas horas ({e})"
    if r:
        tmp = os.path.join("datos", slug + "_tiempo.json.tmp")
        json.dump(r, open(tmp, "w", encoding="utf-8"), ensure_ascii=False)
        os.replace(tmp, os.path.join("datos", slug + "_tiempo.json"))
    return nota or None


def main():
    import time
    from concurrent.futures import ThreadPoolExecutor
    t0 = time.time()
    prueba = sys.argv[1] if len(sys.argv) > 1 else None  # archivo JSON de ejemplo, para probar sin red
    ahora = dt.datetime.now(LOCAL)
    os.makedirs("datos", exist_ok=True)
    # cada ciudad se actualiza cada ~25 min (no cada 10) para no pasar el limite diario de Open-Meteo
    edad = lambda s: os.path.getmtime(os.path.join("datos", s + "_tiempo.json")) if os.path.exists(os.path.join("datos", s + "_tiempo.json")) else 0
    vencidas = [s for s in CIUDADES if prueba or (time.time() - edad(s)) >= 25 * 60]
    vencidas.sort(key=edad)   # primero las más viejas
    hechas = sin = 0
    with ThreadPoolExecutor(max_workers=HILOS) as pool:
        pend = []
        for slug in vencidas:
            if time.time() - t0 > PRESUPUESTO:
                break
            lat, lon, tz = CIUDADES[slug]
            pend.append(pool.submit(una, slug, lat, lon, tz, prueba, ahora))
            while len([f for f in pend if not f.done()]) >= HILOS * 2:   # no encolar de más: el presupuesto se mide al arrancar
                time.sleep(0.2)
        for f in pend:
            m = f.result()
            hechas += 1
            if m:
                sin += 1
                print(m)
    print(f"tiempo: {hechas} de {len(vencidas)} ciudades vencidas actualizadas ({sin} con aviso), {len(CIUDADES)} en total, {round(time.time() - t0)} s")


if __name__ == "__main__":
    main()
