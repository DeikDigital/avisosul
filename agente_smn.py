#!/usr/bin/env python3
"""Aviso Sul - agente 2 (Argentina): lee los Avisos a muy Corto Plazo del SMN y redacta el mensaje.

Solo biblioteca estandar y reglas fijas (sin IA, sin costo). Un unico modo: avisos nuevos
para las zonas configuradas (para correr cada 10 minutos).

Por defecto NO publica nada: imprime los borradores. Con TELEGRAM_TOKEN y TELEGRAM_OWNER
los envia al chat privado del titular. Solo publica en el canal si ademas PUBLICAR=1 y
TELEGRAM_CANAL_AR estan definidos.

[M] Estructura del feed leida el 24/11/2026: item con title, link, description, category, guid;
    sin pubDate; link = .../AAAA_MM_DD_HHMM_cap_es.xml; description =
    "Afectando parcialmente los siguientes Partidos y Departamentos: PROVINCIA: Depto - Depto.PROVINCIA: ..."
[M] 02/12/2026: la hora del nombre del archivo (y los <sent>/<expires> del CAP, aunque digan -03:00) es UTC.
    Se comprobo con un aviso de las 03:20 publicado a las 00:20 hora argentina, y porque las alertas vencen a
    las 02:59:59, 14:59:59 y 20:59:59 "-03:00", que son el fin de los periodos del SMN en hora argentina (23:59, 11:59, 17:59).
[I] No se conoce la vigencia de cada aviso: se descartan los emitidos hace mas de VIGENCIA_H horas.
[I] Este feed trae solo avisos a muy corto plazo. Las alertas amarilla/naranja/roja del SMN
    salen por otra via que todavia no esta verificada.
"""
import argparse, datetime as dt, json, os, re, sys, unicodedata, urllib.parse, urllib.request
import xml.etree.ElementTree as ET

FEED = "https://ssl.smn.gob.ar/feeds/CAP/avisocortoplazo/rss_acpCAP.xml"
# "PROVINCIA:Depto,Depto;PROVINCIA:Depto"
ZONAS = os.environ.get("AVISOSUL_AR_ZONAS", "MISIONES:Iguazú")
NOMBRE = os.environ.get("AVISOSUL_AR_NOMBRE", "Puerto Iguazú")
ESTADO = os.environ.get("AVISOSUL_AR_ESTADO", "estado_ar.json")
VIGENCIA_H = float(os.environ.get("AVISOSUL_AR_VIGENCIA_H", "2"))  # [M] los avisos a muy corto plazo vencen 2 h despues de emitidos
ART = dt.timezone(dt.timedelta(hours=-3))
PIE = ("Fuente: SMN (aviso oficial a muy corto plazo). Aviso Sul es un servicio independiente y no oficial. "
       "Emergencias: 911 · Bomberos 100 · Defensa Civil 103.")


def norm(s):
    s = unicodedata.normalize("NFD", s or "")
    return re.sub(r"\s+", " ", "".join(c for c in s if unicodedata.category(c) != "Mn")).strip().lower()


def zonas_config():
    z = {}
    for parte in ZONAS.split(";"):
        if ":" in parte:
            prov, deps = parte.split(":", 1)
            z[norm(prov)] = {norm(d) for d in deps.split(",") if d.strip()}
    return z


def leer_feed(origen):
    if os.path.exists(origen):
        return open(origen, "rb").read()
    req = urllib.request.Request(origen, headers={"User-Agent": "AvisoSul/0.1"})
    with urllib.request.urlopen(req, timeout=30) as r:
        return r.read()


def areas(desc):
    """Devuelve {provincia_normalizada: [departamentos tal como vienen]}."""
    txt = re.sub(r"^.*?Departamentos:\s*", "", desc or "", flags=re.S)
    out = {}
    patron = r"([A-ZÁÉÍÓÚÜÑ][A-ZÁÉÍÓÚÜÑ ]{2,}):\s*(.*?)(?=[A-ZÁÉÍÓÚÜÑ][A-ZÁÉÍÓÚÜÑ ]{2,}:|$)"
    for prov, deps in re.findall(patron, txt, flags=re.S):
        lista = [d.strip(" .\n\t") for d in deps.split(" - ")]
        out[norm(prov)] = [d for d in lista if d]
    return out


def parsear(xml_bytes):
    avisos = []
    for it in ET.fromstring(xml_bytes).iter("item"):
        link = (it.findtext("link") or it.findtext("guid") or "").strip()
        m = re.search(r"(\d{4})_(\d\d)_(\d\d)_(\d\d)(\d\d)_cap", link)
        avisos.append({
            "id": link,
            "titulo": (it.findtext("title") or "").strip(),
            "areas": areas(it.findtext("description") or ""),
            "emitido": dt.datetime(*map(int, m.groups()), tzinfo=dt.timezone.utc).astimezone(ART) if m else None,
            "url": link,
        })
    return avisos


