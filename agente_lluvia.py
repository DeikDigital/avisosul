#!/usr/bin/env python3
"""Lluvia estimada por satélite para toda Sudamérica, donde no llegan los radares que junta RainViewer
(Argentina, Uruguay, Paraguay, Bolivia...). Usa el canal 13 (infrarrojo, 10,3 µm) de GOES-19, que NOAA publica
gratis cada 10 minutos, y convierte la temperatura del tope de las nubes en lluvia con la fórmula del
Auto-Estimator de NOAA (Vicente y otros, 1998): cuanto más fría la nube, más lluvia.
Es una estimación: marca bien las tormentas fuertes, se le escapan las lluvias de nubes bajas y puede pintar
lluvia bajo nubes altas muy frías que no llueven. NOAA retiró en noviembre de 2026 su producto de lluvia
(RRQPE) de los archivos públicos, por eso se calcula acá.
Escribe una imagen PNG en proyección Mercator (la del mapa) y un JSON con la hora y los bordes.
Corre en GitHub Actions junto con los rayos (necesita netCDF4, numpy y Pillow).
Uso: python3 agente_lluvia.py salida.png salida.json"""
import sys, os, re, json, math, time, datetime, tempfile, urllib.request

BUCKET = "https://noaa-goes19.s3.amazonaws.com"
CAJA = (-56.0, 13.0, -82.0, -34.0)   # lat mín, lat máx, lon mín, lon máx
ANCHO = 960                          # píxeles de la imagen (0,05° por píxel)
T_MAX = 241.0                        # K: nubes más tibias que esto no se pintan (241 K ≈ 0,5 mm/h)

# mm/h desde donde arranca cada color (parecido a la escala de los radares)
# 0,5 y 1 mm/h (10/12/2026): lluvia débil, para que se vean también las lluvias de AR y UY, que suelen venir de nubes
# menos frías que las tormentas de Brasil; antes arrancaba en 2 mm/h y casi solo se veían las tormentas fuertes.
ESCALA = [(0.5, (170, 210, 255, 105)), (1, (120, 185, 255, 135)), (2, (90, 170, 255, 165)), (4, (40, 120, 255, 185)), (6, (40, 200, 90, 205)), (12, (255, 225, 60, 220)),
          (25, (255, 140, 40, 230)), (50, (240, 50, 50, 240)), (80, (200, 60, 220, 245))]


def bajar(url, timeout=60):
    req = urllib.request.Request(url, headers={"User-Agent": "AvisoSul/1.0 https://avisosul.com"})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.read()


def ultimo_archivo():
    """El archivo más nuevo del canal 13 de disco completo (busca en la hora actual y la anterior)."""
    ahora = datetime.datetime.now(datetime.timezone.utc)
    for h in (0, 1, 2):
        t = ahora - datetime.timedelta(hours=h)
        pre = f"ABI-L2-CMIPF/{t:%Y}/{t.timetuple().tm_yday:03d}/{t:%H}/"
        x = bajar(f"{BUCKET}/?list-type=2&prefix={pre}").decode("utf-8", "replace")
        claves = [k for k in re.findall(r"<Key>([^<]+)</Key>", x) if "M6C13_G19" in k or "M7C13_G19" in k]
        if claves:
            return sorted(claves)[-1]
    return None


def inicio(clave):
    m = re.search(r"_s(\d{4})(\d{3})(\d{2})(\d{2})(\d{2})", clave)
    a, d, h, mi, s = map(int, m.groups())
    return int((datetime.datetime(a, 1, 1, h, mi, s, tzinfo=datetime.timezone.utc) + datetime.timedelta(days=d - 1)).timestamp())


def bajar_c13(clave):
    """Baja la imagen y la deja en la carpeta temporal: agente_rayos.py y este agente usan la misma en cada pasada."""
    d = os.path.join(tempfile.gettempdir(), "avisosul_c13"); os.makedirs(d, exist_ok=True); f = os.path.join(d, os.path.basename(clave))
    if os.path.exists(f):
        with open(f, "rb") as h: return h.read()
    dato = bajar(f"{BUCKET}/{clave}", 120)
    for x in os.listdir(d): os.remove(os.path.join(d, x))
    with open(f + ".tmp", "wb") as h: h.write(dato)
    os.replace(f + ".tmp", f)
    return dato


