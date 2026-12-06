#!/usr/bin/env python3
"""Agenda de tormentas: para cada uno de los próximos 10 días, qué ciudades tienen más chance de tormenta fuerte
(primero donde se puede cobrar: Argentina y Brasil; después Australia y Estados Unidos), para tener campañas candidatas todos los días.
Fuente: ECMWF IFS (datos abiertos CC-BY-4.0), corrida de 00 o 12 UTC hasta 240 h, cada 6 h.
Por ciudad y paso: energía para tormentas (MUCAPE), lluvia convectiva de las últimas 6 h y racha máxima.
Corre en GitHub Actions dos veces por día. No crea ni activa campañas: solo arma la lista.
Uso: python3 agente_agenda.py salida.json [anterior.json] [--forzar]"""
import sys, os, json, math, datetime
from concurrent.futures import ThreadPoolExecutor
import agente_pronostico as ap

RAIZ = os.path.dirname(os.path.abspath(__file__))
PASOS = list(range(0, 241, 6))
MAX_CAMPANAS = 2                      # regla de Deik hasta los primeros USD 1.000 en Premium
# Primero los países donde hoy se puede cobrar (Brasil: Hotmart; Argentina: Mercado Pago). Australia y EE.UU. cobran
# con Paddle, que todavía no está aprobado: cuando lo esté, poner AVISOSUL_AGENDA_PADDLE=1 en el workflow (o editar aquí).
PRIORIDAD = {"au": 0, "ar": 1, "br": 1, "us": 2} if os.environ.get("AVISOSUL_AGENDA_PADDLE") == "1" else {"ar": 0, "br": 0, "au": 1, "us": 2}
NOMBRE_PAIS = {"au": "Australia", "ar": "Argentina", "br": "Brasil", "us": "Estados Unidos"}
CON_CAMPANA = {"curitiba", "saopaulo"}  # ciudades que ya tienen campaña armada en Meta (pausada)

def ciudades():
    m = json.load(open(os.path.join(RAIZ, "ciudades_mundo.json"), encoding="utf-8"))
    pob = m["poblacion_ar_br"]
    out = [dict(c) for c in m["ciudades"]]
    for c in json.load(open(os.path.join(RAIZ, "ciudades.json"), encoding="utf-8")):
        if c["pais"] not in ("ar", "br"): continue      # Australia ya está en ciudades_mundo.json
        out.append({"slug": c["slug"], "nombre": c["nombre"], "pais": c["pais"], "lat": c["lat"], "lon": c["lon"], "pob": pob.get(c["slug"], 60)})
    return out

def nivel(cape, cp6, racha):
    """0 nada, 1 tormentas aisladas, 2 tormentas fuertes probables, 3 tormentas severas probables."""
    if cape is None or cp6 is None or cape < 300 or cp6 < 0.5: return 0
    n = 1 if cape < 1000 else 2 if cape < 2000 else 3
    if cp6 < 2: n = min(n, 1)
    elif cp6 < 5 and n == 3: n = 2
    if n == 2 and racha is not None and racha >= 25: n = 3              # racha de 90 km/h o más
    return n