def de_la_zona(avisos):
    conf, out = zonas_config(), []
    for a in avisos:
        tocados = [d for prov, deps in a["areas"].items() for d in deps if norm(d) in conf.get(prov, ())]
        if tocados and a["emitido"]:
            out.append(dict(a, tocados=tocados))
    return out


ALERTAS = "https://ssl.smn.gob.ar/feeds/CAP/alertas/rss_alertaCAP.xml"
# [M] 02/12/2026: cada alerta es un CAP con varios <info> (uno por nivel y periodo), cada uno con <severity>, <onset>,
#     <expires> y <area><polygon> (lat,lon ...). No trae el color escrito.
# [I] Moderate = amarilla, Severe = naranja, Extreme = roja (equivalencia CAP habitual; confirmar con smn.gob.ar/alertas).
NIVEL_CAP = {"Moderate": "amarillo", "Severe": "naranja", "Extreme": "rojo"}
COLOR_ES = {"amarillo": "amarilla", "naranja": "naranja", "rojo": "roja"}
COLOR_PT = {"amarillo": "amarelo", "naranja": "laranja", "rojo": "vermelho"}
FEN_ES = {"tormenta": "tormentas", "lluvia": "lluvias", "viento": "viento", "nevada": "nevadas", "calor": "calor extremo",
          "frio": "frío extremo", "niebla": "niebla", "zonda": "viento Zonda", "polvo": "polvo en suspensión"}
FEN_PT = {"tormenta": "tempestades", "lluvia": "chuva", "viento": "vento", "nevada": "neve", "calor": "calor extremo",
          "frio": "frio extremo", "niebla": "nevoeiro", "zonda": "vento Zonda", "polvo": "poeira em suspensão"}
NS = "{urn:oasis:names:tc:emergency:cap:1.2}"


def _utc(txt):
    """Hora del CAP del SMN: dice -03:00 pero es UTC (ver arriba)."""
    try:
        return dt.datetime.fromisoformat(txt.strip()[:19]).replace(tzinfo=dt.timezone.utc).astimezone(ART)
    except Exception:
        return None


def _dentro(lat, lon, poly):
    c = False
    for i in range(len(poly)):
        (y1, x1), (y2, x2) = poly[i], poly[i - 1]
        if (y1 > lat) != (y2 > lat) and lon < (x2 - x1) * (lat - y1) / (y2 - y1) + x1:
            c = not c
    return c


def leer_alertas(origen=ALERTAS):
    """(lista, completa): alertas generales del SMN {evento, nivel, desde, hasta, url, poligonos} y si se pudo leer todo."""
    out, completa = [], True
    try:
        rss = ET.fromstring(leer_feed(origen))
    except Exception as e:
        print(f"alertas SMN: sin feed ({e})")
        return out, False
    for it in rss.iter("item"):
        link = (it.findtext("link") or "").strip()
        try:
            cap = ET.fromstring(leer_feed(link))
        except Exception as e:
            print(f"alertas SMN: no se pudo leer {link} ({e})")
            completa = False
            continue
        for info in cap.iter(NS + "info"):
            nivel = NIVEL_CAP.get((info.findtext(NS + "severity") or "").strip())
            desde, hasta = _utc(info.findtext(NS + "onset") or ""), _utc(info.findtext(NS + "expires") or "")
            if not (nivel and desde and hasta):
                continue
            polis = []
            for pg in info.iter(NS + "polygon"):
                try:
                    polis.append([tuple(map(float, p.split(","))) for p in (pg.text or "").split()])
                except ValueError:
                    pass
            evento = norm(info.findtext(NS + "event") or "")
            clave = next((k for k in FEN_ES if k in evento), evento.split(" ")[0] if evento else "")
            out.append({"evento": clave, "nivel": nivel, "desde": desde, "hasta": hasta, "url": link, "poligonos": polis})
    return out, completa


def alertas_previas(slug, pub, ahora):
    """Si el SMN no respondió, las alertas de la vuelta anterior que siguen vigentes no se borran: antes la ciudad quedaba
    "sin avisos" y, al volver el feed, el mismo aviso salía otra vez."""
    try:
        viejo = json.load(open(os.path.join("datos", slug + ".json"), encoding="utf-8")).get("avisos", [])
        ids = {x.get("id") for x in pub}
        return [x for x in viejo if x.get("tipo") == "alerta" and x.get("id") not in ids and dt.datetime.fromisoformat(x["hasta"]) > ahora]
    except Exception:
        return []


