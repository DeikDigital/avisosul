#!/usr/bin/env python3
"""Hail Ahead - avisos oficiales de Europa (2/1/2027): Met Office (Reino Unido) y Met Éireann (Irlanda) por MeteoAlarm.

Fuente: feeds JSON públicos de MeteoAlarm (EUMETNET), sin clave, uno por país:
    https://feeds.meteoalarm.org/api/v1/warnings/feeds-<país>
    warnings[].alert = {identifier, msgType, status, sent, info[{language, event, onset, effective, expires, headline,
        parameter[awareness_level "2; yellow; Moderate" | awareness_type "1; Wind"], area[{areaDesc, polygon, geocode[...]}]}]}
Licencia equivalente a CC BY 4.0: hay que nombrar a "EUMETNET - MeteoAlarm" y avisar que puede haber demora respecto de
www.meteoalarm.org (la app y la página de la ciudad lo dicen).

Un aviso es de una ciudad si el nombre de su área es uno de "areas" (ciudades_europa.json) o si su polígono contiene el punto.
Escribe datos/<ciudad>.json e historial/<ciudad>/ con la misma forma que los otros agentes, y datos/europa_areas.json con
las áreas vistas (sirve para controlar que ninguna ciudad quede sin nombre de área reconocido). Solo biblioteca estándar.
Prueba sin red: python3 agente_meteoalarm.py --archivo feed.json --pais gb --ahora "2027-01-02 15:00"
"""
import argparse, datetime as dt, json, os, re, sys, urllib.request

import invierno

RAIZ = os.path.dirname(os.path.abspath(__file__))
URL = "https://feeds.meteoalarm.org/api/v1/warnings/feeds-"
PAIS = {"gb": ("united-kingdom", "Met Office", "https://weather.metoffice.gov.uk/warnings-and-advice/uk-warnings"),
        "ie": ("ireland", "Met Éireann", "https://www.met.ie/warnings")}
NIVEL = {"2": "amarillo", "3": "naranja", "4": "rojo"}
# tipo de MeteoAlarm: (inglés, español, portugués, ¿es de invierno?). Costa, incendios y avalanchas no: no son de una ciudad
TIPO = {"1": ("Wind warning", "Aviso de viento fuerte", "Aviso de vento forte", 0), "2": ("Snow and ice warning", "Aviso de nieve y hielo", "Aviso de neve e gelo", 1),
        "3": ("Thunderstorm warning", "Aviso de tormenta eléctrica", "Aviso de tempestade com raios", 0), "4": ("Fog warning", "Aviso de niebla", "Aviso de nevoeiro", 0),
        "5": ("Extreme heat warning", "Aviso de calor extremo", "Aviso de calor extremo", 0), "6": ("Extreme cold warning", "Aviso de frío extremo", "Aviso de frio extremo", 1),
        "10": ("Rain warning", "Aviso de lluvia fuerte", "Aviso de chuva forte", 0), "12": ("Flood warning", "Aviso de inundación", "Aviso de inundação", 0),
        "13": ("Rain and flood warning", "Aviso de lluvia e inundación", "Aviso de chuva e inundação", 0)}


def ciudades():
    return json.load(open(os.path.join(RAIZ, "ciudades_europa.json"), encoding="utf-8"))["ciudades"]


