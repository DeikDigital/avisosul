#!/usr/bin/env python3
"""Aviso Sul / Hail Ahead - agente de Estados Unidos (Fase 2): avisos oficiales del National Weather Service.

Fuente: api.weather.gov (dominio público, gratis, sin clave; el NWS pide un User-Agent con contacto).
Para cada ciudad de EE.UU. de ciudades_mundo.json consulta las alertas vigentes sobre ese punto
(/alerts/active?point=lat,lon: el NWS ya cruza polígonos y zonas) y escribe datos/<ciudad>.json
con el mismo formato que agente_inmet.py y agente_smn.py, más titulo_en para la app en inglés.
Solo biblioteca estándar y reglas fijas (sin IA, sin costo). No publica nada en ningún canal.

Niveles (los mismos colores de la app):
  rojo     Tornado Warning, Extreme Wind Warning, Flash Flood Emergency o severidad Extreme
  naranja  severidad Severe (Severe Thunderstorm Warning, Flash Flood Warning, Tornado Watch, ...)
  amarillo severidad Moderate (Severe Thunderstorm Watch, Flood Advisory, Wind Advisory, ...)
Se ignoran la severidad Minor y los eventos que no son del tiempo (calidad del aire, avisos de prueba, etc.).

[I] Formato de la API tomado de la documentación pública (GeoJSON, properties: event, severity, onset,
    effective, ends, expires, headline, @id). Falta confirmarlo con una corrida real desde el hosting.
Uso: python3 agente_nws.py [--archivo prueba.json --ahora "AAAA-MM-DD HH:MM"]  (con --archivo usa la misma
respuesta para todas las ciudades, para probar sin red)
"""
import argparse, datetime as dt, json, os, sys, urllib.request
from concurrent.futures import ThreadPoolExecutor

import invierno

RAIZ = os.path.dirname(os.path.abspath(__file__))
API = "https://api.weather.gov/alerts/active?status=actual&point={lat:.4f},{lon:.4f}"
UA = "AvisoSul/1.0 (https://hailahead.com, contato@avisosul.com)"

# Palabras de eventos del tiempo que interesan (en el nombre del evento del NWS)
DEL_TIEMPO = ("tornado", "thunderstorm", "flood", "wind", "hail", "hurricane", "tropical", "storm", "blizzard",
              "ice", "winter", "freez", "frost", "snow", "squall", "sleet", "heat", "cold", "chill", "dust", "fire weather", "red flag")
ROJO = ("tornado warning", "extreme wind warning", "flash flood emergency", "tornado emergency",
        "blizzard warning", "ice storm warning")   # 2/1/2027: ventisca y tormenta de hielo también cortan rutas y luz
NARANJA = ("snow squall warning", "lake effect snow warning", "winter storm warning", "extreme cold warning")   # al menos naranja
NIVEL = {"Extreme": "rojo", "Severe": "naranja", "Moderate": "amarillo"}

# Traducción de los eventos más comunes; el resto queda en inglés con el prefijo traducido
EVENTO_ES = {
    "Tornado Warning": "Aviso de tornado", "Tornado Watch": "Vigilancia de tornado",
    "Severe Thunderstorm Warning": "Aviso de tormenta severa", "Severe Thunderstorm Watch": "Vigilancia de tormenta severa",
    "Flash Flood Warning": "Aviso de inundación repentina", "Flash Flood Watch": "Vigilancia de inundación repentina",
    "Flood Warning": "Aviso de inundación", "Flood Advisory": "Advertencia de inundación",
    "High Wind Warning": "Aviso de viento fuerte", "Wind Advisory": "Advertencia de viento",
    "Extreme Wind Warning": "Aviso de viento extremo", "Special Weather Statement": "Comunicado especial del tiempo",
    "Winter Storm Warning": "Aviso de tormenta invernal", "Blizzard Warning": "Aviso de ventisca",
    "Ice Storm Warning": "Aviso de tormenta de hielo", "Excessive Heat Warning": "Aviso de calor extremo",
    "Heat Advisory": "Advertencia de calor", "Freeze Warning": "Aviso de helada",
    "Winter Storm Watch": "Vigilancia de tormenta invernal", "Winter Weather Advisory": "Advertencia de nieve o hielo",
    "Lake Effect Snow Warning": "Aviso de nieve por efecto lago", "Snow Squall Warning": "Aviso de ráfaga de nieve",
    "Extreme Cold Warning": "Aviso de frío extremo", "Extreme Cold Watch": "Vigilancia de frío extremo", "Cold Weather Advisory": "Advertencia de frío",
}
EVENTO_PT = {
    "Tornado Warning": "Aviso de tornado", "Tornado Watch": "Vigilância de tornado",
    "Severe Thunderstorm Warning": "Aviso de tempestade severa", "Severe Thunderstorm Watch": "Vigilância de tempestade severa",
    "Flash Flood Warning": "Aviso de enxurrada", "Flash Flood Watch": "Vigilância de enxurrada",
    "Flood Warning": "Aviso de inundação", "Flood Advisory": "Alerta de inundação",
    "High Wind Warning": "Aviso de ventania", "Wind Advisory": "Alerta de vento",
    "Extreme Wind Warning": "Aviso de vento extremo", "Special Weather Statement": "Comunicado especial do tempo",
    "Winter Storm Warning": "Aviso de tempestade de inverno", "Blizzard Warning": "Aviso de nevasca",
    "Ice Storm Warning": "Aviso de chuva congelada", "Excessive Heat Warning": "Aviso de calor extremo",
    "Heat Advisory": "Alerta de calor", "Freeze Warning": "Aviso de geada",
    "Winter Storm Watch": "Vigilância de tempestade de inverno", "Winter Weather Advisory": "Alerta de neve ou gelo",
    "Lake Effect Snow Warning": "Aviso de neve por efeito lago", "Snow Squall Warning": "Aviso de rajada de neve",
    "Extreme Cold Warning": "Aviso de frio extremo", "Extreme Cold Watch": "Vigilância de frio extremo", "Cold Weather Advisory": "Alerta de frio",
}


