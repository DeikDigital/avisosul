#!/usr/bin/env python3
"""Alerta Sur - agente de Paraguay: avisos meteorológicos oficiales de la DMH (Dirección de Meteorología e Hidrología).

Fuente: la página pública https://www.meteorologia.gov.py/avisos/ ("Detalle de Aviso Meteorológico"). No hay API:
se lee el texto de la página.

[M] Formato leído el 11/12/2026:
    Fenómeno esperado: <texto>
    Fecha: DD/MM/AAAA
    Hora de emisión: HH:MM:SS H.O.P.   (hora oficial de Paraguay, UTC-3)
    <descripción>
    Zona de cobertura: <texto>
    Departamentos afectados: Asunción, Concepción, centro y norte de Guairá, ...
El aviso no trae hora de fin ni color. Se toma como vigente VIGENCIA_H horas desde la emisión (la DMH emite uno
nuevo cuando cambia, y el nuevo reemplaza al anterior). Nivel: naranja si habla de granizo, de fenómenos fuertes o
de tiempo severo; si no, amarillo. Un departamento nombrado en parte ("centro y norte de Guairá") cuenta entero.
Para cada ciudad de Paraguay de ciudades.json escribe datos/<ciudad>.json con el mismo formato que agente_inumet.py.
Solo biblioteca estándar.
Uso: python3 agente_dmh.py [--archivo pagina.html --ahora "AAAA-MM-DD HH:MM"]
"""
import argparse, datetime as dt, html as H, json, os, re, sys, unicodedata, urllib.request

RAIZ = os.path.dirname(os.path.abspath(__file__))
URL = "https://www.meteorologia.gov.py/avisos/"
UA = "AlertaSur/1.0 (https://avisosul.com)"
PY = dt.timezone(dt.timedelta(hours=-3))
VIGENCIA_H = 12
# departamento de cada ciudad (si ciudades.json no trae el campo "dmh")
DEPTO = {"asuncion": "Asunción", "ciudaddeleste": "Alto Paraná", "encarnacion": "Itapúa", "coroneloviedo": "Caaguazú",
         "concepcionpy": "Concepción", "pedrojuan": "Amambay", "villarrica": "Guairá"}


def sin_tildes(t):
    return "".join(ch for ch in unicodedata.normalize("NFD", str(t or "")) if unicodedata.category(ch) != "Mn").lower().strip()