COLOR_TXT = (("roj", "rojo"), ("naranja", "naranja"), ("amarill", "amarillo"))


def detalle_acp(link, cache):
    """Nivel, texto y vencimiento de un aviso a muy corto plazo, leídos de su CAP (una sola vez por aviso).
    [I] 18/12/2026: hasta acá el aviso quedaba sin nivel, contaba como amarillo y el push y el WhatsApp lo filtraban
        (por defecto salen naranja y rojo). Piedra Libre avisó en Córdoba un "aviso naranja a corto plazo" y nosotros no.
    Orden: color escrito en el texto > severity del CAP > naranja (el SMN emite estos avisos para tormentas fuertes)."""
    if link in cache:
        return cache[link]
    nivel, texto, hasta = None, "", None
    try:
        cap = ET.fromstring(leer_feed(link))
        orden = {"amarillo": 1, "naranja": 2, "rojo": 3}
        for info in cap.iter(NS + "info"):
            t = " ".join(info.findtext(NS + k) or "" for k in ("headline", "event", "description"))
            texto = texto or re.sub(r"\s+", " ", info.findtext(NS + "headline") or info.findtext(NS + "event") or "").strip()
            n = next((c for k, c in COLOR_TXT if k in norm(t)), None) or NIVEL_CAP.get((info.findtext(NS + "severity") or "").strip())
            if n and (not nivel or orden[n] > orden[nivel]):
                nivel = n
            h = _utc(info.findtext(NS + "expires") or "")
            if h and (not hasta or h > hasta):
                hasta = h
    except Exception as e:
        print(f"aviso corto plazo: no se pudo leer {link} ({e})")
        return {"nivel": "naranja", "texto": "", "hasta": None}   # sin guardar: se reintenta en la próxima vuelta
    cache[link] = {"nivel": nivel or "naranja", "texto": texto, "hasta": hasta.isoformat(timespec="seconds") if hasta else None}
    return cache[link]


def titulo_acp(x, det):
    """'Aviso naranja a muy corto plazo por tormentas fuertes con granizo' (el color va escrito para la gente y para los filtros)."""
    base = det.get("texto") or x["titulo"]
    fen = re.sub(r"^.*?\bpor\b\s*", "", base, flags=re.I) if re.search(r"\bpor\b", base, re.I) else base
    fen = fen.strip(" .").lower()
    es = f"Aviso {det['nivel']} a muy corto plazo" + (f" por {fen}" if fen else "")
    pt = f"Aviso {COLOR_PT[det['nivel']]} de curtíssimo prazo do SMN" + (f" ({fen})" if fen else "")
    return es, pt


def alertas_de(alertas, lat, lon, ahora):
    """Alertas vigentes o que empiezan en las proximas 12 h sobre el punto; una por fenomeno (la de mayor nivel)."""
    orden = {"amarillo": 1, "naranja": 2, "rojo": 3}
    mejor = {}
    for a in alertas:
        if a["hasta"] <= ahora or a["desde"] > ahora + dt.timedelta(hours=12):
            continue
        if not any(_dentro(lat, lon, p) for p in a["poligonos"] if len(p) > 2):
            continue
        k = a["evento"]
        if k not in mejor or (orden[a["nivel"]], -a["desde"].timestamp()) > (orden[mejor[k]["nivel"]], -mejor[k]["desde"].timestamp()):
            mejor[k] = a
    return [{
        "titulo_es": f"Alerta {COLOR_ES[a['nivel']]} por {FEN_ES.get(a['evento'], a['evento'])}",
        "titulo_pt": f"Alerta {COLOR_PT[a['nivel']]} de {FEN_PT.get(a['evento'], a['evento'])}",
        "nivel": a["nivel"], "desde": a["desde"].isoformat(timespec="seconds"), "hasta": a["hasta"].isoformat(timespec="seconds"),
        "url": "https://www.smn.gob.ar/alertas", "id": f"smn-alerta|{a['evento']}|{a['nivel']}|{a['desde']:%Y%m%d%H}",
        "tipo": "alerta"} for a in mejor.values()]


def mensaje(a):
    titulo = a["titulo"].capitalize()
    deps = ", ".join(a["tocados"])
    return "\n".join([
        f"AVISO OFICIAL A MUY CORTO PLAZO · {NOMBRE}", "",
        f"⚠️ {titulo}", "",
        f"SMN, emitido el {a['emitido']:%d/%m} a las {a['emitido']:%H:%M}. Afecta parcialmente: {deps}.", "",
        f"Texto original: {a['url']}", "", PIE,
    ])


