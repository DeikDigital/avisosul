#!/usr/bin/env python3
"""Hail Ahead - agente de Sudáfrica: avisos oficiales del South African Weather Service (SAWS).

Fuente: el RSS público https://caps.weathersa.co.za/Home/RssFeed. Cada ítem apunta a un archivo CAP 1.2 en
https://www.weathersa.co.za/Documents/Warnings/<PROV>_CAP_<Evento>_<AAAAMMDD_HHMMSS>.xml (por http no responde:
se baja por https). No hay clave ni costo.

[M] Formato leído el 14/12/2026:
  - el RSS repite muchas veces el mismo link; el nombre del archivo trae provincia, evento y hora de emisión.
  - en el CAP, cada <info> trae event, onset, expires, description (dice "hail" cuando hay granizo) y
    <parameter><valueName>alertType</valueName><value>Warning Level N</value></parameter>.
  - cada <area> trae un <polygon> por municipio, con puntos "lat,lon".
  - un CAP nuevo de la misma provincia y evento reemplaza al anterior (msgType Update): se usa solo el último.
Niveles de impacto de SAWS -> colores de la app: 1 a 4 amarillo, 5 a 8 naranja, 9 y 10 rojo.
Para cada ciudad de Sudáfrica de ciudades_mundo.json escribe datos/<ciudad>.json con el mismo formato que
agente_nws.py, más "nivel_oficial" (el número de SAWS) y "granizo" (true si la descripción nombra granizo),
que usa la rutina de campañas. Solo biblioteca estándar. No publica nada en ningún canal.
Uso: python3 agente_saws.py [--rss rss.xml --cap carpeta_con_caps --ahora "AAAA-MM-DD HH:MM"]  (pruebas sin red)
"""
import argparse, datetime as dt, json, os, re, sys, urllib.request
import xml.etree.ElementTree as ET
from concurrent.futures import ThreadPoolExecutor

RAIZ = os.path.dirname(os.path.abspath(__file__))
RSS = "https://caps.weathersa.co.za/Home/RssFeed"
# Hostinger no llega a weathersa (se corta a los 30 s): GitHub Actions (saws.yml) baja el RSS y los CAP, guarda los avisos
# ya leídos en la rama saws-datos y el servidor los toma de ahí. Si el RSS anda directo, se usa directo.
ESPEJO = "https://raw.githubusercontent.com/DeikDigital/avisosul/saws-datos/saws.json"
ESPEJO_MAX_H = 3                          # un espejo más viejo que esto no se usa
UA = "HailAhead/1.0 (https://hailahead.com)"
NS = {"c": "urn:oasis:names:tc:emergency:cap:1.2"}
CACHE = os.path.join("cache_saws")       # los CAP ya bajados no cambian: se guardan para no pedirlos cada 10 min
DIAS = 2                                 # solo se miran los CAP emitidos en los últimos DIAS días
ES = {"Severe Thunderstorms": "Aviso de tormentas fuertes", "Damaging Winds": "Aviso de vientos dañinos",
      "Disruptive Rain": "Aviso de lluvia intensa", "Damaging Waves": "Aviso de oleaje dañino",
      "Disruptive Snow": "Aviso de nieve", "Flooding": "Aviso de inundaciones"}
PT = {"Severe Thunderstorms": "Aviso de tempestades fortes", "Damaging Winds": "Aviso de ventos fortes",
      "Disruptive Rain": "Aviso de chuva intensa", "Damaging Waves": "Aviso de ondas fortes",
      "Disruptive Snow": "Aviso de neve", "Flooding": "Aviso de inundações"}


def ciudades():
    m = json.load(open(os.path.join(RAIZ, "ciudades_mundo.json"), encoding="utf-8"))
    return [c for c in m["ciudades"] if c.get("pais") == "za"]


def bajar(url, t=30):
    with urllib.request.urlopen(urllib.request.Request(url, headers={"User-Agent": UA}), timeout=t) as r:
        return r.read()


def nivel_color(n):
    return "rojo" if n >= 9 else "naranja" if n >= 5 else "amarillo" if n >= 1 else None


def dentro(lat, lon, poli):
    ins = False
    for i in range(len(poli)):
        y1, x1 = poli[i]; y2, x2 = poli[i - 1]
        if (y1 > lat) != (y2 > lat) and lon < (x2 - x1) * (lat - y1) / (y2 - y1) + x1: ins = not ins
    return ins


