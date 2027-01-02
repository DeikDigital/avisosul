"""Hail Ahead - invierno (2/1/2027, pedido de Deik: adaptar el servicio a la nieve, el hielo y el frío del hemisferio norte).

Lo usan los agentes de avisos (NWS, Environment Canada, MeteoAlarm) y agente_tiempo.py:
  es_inv(titulo)       ¿el aviso es de nieve, hielo o frío? Esos se muestran y se mandan con hasta 48 h de anticipación
                       (una nevada se prepara el día antes; una tormenta de granizo, no).
  heredar(ruta, l)     la fuente reemite el mismo aviso con otro identificador cada pocas horas: conserva el id del anterior
                       para que nadie reciba tres veces la misma notificación. Si sube de nivel, es un aviso nuevo.
  resumen(doc, tz)     bloque "inv" de datos/<ciudad>_tiempo.json: nieve, hielo, sensación y viento de las próximas horas.

Los niveles 0-3 son una estimación propia con el modelo de MET Norway, no un aviso oficial. Solo biblioteca estándar.
"""
import datetime as dt, json, os, re

INV = re.compile(r"snow|blizzard|winter|\bice\b|icy|sleet|freez|frost|\bcold\b|chill|squall|low.temperature", re.I)
ANTICIPO_H = 48
# avisos cortos, uno por tormenta: dos seguidos son dos tormentas distintas y se mandan los dos
CORTOS = re.compile(r"tornado|thunderstorm|flash flood|squall", re.I)
ORDEN = {"amarillo": 1, "naranja": 2, "rojo": 3}


def es_inv(titulo):
    return bool(INV.search(titulo or ""))


def anticipo(titulo):
    """Horas antes del comienzo desde las que se muestra un aviso."""
    return dt.timedelta(hours=ANTICIPO_H if es_inv(titulo) else 12)


def _f(x):
    try: return dt.datetime.fromisoformat(x)
    except (TypeError, ValueError): return None


def heredar(ruta, nuevos):
    try: viejos = json.load(open(ruta, encoding="utf-8")).get("avisos", [])
    except (OSError, ValueError): return nuevos
    for a in nuevos:
        if CORTOS.search(a["titulo_en"]): continue
        for v in viejos:
            if v.get("titulo_en") != a["titulo_en"] or not v.get("id") or ORDEN.get(a["nivel"], 0) > ORDEN.get(v.get("nivel"), 0): continue
            h, d = _f(v.get("hasta")), _f(a["desde"])
            if h and d and h >= d:
                a["id"] = v["id"]; break
    return nuevos


def sensacion(t, kmh):
    """Sensación térmica por viento, fórmula del NWS y de Environment Canada (°C y km/h); solo vale con 10 °C o menos y viento."""
    if t > 10 or kmh < 4.8: return t
    k = kmh ** 0.16
    return min(t, 13.12 + 0.6215 * t - 11.37 * k + 0.3965 * t * k)


def _cm(mm, t):
    """cm de nieve por mm de agua: la nieve fría es más liviana y junta más altura."""
    return mm * (0.7 if t > 0 else 1.0 if t > -5 else 1.3 if t > -10 else 1.5)


def nivel(cm, hielo, rehielo, sens, viento):
    """0 bajo, 1 moderado, 2 alto, 3 muy alto. Nieve 2/10/25 cm, sensación -18/-27/-37 °C, viento sostenido 50/65/90 km/h."""
    esc = lambda v, c: sum(1 for x in c if v >= x)
    n = {"nieve": esc(cm, (2, 10, 25)), "hielo": 3 if hielo >= 6 else 2 if hielo >= 0.3 else 1 if rehielo else 0,
         "frio": 0 if sens is None else esc(-sens, (18, 27, 37)), "viento": esc(viento, (50, 65, 90))}
    m = max(n.values())
    return m, [k for k in ("hielo", "nieve", "frio", "viento") if n[k] == m and m > 0]


def _tramo(hs):
    if not hs: return None
    cm = sum(x[1] for x in hs); hi = sum(x[2] for x in hs); frio = min(hs, key=lambda x: x[3]); vi = max(x[4] for x in hs)
    # lo mojado que se vuelve a congelar: lluvia o aguanieve con 0 °C o más y, dentro de las 12 h, -1 °C o menos
    re_h = next((x[0] for i, x in enumerate(hs) if x[5] <= -1 and any(y[6] for y in hs[max(0, i - 12):i])), None)
    n, por = nivel(cm, hi, bool(re_h), frio[3], vi)
    con = [x[0] for x in hs if x[1] > 0 or x[2] > 0]
    return {"n": n, "por": por, "cm": round(cm, 1), "hielo": round(hi, 1), "rehielo": re_h, "sens": round(frio[3]), "sens_h": frio[0],
            "viento": round(vi), "ini": con[0] if con else None, "fin": con[-1] if con else None}


