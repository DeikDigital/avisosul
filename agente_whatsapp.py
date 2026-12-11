"""Aviso Sul — agente de WhatsApp.

Lo corre la tarea programada (agentes.sh) dentro de vivo/, despues de los agentes de avisos.
Para cada persona inscripta y activa, busca los avisos oficiales vigentes (datos/zonas.json) cuyo
contorno toca su punto (con 5 km de tolerancia) y le manda una plantilla de WhatsApp, una sola vez por aviso.

Configuracion en datos_privados/whatsapp.json (fuera de public_html; la completa Deik, nunca va al repositorio):
  {"activo": true, "token": "...", "phone_number_id": "...", "numero_publico": "55...",
   "plantilla": "aviso_clima", "verify_token": "...", "app_secret": "..."}
Sin esa configuracion, o con "activo": false, no envia nada.  --prueba muestra lo que mandaria sin enviar.

Ruteo por plan (Deik, 11/12/2026):
  - Premium: todos los avisos que pasan sus Ajustes y las preferencias del dia (menu por WhatsApp, api/wa_menu.php).
    El primer aviso del dia sale con la plantilla del menu ("Opciones de hoy", "Avisame cerca", "Silenciar hoy"),
    solo para menu_para (numeros de prueba) salvo menu_todos.
  - Promo (UY/PY/BO): naranja y roja, como antes.
  - Gratis (cuenta verificada, sin Premium): solo alertas rojas, y solo con "gratis_rojas": true en whatsapp.json.
    El resto de sus avisos va por correo (api/alertas_mail.php).
Varios avisos nuevos de una misma persona en la misma corrida salen en un solo mensaje (cada mensaje se cobra).
"""
import json, math, os, sys, time, urllib.request, fcntl
from datetime import datetime

RAIZ = os.path.dirname(os.path.abspath(__file__))                       # public_html
PRIV = os.environ.get("AVISOSUL_DATOS") or os.path.join(os.path.dirname(RAIZ), "datos_privados")
PRUEBA = "--prueba" in sys.argv
MAX_POR_CORRIDA = 200                                                   # tope de seguridad de gasto por corrida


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


def fenomenos(a):
    t = (a.get("titulo_pt", "") + " " + a.get("titulo_es", "") + " " + a.get("evento", "")).lower()
    f = []
    if "granizo" in t: f.append("granizo")
    if any(k in t for k in ("chuva", "lluvia", "alag", "inunda", "acumulado")): f.append("chuva")
    if any(k in t for k in ("vento", "viento", "vendaval", "ventania", "rafaga", "ráfaga")): f.append("vento")
    if any(k in t for k in ("tempestade", "tormenta", "raio", "rayo", "eletric", "eléctric", "elétric")): f.append("raios")
    return f


def pasa(a, pr):
    """Preferencias de Ajustes: nivel minimo, fenomenos y silencio de noche (salvo nivel extremo).
    Si un aviso cae en el horario de silencio no se marca como enviado: sale a la mañana si sigue vigente."""
    pr = pr or {}
    n = {"rojo": 3, "naranja": 2}.get(a.get("nivel"), 1)
    if n < pr.get("nivel", 2):                                           # por defecto: naranja y rojo
        return False
    f = fenomenos(a)
    if f and not any(x in pr.get("fen", ["granizo", "chuva", "vento", "raios"]) for x in f):
        return False
    if pr.get("noche") and (n < 3 or pr.get("rj")):                    # rj: Premium silencia también los extremos
        h = datetime.now(LOCAL).hour if LOCAL else datetime.now().hour
        d, hs = pr.get("desde", 23), pr.get("hasta", 7)
        if (h >= d or h < hs) if d > hs else (d <= h < hs):
            return False
    return True


TIPOS = ("lluvia", "lluvia_fuerte", "granizo", "viento", "rayos", "nieve", "calor", "uv")


