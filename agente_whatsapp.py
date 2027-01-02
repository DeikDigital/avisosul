"""Aviso Sul — agente de WhatsApp.

Lo corre la tarea programada (agentes.sh) dentro de vivo/, despues de los agentes de avisos.
Para cada persona inscripta y activa, busca los avisos oficiales vigentes (datos/zonas.json) cuyo
contorno toca su punto (con 5 km de tolerancia) y le manda una plantilla de WhatsApp, una sola vez por aviso.

Configuracion en datos_privados/whatsapp.json (fuera de public_html; la completa Deik, nunca va al repositorio):
  {"activo": true, "token": "...", "phone_number_id": "...", "numero_publico": "55...",
   "plantilla": "aviso_clima", "verify_token": "...", "app_secret": "..."}
Sin esa configuracion, o con "activo": false, no envia nada.  --prueba muestra lo que mandaria sin enviar.
"""
import json, math, os, sys, time, urllib.error, urllib.request, fcntl
from datetime import datetime

RAIZ = os.path.dirname(os.path.abspath(__file__))                       # public_html
PRIV = os.environ.get("AVISOSUL_DATOS") or os.path.join(os.path.dirname(RAIZ), "datos_privados")
PRUEBA = "--prueba" in sys.argv
MAX_POR_CORRIDA = 200                                                   # tope de seguridad de gasto por corrida
MAX_SEG = 90                                                            # agentes.sh corta a los 120 s: paramos antes, con todo guardado
MAX_ENV = 120                                                           # avisos ya mandados que se recuerdan por persona
GV_JUNTAS = 3 * 3600                                                    # granizo en vivo de ciudades vecinas: un solo mensaje por lugar
# Errores de Meta que son de NUESTRA cuenta (pago pendiente, bloqueo, token): no sale ningún mensaje hasta resolverlos
WA_CUENTA = (131042, 131031, 368, 131045, 133010, 190, 10, 200)
WA_REINTENTA = WA_CUENTA + (131000, 131016, 131048, 131056, 130429, 131057, 1, 2, 4, 80007)
WA_INTENTOS = 6


def dentro(lat, lon, poly):
    """Punto dentro de poligono; poly = [[lat, lon], ...]."""
    c = False
    j = len(poly) - 1
    for i in range(len(poly)):
        yi, xi = poly[i]; yj, xj = poly[j]
        if (yi > lat) != (yj > lat) and lon < (xj - xi) * (lat - yi) / ((yj - yi) or 1e-12) + xi:
            c = not c
        j = i
    return c


def cerca(lat, lon, poly, km=5.0):
    k = math.cos(math.radians(lat))
    for i in range(len(poly)):
        (y1, x1), (y2, x2) = poly[i], poly[(i + 1) % len(poly)]
        ax, ay, bx, by = (x1 - lon) * k * 111, (y1 - lat) * 111, (x2 - lon) * k * 111, (y2 - lat) * 111
        dx, dy = bx - ax, by - ay
        t = max(0, min(1, -(ax * dx + ay * dy) / ((dx * dx + dy * dy) or 1e-12)))
        if math.hypot(ax + t * dx, ay + t * dy) <= km:
            return True
    return False


def toca(lat, lon, aviso, km=5.0):
    return any(dentro(lat, lon, p) or cerca(lat, lon, p, km) for p in aviso["poligonos"])


def dist_km(a, b, c, d):
    k = math.cos(math.radians((a + c) / 2))
    return math.hypot((a - c) * 111, (b - d) * 111 * k)


MAX_DIA = 3          # tope por persona por dia (los rojos no cuentan)
MAX_DIA_LUGAR = 1    # Argentina: un aviso por dia por cada lugar de familia (los rojos no cuentan)


from datetime import timezone as _tz, timedelta as _td
LOCAL = _tz(_td(hours=-3))
try:                                                                    # hora de cada ciudad (EE.UU., Canadá, Sudáfrica)
    from zoneinfo import ZoneInfo
except Exception:
    ZoneInfo = None


def zona(tz):
    try:
        return ZoneInfo(tz) if (ZoneInfo and tz) else LOCAL
    except Exception:
        return LOCAL


IDIOMA_META = {"es": "es", "pt": "pt_BR", "en": "en", "fr": "fr"}     # plantillas aprobadas por idioma (en/fr desde 14/12)
PAISES_CIUDAD = ("ar", "uy", "py", "us", "ca", "gb", "ie", "za")        # avisos que llegan por ciudad (sin contorno)