def historial(slug, fuente, vigentes, ahora):
    """Deja constancia diaria de los avisos oficiales vistos en cada ciudad: historial/<ciudad>/<AAAA-MM-DD>.json.
    Sirve de base para el informe del seguro: el historial publico del repositorio fecha cada registro."""
    carpeta = os.path.join("historial", slug)
    os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora:%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": fuente, "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes:
        e = reg["avisos"].setdefault(a.get("id") or a["url"], dict(a, visto_desde=t))
        e["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def enviar(texto, chat):
    tok = os.environ.get("TELEGRAM_TOKEN")
    if not (tok and chat):
        return False
    datos = urllib.parse.urlencode({"chat_id": chat, "text": texto, "disable_web_page_preview": "true"}).encode()
    urllib.request.urlopen(f"https://api.telegram.org/bot{tok}/sendMessage", datos, timeout=30).read()
    return True


def main():
    p = argparse.ArgumentParser()
    p.add_argument("modo", choices=["nuevos"], nargs="?", default="nuevos")
    p.add_argument("--feed", default=FEED)
    p.add_argument("--ahora", help="AAAA-MM-DD HH:MM, para pruebas")
    p.add_argument("--alertas", default=ALERTAS, help="feed de alertas (archivo local para pruebas)")
    a = p.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=ART) if a.ahora else dt.datetime.now(ART)
    global ZONAS, NOMBRE
    todos = parsear(leer_feed(a.feed))
    generales, completas = leer_alertas(a.alertas)
    ruta = os.path.join(os.path.dirname(os.path.abspath(__file__)), "ciudades.json")
    lista = [c for c in json.load(open(ruta, encoding="utf-8")) if c["pais"] == "ar"]
    vistos = json.load(open(ESTADO)) if os.path.exists(ESTADO) else {}
    if not isinstance(vistos, dict):
        vistos = {}
    limite = dt.timedelta(hours=VIGENCIA_H)
    owner = os.environ.get("TELEGRAM_OWNER")
    hubo = False
    os.makedirs("datos", exist_ok=True)
    rc = os.path.join(os.path.dirname(os.path.abspath(ESTADO)), "acp_cache.json")
    cache = json.load(open(rc, encoding="utf-8")) if os.path.exists(rc) else {}
    for c in lista:
        slug, ZONAS, NOMBRE = c["slug"], c["smn"], c["nombre"]
        avisos = de_la_zona(todos)
        vig = [x for x in avisos if dt.timedelta(0) <= ahora - x["emitido"] <= limite]
        pub = []
        for x in vig:
            det = detalle_acp(x["url"], cache)
            tes, tpt = titulo_acp(x, det)
            pub.append({"titulo_es": tes, "titulo_pt": tpt, "nivel": det["nivel"],
                        "desde": x["emitido"].isoformat(timespec="seconds"),
                        "hasta": det.get("hasta") or (x["emitido"] + limite).isoformat(timespec="seconds"),
                        "url": x["url"], "tipo": "corto_plazo"})
        pub += alertas_de(generales, c["lat"], c["lon"], ahora)
        if not completas:
            pub += alertas_previas(slug, pub, ahora)
        json.dump({"ciudad": slug, "fuente": "SMN", "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub},
                  open(os.path.join("datos", slug + ".json"), "w", encoding="utf-8"), ensure_ascii=False)
        historial(slug, "SMN", pub, ahora)
        ya = set(vistos.get(slug, []))
        nuevos = [x for x in vig if x["id"] not in ya]
        vistos[slug] = sorted(ya | {x["id"] for x in avisos})
        canal = os.environ.get("TELEGRAM_CANAL_" + slug.upper())
        publicar = os.environ.get("PUBLICAR") == "1" and canal
        for x in nuevos:
            txt = mensaje(x)
            print(f"\n===== {slug} aviso {x['emitido']:%Y-%m-%d %H:%M} [es] =====\n{txt}")
            enviar(f"[BORRADOR {slug}] Para pegar en el canal de WhatsApp:\n\n{txt}", owner)
            if publicar:
                enviar(txt, canal)
        hubo = hubo or bool(nuevos)
    json.dump(vistos, open(ESTADO, "w"))
    viejo = (ahora - dt.timedelta(days=2)).strftime("%Y_%m_%d")   # el nombre del CAP trae la fecha: se olvidan los de hace 2 días
    cache = {k: v for k, v in cache.items() if (re.search(r"(\d{4}_\d\d_\d\d)_\d{4}_cap", k) or [None, "9"])[1] >= viejo}
    json.dump(cache, open(rc, "w", encoding="utf-8"), ensure_ascii=False)
    if not hubo:
        print("Sin mensajes para este modo.")


if __name__ == "__main__":
    sys.exit(main())