def tipos(a):
    """Tipos del menu del dia (lluvia, lluvia fuerte, granizo, viento fuerte, rayos fuertes, nieve, calor extremo, UV)."""
    t = (a.get("titulo_pt", "") + " " + a.get("titulo_es", "") + " " + a.get("evento", "")).lower()
    n = {"rojo": 3, "naranja": 2}.get(a.get("nivel"), 1)
    r = []
    if "granizo" in t: r.append("granizo")
    if any(k in t for k in ("chuva", "lluvia", "alag", "inunda", "acumulado", "precipita")):
        r.append("lluvia_fuerte" if n >= 2 or any(k in t for k in ("forte", "fuerte", "intens", "acumulado", "alag", "inunda")) else "lluvia")
    if any(k in t for k in ("vento", "viento", "vendaval", "ventania", "rafaga", "ráfaga")): r.append("viento")
    if any(k in t for k in ("tempestade", "tormenta", "raio", "rayo", "eletric", "eléctric", "elétric")): r.append("rayos")
    if any(k in t for k in ("neve", "nieve", "nevada")): r.append("nieve")
    if any(k in t for k in ("calor", "altas temperaturas", "temperatura elevada", "temperaturas elevadas")): r.append("calor")
    if any(k in t for k in ("ultraviolet", " uv", "radiação", "radiación")): r.append("uv")
    return r


def hoy_de(x, hoy):
    """Preferencias del dia elegidas por WhatsApp (api/wa_menu.php); vacias si son de otro dia."""
    h = x.get("hoy") or {}
    return h if h.get("f") == hoy else {}


def pasa_hoy(a, h):
    """Las rojas llegan siempre, salvo SILENCIAR TODO (mute 2). Silenciar hoy (mute 1), esa tormenta y los tipos
    elegidos filtran el resto."""
    if not h:
        return True
    rojo = a.get("nivel") == "rojo"
    if h.get("mute") == 2:
        return False
    if rojo:
        return True
    if h.get("mute") == 1:
        return False
    torm = h.get("torm") or {}
    if a.get("id") in (torm.get("ids") or []):
        return False
    if torm.get("hasta") and (torm.get("tipos") or []):                 # la misma tormenta con otro numero de aviso
        try:
            desde = datetime.fromisoformat(a.get("desde") or "").timestamp()
        except Exception:
            desde = 0
        if desde < torm["hasta"] and set(tipos(a)) & set(torm["tipos"]):
            return False
    if h.get("tipos"):
        tp = tipos(a)
        if tp and not set(tp) & set(h["tipos"]):
            return False
    return True


def puntos_de(x, h):
    """Lugares que se miran hoy: todo (punto principal que sigue al celular + lugares activos), vivo (solo donde esta),
    casa, o lugares (casa + lugares guardados)."""
    vivo = x.get("vivo") if (x.get("vivo") or {}).get("t", 0) > time.time() - 12 * 3600 else None
    principal = ("", (vivo or x)["lat"], (vivo or x)["lon"], x.get("cidade") or "")
    casa = x.get("casa") or {"lat": x["lat"], "lon": x["lon"]}
    extras = [(k, p["lat"], p["lon"], p.get("nome", "")) for k, p in (x.get("extras") or {}).items() if not p.get("mute")]
    donde = (h or {}).get("donde") or "todo"
    if donde == "vivo":
        return [principal]
    if donde == "casa":
        return [("", casa["lat"], casa["lon"], x.get("cidade") or "")]
    if donde == "lugares":
        return [("", casa["lat"], casa["lon"], x.get("cidade") or "")] + extras
    return [principal] + extras