def ciudades():
    m = json.load(open(os.path.join(RAIZ, "ciudades_mundo.json"), encoding="utf-8"))
    return [c for c in m["ciudades"] if c.get("pais") == "us"]


def bajar(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/geo+json"})
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.loads(r.read())


def _fecha(txt):
    if not txt: return None
    try: return dt.datetime.fromisoformat(txt.replace("Z", "+00:00"))
    except ValueError: return None


def nivel_de(p):
    ev = (p.get("event") or "").strip()
    e = ev.lower()
    if not any(k in e for k in DEL_TIEMPO) or "test" in e: return None
    if any(k in e for k in ROJO): return "rojo"
    niv = NIVEL.get(p.get("severity") or "")
    if any(k in e for k in NARANJA) and niv != "rojo": return "naranja"
    if niv == "rojo" and "watch" in e: return "naranja"   # una vigilancia (watch) nunca es roja: puede pasar, no está pasando
    return niv


def vtec(p):
    """Identificador que no cambia cuando el NWS actualiza el mismo aviso: oficina.fenómeno.tipo.número.año, del código VTEC.
    Con el id de la API la gente recibía tres veces la misma notificación (visto el 28/12/2026)."""
    for v in (p.get("parameters") or {}).get("VTEC") or []:
        t = v.strip("/").split(".")
        if len(t) >= 7: return ".".join(t[2:6]) + ".20" + (t[6] if t[6][:2] != "00" else t[6].split("-")[-1])[:2]
    return None


def avisos(geo, ahora, c=None):
    """Del GeoJSON del NWS, los avisos vigentes (o que empiezan en las próximas 12 h; los de invierno, 48 h); uno por evento, el de mayor nivel."""
    orden = {"amarillo": 1, "naranja": 2, "rojo": 3}
    mejor = {}
    for f in (geo or {}).get("features", []):
        p = f.get("properties") or {}
        if p.get("status", "Actual") != "Actual" or p.get("messageType") == "Cancel": continue
        niv = nivel_de(p)
        if not niv: continue
        desde = _fecha(p.get("onset")) or _fecha(p.get("effective"))
        hasta = _fecha(p.get("ends")) or _fecha(p.get("expires"))
        ev = p["event"].strip()
        if not (desde and hasta) or hasta <= ahora or desde > ahora + invierno.anticipo(ev): continue
        x = {"titulo_en": ev, "titulo_es": EVENTO_ES.get(ev, "Aviso del NWS: " + ev), "titulo_pt": EVENTO_PT.get(ev, "Aviso do NWS: " + ev),
             "nivel": niv, "desde": desde.isoformat(timespec="seconds"), "hasta": hasta.isoformat(timespec="seconds"),
             "url": f"https://forecast.weather.gov/MapClick.php?lat={c['lat']}&lon={c['lon']}" if c else "https://www.weather.gov/", "tipo": "alerta",
             "id": "nws|" + (vtec(p) or p.get("id") or f.get("id") or ev), "descripcion": (p.get("headline") or "")[:300]}
        if invierno.es_inv(ev): x["inv"] = 1
        if ev not in mejor or orden[niv] > orden[mejor[ev]["nivel"]]: mejor[ev] = x
    return sorted(mejor.values(), key=lambda x: -orden[x["nivel"]])


def historial(slug, vigentes, ahora):
    """Igual que en los otros agentes: constancia diaria de los avisos vistos, historial/<ciudad>/<AAAA-MM-DD>.json."""
    carpeta = os.path.join("historial", slug)
    os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora:%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": "NWS", "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes:
        e = reg["avisos"].setdefault(a["id"], dict(a, visto_desde=t))
        e["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--archivo", help="respuesta guardada de la API, para probar sin red")
    ap.add_argument("--ahora", help="AAAA-MM-DD HH:MM en UTC, para pruebas")
    a = ap.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=dt.timezone.utc) if a.ahora else dt.datetime.now(dt.timezone.utc)
    fija = json.load(open(a.archivo, encoding="utf-8")) if a.archivo else None
    cs = ciudades()

    def traer(c):
        if fija is not None: return c, fija
        try: return c, bajar(API.format(lat=c["lat"], lon=c["lon"]))
        except Exception as e:
            print(f"{c['slug']}: sin datos del NWS ({e})"); return c, None

    os.makedirs("datos", exist_ok=True)
    con = leidas = 0
    with ThreadPoolExecutor(4) as ex:      # el NWS limita el ritmo: pocas consultas a la vez
        for c, geo in ex.map(traer, cs):
            if geo is None: continue        # sin respuesta: se deja el archivo anterior
            leidas += 1
            pub = invierno.heredar(os.path.join("datos", c["slug"] + ".json"), avisos(geo, ahora, c))
            json.dump({"ciudad": c["slug"], "fuente": "NWS", "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub},
                      open(os.path.join("datos", c["slug"] + ".json"), "w", encoding="utf-8"), ensure_ascii=False)
            historial(c["slug"], pub, ahora)
            if pub:
                con += 1
                print(f"{c['nombre']}: " + "; ".join(f"{x['titulo_en']} ({x['nivel']}) hasta {x['hasta']}" for x in pub))
    print(f"NWS: {leidas} de {len(cs)} ciudades leídas, {con} con avisos")
    return 0 if leidas or not cs else 1   # sin ninguna respuesta: agentes_control avisa si dura horas


if __name__ == "__main__":
    sys.exit(main())
