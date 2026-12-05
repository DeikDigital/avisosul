#!/usr/bin/env python3
"""Logo de Aviso Sul / Alerta Sur con relámpago interior: la nube parece de algodón con luces adentro que se
encienden de forma irregular, como relámpagos vistos a través de la nube. El rayo amarillo y el triángulo de alerta no se tocan.
Genera, a partir de un logo PNG con transparencia:
  <salida>-mascara.png    solo la nube (la usa el CSS de la web para el destello animado)
  <salida>-estatico.png   un cuadro con el destello (para piezas sin animación)
  <salida>.gif / .webp    animación en bucle de 4 s (correos, redes, mensajes)
  <salida>.webm           animación con transparencia (VP9 con canal alfa) para editar videos
Uso: python3 tools/logo_relampago.py logo.png salida [lado_max]"""
import sys, math, subprocess, os, tempfile
import numpy as np
from PIL import Image, ImageFilter

FPS = 25; DUR = 5.0
# Referencias de Deik (4/12): una nube de algodón con lucecitas adentro (cálidas, que titilan) y nubes mammatus
# iluminadas por dentro por un relámpago azul. Dos capas:
#  1) LUCECITAS: puntos de luz cálida con halo, siempre encendidos y titilando suave: la nube se ve traslúcida.
#  2) RELÁMPAGOS: destellos grandes azulados dentro de la nube, irregulares, que la encienden desde adentro.
N_LUCES = 11
CALIDO = (255, 226, 170)
AZUL = (170, 205, 255)
RELAMPAGOS = [((0.18, 0.50), [(0.30, 0.12, 0.95), (0.47, 0.08, 0.50), (0.62, 0.22, 0.75)]),
              ((0.68, 0.42), [(1.70, 0.09, 0.70), (1.84, 0.20, 1.00)]),
              ((0.58, 0.24), [(2.65, 0.25, 0.60)]),
              ((0.26, 0.62), [(3.05, 0.30, 0.65), (3.55, 0.10, 0.40)]),
              ((0.84, 0.56), [(4.20, 0.12, 0.70)])]
SIGMA = 0.15

def mascara(src):
    """Interior de la nube (0-1): más fuerte en el centro de cada copo y suave hacia los bordes, para que la luz
    parezca venir de adentro. Sin el rayo ni el triángulo de alerta."""
    from scipy import ndimage
    a = np.array(src).astype(float); al = a[..., 3]; mx = a[..., :3].max(2); mn = a[..., :3].min(2)
    sat = (mx - mn) / (mx + 1e-6)
    tri = (al > 40) & (sat >= 0.28) & (a[..., 1] < a[..., 0] * 0.55)          # triángulo rojo-naranja (el rayo es más amarillo)
    k = max(3, int(src.size[0] / 192 * 11) | 1)
    trim = np.array(Image.fromarray((tri * 255).astype(np.uint8)).filter(ImageFilter.MaxFilter(k))) > 0
    nube = (al > 40) & (sat < 0.28) & ~(trim & (mn > 200))                      # sin el signo "!" blanco del triángulo
    nube = ndimage.binary_closing(ndimage.binary_opening(nube, iterations=2), iterations=3)
    d = ndimage.distance_transform_edt(nube); d = d / (d.max() + 1e-6)
    m = np.clip(d * 2.2, 0, 1) ** 0.8
    s = src.size[0] / 192
    return np.array(Image.fromarray((m * 255).astype(np.uint8)).filter(ImageFilter.GaussianBlur(2.5 * s))).astype(float) / 255

def brillo(eventos, t):
    v = 0.0
    for i0, d, I in eventos:
        u = t - i0
        if 0 <= u < d + 0.4:
            x = I * (min(1.0, u / 0.03) if u < d else math.exp(-(u - d) / 0.12))   # sube rápido, se apaga suave
            v = max(v, x * (0.82 + 0.18 * math.sin(u * 70 + i0 * 13)))             # parpadeo
    return v

def puntos_luz(m, n=N_LUCES, semilla=7):
    """Lucecitas repartidas dentro de la nube (donde la máscara es fuerte), separadas entre sí."""
    rng = np.random.default_rng(semilla); h, w = m.shape; ys, xs = np.where(m > 0.55); out = []
    for _ in range(4000):
        if len(out) >= n or not len(xs): break
        k = rng.integers(len(xs)); x, y = xs[k] / w, ys[k] / h
        if all(math.hypot(x - a, y - b) > 0.11 for a, b, _, _ in out): out.append((x, y, rng.uniform(0, 6.28), rng.uniform(1.2, 3.0)))
    return out