def lluvia_mmh(t):
    """Auto-Estimator de NOAA: lluvia (mm/h) según la temperatura de brillo (K)."""
    import numpy as np
    r = 1.1183e11 * np.exp(-3.6382e-2 * np.power(np.clip(t, 180, 330), 1.2))
    r[~(t < T_MAX)] = 0
    return np.minimum(r, 120)


def main(png, js):
    import numpy as np, netCDF4
    from PIL import Image
    clave = ultimo_archivo()
    if not clave:
        print("no hay archivos del canal 13"); return 1
    ds = netCDF4.Dataset("c13.nc", memory=bajar_c13(clave))
    cmi = ds.variables["CMI"][:]
    tb = np.ma.filled(cmi.astype("float32"), np.nan)
    xs = ds.variables["x"][:].astype("float64"); ys = ds.variables["y"][:].astype("float64")
    p = ds.variables["goes_imager_projection"]
    req, rpol = float(p.semi_major_axis), float(p.semi_minor_axis)
    H = float(p.perspective_point_height) + req
    lon0 = math.radians(float(p.longitude_of_projection_origin))
    e2 = (req ** 2 - rpol ** 2) / req ** 2

    # grilla de la imagen: columnas parejas en longitud, filas parejas en Mercator (así la estira Leaflet)
    s, n, w, e = CAJA
    merc = lambda la: math.log(math.tan(math.pi / 4 + math.radians(la) / 2))
    alto = int(round(ANCHO * (merc(n) - merc(s)) / math.radians(e - w)))
    lon = np.radians(np.linspace(w, e, ANCHO, endpoint=False) + (e - w) / ANCHO / 2)
    my = np.linspace(merc(n), merc(s), alto, endpoint=False) - (merc(n) - merc(s)) / alto / 2
    lat = np.arctan(np.sinh(my))
    LON, LAT = np.meshgrid(lon, lat)

    # de latitud/longitud a ángulos de escaneo del satélite (guía de usuario de GOES-R, sección 4.2.8)
    latc = np.arctan((rpol ** 2 / req ** 2) * np.tan(LAT))
    rc = rpol / np.sqrt(1 - e2 * np.cos(latc) ** 2)
    sx = H - rc * np.cos(latc) * np.cos(LON - lon0)
    sy = -rc * np.cos(latc) * np.sin(LON - lon0)
    sz = rc * np.sin(latc)
    visible = H * (H - sx) >= sy ** 2 + (req ** 2 / rpol ** 2) * sz ** 2
    ax = np.arcsin(-sy / np.sqrt(sx ** 2 + sy ** 2 + sz ** 2))
    ay = np.arctan(sz / sx)
    ix = np.rint((ax - xs[0]) / (xs[1] - xs[0])).astype(int)
    iy = np.rint((ay - ys[0]) / (ys[1] - ys[0])).astype(int)
    ok = visible & (ix >= 0) & (ix < tb.shape[1]) & (iy >= 0) & (iy < tb.shape[0])
    t = np.full(LAT.shape, np.nan, dtype="float32")
    t[ok] = tb[iy[ok], ix[ok]]
    r = lluvia_mmh(t)

    rgba = np.zeros(LAT.shape + (4,), dtype="uint8")
    for desde, col in ESCALA:
        rgba[r >= desde] = col
    Image.fromarray(rgba, "RGBA").save(png, optimize=True)
    t0 = inicio(clave)
    with open(js, "w") as f:
        json.dump({"t": t0, "b": [[s, w], [n, e]], "fuente": "GOES-19 canal 13 (NOAA), Auto-Estimator",
                   "px_lluvia": int((r >= 2).sum()), "px_debil": int(((r >= 0.5) & (r < 2)).sum())}, f)
    print("lluvia", datetime.datetime.fromtimestamp(t0, datetime.timezone.utc).strftime("%H:%M"), "UTC,",
          int((r >= 2).sum()), "píxeles con lluvia de", r.size)
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else "lluvia.png", sys.argv[2] if len(sys.argv) > 2 else "lluvia.json"))