def bajar(url):
    req = urllib.request.Request(url, headers={"User-Agent": "HailAhead/1.0 (+https://hailahead.com)", "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=40) as r:
        return json.loads(r.read())


def _fecha(x):
    try: f = dt.datetime.fromisoformat((x or "").replace("Z", "+00:00"))
    except ValueError: return None
    return f if f.tzinfo else f.replace(tzinfo=dt.timezone.utc)


def _lista(x):
    return x if isinstance(x, list) else [x] if x else []


def norma(t):
    """'City of Edinburgh' y 'County Antrim' quedan como 'edinburgh' y 'antrim'."""
    return re.sub(r"^(city of|county of|county|co\.?) |( city| county)$", "", re.sub(r"\s+", " ", (t or "").strip().lower()))


def dentro(lat, lon, pol):
    """Punto en polígono CAP: 'lat,lon lat,lon …'."""
    try: p = [tuple(map(float, x.split(",")[:2])) for x in pol.split()]
    except (ValueError, AttributeError): return False
    c = False
    for i in range(len(p)):
        (y1, x1), (y2, x2) = p[i], p[i - 1]
        if (y1 > lat) != (y2 > lat) and lon < (x2 - x1) * (lat - y1) / (y2 - y1) + x1: c = not c
    return c


def leer(feed, ahora):
    """Del feed de un país: [{tipo, nivel, desde, hasta, id, texto, areas: [(nombre, [polígonos])]}] sin los vencidos ni cancelados."""
    out, viejos = [], set(); leer.fuera = []
    alertas = [(w.get("alert") or w) for w in _lista(feed.get("warnings"))]
    for a in alertas:       # una actualización nombra al aviso que reemplaza: "remitente,identificador,fecha"
        for r in str(a.get("references") or "").split():
            if r.count(",") >= 2: viejos.add(r.split(",")[1])
    for a in alertas:
        if a.get("status", "Actual") != "Actual" or a.get("msgType") == "Cancel" or a.get("identifier") in viejos: continue
        inf = _lista(a.get("info"))
        i = next((x for x in inf if str(x.get("language", "")).lower().startswith("en")), inf[0] if inf else None)
        if not i: continue
        par = {p.get("valueName"): str(p.get("value")) for p in _lista(i.get("parameter")) if isinstance(p, dict)}
        niv = NIVEL.get(par.get("awareness_level", "").split(";")[0].strip()); tipo = par.get("awareness_type", "").split(";")[0].strip()
        if tipo.isdigit() and int(tipo) > 13:      # tipos nuevos (Met Éireann usa el 22): se clasifica por el texto
            t = " ".join(str(i.get(k) or "") for k in ("event", "headline", "description")).lower()
            tipo = "2" if re.search(r"\b(snow|ice|icy|sleet|freezing|frost)\b", t) else "6" if re.search(r"\b(cold|low temperatures?)\b", t) else tipo
        desde = _fecha(i.get("onset")) or _fecha(i.get("effective")) or _fecha(a.get("sent")); hasta = _fecha(i.get("expires"))
        if not niv or tipo not in TIPO or not desde or not hasta or hasta <= ahora:
            leer.fuera.append([tipo, niv, i.get("expires"), " | ".join(str(z.get("areaDesc")) for z in _lista(i.get("area")))[:80], any(z.get("polygon") for z in _lista(i.get("area"))), str(i.get("headline") or i.get("event"))[:120]]); continue
        areas = []
        for z in _lista(i.get("area")):
            areas.append((z.get("areaDesc") or "", [p for p in _lista(z.get("polygon")) if isinstance(p, str)],
                          [str(g.get("valueName")) + ":" + str(g.get("value")) for g in _lista(z.get("geocode")) if isinstance(g, dict)]))
        out.append({"tipo": tipo, "nivel": niv, "desde": desde, "hasta": hasta, "id": a.get("identifier") or "", "texto": i.get("headline") or i.get("event") or "", "areas": areas})
    return out


def toca(c, w):
    for nom, pols, _ in w["areas"]:
        if pols:        # el dibujo manda: el Met Office nombra regiones enteras aunque el aviso cubra una parte
            if any(dentro(c["lat"], c["lon"], p) for p in pols): return True
        elif norma(nom) == "ireland" and c["pais"] == "ie": return True      # aviso para todo el país
        elif any(norma(n) in c["areas"] for n in re.split(r"[,;|]", nom)): return True
    return False


def avisos(c, ws, ahora):
    mejor = {}
    for w in ws:
        en, es, pt, inv = TIPO[w["tipo"]]
        if w["desde"] > ahora + dt.timedelta(hours=48 if inv else 12) or not toca(c, w): continue
        x = {"titulo_en": en, "titulo_es": es, "titulo_pt": pt, "nivel": w["nivel"], "desde": w["desde"].isoformat(timespec="seconds"), "hasta": w["hasta"].isoformat(timespec="seconds"),
             "url": PAIS[c["pais"]][2], "tipo": "alerta", "id": f"meteoalarm|{c['pais']}|{w['tipo']}|{w['id']}", "descripcion": w["texto"][:300]}
        if inv: x["inv"] = 1
        v = mejor.get(en); o = invierno.ORDEN
        if not v or (o[x["nivel"]], v["desde"]) > (o[v["nivel"]], x["desde"]): mejor[en] = x   # el de mayor nivel y, a igual nivel, el que empieza antes
    return sorted(mejor.values(), key=lambda x: -invierno.ORDEN[x["nivel"]])


def historial(slug, fuente, vigentes, ahora):
    carpeta = os.path.join("historial", slug); os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora:%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": fuente, "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes: reg["avisos"].setdefault(a["id"], dict(a, visto_desde=t))["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def anotar(pais, feed, ws, ahora):
    """Control: qué áreas nombró la fuente y con qué códigos (datos/europa_areas.json)."""
    ruta = os.path.join("datos", "europa_areas.json")
    try: d = json.load(open(ruta, encoding="utf-8"))
    except (OSError, ValueError): d = {}
    e = d.setdefault(pais, {"areas": {}}); e.update(visto=ahora.isoformat(timespec="seconds"), en_feed=len(_lista(feed.get("warnings"))), vigentes=len(ws), descartados=leer.fuera[-12:])
    for w in ws:
        for nom, pols, cod in w["areas"]: e["areas"][nom] = {"codigos": cod[:4], "poligono": bool(pols)}
    json.dump(d, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def main():
    ap = argparse.ArgumentParser(); ap.add_argument("--archivo"); ap.add_argument("--pais", default="gb"); ap.add_argument("--ahora"); a = ap.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=dt.timezone.utc) if a.ahora else dt.datetime.now(dt.timezone.utc)
    os.makedirs("datos", exist_ok=True); cs = ciudades(); con = leidos = 0
    for pais in ([a.pais] if a.archivo else PAIS):
        try: feed = json.load(open(a.archivo, encoding="utf-8")) if a.archivo else bajar(URL + PAIS[pais][0])
        except Exception as e:
            print(f"{pais}: sin datos de MeteoAlarm ({type(e).__name__}: {e})"); continue
        if not isinstance(feed, dict) or "warnings" not in feed: print(f"{pais}: respuesta con otra forma"); continue
        leidos += 1; ws = leer(feed, ahora); anotar(pais, feed, ws, ahora)
        for c in (x for x in cs if x["pais"] == pais):
            ruta = os.path.join("datos", c["slug"] + ".json"); pub = invierno.heredar(ruta, avisos(c, ws, ahora)); con += bool(pub)
            tmp = ruta + ".tmp"
            json.dump({"ciudad": c["slug"], "fuente": PAIS[pais][1], "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub}, open(tmp, "w", encoding="utf-8"), ensure_ascii=False)
            os.replace(tmp, ruta); historial(c["slug"], PAIS[pais][1], pub, ahora)
            if pub: print(f"{c['nombre']}: " + "; ".join(f"{x['titulo_en']} ({x['nivel']}) hasta {x['hasta']}" for x in pub))
        print(f"{pais}: {len(_lista(feed['warnings']))} en el feed, {len(ws)} vigentes o por venir")
    print(f"MeteoAlarm: {leidos} de {1 if a.archivo else len(PAIS)} países leídos, {con} ciudades con avisos")
    return 0 if leidos else 1


if __name__ == "__main__":
    sys.exit(main())