def main():
    salida = sys.argv[1]
    ant = json.load(open(sys.argv[2])) if len(sys.argv) > 2 and os.path.exists(sys.argv[2]) else {}
    corr = ap.ultima_corrida(ap.ECMWF, "ifs", 240)
    if not corr: print("sin corrida IFS a 240 h"); sys.exit(1)
    print("corrida", corr.isoformat())
    if ant.get("corrida") == corr.isoformat() and "--forzar" not in sys.argv:
        print("sin corrida nueva"); json.dump(ant, open(salida, "w"), ensure_ascii=False, separators=(",", ":")); return
    CS = ciudades()
    ap.PUNTOS = [(c["lat"], c["lon"]) for c in CS]
    pedidos = {("mucape", ""), ("cp", ""), ("10fg", "")}
    with ThreadPoolExecutor(6) as ex:
        datos = dict(zip(PASOS, ex.map(lambda p: ap.ecmwf_paso(corr, "ifs", p, pedidos), PASOS)))
    faltan = [p for p in PASOS if not datos[p]]
    if len(faltan) > 6: print("faltan pasos", faltan); sys.exit(1)

    dias = {}   # fecha local -> slug -> resumen
    for i, c in enumerate(CS):
        off = datetime.timedelta(hours=round(c["lon"] / 15))
        for k, p in enumerate(PASOS[1:], 1):
            d, d0 = datos[p], datos[PASOS[k - 1]]
            if not d or not d0: continue
            cape = d.get(("mucape", ""), [None] * len(CS))[i]
            cpa, cpb = d.get(("cp", ""), [None] * len(CS))[i], d0.get(("cp", ""), [None] * len(CS))[i]
            cp6 = max(0.0, (cpa - cpb) * 1000) if cpa is not None and cpb is not None else None
            racha = d.get(("10fg", ""), [None] * len(CS))[i]
            n = nivel(cape, cp6, racha)
            # el paso cubre las 6 h anteriores: se asigna al día local del medio de ese tramo
            dia = (corr + datetime.timedelta(hours=p - 3) + off).date().isoformat()
            r = dias.setdefault(dia, {}).setdefault(c["slug"], {"n": 0, "h": 0, "mm": 0.0, "racha": 0, "cape": 0})
            r["n"] = max(r["n"], n); r["h"] += 6 if n >= 2 else 0
            r["mm"] = round(r["mm"] + (cp6 or 0), 1)
            r["racha"] = max(r["racha"], round((racha or 0) * 3.6)); r["cape"] = max(r["cape"], round(cape or 0))

    porslug = {c["slug"]: c for c in CS}
    hoy = (corr + datetime.timedelta(hours=12)).date()
    agenda = []
    for dia in sorted(dias):
        if datetime.date.fromisoformat(dia) < hoy: continue
        cand = []
        for s, r in dias[dia].items():
            if r["n"] < 1: continue
            c = porslug[s]
            puntaje = r["n"] * 100 + r["h"] * 2 + 20 * math.log10(max(c["pob"], 10))
            cand.append({"slug": s, "nombre": c["nombre"], "pais": c["pais"], "pob": c["pob"], "nivel": r["n"], "horas": r["h"],
                         "lluvia_mm": r["mm"], "racha_kmh": r["racha"], "cape": r["cape"], "puntaje": round(puntaje),
                         "campana": s in CON_CAMPANA})
        fuertes = sorted([x for x in cand if x["nivel"] >= 2], key=lambda x: (PRIORIDAD.get(x["pais"], 3), -x["puntaje"]))
        elegidas = fuertes[:MAX_CAMPANAS]
        agenda.append({"dia": dia, "cubierto": bool(elegidas), "campanas": elegidas,
                       "reserva": fuertes[MAX_CAMPANAS:MAX_CAMPANAS + 4],
                       "por_pais": {p: sum(1 for x in fuertes if x["pais"] == p) for p in NOMBRE_PAIS},
                       "mejor_sin_fuerte": None if elegidas else (sorted(cand, key=lambda x: -x["puntaje"])[:1] or [None])[0]})
    out = {"t": datetime.datetime.now(datetime.timezone.utc).isoformat(timespec="minutes"), "corrida": corr.isoformat(),
           "fuente": "ECMWF IFS open data (CC-BY-4.0)", "dias_cubiertos": sum(1 for a in agenda if a["cubierto"]),
           "dias": len(agenda), "agenda": agenda}
    json.dump(out, open(salida, "w"), ensure_ascii=False, separators=(",", ":"))
    print(f"días con campaña posible: {out['dias_cubiertos']} de {out['dias']}")
    for a in agenda:
        cs = ", ".join(f"{x['nombre']} ({x['pais'].upper()} n{x['nivel']} {x['horas']}h)" for x in a["campanas"]) or "—"
        print(a["dia"], cs)

if __name__ == "__main__":
    main()
