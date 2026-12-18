"""Arma la página del video "tormenta en vivo" de una ciudad con los datos reales del momento.

Uso: python3 build.py <slug> [dur]
Lee (en el directorio actual): rayos.json (api/rayos.php), rep_<slug>.json (api/reportes.php?lat&lon&r=30, opcional),
ciudades.json, paginas.txt (slugs con página propia), geo2.json, font.woff2, nube.png y tpl.html.
Escribe p_<slug>.html y cfg_<slug>.json (textos del video y del posteo).
"""
import base64, json, math, sys, time
from datetime import datetime
from zoneinfo import ZoneInfo

V = sys.argv[1]
DUR = float(sys.argv[2]) if len(sys.argv) > 2 else 15.0

CIU = {c["slug"]: c for c in json.load(open("ciudades.json", encoding="utf-8"))}
c = CIU[V]
R = json.load(open("rayos.json", encoding="utf-8"))
info = (R["ciudades"] or {}).get(V, {})
try:
    REP = json.load(open(f"rep_{V}.json", encoding="utf-8")).get("reportes", [])
except Exception:
    REP = []
try:
    PAG = set(open("paginas.txt").read().split())
except Exception:
    PAG = set()

PAIS3 = {"ar": "ARG", "br": "BRA", "py": "PRY", "uy": "URY", "cl": "CHL", "bo": "BOL"}
TZ = {"ar": "America/Argentina/Buenos_Aires", "br": "America/Sao_Paulo", "py": "America/Asuncion",
      "uy": "America/Montevideo", "cl": "America/Santiago", "bo": "America/La_Paz"}
TZ_UF = {"MS": "America/Campo_Grande", "MT": "America/Cuiaba"}
lang = "pt" if c["lang"] == "pt" else "es"


def km(a1, o1, a2, o2):
    p = math.radians
    d1, d2 = p(a2 - a1), p(o2 - o1)
    h = math.sin(d1 / 2) ** 2 + math.cos(p(a1)) * math.cos(p(a2)) * math.sin(d2 / 2) ** 2
    return 2 * 6371 * math.asin(min(1, math.sqrt(h)))


tz = c.get("tz") or TZ_UF.get(c.get("uf", "")) or TZ.get(c["pais"], "America/Sao_Paulo")
hora = datetime.fromtimestamp(R["t"], ZoneInfo(tz)).strftime("%H:%M")

DIR = {"es": {"N": "el norte", "NE": "el noreste", "E": "el este", "SE": "el sureste", "S": "el sur", "SO": "el suroeste", "O": "el oeste", "NO": "el noroeste"},
       "pt": {"N": "o norte", "NE": "o nordeste", "E": "o leste", "SE": "o sudeste", "S": "o sul", "SO": "o sudoeste", "O": "o oeste", "NO": "o noroeste"}}[lang]
OPU = {"N": "S", "NE": "SO", "E": "O", "SE": "NO", "S": "N", "SO": "NE", "O": "E", "NO": "SE"}
NIV = {"es": ["bajo", "moderado", "alto", "muy alto"], "pt": ["baixo", "moderado", "alto", "muito alto"]}[lang]
TAM = {"es": {"ervilha": "arveja", "gude": "bolita", "noz": "nuez", "ovo": "huevo"},
       "pt": {"ervilha": "ervilha", "gude": "bola de gude", "noz": "noz", "ovo": "ovo"}}[lang]

# tormentas cerca (hasta 300 km) y la principal: la que está encima o la que llega
torm = [dict(t) for t in R.get("tormentas", []) if km(c["lat"], c["lon"], t["lat"], t["lon"]) < 300]
main = None
if torm:
    main = min(torm, key=lambda t: km(c["lat"], c["lon"], t["lat"], t["lon"]) - t["radio"] - 30 * t.get("gr", 0))
    main["main"] = True
gv = (info.get("gv") or {}).get("n", main.get("gr", 0) if main else 0)
ll = info.get("llega")

# vista: centrada entre la ciudad y la tormenta principal
clat, clon = c["lat"], c["lon"]
if main and km(c["lat"], c["lon"], main["lat"], main["lon"]) < 160:
    clat, clon = (c["lat"] * 2 + main["lat"]) / 3, (c["lon"] * 2 + main["lon"]) / 3