def ultimos_caps(rss, ahora):
    """Del RSS, el último archivo CAP de cada provincia y evento emitido en los últimos DIAS días."""
    ult = {}
    for link in set(re.findall(r"<link>\s*(https?://[^<]*?_CAP_[^<]*?\.xml)\s*</link>", rss)):
        m = re.search(r"/([A-Z]+)_CAP_([A-Za-z]+)_(\d{8})_(\d{6})\.xml$", link)
        if not m: continue
        cuando = dt.datetime.strptime(m[3] + m[4], "%Y%m%d%H%M%S").replace(tzinfo=dt.timezone(dt.timedelta(hours=2)))
        if cuando < ahora - dt.timedelta(days=DIAS): continue
        k = (m[1], m[2])
        if k not in ult or cuando > ult[k][0]: ult[k] = (cuando, link.replace("http://", "https://"))
    return [v[1] for v in ult.values()]


def leer_cap(xml):
    """Lista de avisos del CAP: evento, nivel SAWS, granizo, desde, hasta, descripción y polígonos."""
    r = ET.fromstring(xml)
    if (r.findtext("c:status", "", NS) or "Actual") != "Actual" or r.findtext("c:msgType", "", NS) == "Cancel": return []
    out = []
    for inf in r.findall("c:info", NS):
        n = 0
        for p in inf.findall("c:parameter", NS):
            m = re.search(r"Level\s*(\d+)", p.findtext("c:value", "", NS) or "")
            if m: n = int(m[1])
        f = lambda t: dt.datetime.fromisoformat(t) if t else None
        desde, hasta = f(inf.findtext("c:onset", "", NS) or inf.findtext("c:effective", "", NS)), f(inf.findtext("c:expires", "", NS))
        desc = re.sub(r"\s+", " ", inf.findtext("c:description", "", NS) or "").strip()
        polis = [[tuple(map(float, q.split(","))) for q in (pg.text or "").split()]
                 for a in inf.findall("c:area", NS) for pg in a.findall("c:polygon", NS)]
        if n and desde and hasta and polis:
            out.append({"evento": (inf.findtext("c:event", "", NS) or "").strip(), "n": n, "granizo": "hail" in desc.lower(),
                        "desde": desde, "hasta": hasta, "desc": desc, "polis": polis})
    return out


def avisos_para(c, todos, ahora, url_de):
    """Avisos vigentes (o que empiezan en las próximas 12 h) sobre la ciudad; uno por evento, el de mayor nivel."""
    mejor = {}
    for url, lista in todos:
        for a in lista:
            if a["hasta"] <= ahora or a["desde"] > ahora + dt.timedelta(hours=12): continue
            if not any(dentro(c["lat"], c["lon"], p) for p in a["polis"]): continue
            ev = a["evento"]
            if ev in mejor and mejor[ev]["nivel_oficial"] >= a["n"]: continue
            mejor[ev] = {"titulo_en": f"SAWS Level {a['n']} warning: {ev}" + (" with hail" if a["granizo"] else ""),
                         "titulo_es": f"{ES.get(ev, 'Aviso del SAWS: ' + ev)} (nivel {a['n']})" + (" con granizo" if a["granizo"] else ""),
                         "titulo_pt": f"{PT.get(ev, 'Aviso do SAWS: ' + ev)} (nível {a['n']})" + (" com granizo" if a["granizo"] else ""),
                         "nivel": nivel_color(a["n"]), "nivel_oficial": a["n"], "granizo": a["granizo"],
                         "desde": a["desde"].isoformat(timespec="seconds"), "hasta": a["hasta"].isoformat(timespec="seconds"),
                         "url": "https://www.weathersa.co.za/warnings", "tipo": "alerta",
                         "id": f"saws|{url.rsplit('/', 1)[-1]}|{a['n']}", "descripcion": a["desc"][:300]}
    return sorted(mejor.values(), key=lambda x: -x["nivel_oficial"])