def contar(tipo, n=1):
    """Cuenta los mensajes del dia (plantilla o servicio) en whatsapp_costos.json, para estimar el gasto en Meta."""
    if PRUEBA:
        return
    try:
        fd = os.open(os.path.join(PRIV, "whatsapp_costos.json"), os.O_RDWR | os.O_CREAT, 0o640)
        with os.fdopen(fd, "r+") as h:
            fcntl.flock(h, fcntl.LOCK_EX)
            txt = h.read()
            d = json.loads(txt) if txt.strip() else {}
            dia = datetime.now(LOCAL).strftime("%Y-%m-%d")
            d.setdefault(dia, {}); d[dia][tipo] = d[dia].get(tipo, 0) + n
            d = {k: d[k] for k in sorted(d)[-60:]}
            h.seek(0); h.truncate(); h.write(json.dumps(d))
            fcntl.flock(h, fcntl.LOCK_UN)
    except Exception:
        pass


GRAPH = os.environ.get("AVISOSUL_GRAPH_URL") or "https://graph.facebook.com/v21.0/"


def ultimos8(t):
    return "".join(ch for ch in str(t) if ch.isdigit())[-8:]


def con_botones(cfg, tel):
    """Aviso con botones de seguimiento: por ahora solo los numeros de prueba (botones_para), salvo botones_todos."""
    return bool(cfg.get("botones_todos")) or any(ultimos8(t) == ultimos8(tel) for t in cfg.get("botones_para") or [])


def con_menu(cfg, tel):
    """Menu del dia por WhatsApp (Premium): por ahora solo menu_para (numeros de prueba), salvo menu_todos."""
    return bool(cfg.get("menu_todos")) or any(ultimos8(t) == ultimos8(tel) for t in cfg.get("menu_para") or [])


def registrar_botones(tel, la, lo, lugar, titulo, hasta_ts, lang, ids=None, tps=None):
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
                  "lang": "es" if lang == "es" else "pt", "t": int(time.time()), "ids": ids or [], "tipos": tps or []}
        h.seek(0); h.truncate(); h.write(json.dumps(d, ensure_ascii=False))
        fcntl.flock(h, fcntl.LOCK_UN)
    return bid