k1 = 430.0
if main:
    dd = km(c["lat"], c["lon"], main["lat"], main["lon"])
    if dd > 110: k1 = 320.0
k0 = k1 * 0.55

rayos = [r for r in R.get("rayos", []) if abs(r[0] - clat) < 3.2 and abs(r[1] - clon) < 3.2]

# otras ciudades de referencia: separadas 45+ km entre sí y de la ciudad
cs, puestos = [], [(c["lat"], c["lon"])]
for o in sorted(CIU.values(), key=lambda o: km(c["lat"], c["lon"], o["lat"], o["lon"])):
    d = km(c["lat"], c["lon"], o["lat"], o["lon"])
    if o["slug"] == V or d > 230: continue
    if any(km(a, b, o["lat"], o["lon"]) < 45 for a, b in puestos): continue
    puestos.append((o["lat"], o["lon"]))
    cs.append([o["nombre"], o["lon"], o["lat"], "right" if o["lon"] < c["lon"] else "left"])
    if len(cs) >= 5: break

gr_rep = [q for q in REP if q.get("tipo") == "granizo" and q.get("min", 9999) <= 360]
n15, kmc = info.get("n15", 0), info.get("km")

cards = []
if lang == "es":
    if n15:
        cards.append(dict(a=f"{n15} {'rayo' if n15 == 1 else 'rayos'} en 15 minutos", b=(f"el más cerca, a {kmc} km del centro" if kmc is not None else "a menos de 40 km"), c="#ffd646"))
    cards.append(dict(a="Riesgo de granizo", b=f"{NIV[gv].capitalize()} ahora, según rayos y modelos", c=["#3fbf6f", "#f2c230", "#f5781e", "#e0283c"][gv], bar=gv))
    if ll:
        cards.append(dict(a=f"Llega en unos {ll['min']} min" if ll["min"] > 0 else "Está llegando", b=f"Viene desde {DIR[OPU[ll['hacia']]]} a {ll['vel']} km/h", c="#ffffff"))
    elif main and main.get("vel"):
        cards.append(dict(a=f"Se mueve hacia {DIR[main['hacia']]}", b=f"a {main['vel']} km/h", c="#ffffff"))
    if gr_rep:
        tams = [q.get("tam") for q in gr_rep if q.get("tam")]
        t = TAM.get(max(tams, key=["ervilha", "gude", "noz", "ovo"].index)) if tams else None
        cards.append(dict(a=f"{len(gr_rep)} {'vecino reportó' if len(gr_rep) == 1 else 'vecinos reportaron'} granizo", b=(f"tamaño {t}" if t else "en la app, en las últimas horas"), c="#4aa3ff"))
    marca = "Alerta Sur"
    T = dict(vivo="EN VIVO", tit="Tormenta fuerte ahora" if gv >= 2 else "Tormenta ahora", sub="Rayos reales de los últimos 15 minutos",
             fuente="Rayos: satélite NOAA GOES-19 · datos reales", c1="Recibí el aviso gratis", c2="para tu zona, antes de que llegue")
else:
    if n15:
        cards.append(dict(a=f"{n15} {'raio' if n15 == 1 else 'raios'} em 15 minutos", b=(f"o mais perto, a {kmc} km do centro" if kmc is not None else "a menos de 40 km"), c="#ffd646"))
    cards.append(dict(a="Risco de granizo", b=f"{NIV[gv].capitalize()} agora, por raios e modelos", c=["#3fbf6f", "#f2c230", "#f5781e", "#e0283c"][gv], bar=gv))
    if ll:
        cards.append(dict(a=f"Chega em uns {ll['min']} min" if ll["min"] > 0 else "Está chegando", b=f"Vem d{DIR[OPU[ll['hacia']]]} a {ll['vel']} km/h", c="#ffffff"))
    elif main and main.get("vel"):
        cards.append(dict(a=f"Vai para {DIR[main['hacia']]}", b=f"a {main['vel']} km/h", c="#ffffff"))
    if gr_rep:
        tams = [q.get("tam") for q in gr_rep if q.get("tam")]
        t = TAM.get(max(tams, key=["ervilha", "gude", "noz", "ovo"].index)) if tams else None
        cards.append(dict(a=f"{len(gr_rep)} {'vizinho relatou' if len(gr_rep) == 1 else 'vizinhos relataram'} granizo", b=(f"tamanho {t}" if t else "no app, nas últimas horas"), c="#4aa3ff"))
    marca = "Aviso Sul"
    T = dict(vivo="AO VIVO", tit="Temporal forte agora" if gv >= 2 else "Temporal agora", sub="Raios reais dos últimos 15 minutos",
             fuente="Raios: satélite NOAA GOES-19 · dados reais", c1="Receba o alerta grátis", c2="pra sua região, antes de chegar")
