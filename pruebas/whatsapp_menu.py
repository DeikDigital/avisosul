#!/usr/bin/env python3
"""Pruebas del ruteo gratis/Premium, el menú del día por WhatsApp y las alertas por correo (11/12/2026).

No toca Meta ni manda correos: levanta una Graph API simulada y el webhook con `php -S`, con datos privados en una
carpeta temporal.   Uso (desde la raíz del repositorio):  python3 pruebas/whatsapp_menu.py
Necesita python3 y php en la línea de comandos."""
import json, os, socket, subprocess, sys, tempfile, threading, time, urllib.request
from datetime import datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, HTTPServer

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
TMP = tempfile.mkdtemp(prefix="avisosul_prueba_")
PRIV = os.path.join(TMP, "priv"); VIVO = os.path.join(TMP, "vivo"); os.makedirs(PRIV); os.makedirs(os.path.join(VIVO, "datos"))
LOC = timezone(timedelta(hours=-3)); HOY = datetime.now(LOC).strftime("%Y-%m-%d")
ENVIADOS = []; FALLAR = set()   # plantillas que la Graph simulada rechaza
FALLOS = 0


class Graph(BaseHTTPRequestHandler):
    def do_POST(self):
        b = json.loads(self.rfile.read(int(self.headers["Content-Length"])) or b"{}")
        if b.get("type") == "template" and b["template"]["name"] in FALLAR:
            self.send_response(400); self.end_headers(); self.wfile.write(b'{"error":{"message":"template"}}'); return
        ENVIADOS.append(b); self.send_response(200); self.send_header("Content-Type", "application/json"); self.end_headers()
        self.wfile.write(b'{"messages":[{"id":"wamid.x"}]}')

    def log_message(self, *a):
        pass


def libre():
    s = socket.socket(); s.bind(("127.0.0.1", 0)); p = s.getsockname()[1]; s.close(); return p


GP = libre(); HTTPServer(("127.0.0.1", GP), Graph).server_bind
srv = HTTPServer(("127.0.0.1", GP), Graph); threading.Thread(target=srv.serve_forever, daemon=True).start()
ENV = dict(os.environ, AVISOSUL_DATOS=PRIV, AVISOSUL_VIVO=VIVO, AVISOSUL_GRAPH_URL=f"http://127.0.0.1:{GP}/", NO_PROXY="*", no_proxy="*")
for k in ("HTTP_PROXY", "HTTPS_PROXY", "http_proxy", "https_proxy"):
    ENV.pop(k, None)