def enviar(cfg, para, params, lang, botones=None, menu=False):
    comp = [{"type": "body", "parameters": [{"type": "text", "text": p[:200]} for p in params]}]
    nombre = cfg.get("plantilla", "aviso_clima")
    if botones:                                                          # plantilla con 3 botones
        claves = ("MENU", "S5", "MUTE") if menu else ("S5", "S20", "OFF")
        nombre = (cfg.get("plantilla_menu") or "aviso_clima_menu") if menu else (cfg.get("plantilla_botones") or "aviso_clima_botones")
        comp += [{"type": "button", "sub_type": "quick_reply", "index": str(i),
                  "parameters": [{"type": "payload", "payload": f"AS|{k}|{botones}"}]} for i, k in enumerate(claves)]
    cuerpo = {"messaging_product": "whatsapp", "to": para, "type": "template",
              "template": {"name": nombre, "language": {"code": "es" if lang == "es" else "pt_BR"}, "components": comp}}
    req = urllib.request.Request(f"{GRAPH}{cfg['phone_number_id']}/messages",
                                 data=json.dumps(cuerpo).encode(), method="POST",
                                 headers={"Authorization": "Bearer " + cfg["token"], "Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=15) as r:
        contar("plantilla")
        return r.status


def main():
    cfg_f = os.path.join(PRIV, "whatsapp.json")
    cfg = json.load(open(cfg_f)) if os.path.exists(cfg_f) else {}
    if not PRUEBA and not (cfg.get("activo") and cfg.get("token") and cfg.get("phone_number_id")):
        print("whatsapp: apagado (falta configuracion)"); return
    zf = os.path.join("datos", "zonas.json")
    if not os.path.exists(zf):
        print("whatsapp: sin zonas"); return
    avisos = json.load(open(zf, encoding="utf-8")).get("avisos", [])
    ins_f = os.path.join(PRIV, "whatsapp_inscritos.json")
    if not os.path.exists(ins_f):
        print("whatsapp: sin inscritos"); return
    enviados = 0
    with open(ins_f, "r+") as h:                                         # mismo bloqueo que usa la API en PHP
        fcntl.flock(h, fcntl.LOCK_EX)
        txt = h.read()
        ins = json.loads(txt) if txt.strip() else {}
        prem = {}
        try:
            prem = json.load(open(os.path.join(PRIV, "premium.json")))
        except Exception:
            pass
        ahora_ts = time.time()
        ciudad_av = {}                                                    # avisos por ciudad (SMN y los que no traen contorno)
        def de_ciudad(slug):
            if slug not in ciudad_av:
                try:
                    d = json.load(open(os.path.join("datos", slug + ".json"), encoding="utf-8"))
                except Exception:
                    d = {}
                ciudad_av[slug] = [dict(a, id="c:" + slug + ":" + (a.get("url") or "") + ":" + (a.get("desde") or ""))
                                   for a in d.get("avisos", []) if a.get("hasta") and datetime.fromisoformat(a["hasta"]).timestamp() > ahora_ts]
            return ciudad_av[slug]
        vigentes = {a["id"] for a in avisos}
        try:
            TODAS = json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8"))
        except Exception:
            TODAS = []
        CIUD = [c for c in TODAS if c.get("pais") in ("ar", "uy", "py")]
        NOMBRE = {c["slug"]: c.get("nombre") or c["slug"] for c in TODAS}
        def ciudades_cerca(la, lo, km):
            """Argentina: el SMN avisa por ciudad/zona; tomamos las ciudades cuyo centro esta a menos de km + 15 del punto."""
            return [c["slug"] for c in CIUD if dist_km(la, lo, c["lat"], c["lon"]) <= km + 15]
        hoy = datetime.now(LOCAL).strftime("%Y-%m-%d")
        for tel, x in ins.items():
            if x.get("estado") != "ativo":
                continue
            pago = int((prem.get(x.get("email") or "") or {}).get("hasta", 0)) >= ahora_ts
            gratis = not pago and not x.get("promo")
            if gratis and not (cfg.get("gratis_rojas") and x.get("email")):   # sin Premium: solo con el plan gratis encendido
                continue
            pr = dict(x.get("prefs") or {})
            if x.get("promo") and not pago:                              # Premium gratis (UY/PY/BO): solo alertas naranja y roja
                pr["nivel"] = max(2, int(pr.get("nivel", 2)))
            if gratis:                                                   # gratis: solo las rojas (el resto va por correo)
                pr["nivel"] = 3
            km = float(pr.get("km", 5))
            ar = tel.startswith(("54", "598", "595"))                   # avisos por ciudad: SMN (Argentina), INUMET (Uruguay) y DMH (Paraguay)
            if (x.get("dia") or {}).get("f") != hoy:
                x["dia"] = {"f": hoy, "n": 0, "lug": {}}
            dia = x["dia"]
            if not isinstance(dia.get("lug"), dict):                     # PHP guarda {} vacio como []
                dia["lug"] = {}
            hh = hoy_de(x, hoy) if pago else {}                          # menu del dia: solo Premium
            if hh.get("km"):
                km = float(hh["km"])
            # puntos: el principal (sigue al celular: la app cada hora o la ubicacion mandada por WhatsApp), casa y lugares
            puntos = puntos_de(x, hh)
            cand = []                                                    # (aviso, clave del punto) en orden: principal primero
            for clave, la, lo, _ in puntos:
                if ar:
                    slugs = ciudades_cerca(la, lo, km) + ([x.get("cidade")] if clave == "" and x.get("cidade") else [])
                    for s in dict.fromkeys(slugs):
                        cand += [(a, clave) for a in de_ciudad(s)]
                cand += [(a, clave) for a in avisos if a.get("poligonos") and toca(la, lo, a, km)]
            ids_vivos = {a["id"] for a, _ in cand}
            x["enviados"] = [i for i in x.get("enviados", []) if i in vigentes or i in ids_vivos]   # olvida los vencidos
            nuevos = []                                                  # (aviso, clave) que salen en esta corrida
            for a, clave in cand:
                if a["id"] in x["enviados"] or enviados >= MAX_POR_CORRIDA or any(a["id"] == b["id"] for b, _ in nuevos):
                    continue
                if not pasa(a, pr) or not pasa_hoy(a, hh):
                    continue
                rojo = a.get("nivel") == "rojo"
                if not rojo and dia["n"] >= MAX_DIA:
                    continue
                if not rojo and ar and clave and dia["lug"].get(clave, 0) >= MAX_DIA_LUGAR:
                    continue
                nuevos.append((a, clave))
                if not rojo:
                    dia["n"] += 1
                    if clave:
                        dia["lug"][clave] = dia["lug"].get(clave, 0) + 1
            if not nuevos:
                continue
            # un solo mensaje con todos los avisos nuevos de la persona (el mas grave primero)
            nuevos.sort(key=lambda p: -{"rojo": 3, "naranja": 2}.get(p[0].get("nivel"), 1))
            es = x.get("lang") == "es"
            a, clave = nuevos[0]
            lugar_de = lambda c: next((n for k, _, _, n in puntos if k == c), "")
            partes = []
            for b, c in nuevos:
                tt = b["titulo_es" if es else "titulo_pt"] + ((" — " + lugar_de(c)) if c and lugar_de(c) else "")
                if tt not in partes:
                    partes.append(tt)
            titulo = " · ".join(partes)
            hasta_ts = max(datetime.fromisoformat(b["hasta"]).timestamp() for b, _ in nuevos)
            hasta = datetime.fromtimestamp(hasta_ts, LOCAL).strftime("%d/%m %H:%M")
            lugar = lugar_de(clave)
            dest = a["id"].split(":")[1] if a["id"].startswith("c:") else (x.get("cidade") or "app")
            params = [titulo, hasta, "https://avisosul.com/" + dest + "/"]
            menu = pago and con_menu(cfg, tel) and dia.get("menu") != hoy  # primer aviso del dia de Premium: con el menu
            if PRUEBA:
                print("PRUEBA ->", tel[:4] + "…" + tel[-2:], "menu" if menu else ("gratis" if gratis else ""), params)
            else:
                bid = None
                if not gratis and (menu or con_botones(cfg, tel)):
                    la, lo = next(((pla, plo) for k, pla, plo, _ in puntos if k == clave), (x["lat"], x["lon"]))
                    tps = sorted({tp for b, _ in nuevos for tp in tipos(b)})
                    for con_m in ([True, False] if menu else [False]):
                        if not con_m and not con_botones(cfg, tel):
                            break
                        try:
                            bid = registrar_botones(tel, la, lo, lugar if clave else NOMBRE.get(x.get("cidade") or "", "tu zona" if es else "sua região"), titulo,
                                                    hasta_ts, x.get("lang"), [b["id"] for b, _ in nuevos], tps)
                            enviar(cfg, tel, params, x.get("lang"), bid, con_m)
                            if con_m:
                                dia["menu"] = hoy
                            break
                        except Exception as e:                           # plantilla sin aprobar: prueba la siguiente
                            print("whatsapp: sin", "menu" if con_m else "botones", "para", tel[-2:], type(e).__name__); bid = None
                if not bid:
                    try:
                        enviar(cfg, tel, params, x.get("lang"))
                    except Exception as e:                               # un envio fallido no frena al resto
                        print("whatsapp: error con", tel[-2:], type(e).__name__)
                        for b, c in nuevos:                              # no se cuentan: se reintenta en la proxima corrida
                            if b.get("nivel") != "rojo":
                                dia["n"] -= 1
                                if c:
                                    dia["lug"][c] = dia["lug"].get(c, 1) - 1
                        continue
            x["enviados"] += [b["id"] for b, _ in nuevos]; enviados += 1
        if not PRUEBA:
            h.seek(0); h.truncate(); h.write(json.dumps(ins, ensure_ascii=False))
        fcntl.flock(h, fcntl.LOCK_UN)
    print(f"whatsapp: {enviados} mensajes {'simulados' if PRUEBA else 'enviados'}")


if __name__ == "__main__":
    main()