def ciudades():
    return [c for c in json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8")) if c.get("pais") == "py"]


def texto(html):
    t = re.sub(r"(?is)<(script|style)\b.*?</\1>", " ", html)
    t = H.unescape(re.sub(r"<[^>]+>", "\n", t))
    return re.sub(r"\n\s*\n+", "\n", t)


def leer_aviso(html):
    t = texto(html)
    if "No hay aviso meteorológico vigente" in t and "Fenómeno esperado" not in t: return None   # 31/12/2026: sin aviso = ninguna ciudad con aviso, no es falla
    i = t.find("Fenómeno esperado")
    if i < 0: raise ValueError("no encontré 'Fenómeno esperado' en la página")
    b = t[i:i + 4000]
    g = lambda pat: (re.search(pat, b, re.S | re.I) or [None, ""])[1].strip()
    fen = re.sub(r"\s+", " ", g(r"Fenómeno esperado:\s*(.+?)\n"))
    fecha = g(r"Fecha:\s*(\d{1,2}/\d{1,2}/\d{4})")
    hora = g(r"Hora de emisión:\s*(\d{1,2}:\d{2})")
    deps = re.sub(r"\s+", " ", g(r"Departamentos afectados:\s*(.+?)\n"))
    desc = re.sub(r"\s+", " ", g(r"Hora de emisión:[^\n]*\n(.+?)Zona de cobertura"))
    if not (fen and fecha and hora and deps): raise ValueError("aviso incompleto")
    em = dt.datetime.strptime(f"{fecha} {hora}", "%d/%m/%Y %H:%M").replace(tzinfo=PY)
    return {"fenomeno": fen, "emision": em, "departamentos": deps, "descripcion": desc}


def aviso_para(av, depto, ahora):
    if av is None: return []
    deps = [sin_tildes(re.sub(r"^(el |la )?((centro|norte|sur|este|oeste|noreste|noroeste|sureste|suroeste)( y |, | )?)+de ", "", d.strip()))
            for d in re.split(r",| y (?=[A-ZÁÉÍÓÚÑ])", av["departamentos"].rstrip("."))]
    if sin_tildes(depto) not in [d.rstrip(". ") for d in deps]: return []
    desde = av["emision"]; hasta = desde + dt.timedelta(hours=VIGENCIA_H)
    if hasta <= ahora or desde > ahora + dt.timedelta(hours=1): return []
    f = sin_tildes(av["fenomeno"] + " " + av["descripcion"])
    niv = "naranja" if re.search(r"granizo|fuerte|sever|intens", f) else "amarillo"
    fen = [n for k, n in (("tormenta", "tormentas"), ("granizo", "granizo"), ("lluvia", "lluvias"), ("viento", "viento")) if k in f]
    es = (", ".join(fen[:-1]) + " y " + fen[-1]) if len(fen) > 1 else (fen[0] if fen else "tiempo severo")
    pt = es.replace("tormentas", "tempestades").replace("lluvias", "chuvas").replace("viento", "vento").replace(" y ", " e ")
    return [{"titulo_es": f"Aviso de la DMH por {es}", "titulo_pt": f"Aviso da DMH por {pt}", "nivel": niv,
             "desde": desde.isoformat(timespec="seconds"), "hasta": hasta.isoformat(timespec="seconds"),
             "url": URL, "tipo": "aviso", "id": f"dmh|{desde:%Y%m%d%H%M}|{niv}",
             "descripcion": (av["fenomeno"] + " " + av["descripcion"])[:300].strip()}]


def historial(slug, vigentes, ahora):
    carpeta = os.path.join("historial", slug)
    os.makedirs(carpeta, exist_ok=True)
    ruta = os.path.join(carpeta, f"{ahora.astimezone(PY):%Y-%m-%d}.json")
    reg = json.load(open(ruta, encoding="utf-8")) if os.path.exists(ruta) else {"ciudad": slug, "fuente": "DMH", "avisos": {}}
    t = ahora.isoformat(timespec="seconds")
    for a in vigentes:
        e = reg["avisos"].setdefault(a["id"], dict(a, visto_desde=t))
        e["visto_hasta"] = t
    json.dump(reg, open(ruta, "w", encoding="utf-8"), ensure_ascii=False)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--archivo"); ap.add_argument("--ahora")
    a = ap.parse_args()
    ahora = dt.datetime.strptime(a.ahora, "%Y-%m-%d %H:%M").replace(tzinfo=PY) if a.ahora else dt.datetime.now(dt.timezone.utc)
    try:
        if a.archivo: html = open(a.archivo, encoding="utf-8").read()
        else:
            with urllib.request.urlopen(urllib.request.Request(URL, headers={"User-Agent": UA}), timeout=30) as r:
                html = r.read().decode("utf-8", "replace")
        av = leer_aviso(html)
    except Exception as x:   # sin datos no se escribe nada: la app sigue con lo último o muestra la ciudad sin avisos
        print(f"DMH: sin datos ({x})"); return 1   # agentes_control avisa si dura horas
    os.makedirs("datos", exist_ok=True)
    cs = ciudades(); con = 0
    for c in cs:
        pub = aviso_para(av, c.get("dmh") or DEPTO.get(c["slug"]) or c["nombre"], ahora)
        json.dump({"ciudad": c["slug"], "fuente": "DMH", "actualizado": ahora.isoformat(timespec="seconds"), "avisos": pub},
                  open(os.path.join("datos", c["slug"] + ".json"), "w", encoding="utf-8"), ensure_ascii=False)
        historial(c["slug"], pub, ahora)
        if pub:
            con += 1; print(f"{c['nombre']}: " + "; ".join(f"{x['titulo_es']} ({x['nivel']}) hasta {x['hasta']}" for x in pub))
    print(f"DMH: {len(cs)} ciudades, {con} con aviso " + (f"(emitido {av['emision']:%d/%m %H:%M})" if av else "(no hay aviso vigente)"))
    return 0


if __name__ == "__main__":
    sys.exit(main())