def lang_de(x):
    l = x.get("lang")
    return l if l in IDIOMA_META else "pt"


def titulo_de(a, lg):
    if lg == "fr":
        return a.get("titulo_fr") or a.get("titulo_en") or a.get("titulo_pt") or ""
    if lg == "en":
        return a.get("titulo_en") or a.get("titulo_pt") or ""
    return a.get("titulo_es" if lg == "es" else "titulo_pt") or a.get("titulo_pt") or a.get("titulo_es") or ""


def hora_fin(iso, tz, pais, lg):
    """Hasta cuándo vale el aviso, en la hora de la ciudad. EE.UU.: 'Dec 14, 3:00 PM CST'."""
    d = datetime.fromisoformat(iso)
    if d.tzinfo is None:
        d = d.replace(tzinfo=LOCAL)
    d = d.astimezone(zona(tz))                                          # sin tz (AR y BR) = UTC-3; el granizo en vivo viene en UTC
    if pais == "us":
        return d.strftime("%b %d, %I:%M %p ").replace(" 0", " ") + (d.tzname() or "")
    if lg in ("en", "fr"):
        return d.strftime("%d/%m %H:%M ") + (d.tzname() or "")
    return d.strftime("%d/%m %H:%M")


def fenomenos(a):
    t = (a.get("titulo_pt", "") + " " + a.get("titulo_es", "") + " " + a.get("evento", "")).lower()
    f = []
    t += " " + (a.get("titulo_en", "") + " " + a.get("titulo_fr", "")).lower()
    if any(k in t for k in ("granizo", "hail", "grêle")): f.append("granizo")
    if any(k in t for k in ("chuva", "lluvia", "alag", "inunda", "acumulado", "rain", "flood", "pluie")): f.append("chuva")
    if any(k in t for k in ("vento", "viento", "vendaval", "ventania", "rafaga", "ráfaga", "wind", "vent")): f.append("vento")
    if any(k in t for k in ("tempestade", "tormenta", "raio", "rayo", "eletric", "eléctric", "elétric", "thunder", "tornado", "orage")): f.append("raios")
    return f


def pasa(a, pr, tz=None):
    """Preferencias de Ajustes: nivel minimo, fenomenos y silencio de noche (salvo nivel extremo).
    Si un aviso cae en el horario de silencio no se marca como enviado: sale a la mañana si sigue vigente."""
    pr = pr or {}
    n = {"rojo": 3, "naranja": 2}.get(a.get("nivel"), 1)
    if n < pr.get("nivel", 2):                                           # por defecto: naranja y rojo
        return False
    f = fenomenos(a)
    if f and not any(x in pr.get("fen", ["granizo", "chuva", "vento", "raios"]) for x in f):
        return False
    urge = a.get("tipo") == "corto_plazo" or bool(a.get("gv")) or str(a.get("id", "")).startswith("gv:")   # inminente: pasa el silencio (18/12/2026)
    if pr.get("noche") and ((n < 3 and not urge) or pr.get("rj")):     # rj: Premium silencia también los extremos
        h = datetime.now(zona(tz)).hour                                  # hora de la ciudad de la persona
        d, hs = pr.get("desde", 23), pr.get("hasta", 7)
        if (h >= d or h < hs) if d > hs else (d <= h < hs):
            return False
    return True


GRAPH = os.environ.get("AVISOSUL_GRAPH_URL") or "https://graph.facebook.com/v21.0/"


def ultimos8(t):
    return "".join(ch for ch in str(t) if ch.isdigit())[-8:]


def con_botones(cfg, tel):
    """Aviso con botones de seguimiento: por ahora solo los numeros de prueba (botones_para), salvo botones_todos."""
    return bool(cfg.get("botones_todos")) or any(ultimos8(t) == ultimos8(tel) for t in cfg.get("botones_para") or [])


