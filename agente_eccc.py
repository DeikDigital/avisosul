#!/usr/bin/env python3
"""Hail Ahead - agente de Canadá: avisos oficiales de Environment and Climate Change Canada (ECCC).

Fuente: API pública de MSC GeoMet (https://api.weather.gc.ca, colección weather-alerts, gratis y sin clave;
licencia abierta del Gobierno de Canadá, nombrando la fuente). Para cada ciudad de Canadá de ciudades_mundo.json
pide las alertas cuyo polígono toca el punto (bbox chico alrededor de la ciudad) y escribe datos/<ciudad>.json
con el mismo formato que agente_nws.py (titulo_en para la app en inglés). Solo biblioteca estándar, sin costo.

Niveles: risk_colour_en Red -> rojo, Orange -> naranja, Yellow -> amarillo. Sin color: warning -> naranja,
watch/advisory -> amarillo. Se ignoran los "statement" y las alertas terminadas o canceladas.

[I] Campos tomados de la lista pública de "queryables" de la colección (alert_name_en, alert_type, risk_colour_en,
    validity_datetime, event_end_datetime, expiration_datetime, status_en, alert_text_en). La nube de Claude no
    llega a la API: falta confirmar el formato con una corrida real desde el hosting. Si algo falla, no se escribe
    nada para esa ciudad y la app muestra la ciudad sin avisos oficiales.
Uso: python3 agente_eccc.py [--archivo prueba.json --ahora "AAAA-MM-DD HH:MM"]
"""
import argparse, datetime as dt, json, os, sys, urllib.request
from concurrent.futures import ThreadPoolExecutor

import invierno

RAIZ = os.path.dirname(os.path.abspath(__file__))
API = ("https://api.weather.gc.ca/collections/weather-alerts/items?f=json&lang=en&limit=50"
       "&bbox={a:.3f},{b:.3f},{c:.3f},{d:.3f}")
UA = "HailAhead/1.0 (https://hailahead.com)"
COLOR = {"red": "rojo", "orange": "naranja", "yellow": "amarillo"}
TIPO = {"warning": "naranja", "watch": "amarillo", "advisory": "amarillo"}
ES = {"warning": "Aviso", "watch": "Vigilancia", "advisory": "Advertencia"}
PT = {"warning": "Aviso", "watch": "Vigilância", "advisory": "Alerta"}


def ciudades():
    m = json.load(open(os.path.join(RAIZ, "ciudades_mundo.json"), encoding="utf-8"))
    return [c for c in m["ciudades"] if c.get("pais") == "ca"]


def bajar(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/geo+json, application/json"})
    with urllib.request.urlopen(req, timeout=30) as r:
        return json.loads(r.read())


def _fecha(txt):
    if not txt: return None
    try:
        d = dt.datetime.fromisoformat(str(txt).replace("Z", "+00:00"))
        return d if d.tzinfo else d.replace(tzinfo=dt.timezone.utc)
    except ValueError: return None


def avisos(geo, ahora):
    orden = {"amarillo": 1, "naranja": 2, "rojo": 3}
    mejor = {}
    for f in (geo or {}).get("features", []):
        p = f.get("properties") or {}
        tipo = (p.get("alert_type") or "").strip().lower()
        if tipo not in TIPO: continue
        st = ((p.get("status_en") or "") + " " + (p.get("display_status") or "")).lower()
        if any(k in st for k in ("ended", "cancel", "expired", "inactive")): continue
        niv = COLOR.get((p.get("risk_colour_en") or "").strip().lower()) or TIPO[tipo]
        desde = _fecha(p.get("validity_datetime")) or _fecha(p.get("publication_datetime")) or ahora
        hasta = _fecha(p.get("event_end_datetime")) or _fecha(p.get("expiration_datetime"))
        nom = (p.get("alert_name_en") or p.get("alert_short_name_en") or tipo).strip()
        if not hasta or hasta <= ahora or desde > ahora + invierno.anticipo(nom): continue
        nom = nom[:1].upper() + nom[1:]
        x = {"titulo_en": nom, "titulo_es": ES[tipo] + " de Environment Canada: " + nom, "titulo_pt": PT[tipo] + " do Environment Canada: " + nom,
             "nivel": niv, "desde": desde.isoformat(timespec="seconds"), "hasta": hasta.isoformat(timespec="seconds"),
             "url": "https://weather.gc.ca/warnings/index_e.html", "tipo": "alerta",
             "id": "eccc|" + str(p.get("id") or f.get("id") or nom), "descripcion": (p.get("alert_text_en") or "")[:300]}
        if invierno.es_inv(nom): x["inv"] = 1
        fr = (p.get("alert_name_fr") or p.get("alert_short_name_fr") or "").strip()
        if fr:   # Montréal y Québec (14/12/2026): avisos en francés para quien usa el teléfono en francés
            x["titulo_fr"] = fr[:1].upper() + fr[1:]
            x["descripcion_fr"] = (p.get("alert_text_fr") or "")[:300]
        if nom not in mejor or orden[niv] > orden[mejor[nom]["nivel"]]: mejor[nom] = x
    return sorted(mejor.values(), key=lambda x: -orden[x["nivel"]])


def historial(slug, vigentes, ahora):
    carpeta = os.path.join("historial", slug)
    os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora:%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": "ECCC", "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes:
        e = reg["avisos"].setdefault(a["id"], dict(a, visto_desde=t))
        e["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--archivo"); ap.add_argument("--ahora")
    a = ap.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=dt.timezone.utc) if a.ahora else dt.datetime.now(dt.timezone.utc)
    fija = json.load(open(a.archivo, encoding="utf-8")) if a.archivo else None
    cs = ciudades()

    def traer(c):
        if fija is not None: return c, fija
        e = 0.02
        try: return c, bajar(API.format(a=c["lon"] - e, b=c["lat"] - e, c=c["lon"] + e, d=c["lat"] + e))
        except Exception as x:
            print(f"{c['slug']}: sin datos de ECCC ({x})"); return c, None

    os.makedirs("datos", exist_ok=True)
    con = leidas = 0
    with ThreadPoolExecutor(4) as ex:
        for c, geo in ex.map(traer, cs):
            if geo is None or "features" not in geo: continue
            leidas += 1
            pub = invierno.heredar(os.path.join("datos", c["slug"] + ".json"), avisos(geo, ahora))
            json.dump({"ciudad": c["slug"], "fuente": "Environment Canada", "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub},
                      open(os.path.join("datos", c["slug"] + ".json"), "w", encoding="utf-8"), ensure_ascii=False)
            historial(c["slug"], pub, ahora)
            if pub:
                con += 1
                print(f"{c['nombre']}: " + "; ".join(f"{x['titulo_en']} ({x['nivel']}) hasta {x['hasta']}" for x in pub))
    print(f"ECCC: {leidas} de {len(cs)} ciudades leídas, {con} con avisos")
    return 0 if leidas or not cs else 1   # sin ninguna respuesta: agentes_control avisa si dura horas


if __name__ == "__main__":
    sys.exit(main())