WP = libre()
php = subprocess.Popen(["php", "-S", f"127.0.0.1:{WP}", "-t", RAIZ], env=ENV, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
time.sleep(0.8)

PREM, GRAT, OTRO = "5493511111111", "5493512222222", "5493513333333"


def esc(n, d):
    with open(os.path.join(PRIV, n), "w") as f:
        json.dump(d, f)


def lee(n):
    p = os.path.join(PRIV, n)
    return json.load(open(p)) if os.path.exists(p) else {}


def check(cond, que):
    global FALLOS
    print(("  ok   " if cond else "  FALLA ") + que)
    if not cond:
        FALLOS += 1


def aviso(n, nivel, titulo, desde_h=-1, horas=6):
    a = datetime.now(LOC) + timedelta(hours=desde_h)
    return {"titulo_es": titulo, "titulo_pt": titulo, "nivel": nivel, "desde": a.isoformat(timespec="seconds"),
            "hasta": (a + timedelta(hours=horas)).isoformat(timespec="seconds"), "url": f"https://smn.gob.ar/{n}"}


def avisos(*a):
    esc_v = {"ciudad": "cordoba", "avisos": list(a)}
    json.dump(esc_v, open(os.path.join(VIVO, "datos", "cordoba.json"), "w"))
    json.dump({"avisos": []}, open(os.path.join(VIVO, "datos", "zonas.json"), "w"))


def agente():
    r = subprocess.run([sys.executable, os.path.join(RAIZ, "agente_whatsapp.py")], cwd=VIVO, env=ENV, capture_output=True, text=True)
    return r.stdout + r.stderr


def wh(msg):
    cuerpo = {"entry": [{"changes": [{"field": "messages", "value": {"messages": [dict({"id": "m" + os.urandom(4).hex()}, **msg)]}}]}]}
    req = urllib.request.Request(f"http://127.0.0.1:{WP}/api/whatsapp_webhook.php", data=json.dumps(cuerpo).encode(), method="POST",
                                 headers={"Content-Type": "application/json"})
    urllib.request.build_opener(urllib.request.ProxyHandler({})).open(req, timeout=20).read()
    time.sleep(0.2)


def boton(de, payload):
    wh({"from": de, "type": "interactive", "interactive": {"type": "button_reply", "button_reply": {"id": payload, "title": "x"}}})


def texto(de, t):
    wh({"from": de, "type": "text", "text": {"body": t}})


def ultimo(): return ENVIADOS[-1] if ENVIADOS else {}


try:
    ahora = int(time.time())
    esc("whatsapp.json", {"activo": True, "token": "t", "phone_number_id": "1", "menu_para": [PREM], "gratis_rojas": True})
    esc("premium.json", {"p@x.com": {"hasta": ahora + 86400 * 30}, "w@x.com": {"hasta": ahora + 86400 * 30}})
    base = {"estado": "ativo", "codigo": "1234", "lat": -31.42, "lon": -64.19, "cidade": "cordoba", "lang": "es", "enviados": []}
    esc("whatsapp_inscritos.json", {PREM: dict(base, email="p@x.com"), GRAT: dict(base, email="g@x.com"), OTRO: dict(base, email="o@x.com")})

    print("1. Primer aviso del día: Premium con menú (dos avisos en un solo mensaje), gratis solo roja")
    avisos(aviso(1, "naranja", "Tormentas fuertes"), aviso(2, "naranja", "Lluvias"))
    FALLAR.clear(); ENVIADOS.clear(); print("   ", agente().strip())
    p = [e for e in ENVIADOS if e["to"] == PREM]
    check(len(p) == 1, "Premium recibe un solo mensaje")
    check(p and p[0]["template"]["name"] == "aviso_clima_menu", "con la plantilla del menú")
    pls = [c["parameters"][0]["payload"].split("|")[1] for c in p[0]["template"]["components"] if c["type"] == "button"] if p else []
    check(pls == ["MENU", "S5", "MUTE"], "botones Opciones de hoy / Avisame cerca / Silenciar hoy")
    check(p and " · " in p[0]["template"]["components"][0]["parameters"][0]["text"], "los dos avisos juntos en el texto")
    check(not [e for e in ENVIADOS if e["to"] == GRAT], "gratis no recibe naranja ni amarilla")
    check(not [e for e in ENVIADOS if e["to"] == OTRO], "otro gratis tampoco")

    print("2. Aviso nuevo el mismo día: sin menú otra vez; gratis recibe la roja")
    avisos(aviso(1, "naranja", "Tormentas fuertes"), aviso(2, "naranja", "Lluvias"), aviso(3, "rojo", "Granizo"))
    ENVIADOS.clear(); agente()
    p = [e for e in ENVIADOS if e["to"] == PREM]
    check(len(p) == 1 and p[0]["template"]["name"] == "aviso_clima", "Premium: plantilla común (el menú sale una vez por día)")
    g = [e for e in ENVIADOS if e["to"] == GRAT]
    check(len(g) == 1 and "Granizo" in g[0]["template"]["components"][0]["parameters"][0]["text"], "gratis recibe la roja")
    check(len(g) == 1 and len(g[0]["template"]["components"]) == 1, "gratis sin botones")

    print("3. Menú: tocar Opciones de hoy y elegir Solo tormentas fuertes")
    bid = [c for c in lee("whatsapp_botones.json").items()][0][0]
    ENVIADOS.clear(); boton(PREM, f"AS|MENU|{bid}")
    m = ultimo()
    check(m.get("interactive", {}).get("type") == "list", "contesta con una lista")
    filas = [r["id"].split("|")[1] for s in m.get("interactive", {}).get("action", {}).get("sections", []) for r in s["rows"]]
    check(filas == ["M1", "MT", "TF", "TL", "TA", "TX", "KM", "DO"] and len(filas) <= 10, "8 opciones (máximo de WhatsApp: 10)")
    check(all(len(r["title"]) <= 24 for s in m["interactive"]["action"]["sections"] for r in s["rows"]), "títulos de fila de 24 caracteres o menos")
    ENVIADOS.clear(); wh({"from": PREM, "type": "interactive", "interactive": {"type": "list_reply", "list_reply": {"id": f"AM|TF|{bid}", "title": "x"}}})
    h = lee("whatsapp_inscritos.json")[PREM].get("hoy", {})
    check(h.get("tipos") == ["granizo", "viento", "rayos"] and h.get("f") == HOY, "guarda granizo, viento y rayos para hoy")
    check(len(ENVIADOS) == 1, "una sola respuesta por toque")
    avisos(aviso(4, "naranja", "Lluvias intensas"), aviso(5, "naranja", "Vientos fuertes"), aviso(6, "rojo", "Lluvias intensas"))
    ENVIADOS.clear(); agente()
    p = [e["template"]["components"][0]["parameters"][0]["text"] for e in ENVIADOS if e["to"] == PREM]
    check(p and "Vientos" in p[0] and "Lluvias intensas" in p[0], "pasa viento y la roja de lluvia; un mensaje")
    check(p and p[0].index("Lluvias") < p[0].index("Vientos"), "la roja va primero")

    print("4. Distancia y lugar con botones; texto 'granizo 15 km casa'")
    ENVIADOS.clear(); boton(PREM, f"AM|KM|{bid}")
    check([b["reply"]["title"] for b in ultimo()["interactive"]["action"]["buttons"]] == ["5 km", "15 km", "30 km"], "botones 5/15/30 km")
    boton(PREM, f"AM|K30|{bid}")
    check(lee("whatsapp_inscritos.json")[PREM]["hoy"].get("km") == 30, "guarda 30 km")
    ENVIADOS.clear(); texto(PREM, "granizo 15 km casa")
    h = lee("whatsapp_inscritos.json")[PREM]["hoy"]
    check(h.get("tipos") == ["granizo"] and h.get("km") == 15 and h.get("donde") == "casa", "texto: granizo, 15 km, en casa")
    check(len(ENVIADOS) == 1 and "15 km" in ultimo()["interactive"]["body"]["text"], "confirma con el resumen")
    ENVIADOS.clear(); texto(PREM, "¿va a llover a la tarde?")
    check(not ENVIADOS, "una pregunta no es un comando (va al asistente, apagado en la prueba)")

    print("5. Ubicación por el chat y 'Donde esté'")
    ENVIADOS.clear(); boton(PREM, f"AM|DV|{bid}")
    check(ultimo().get("interactive", {}).get("type") == "location_request_message", "pide la ubicación con el botón de WhatsApp")
    ENVIADOS.clear(); wh({"from": PREM, "type": "location", "location": {"latitude": -31.30, "longitude": -64.30}})
    x = lee("whatsapp_inscritos.json")[PREM]
    check(x.get("vivo", {}).get("lat") == -31.3 and x["hoy"].get("donde") == "vivo", "usa esa ubicación hoy")
    check([b["reply"]["id"].split("|")[1] for b in ultimo()["interactive"]["action"]["buttons"]] == ["CASA", "MENU"], "ofrece Es mi casa y Opciones")
    boton(PREM, f"AM|CASA|{bid}")
    check(lee("whatsapp_inscritos.json")[PREM].get("casa", {}).get("lat") == -31.3, "Es mi casa guarda la casa")

    print("6. Silenciar hoy: solo pasan las rojas; SILENCIAR TODO corta también esas; Deshacer")
    ENVIADOS.clear(); boton(PREM, f"AS|MUTE|{bid}")
    check(lee("whatsapp_inscritos.json")[PREM]["hoy"].get("mute") == 1, "mute 1")
    check("rojas" in ultimo()["interactive"]["body"]["text"], "avisa que las rojas siguen llegando")
    avisos(aviso(7, "naranja", "Granizo"), aviso(8, "rojo", "Granizo fuerte"))
    ENVIADOS.clear(); agente()
    p = [e["template"]["components"][0]["parameters"][0]["text"] for e in ENVIADOS if e["to"] == PREM]
    check(p == ["Granizo fuerte"], "en silencio: solo la roja")
    texto(PREM, "silenciar todo")
    avisos(aviso(9, "rojo", "Granizo extremo"))
    ENVIADOS.clear(); agente()
    check(not [e for e in ENVIADOS if e["to"] == PREM], "SILENCIAR TODO: ni la roja")
    ENVIADOS.clear(); boton(PREM, f"AM|UN|{bid}")
    check("mute" not in lee("whatsapp_inscritos.json")[PREM]["hoy"], "Deshacer vuelve a avisar")

    print("7. Silenciar esta tormenta")
    esc("whatsapp_botones.json", {"abcdef1234": {"tel": PREM, "lat": -31.4, "lon": -64.2, "lugar": "Córdoba", "titulo": "x", "hasta": ahora + 3600 * 5,
                                                 "lang": "es", "t": ahora, "ids": ["c:cordoba:x"], "tipos": ["granizo"]}})
    boton(PREM, "AM|TA|abcdef1234"); boton(PREM, "AM|DL|abcdef1234"); boton(PREM, "AM|MT|abcdef1234")
    ins = lee("whatsapp_inscritos.json"); ins[PREM]["dia"]["n"] = 0; esc("whatsapp_inscritos.json", ins)   # el tope de 3 por día ya se usó arriba
    avisos(aviso(10, "naranja", "Granizo"), aviso(11, "naranja", "Granizo", desde_h=7), aviso(12, "naranja", "Vientos fuertes"))
    ENVIADOS.clear(); agente()
    p = [e["template"]["components"][0]["parameters"][0]["text"] for e in ENVIADOS if e["to"] == PREM]
    check(p == ["Granizo · Vientos fuertes"], "el granizo de esta tormenta no vuelve a sonar; el viento y un granizo que empieza después de que termine, sí")

    print("8. Quien no es Premium no tiene menú")
    ENVIADOS.clear(); boton(GRAT, f"AM|MENU|{bid}")
    check("Premium" in ultimo().get("text", {}).get("body", ""), "le explica que es de Premium")

    print("9. Seguimiento 'Avisame cerca' usa la distancia de hoy y suma Opciones de hoy")
    seg = {PREM: {"modo": "5", "id": "abcdef1234", "lat": -31.4, "lon": -64.2, "lugar": "Córdoba", "titulo": "x", "lang": "es",
                  "desde": ahora, "hasta": ahora + 3600, "n": 0, "ult": ahora, "calma": 0, "user_t": ahora, "km": 15}}
    esc("whatsapp_seguimientos.json", seg)
    ry = os.path.join(TMP, "rayos.json"); json.dump({"ultimo": ahora, "rayos": [[-31.4 + 10 / 111, -64.2]], "tormentas": []}, open(ry, "w"))
    ENVIADOS.clear()
    r = subprocess.run(["php", os.path.join(RAIZ, "api", "wa_seguir.php")], env=dict(ENV, AVISOSUL_RAYOS_PRUEBA=ry), capture_output=True, text=True)
    b = ultimo().get("interactive", {})
    check("15 km" in b.get("body", {}).get("text", ""), "rayo a 10 km dispara con 15 km elegidos")
    check([x["reply"]["id"].split("|")[1] for x in b.get("action", {}).get("buttons", [])][-1:] == ["MENU"], "con el botón Opciones de hoy")

    print("10. Costos: cuenta plantillas y mensajes de servicio")
    c = lee("whatsapp_costos.json").get(HOY, {})
    check(c.get("plantilla", 0) >= 5 and c.get("servicio", 0) >= 10, f"contados: {c}")

    print("11. Correo: gratis por correo, rojas por WhatsApp, Premium con WhatsApp no, baja no, cupo primero a las rojas")
    esc("cuentas.json", {"g@x.com": {"ajustes": {"c": "cordoba"}}, "n@x.com": {"ajustes": {"c": "\"cordoba\""}}, "p@x.com": {"ajustes": {"c": "cordoba"}},
                         "w@x.com": {"ajustes": {"c": "cordoba"}}, "b@x.com": {"ajustes": {"c": "cordoba"}}})
    esc("bienvenida.json", {"cuentas": {"b@x.com": {"baja": ahora}}})
    avisos(aviso(20, "naranja", "Tormentas"), aviso(21, "rojo", "Granizo"))
    r = subprocess.run(["php", os.path.join(RAIZ, "api", "alertas_mail.php"), "--prueba"], env=ENV, capture_output=True, text=True).stdout
    print("   ", r.strip().replace("\n", "\n    "))
    lineas = [l for l in r.splitlines() if l.startswith("PRUEBA")]
    check(any(l.startswith("PRUEBA -> g@x") and "naranja" in l for l in lineas), "gratis con WhatsApp: correo con la naranja (la roja va por WhatsApp)")
    check(any(l.startswith("PRUEBA -> n@x") and "roja" in l for l in lineas), "gratis sin WhatsApp: correo con la roja primero")
    check(any(l.startswith("PRUEBA -> w@x") for l in lineas), "Premium sin WhatsApp: también por correo")
    check(not any(l.startswith("PRUEBA -> p@x") for l in lineas), "Premium con WhatsApp: no")
    check(not any(l.startswith("PRUEBA -> b@x") for l in lineas), "pidió la baja: no")
    esc("alertas_mail.json", {"tope_dia": 1})
    r = subprocess.run(["php", os.path.join(RAIZ, "api", "alertas_mail.php"), "--prueba"], env=ENV, capture_output=True, text=True).stdout
    l = [x for x in r.splitlines() if x.startswith("PRUEBA")]
    check(len(l) == 1 and "roja" in l[0], "con cupo para 1, sale la roja")

    print("12. Plantilla del menú sin aprobar: sale la común y no se pierde el aviso")
    esc("whatsapp_inscritos.json", {PREM: dict(base, email="p@x.com")}); FALLAR.add("aviso_clima_menu")
    avisos(aviso(30, "naranja", "Tormentas"))
    ENVIADOS.clear(); agente()
    p = [e for e in ENVIADOS if e["to"] == PREM]
    check(len(p) == 1 and p[0]["template"]["name"] == "aviso_clima", "sale con la plantilla común")

    print("13. Versión mini sin menú (solo botones_para): sigue como antes")
    esc("whatsapp.json", {"activo": True, "token": "t", "phone_number_id": "1", "botones_para": [PREM]}); FALLAR.clear()
    esc("whatsapp_inscritos.json", {PREM: dict(base, email="p@x.com")})
    avisos(aviso(40, "naranja", "Tormentas"))
    ENVIADOS.clear(); agente()
    p = [e for e in ENVIADOS if e["to"] == PREM]
    pls = [c["parameters"][0]["payload"].split("|")[1] for c in p[0]["template"]["components"] if c["type"] == "button"] if p else []
    check(len(p) == 1 and p[0]["template"]["name"] == "aviso_clima_botones" and pls == ["S5", "S20", "OFF"], "plantilla con botones de seguimiento")
finally:
    php.terminate(); srv.shutdown()

print("\n" + ("Todo bien." if not FALLOS else f"{FALLOS} pruebas fallaron.") + f"  (datos de prueba en {TMP})")
sys.exit(1 if FALLOS else 0)