def resumen(doc, tz, ahora=None):
    """{"h": [[hora local, cm, mm de hielo, sensación °C, viento km/h], ...], "d1": próximas 24 h, "man": mañana}"""
    ahora = (ahora or dt.datetime.now(dt.timezone.utc)).astimezone(tz)
    ini = ahora.replace(minute=0, second=0, microsecond=0)
    hs = []
    for p in doc["properties"]["timeseries"]:
        t = dt.datetime.fromisoformat(p["time"].replace("Z", "+00:00")).astimezone(tz)
        if t < ini or t >= ini + dt.timedelta(hours=54): continue
        d = p["data"]; b = d.get("next_1_hours"); horas = 1
        if b is None: b, horas = d.get("next_6_hours") or {}, 6
        i = d["instant"]["details"]; T = i["air_temperature"]; v = (i.get("wind_speed") or 0) * 3.6
        mm = (b.get("details", {}).get("precipitation_amount") or 0) / horas
        s = b.get("summary", {}).get("symbol_code") or ""
        nieve = "snow" in s; agua = "sleet" in s; lluvia = "rain" in s
        cm = _cm(mm, T) if nieve else _cm(mm, T) * 0.3 if agua else 0
        hielo = mm if (lluvia or agua) and T <= 0 else 0
        for h in range(horas):
            hs.append([(t + dt.timedelta(hours=h)), cm, hielo, sensacion(T, v), v, T, mm > 0 and (lluvia or agua) and T >= 0])
    if not hs: return None
    man = (ini + dt.timedelta(days=1)).date()
    iso = lambda l: [[x[0].strftime("%Y-%m-%dT%H")] + x[1:] for x in l]
    r = {"h": [[x[0], round(x[1], 2), round(x[2], 2), round(x[3]), round(x[4])] for x in iso(hs[:36])], "d1": _tramo(iso(hs[:24]))}
    m = [x for x in hs if x[0].date() == man]
    r["man"] = dict(_tramo(iso(m)), f=man.isoformat()) if len(m) >= 18 else None
    return r


def corresponde(lat, ahora):
    """Hemisferio norte templado, del 1 de noviembre al 15 de abril."""
    return lat >= 24 and (ahora.month in (11, 12, 1, 2, 3) or (ahora.month == 4 and ahora.day <= 15))


def escuela(doc, tz, ahora=None, previo=None):
    """Lo que pesa para suspender los micros escolares, por mañana (hailahead.com/snow-day/): hasta 5 fechas,
    de 18 h de la víspera a 9 h. [{"f", "cm", "mad": cm desde las 0 h, "hielo", "sens": a las 7, "viento": 4 a 9 h, "hs"}].
    "hs" (solo la primera fecha) = cm y hielo por hora; las horas ya pasadas salen de la vuelta anterior, porque el modelo
    solo mira para adelante y a las 6 de la mañana lo que nevó de noche es justamente lo que importa."""
    ahora = (ahora or dt.datetime.now(dt.timezone.utc)).astimezone(tz)
    ini = ahora.replace(minute=0, second=0, microsecond=0)
    hs = {}
    for p in doc["properties"]["timeseries"]:
        t = dt.datetime.fromisoformat(p["time"].replace("Z", "+00:00")).astimezone(tz)
        d = p["data"]; b = d.get("next_1_hours"); horas = 1
        if b is None: b, horas = d.get("next_6_hours"), 6
        if not b: continue
        i = d["instant"]["details"]; T = i["air_temperature"]; v = (i.get("wind_speed") or 0) * 3.6
        mm = (b.get("details", {}).get("precipitation_amount") or 0) / horas
        s = b.get("summary", {}).get("symbol_code") or ""
        cm = _cm(mm, T) if "snow" in s else _cm(mm, T) * 0.3 if "sleet" in s else 0
        hielo = mm if ("rain" in s or "sleet" in s) and T <= 0 else 0
        for h in range(horas):
            x = t + dt.timedelta(hours=h)
            if x >= ini: hs.setdefault(x.strftime("%Y-%m-%dT%H"), [round(cm, 2), round(hielo, 2), sensacion(T, v), v])
    viejas = {}
    for e in previo or []: viejas.update(e.get("hs") or {})
    r = []
    f = ini.date() if ahora.hour < 9 else ini.date() + dt.timedelta(days=1)
    for n in range(5):
        dia = f + dt.timedelta(days=n); vis = dia - dt.timedelta(days=1)
        ks = [f"{vis}T{h:02d}" for h in range(18, 24)] + [f"{dia}T{h:02d}" for h in range(9)]
        noche = {k: hs[k][:2] if k in hs else viejas[k] for k in ks if k in hs or k in viejas}
        man = [hs[k] for k in (f"{dia}T{h:02d}" for h in range(4, 9)) if k in hs]
        if not man: break
        siete = hs.get(f"{dia}T07") or man[-1]
        x = {"f": dia.isoformat(), "cm": round(sum(v[0] for v in noche.values()), 1), "mad": round(sum(v[0] for k, v in noche.items() if k[:10] == dia.isoformat()), 1),
             "hielo": round(sum(v[1] for v in noche.values()), 1), "sens": round(siete[2]), "viento": round(max(v[3] for v in man))}
        if n == 0: x["hs"] = noche
        r.append(x)
    return r
