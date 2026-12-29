#!/usr/bin/env python3
"""Alerta Sur - agente de Uruguay: advertencias oficiales del INUMET (Instituto Uruguayo de Meteorología).

Fuente: la página pública https://www.inumet.gub.uy/alerta trae las advertencias vigentes en una variable de
JavaScript (`var alerta = {...};`), la misma que dibuja el mapa del sitio. No hay API documentada: el canal CAP
por WIS2 que figura en el catálogo de la OMM no tenía ninguna alerta guardada entre el 7/11 y el 7/12/2026.

[M] Formato leído el 7/12/2026 (página y assets/climav2/js/alerta.js del sitio):
    alerta.fechaActualizacion "AAAA-MM-DD HH:MM" (hora de Uruguay)
    alerta.advertencias[] con comienzo / finalizacion "AAAA-MM-DD HH:MM", descripcion,
    riesgoFenomeno {riesgoViento, riesgoLluvia, riesgoTormenta}: 1 verde, 2 amarilla, 3 naranja, 4 roja,
    zonasArray[] {label: departamento, localidades: [...] (vacío = todo el departamento)} y subAdvs con más tramos.
    Sin advertencias la lista viene vacía y la variable `cese` dice que terminó.
Para cada ciudad de Uruguay de ciudades.json (campo "inumet" = departamento) escribe datos/<ciudad>.json con el
mismo formato que agente_nws.py y agente_eccc.py. Solo biblioteca estándar.
Uso: python3 agente_inumet.py [--archivo pagina.html --ahora "AAAA-MM-DD HH:MM"]
"""
import argparse, datetime as dt, json, os, re, sys, unicodedata, urllib.request

RAIZ = os.path.dirname(os.path.abspath(__file__))
URL = "https://www.inumet.gub.uy/alerta"
UA = "AlertaSur/1.0 (https://avisosul.com)"
UY = dt.timezone(dt.timedelta(hours=-3))
NIVEL = {2: "amarillo", 3: "naranja", 4: "rojo"}
COLOR_ES = {"amarillo": "amarilla", "naranja": "naranja", "rojo": "roja"}
COLOR_PT = {"amarillo": "amarelo", "naranja": "laranja", "rojo": "vermelho"}
FEN = {"riesgoTormenta": ("tormentas", "tempestades"), "riesgoLluvia": ("lluvias", "chuvas"), "riesgoViento": ("viento", "vento")}


def sin_tildes(t):
    return "".join(ch for ch in unicodedata.normalize("NFD", str(t or "")) if unicodedata.category(ch) != "Mn").lower().strip()


def ciudades():
    return [c for c in json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8")) if c.get("pais") == "uy"]


def leer_alerta(html):
    m = re.search(r"var\s+alerta\s*=\s*(\{.*?\});\s*\n", html, re.S)
    if not m: raise ValueError("no encontré 'var alerta' en la página")
    return json.loads(m.group(1))


def _fecha(txt):
    try: return dt.datetime.strptime(str(txt).strip()[:16], "%Y-%m-%d %H:%M").replace(tzinfo=UY)
    except ValueError: return None


def tramos(adv):
    yield adv
    for s in adv.get("subAdvs") or []:
        if isinstance(s, dict): yield from tramos(s)


def avisos(alerta, depto, ahora):
    orden = {"amarillo": 1, "naranja": 2, "rojo": 3}
    out = {}
    for adv in alerta.get("advertencias") or []:
        for t in tramos(adv):
            zonas = [z for z in (t.get("zonasArray") or adv.get("zonasArray") or []) if isinstance(z, dict)]
            if zonas and sin_tildes(depto) not in [sin_tildes(z.get("label")) for z in zonas]: continue
            if not zonas and sin_tildes(depto) not in sin_tildes(t.get("zonas") or adv.get("zonas") or ""): continue
            rf = t.get("riesgoFenomeno") or adv.get("riesgoFenomeno") or {}
            nums = {k: int(v) for k, v in rf.items() if str(v).isdigit()}
            top = max(nums.values(), default=0)
            if top < 2: continue
            niv = NIVEL[min(top, 4)]
            fen = [FEN[k] for k, v in sorted(nums.items(), key=lambda kv: -kv[1]) if v >= 2 and k in FEN]
            desde = _fecha(t.get("comienzo") or adv.get("comienzo")) or ahora
            hasta = _fecha(t.get("finalizacion") or adv.get("finalizacion"))
            if not hasta or hasta <= ahora or desde > ahora + dt.timedelta(hours=24): continue
            lista = lambda xs, y: (", ".join(xs[:-1]) + f" {y} " + xs[-1]) if len(xs) > 1 else (xs[0] if xs else "")
            es = lista([f[0] for f in fen], "y") or "fenómenos"; pt = lista([f[1] for f in fen], "e") or "fenômenos"
            x = {"titulo_es": f"Advertencia {COLOR_ES[niv]} del INUMET por {es}", "titulo_pt": f"Alerta {COLOR_PT[niv]} do INUMET por {pt}",
                 "nivel": niv, "desde": desde.isoformat(timespec="seconds"), "hasta": hasta.isoformat(timespec="seconds"),
                 "url": URL, "tipo": "alerta", "id": f"inumet|{desde:%Y%m%d%H%M}|{hasta:%Y%m%d%H%M}|{niv}",
                 "descripcion": re.sub(r"<[^>]+>", " ", str(t.get("descripcion") or adv.get("descripcion") or ""))[:300].strip()}
            if x["id"] not in out or orden[niv] > orden[out[x["id"]]["nivel"]]: out[x["id"]] = x
    return sorted(out.values(), key=lambda x: (-orden[x["nivel"]], x["desde"]))


def historial(slug, vigentes, ahora):
    carpeta = os.path.join("historial", slug)
    os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora.astimezone(UY):%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": "INUMET", "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes:
        e = reg["avisos"].setdefault(a["id"], dict(a, visto_desde=t))
        e["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--archivo"); ap.add_argument("--ahora")
    a = ap.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=UY) if a.ahora else dt.datetime.now(dt.timezone.utc)
    try:
        if a.archivo: html = open(a.archivo, encoding="utf-8").read()
        else:
            with urllib.request.urlopen(urllib.request.Request(URL, headers={"User-Agent": UA}), timeout=30) as r:
                html = r.read().decode("utf-8", "replace")
        alerta = leer_alerta(html)
    except Exception as x:   # sin datos no se escribe nada: la app sigue con lo último o muestra la ciudad sin avisos
        print(f"INUMET: sin datos ({x})"); return 1   # agentes_control avisa si dura horas
    os.makedirs("datos", exist_ok=True)
    cs = ciudades(); con = 0
    for c in cs:
        pub = avisos(alerta, c.get("inumet") or c["nombre"], ahora)
        json.dump({"ciudad": c["slug"], "fuente": "INUMET", "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub},
                  open(os.path.join("datos", c["slug"] + ".json"), "w", encoding="utf-8"), ensure_ascii=False)
        historial(c["slug"], pub, ahora)
        if pub:
            con += 1; print(f"{c['nombre']}: " + "; ".join(f"{x['titulo_es']} hasta {x['hasta']}" for x in pub))
    print(f"INUMET: {len(cs)} ciudades, {con} con advertencia (actualizado {alerta.get('fechaActualizacion', '?')})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