OSCURO = 0.24   # nube más oscura en reposo: más contraste con las luces de adentro
_PUNTOS = {}

def cuadro(base, m, t):
    h, w = m.shape
    a = np.array(base).astype(float) / 255; a[..., :3] *= (1 - OSCURO * m[..., None])
    yy, xx = np.mgrid[0:h, 0:w]; X = xx / w; Y = yy / h
    pts = _PUNTOS.setdefault(id(m), puntos_luz(m))
    # 1) lucecitas cálidas: núcleo chico + halo, cada una titila a su ritmo
    calor = np.full((h, w), 0.06)                                               # el algodón deja pasar un poco de luz
    for x, y, fase, vel in pts:
        tw = 0.62 + 0.38 * (0.5 + 0.5 * math.sin(t * vel * 2 * math.pi / 2.5 + fase))
        r2 = (X - x) ** 2 + ((Y - y) * 1.1) ** 2
        calor += tw * (1.25 * np.exp(-r2 / (2 * 0.017 ** 2)) + 0.50 * np.exp(-r2 / (2 * 0.065 ** 2)))
    # 2) relámpagos azulados grandes y difusos
    azul = np.zeros((h, w))
    for (cx, cy), ev in RELAMPAGOS:
        I = brillo(ev, t)
        if I > 0.01: azul += I * np.exp(-(((X - cx) ** 2) + ((Y - cy) * 1.1) ** 2) / (2 * SIGMA ** 2))
    g = (np.clip(calor, 0, 1.2) * m)[..., None] * (np.array(CALIDO, float) / 255) * 1.0 \
        + (np.clip(azul, 0, 1.3) * m)[..., None] * (np.array(AZUL, float) / 255) * 1.15
    a[..., :3] = 1 - (1 - a[..., :3]) * (1 - np.clip(g, 0, 1))
    return Image.fromarray((np.clip(a, 0, 1) * 255).astype(np.uint8), "RGBA")

def main():
    ent, sal = sys.argv[1], sys.argv[2]; lado = int(sys.argv[3]) if len(sys.argv) > 3 else 0
    src = Image.open(ent).convert("RGBA")
    if lado and max(src.size) > lado: src.thumbnail((lado, lado), Image.LANCZOS)
    m = mascara(src)
    mk = Image.new("RGBA", src.size, (255, 255, 255, 0)); mk.putalpha(Image.fromarray((m * 255).astype(np.uint8))); mk.save(sal + "-mascara.png", optimize=True)
    cuadro(src, m, 1.88).save(sal + "-estatico.png", optimize=True)
    n = int(FPS * DUR); fr = [cuadro(src, m, k / FPS) for k in range(n)]
    fr[0].save(sal + ".webp", save_all=True, append_images=fr[1:], duration=int(1000 / FPS), loop=0, lossless=False, quality=88, method=4)
    # GIF: sin transparencia parcial; se compone sobre el azul de la marca para que los bordes no queden serruchados
    bg = (18, 32, 52, 255)
    gif = []
    for f in fr:
        c = Image.new("RGBA", f.size, bg); c.alpha_composite(f); gif.append(c.convert("RGB").quantize(colors=128, method=Image.Quantize.MEDIANCUT))
    gif[0].save(sal + ".gif", save_all=True, append_images=gif[1:], duration=int(1000 / FPS), loop=0, optimize=True)
    with tempfile.TemporaryDirectory() as d:
        W = src.size[0] // 2 * 2; H = src.size[1] // 2 * 2
        for k, f in enumerate(fr): f.crop((0, 0, W, H)).save(f"{d}/f{k:04d}.png")
        subprocess.run(["ffmpeg", "-v", "error", "-y", "-framerate", str(FPS), "-i", f"{d}/f%04d.png", "-c:v", "libvpx-vp9", "-pix_fmt", "yuva420p",
                        "-b:v", "0", "-crf", "30", "-auto-alt-ref", "0", sal + ".webm"], check=False)
    print("listo:", sal)

if __name__ == "__main__":
    main()