cards = cards[:3]

url = f"avisosul.com/{V}" if V in PAG else "avisosul.com"
nombre = c["nombre"]
ns = 190 if len(nombre) <= 8 else 160 if len(nombre) <= 12 else 130 if len(nombre) <= 16 else 110

cfg = dict(T, dur=DUR, nombre=nombre, ns=ns, lat=c["lat"], lon=c["lon"], clat=clat, clon=clon, k0=k0, k1=k1, pc=PAIS3.get(c["pais"], ""),
           hora=hora + (" h" if lang == "es" else ""), torm=torm, rayos=rayos, cs=cs, labr=bool(main and main["lon"] > c["lon"]),
           rmax=max([r[2] for r in rayos] or [15]) + 1, rep=[{"lat": q["lat"], "lon": q["lon"]} for q in gr_rep], cards=cards, url=url)

geo = json.load(open("geo2.json"))
font = base64.b64encode(open("font.woff2", "rb").read()).decode()
nube = base64.b64encode(open("nube.png", "rb").read()).decode()
html = open("tpl.html", encoding="utf-8").read().replace("%FONT%", font).replace("%NUBE%", nube).replace("%GEO%", json.dumps(geo)).replace("%CFG%", json.dumps(cfg, ensure_ascii=False))
open(f"p_{V}.html", "w", encoding="utf-8").write(html)

# texto del posteo
if lang == "es":
    cap = (f"⚡ {nombre}, tormenta {'fuerte ' if gv >= 2 else ''}ahora ({hora} h). "
           + (f"{n15} {'rayo' if n15 == 1 else 'rayos'} en 15 minutos" + (f", el más cerca a {kmc} km del centro. " if kmc is not None else ". ") if n15 else "")
           + f"Riesgo de granizo {NIV[gv]}.\n\n{marca} te avisa gratis en el celular antes de que llegue la tormenta a tu zona. Registrate en {url}"
           + f"\n\n#{nombre.replace(' ', '')} #granizo #tormenta #alertameteorologica #{marca.replace(' ', '')}")
else:
    cap = (f"⚡ {nombre}, temporal {'forte ' if gv >= 2 else ''}agora ({hora}). "
           + (f"{n15} {'raio' if n15 == 1 else 'raios'} em 15 minutos" + (f", o mais perto a {kmc} km do centro. " if kmc is not None else ". ") if n15 else "")
           + f"Risco de granizo {NIV[gv]}.\n\nO {marca} avisa grátis no celular antes do temporal chegar na sua região. Cadastre-se em {url}"
           + f"\n\n#{nombre.replace(' ', '')} #granizo #temporal #alertadechuva #{marca.replace(' ', '')}")
titulo = (f"{nombre}: tormenta {'fuerte ' if gv >= 2 else ''}en vivo, riesgo de granizo {NIV[gv]}" if lang == "es"
          else f"{nombre}: temporal {'forte ' if gv >= 2 else ''}ao vivo, risco de granizo {NIV[gv]}")
json.dump(dict(slug=V, lang=lang, marca=marca, url="https://" + url, caption=cap, titulo=titulo[:95], hora=hora, gv=gv, n15=n15, km=kmc,
               t=R["t"], cards=[x["a"] for x in cards]), open(f"cfg_{V}.json", "w", encoding="utf-8"), ensure_ascii=False, indent=1)
print(V, lang, hora, "gv", gv, "n15", n15, "cards", len(cards), "url", url)