def registrar_botones(tel, la, lo, lugar, titulo, hasta_ts, lang, tz=None):
    """Anota el aviso en whatsapp_botones.json (mismo formato y bloqueo que api/wa_seguir.php) y devuelve el id."""
    bid = os.urandom(5).hex()
    fd = os.open(os.path.join(PRIV, "whatsapp_botones.json"), os.O_RDWR | os.O_CREAT, 0o640)
    with os.fdopen(fd, "r+") as h:
        fcntl.flock(h, fcntl.LOCK_EX)
        txt = h.read()
        d = json.loads(txt) if txt.strip() else {}
        if not isinstance(d, dict):
            d = {}
        d = {k: v for k, v in d.items() if v.get("t", 0) > time.time() - 2 * 86400}
        d[bid] = {"tel": tel, "lat": la, "lon": lo, "lugar": lugar, "titulo": titulo, "hasta": int(hasta_ts),
                  "lang": lang if lang in IDIOMA_META else "pt", "tz": tz, "t": int(time.time())}
        h.seek(0); h.truncate(); h.write(json.dumps(d, ensure_ascii=False))
        fcntl.flock(h, fcntl.LOCK_UN)
    return bid


def enviar(cfg, para, params, lang, botones=None):
    comp = [{"type": "body", "parameters": [{"type": "text", "text": p[:200]} for p in params]}]
    nombre = cfg.get("plantilla", "aviso_clima")
    if botones:                                                          # plantilla con 3 botones de seguimiento
        nombre = cfg.get("plantilla_botones") or "aviso_clima_botones"
        comp += [{"type": "button", "sub_type": "quick_reply", "index": str(i),
                  "parameters": [{"type": "payload", "payload": f"AS|{k}|{botones}"}]} for i, k in enumerate(("S5", "S20", "OFF"))]
    cuerpo = {"messaging_product": "whatsapp", "to": para, "type": "template",
              "template": {"name": nombre, "language": {"code": IDIOMA_META.get(lang, "pt_BR")}, "components": comp}}
    req = urllib.request.Request(f"{GRAPH}{cfg['phone_number_id']}/messages",
                                 data=json.dumps(cuerpo).encode(), method="POST",
                                 headers={"Authorization": "Bearer " + cfg["token"], "Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=15) as r:
        j = json.loads(r.read().decode("utf-8", "replace") or "{}")
    return ((j.get("messages") or [{}])[0] or {}).get("id") or ""


def error_meta(e):
    """(código, texto) de un envío que falló. El texto es el de Meta, para poder saber qué pasó."""
    if isinstance(e, urllib.error.HTTPError):
        try:
            x = json.loads(e.read().decode("utf-8", "replace")).get("error") or {}
        except Exception:
            x = {}
        return int(x.get("code") or 0), f"HTTP {e.code} {x.get('code', '')} {(x.get('error_data') or {}).get('details') or x.get('message') or ''}"[:200]
    return 0, type(e).__name__


def leer(nombre, defecto=None):
    """JSON de datos_privados con bloqueo de lectura (PHP los escribe con bloqueo). Si está roto, falla: mejor un error
    a la vista que creer que nadie es Premium."""
    f = os.path.join(PRIV, nombre)
    if not os.path.exists(f):
        return {} if defecto is None else defecto
    with open(f, encoding="utf-8") as h:
        fcntl.flock(h, fcntl.LOCK_SH)
        txt = h.read()
        fcntl.flock(h, fcntl.LOCK_UN)
    d = json.loads(txt) if txt.strip() else {}
    return d if isinstance(d, dict) else {}


def salud_falla(cod, msg):
    """Error de la cuenta al enviar: queda en whatsapp_salud.json (mismo archivo que wa_salud_anotar() en api/_comun.php)."""
    try:
        with open(os.path.join(PRIV, "whatsapp_salud.json"), "a+", encoding="utf-8") as h:
            fcntl.flock(h, fcntl.LOCK_EX)
            h.seek(0); txt = h.read()
            try:
                d = json.loads(txt) if txt.strip() else {}
            except Exception:
                d = {}
            if not isinstance(d, dict):
                d = {}
            d.update({"fallo": int(time.time()), "codigo": cod, "msg": msg})
            nuevo = json.dumps(d, ensure_ascii=False)
            h.seek(0); h.truncate(); h.write(nuevo)
            fcntl.flock(h, fcntl.LOCK_UN)
    except Exception as e:
        print("whatsapp: no pude anotar la falla", type(e).__name__)


def vigente(a, ahora):
    try:
        return datetime.fromisoformat(a["hasta"]).timestamp() > ahora
    except Exception:
        return True                                                      # sin vencimiento claro: lo decide la fuente


def slug_de(a):
    return a.get("slug") or (a["id"].split(":")[1] if a["id"].startswith(("c:", "gv:")) else "")


def rango(a):
    """Granizo en vivo: tormenta fuerte (1) < granizo naranja (2) < rojo (3). Los oficiales, por su color."""
    return 3 if a.get("nivel") == "rojo" else 1 if a.get("fuerte") else 2


def firma(a, clave):
    """El mismo aviso visto desde dos ciudades vecinas es un solo mensaje para la persona."""
    if a["id"].startswith("gv:"):
        return "gv|" + clave
    if a.get("tipo") == "corto_plazo":                                   # el SMN los renueva cada rato: uno cada 90 min, salvo que suba de nivel
        return "acp|" + clave
    if str(a["id"]).startswith("c:") and a.get("inv"):   # nieve y frío: la fuente corre la hora de fin varias veces y es el mismo aviso
        return "|".join(("inv", clave, a.get("titulo_en") or "", a.get("nivel") or ""))
    return "|".join(("of", clave, a.get("titulo_pt") or a.get("titulo_es") or "", a.get("nivel") or "", a.get("hasta") or ""))


def granizo_vivo():
    """Avisos de granizo en vivo que arma api/granizo_vivo.php (satelite GOES-19, no oficiales; 12/12/2026).
    Tienen la forma de un aviso oficial (contorno de 20 km alrededor de la ciudad), asi que salen por la misma plantilla,
    una vez por episodio. Se apagan con "whatsapp": false o "activo": false en datos_privados/granizo_vivo.json."""
    try:
        c = json.load(open(os.path.join(PRIV, "granizo_vivo.json")))
    except Exception:
        c = {}
    if c.get("activo") is False or c.get("whatsapp") is False:
        return []
    try:
        j = json.load(open(os.path.join("datos", "granizo_vivo.json"), encoding="utf-8"))
    except Exception:
        return []
    if time.time() - j.get("t", 0) > 30 * 60:                           # la tarea no corrio hace rato: nada viejo
        return []
    return [a for a in j.get("avisos", []) if a.get("poligonos") and datetime.fromisoformat(a["hasta"]).timestamp() > time.time()]


def registrar(sumas, fallas=None):
    """Suma los WhatsApp que salieron por episodio en datos_privados/alertas_registro.json (mismo archivo y bloqueo que
    alertas_registrar() en api/_comun.php; 15/12/2026: "no queda registro de cuantos salieron")."""
    if not (sumas or fallas) or PRUEBA:
        return
    f = os.path.join(PRIV, "alertas_registro.json")
    try:
        with open(f, "a+") as h:
            fcntl.flock(h, fcntl.LOCK_EX)
            h.seek(0); txt = h.read()
            try:
                d = json.loads(txt) if txt.strip() else {}
            except Exception:
                d = {}
            if not isinstance(d, dict):
                d = {}
            ahora = int(time.time())
            for k, x in sumas.items():
                e = d.get(k) or {"slug": x.get("slug", ""), "titulo": x.get("titulo", ""), "nivel": x.get("nivel", ""), "desde": ahora, "push": 0, "mail": 0, "wa": 0}
                e["wa"] = int(e.get("wa", 0)) + int(x.get("wa", 0))
                e["wa_candidatos"] = max(int(e.get("wa_candidatos", 0)), int(x.get("wa_candidatos", 0)))
                e["ult"] = ahora
                d[k] = e
            for k, n in (fallas or {}).items():                          # Meta avisó después que no los entregó
                if k in d:
                    d[k]["wa"] = max(0, int(d[k].get("wa", 0)) - n)
                    d[k]["wa_fallo"] = int(d[k].get("wa_fallo", 0)) + n
            nuevo = json.dumps(d, ensure_ascii=False)
            h.seek(0); h.truncate(); h.write(nuevo)
            fcntl.flock(h, fcntl.LOCK_UN)
    except Exception as e:
        print("whatsapp: no pude anotar el registro", type(e).__name__)


def main():
    cfg_f = os.path.join(PRIV, "whatsapp.json")
    cfg = json.load(open(cfg_f)) if os.path.exists(cfg_f) else {}
    if not PRUEBA and not (cfg.get("activo") and cfg.get("token") and cfg.get("phone_number_id")):
        print("whatsapp: apagado (falta configuracion)"); return
    zf = os.path.join("datos", "zonas.json")
    if not os.path.exists(zf):
        print("whatsapp: sin zonas"); return
    t0 = ahora_ts = time.time()
    avisos = [a for a in json.load(open(zf, encoding="utf-8")).get("avisos", []) if vigente(a, ahora_ts)]
    avisos = granizo_vivo() + avisos                                    # granizo en vivo del satelite, aunque no haya aviso oficial
    ins_f = os.path.join(PRIV, "whatsapp_inscritos.json")
    if not os.path.exists(ins_f):
        print("whatsapp: sin inscritos"); return
    prem = leer("premium.json")
    fallidos = leer("whatsapp_salud.json").get("fallidos") or {}         # los anota el webhook cuando Meta no entrega
    if not isinstance(fallidos, dict):
        fallidos = {}
    enviados = errores = 0
    ult_error = ""
    reg = {}                                                             # por aviso: WhatsApp que salieron y Premium que lo tenian
    fallas = {}                                                          # por aviso: los que Meta no entregó
    cuenta = {"activos": 0, "premium": 0, "con_aviso": 0}                # por que da 0: diagnostico en la salida de la tarea
    try:                                                                  # clientes empresa: su nombre va adelante del aviso
        MARCAS = json.load(open(os.path.join(RAIZ, "marcas", "marcas.json"), encoding="utf-8"))
    except Exception:
        MARCAS = {}

    def marca_de(email):
        r = str((prem.get(email or "") or {}).get("regalo") or "")
        m = MARCAS.get(r[8:]) if r.startswith("empresa:") else None
        return (m or {}).get("nome") if isinstance(m, dict) else None
    ciudad_av = {}                                                       # avisos por ciudad (SMN y los que no traen contorno)

    def de_ciudad(slug):
        if slug not in ciudad_av:
            try:
                d = json.load(open(os.path.join("datos", slug + ".json"), encoding="utf-8"))
            except Exception:
                d = {}
            ciudad_av[slug] = [dict(a, id="c:" + slug + ":" + (a["id"] if str(a.get("id")).startswith(("nws|", "eccc|", "meteoalarm|"))   # id propio que no cambia al actualizarse
                                                            else (a.get("url") or "") + ":" + (a.get("desde") or "")))
                               for a in d.get("avisos", []) if a.get("hasta") and vigente(a, ahora_ts)]
        return ciudad_av[slug]
    try:
        TODAS = json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8"))
    except Exception:
        TODAS = []
    CIUD = [c for c in TODAS if c.get("pais") in PAISES_CIUDAD]
    NOMBRE = {c["slug"]: c.get("nombre") or c["slug"] for c in TODAS}
    TZC = {c["slug"]: c.get("tz") for c in TODAS}
    PAISC = {c["slug"]: c.get("pais") for c in TODAS}

    def ciudades_cerca(la, lo, km):
        """Argentina: el SMN avisa por ciudad/zona; tomamos las ciudades cuyo centro esta a menos de km + 15 del punto."""
        return [c["slug"] for c in CIUD if dist_km(la, lo, c["lat"], c["lon"]) <= km + 15]

    def pais_punto(la, lo):
        c = min(TODAS, key=lambda c: dist_km(la, lo, c["lat"], c["lon"]), default=None)
        return c.get("pais") if c and dist_km(la, lo, c["lat"], c["lon"]) <= 200 else None
    hoy = datetime.now(LOCAL).strftime("%Y-%m-%d")

    def persona(tel, x):
        nonlocal enviados, errores, ult_error
        if x.get("estado") != "ativo":
            return
        cuenta["activos"] += 1
        x["enviados"] = list(x.get("enviados") or [])
        firmas = x["firmas"] = {k: v for k, v in (x.get("firmas") or {}).items() if v[0] > ahora_ts - 2 * 86400}
        rein = x["rein"] = {k: v for k, v in (x.get("rein") or {}).items() if v[1] > ahora_ts - 2 * 86400}
        wam = x["wam"] = {k: v for k, v in (x.get("wam") or {}).items() if v["t"] > ahora_ts - 2 * 86400}
        if (x.get("dia") or {}).get("f") != hoy:
            x["dia"] = {"f": hoy, "n": 0, "lug": {}}
        dia = x["dia"]
        if not isinstance(dia.get("lug"), dict):                         # PHP guarda el {} vacío como []
            dia["lug"] = {}
        # los que Meta no entregó: se descuentan y, si el error es pasajero o de nuestra cuenta, se vuelve a intentar mientras el aviso siga vigente
        for w in [w for w in wam if w in fallidos]:
            v = wam.pop(w)
            fallas[v["a"]] = fallas.get(v["a"], 0) + 1
            if v.get("d") == hoy and dia["n"] > 0:
                dia["n"] -= 1
                if v.get("c") and dia["lug"].get(v["c"], 0) > 0:
                    dia["lug"][v["c"]] -= 1
            if int((fallidos[w] or {}).get("c") or 0) in WA_REINTENTA:
                n = (rein.get(v["k"]) or [0, 0])[0] + 1
                rein[v["k"]] = [n, ahora_ts + 600 * 2 ** (n - 1) - 60]   # 10, 20, 40, 80… min
                if n < WA_INTENTOS:
                    x["enviados"] = [i for i in x["enviados"] if i != v["k"]]
                    firmas.pop(v["f"], None)
        em = x.get("email") or ""
        pago = int((prem.get(em) or {}).get("hasta", 0)) >= ahora_ts
        if not pago and not x.get("promo"):                              # solo Premium vigente (cada mensaje cuesta)
            return
        cuenta["premium"] += 1
        pr = dict(x.get("prefs") or {})
        if not pago:                                                     # Premium gratis (UY/PY/BO): solo alertas naranja y roja
            pr["nivel"] = max(2, int(pr.get("nivel", 2)))
        km = float(pr.get("km", 5))
        ciudad = x.get("cidade") or ""
        pais_c = PAISC.get(ciudad)
        tz_c = TZC.get(ciudad)
        lg = lang_de(x)
        # puntos: el principal (se actualiza solo al abrir la app y cada hora) y los lugares de familia activos
        puntos = [("", x["lat"], x["lon"], ciudad)] + \
                 [(k, p["lat"], p["lon"], p.get("nome", "")) for k, p in (x.get("extras") or {}).items() if not p.get("mute")]
        cand, por_ciudad = [], {}                                        # (aviso, clave del punto) en orden: principal primero
        for clave, la, lo, _ in puntos:
            # avisos por ciudad: SMN (Argentina), INUMET (Uruguay), DMH (Paraguay), NWS (EE.UU.), Environment Canada y SAWS (Sudáfrica).
            # Lo decide el lugar, no solo el teléfono: un celular de Brasil con la casa en Córdoba también los recibe.
            pc = por_ciudad[clave] = tel.startswith(("54", "598", "595")) or ((pais_c if clave == "" and pais_c else pais_punto(la, lo)) in PAISES_CIUDAD)
            if pc:
                slugs = ([ciudad] if clave == "" and ciudad else []) + ciudades_cerca(la, lo, km)
                for s in dict.fromkeys(slugs):
                    cand += [(a, clave) for a in de_ciudad(s)]
            cand += [(a, clave) for a in avisos if a.get("poligonos") and toca(la, lo, a, km)]
        if cand:
            cuenta["con_aviso"] += 1
        for a, _ in cand:
            r = reg.setdefault(a["id"], {"slug": slug_de(a),
                                         "titulo": a.get("titulo_es") or a.get("titulo") or "", "nivel": a.get("nivel", ""), "wa": 0, "wa_candidatos": 0})
            r["wa_candidatos"] += 1
        # primero su lugar, después lo más grave y su propia ciudad
        cand.sort(key=lambda t: (t[1] != "", -rango(t[0]), slug_de(t[0]) != ciudad))
        for a, clave in cand:
            rojo = a.get("nivel") == "rojo"
            env = a["id"] + ("|rojo" if rojo else "")                    # si el aviso sube a rojo, sale de nuevo
            if env in x["enviados"] or a["id"] + "|rojo" in x["enviados"]:
                continue
            if enviados >= MAX_POR_CORRIDA or time.time() - t0 > MAX_SEG:
                break
            if rein.get(env, [0, 0])[1] > ahora_ts or not pasa(a, pr, tz_c):
                continue
            fi = firma(a, clave)
            ya = firmas.get(fi)
            junta = GV_JUNTAS if fi.startswith("gv|") else 5400 if fi.startswith("acp|") else 2 * 86400
            if ya and ya[0] > ahora_ts - junta and ya[1] >= rango(a):
                x["enviados"].append(env)                                # ya le llegó por la ciudad vecina
                continue
            if not rojo and dia["n"] >= MAX_DIA:
                continue
            if not rojo and por_ciudad[clave] and clave and dia["lug"].get(clave, 0) >= MAX_DIA_LUGAR:
                continue
            hasta = hora_fin(a["hasta"], tz_c, pais_c, lg)
            lugar = next((n for k, _, _, n in puntos if k == clave), "")
            titulo = titulo_de(a, lg) + ((" — " + lugar) if clave and lugar else "")
            if a.get("inv") and a.get("desde") and datetime.fromisoformat(a["desde"]).timestamp() > ahora_ts + 1800:   # sale hasta 48 h antes: dice cuándo empieza
                titulo += {"es": ", desde el ", "en": ", starting ", "fr": ", à partir du "}.get(lg, ", a partir de ") + hora_fin(a["desde"], tz_c, pais_c, lg)
            mc = marca_de(em)
            if mc:
                titulo = mc + {"es": " te avisa: ", "en": " alert: ", "fr": " vous avertit : "}.get(lg, " avisa: ") + titulo
            dest = (slug_de(a) if a["id"].startswith(("c:", "gv:")) else "") or ciudad or "app"
            params = [titulo, hasta, ("https://hailahead.com/" if lg in ("en", "fr") else "https://avisosul.com/") + dest + "/"]
            w = ""
            if PRUEBA:
                print("PRUEBA ->", tel[:4] + "…" + tel[-2:], params)
            else:
                bid = None
                if con_botones(cfg, tel):
                    la, lo = next(((pla, plo) for k, pla, plo, _ in puntos if k == clave), (x["lat"], x["lon"]))
                    try:
                        bid = registrar_botones(tel, la, lo, lugar if clave else NOMBRE.get(ciudad, {"es": "tu zona", "en": "your area", "fr": "votre secteur"}.get(lg, "sua região")), titulo,
                                                datetime.fromisoformat(a["hasta"]).timestamp(), x.get("lang"), tz_c if pais_c in ("us", "ca", "gb", "ie", "za") else None)
                        w = enviar(cfg, tel, params, x.get("lang"), bid)
                    except Exception as e:                               # plantilla con botones sin aprobar: sale la comun
                        print("whatsapp: sin botones para", tel[-2:], error_meta(e)[1]); bid = None
                if not bid:
                    try:
                        w = enviar(cfg, tel, params, x.get("lang"))
                    except Exception as e:                               # un envio fallido no frena al resto
                        cod, ult_error = error_meta(e); errores += 1
                        print("whatsapp: error con", tel[-2:], ult_error)
                        if cod in WA_CUENTA:
                            salud_falla(cod, ult_error)
                        continue
            x["enviados"].append(env); enviados += 1
            reg[a["id"]]["wa"] += 1
            firmas[fi] = [ahora_ts, rango(a)]
            if w:
                wam[w] = {"a": a["id"], "k": env, "f": fi, "t": ahora_ts, "c": clave, "d": None if rojo else hoy}
            if not rojo:
                dia["n"] += 1
                if clave:
                    dia["lug"][clave] = dia["lug"].get(clave, 0) + 1
        x["enviados"] = x["enviados"][-MAX_ENV:]                         # se recuerdan aunque la fuente falle una vuelta (antes se repetían)

    with open(ins_f, "r+", encoding="utf-8") as h:                       # mismo bloqueo que usa la API en PHP
        fcntl.flock(h, fcntl.LOCK_EX)
        txt = h.read()
        ins = json.loads(txt) if txt.strip() else {}
        try:
            for tel, x in (ins or {}).items():
                try:
                    persona(tel, x)
                except Exception as e:                                   # una ficha rota no frena al resto ni pierde lo ya mandado
                    errores += 1; ult_error = f"ficha {tel[-2:]}: {type(e).__name__} {e}"
                    print("whatsapp: error en la", ult_error)
        finally:
            if not PRUEBA and ins:
                nuevo = json.dumps(ins, ensure_ascii=False)
                nuevo.encode("utf-8")                                    # si no se puede escribir, falla acá y no con el archivo vacío
                h.seek(0); h.write(nuevo); h.truncate()
            fcntl.flock(h, fcntl.LOCK_UN)
    registrar(reg, fallas)
    print(f"whatsapp: {enviados} avisos {'simulados' if PRUEBA else 'enviados'} · inscriptos activos {cuenta['activos']}, "
          f"con Premium {cuenta['premium']}, con un aviso en su zona {cuenta['con_aviso']}"
          + (f" · {sum(fallas.values())} no entregados por Meta" if fallas else "") + (f" · {errores} con error ({ult_error})" if errores else ""))
    return 1 if errores and not enviados else 0                          # agentes_control avisa si se repite


if __name__ == "__main__":
    sys.exit(main())
