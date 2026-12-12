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

API = "https://api.met.no/weatherapi/locationforecast/2.0/compact?lat={lat}&lon={lon}"
CONTACTO = os.environ.get("AVISOSUL_CONTACTO") or "https://avisosul.com"
_RUTA = os.path.join(os.path.dirname(os.path.abspath(__file__)), "ciudades.json")
CIUDADES = {c["slug"]: (c["lat"], c["lon"], c.get("tz") or ("America/Argentina/Buenos_Aires" if c["pais"] == "ar" else "America/Sao_Paulo"))
            for c in json.load(open(_RUTA, encoding="utf-8"))}
# Proximas 24 horas con probabilidad de lluvia y rafagas. [M] El plan gratuito de Open-Meteo es solo para uso
# no comercial: hay que contratar su licencia antes de cobrar o pautar. Si falla, la pagina oculta la tira.
OM = ("https://api.open-meteo.com/v1/forecast?latitude={lat}&longitude={lon}&hourly=temperature_2m,"
      "precipitation_probability,wind_gusts_10m,weather_code&forecast_hours=24&timezone={tz}")


def _om_clave():
    """Clave del plan comercial de Open-Meteo (12/12/2026): la misma que usa api/tiempo_punto.php,
    en datos_privados/openmeteo.json {"apikey": "..."} o en la variable AVISOSUL_OPENMETEO_KEY. Sin clave, API gratis."""
    k = os.environ.get("AVISOSUL_OPENMETEO_KEY", "").strip()
    if k:
        return k
    raiz = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    try:
        return str(json.load(open(os.path.join(raiz, "datos_privados", "openmeteo.json"), encoding="utf-8")).get("apikey", "")).strip()
    except (OSError, ValueError):
        return ""


_CLAVE = _om_clave()
if _CLAVE:
    OM = OM.replace("https://api.open-meteo.com/", "https://customer-api.open-meteo.com/") + "&apikey=" + urllib.request.quote(_CLAVE, safe="")
WMO = [((95, 96, 99), "⛈️"), ((80, 81, 82, 61, 63, 65, 66, 67), "🌧️"), ((51, 53, 55, 56, 57), "🌦️"), ((71, 73, 75, 77, 85, 86), "🌨️"),
       ((45, 48), "🌫️"), ((3,), "☁️"), ((2,), "⛅"), ((1,), "🌤️"), ((0,), "☀️")]


def horas(doc):
    h = doc["hourly"]
    ico = lambda c: next((i for cs, i in WMO if c in cs), "")
    return [{"h": t[11:13] + "h", "temp": round(h["temperature_2m"][n]), "prob": h["precipitation_probability"][n],
             "racha": round(h["wind_gusts_10m"][n]), "ico": ico(h["weather_code"][n])} for n, t in enumerate(h["time"])]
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


def main():
    prueba = sys.argv[1] if len(sys.argv) > 1 else None  # archivo JSON de ejemplo, para probar sin red
    ahora = dt.datetime.now(LOCAL)
    os.makedirs("datos", exist_ok=True)
    from zoneinfo import ZoneInfo
    for slug, (lat, lon, tz) in CIUDADES.items():
        zl = ZoneInfo(tz)
        f = os.path.join("datos", slug + "_tiempo.json")
        # con 30 ciudades, cada una se actualiza cada ~30 min (no cada 10) para no pasar el limite diario de Open-Meteo
        au = not tz.startswith(("America/Argentina", "America/Sao_Paulo"))   # fuera de AR/BR (Australia, EE.UU., Canadá, Sudáfrica): sin la tira de Open-Meteo, para no pasar su límite diario
        if not prueba and os.path.exists(f) and (dt.datetime.now().timestamp() - os.path.getmtime(f)) < 25 * 60:
            continue
        try:
            doc = leer(prueba or API.format(lat=lat, lon=lon))
            if prueba:
                ahora = dt.datetime.fromisoformat(doc["properties"]["timeseries"][0]["time"].replace("Z", "+00:00")).astimezone(LOCAL)
            r = resumen(doc, ahora)
            if r:
                r["dias"] = dias(doc, ahora, zl)
        except Exception as e:  # si falla una ciudad no se escribe nada: la pagina oculta el bloque
            print(f"{slug}: sin datos ({e})")
            continue
        if r and not prueba and not au:
            try:
                r["horas"] = horas(leer(OM.format(lat=lat, lon=lon, tz=urllib.request.quote(tz, safe=""))))
            except Exception as e:
                print(f"{slug}: sin proximas horas ({e})")
        if r:
            json.dump(r, open(os.path.join("datos", slug + "_tiempo.json"), "w", encoding="utf-8"), ensure_ascii=False)
            print(slug, r)


if __name__ == "__main__":
    main()