def historial(slug, vigentes, ahora):
    carpeta = os.path.join("historial", slug)
    os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora:%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": "SAWS", "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes:
        e = reg["avisos"].setdefault(a["id"], dict(a, visto_desde=t))
        e["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--rss"); ap.add_argument("--cap"); ap.add_argument("--ahora", help="AAAA-MM-DD HH:MM en UTC")
    ap.add_argument("--espejo-salida", help="solo bajar y guardar los avisos leídos en este JSON (lo usa saws.yml)")
    a = ap.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=dt.timezone.utc) if a.ahora else dt.datetime.now(dt.timezone.utc)
    todos = None
    try:
        rss = open(a.rss, encoding="utf-8", errors="replace").read() if a.rss else bajar(RSS, 10).decode("utf-8", "replace")
    except Exception as x:
        if a.espejo_salida: print(f"SAWS: sin RSS ({x})"); return 1
        todos = del_espejo(ahora, x)
        if todos is None: return 0   # sin RSS ni espejo no se escribe nada: la app sigue con lo último
    if todos is None:
        todos = de_rss(rss, ahora, a)
    if a.espejo_salida:
        json.dump(a_espejo(todos, ahora), open(a.espejo_salida, "w", encoding="utf-8"), ensure_ascii=False)
        print(f"SAWS: espejo con {len(todos)} CAP, {sum(len(l) for _, l in todos)} avisos"); return 0
    escribir(todos, ahora)
    return 0


def a_espejo(todos, ahora):
    iso = lambda d: d.isoformat(timespec="seconds")
    return {"generado": iso(ahora), "caps": [{"url": u, "avisos": [dict(x, desde=iso(x["desde"]), hasta=iso(x["hasta"])) for x in l]}
                                            for u, l in todos]}


def del_espejo(ahora, motivo):
    try:
        e = json.loads(bajar(ESPEJO).decode("utf-8"))
        gen = dt.datetime.fromisoformat(e["generado"])
        if gen < ahora - dt.timedelta(hours=ESPEJO_MAX_H):
            print(f"SAWS: sin RSS ({motivo}) y el espejo es viejo ({e['generado']})"); return None
        f = dt.datetime.fromisoformat
        todos = [(c["url"], [dict(x, desde=f(x["desde"]), hasta=f(x["hasta"]), polis=[[tuple(q) for q in p] for p in x["polis"]])
                             for x in c["avisos"]]) for c in e["caps"]]
        print(f"SAWS: RSS directo no anda ({motivo}); uso el espejo de {e['generado']}")
        return todos
    except Exception as x:
        print(f"SAWS: sin RSS ({motivo}) ni espejo ({x})"); return None


def de_rss(rss, ahora, a):
    links = ultimos_caps(rss, ahora)
    cache = a.cap or CACHE
    os.makedirs(cache, exist_ok=True)

    def traer(url):
        ruta = os.path.join(cache, url.rsplit("/", 1)[-1])
        try:
            if not os.path.exists(ruta):
                if a.cap: return url, []
                datos = bajar(url); open(ruta, "wb").write(datos)
            return url, leer_cap(open(ruta, "rb").read())
        except Exception as x:
            print(f"{url.rsplit('/', 1)[-1]}: no se pudo leer ({x})"); return url, []

    with ThreadPoolExecutor(4) as ex:
        todos = list(ex.map(traer, links))
    if not a.cap:   # limpiar la cache de CAP viejos
        for f in os.listdir(cache):
            m = re.search(r"_(\d{8})_\d{6}\.xml$", f)
            if m and dt.datetime.strptime(m[1], "%Y%m%d").replace(tzinfo=dt.timezone.utc) < ahora - dt.timedelta(days=DIAS + 1):
                os.remove(os.path.join(cache, f))
    return todos


def escribir(todos, ahora):
    os.makedirs("datos", exist_ok=True)
    cs = ciudades(); con = 0
    for c in cs:
        pub = avisos_para(c, todos, ahora, None)
        json.dump({"ciudad": c["slug"], "fuente": "SAWS", "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub},
                  open(os.path.join("datos", c["slug"] + ".json"), "w", encoding="utf-8"), ensure_ascii=False)
        historial(c["slug"], pub, ahora)
        if pub:
            con += 1; print(f"{c['nombre']}: " + "; ".join(f"{x['titulo_en']} ({x['nivel']}) hasta {x['hasta']}" for x in pub))
    print(f"SAWS: {len(todos)} CAP leídos, {len(cs)} ciudades, {con} con aviso")


if __name__ == "__main__":
    sys.exit(main())
