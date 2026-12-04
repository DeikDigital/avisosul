#!/usr/bin/env python3
"""Logo de Aviso Sul / Alerta Sur con relámpago interior: la nube se ilumina por dentro de forma irregular,
como un rayo entre las nubes. El rayo amarillo y el triángulo de alerta no se tocan.
Genera, a partir de un logo PNG con transparencia:
  <salida>-mascara.png    solo la nube (la usa el CSS de la web para el destello animado)
  <salida>-estatico.png   un cuadro con el destello (para piezas sin animación)
  <salida>.gif / .webp    animación en bucle de 4 s (correos, redes, mensajes)
  <salida>.webm           animación con transparencia (VP9 con canal alfa) para editar videos
Uso: python3 tools/logo_relampago.py logo.png salida [lado_max]"""
import sys, math, subprocess, os, tempfile
import numpy as np
from PIL import Image, ImageFilter

FPS = 25; DUR = 4.0
# destellos: (inicio s, duración s, intensidad 0-1, centro x, centro y en fracción del logo). Irregulares a propósito:
# uno fuerte con rebote, uno doble corto del otro lado y uno débil y lejano.
DESTELLOS = [(0.35, 0.10, 1.00, 0.36, 0.45), (0.50, 0.08, 0.55, 0.40, 0.50), (0.66, 0.16, 0.80, 0.30, 0.42),
             (1.95, 0.06, 0.70, 0.70, 0.40), (2.07, 0.12, 0.95, 0.66, 0.46),
             (3.10, 0.20, 0.35, 0.52, 0.30)]

def mascara(src):
    a = np.array(src).astype(float); al = a[..., 3]; mx = a[..., :3].max(2); mn = a[..., :3].min(2)
    sat = (mx - mn) / (mx + 1e-6)
    col = (al > 40) & (sat >= 0.28)
    k = max(3, int(src.size[0] / 192 * 11) | 1)
    colm = np.array(Image.fromarray((col * 255).astype(np.uint8)).filter(ImageFilter.MaxFilter(k))) > 0
    nube = (al > 40) & (sat < 0.28) & ~(colm & (mn > 215))
    s = src.size[0] / 192
    m = Image.fromarray((nube * 255).astype(np.uint8)).filter(ImageFilter.MaxFilter(3)).filter(ImageFilter.MinFilter(max(3, int(5 * s) | 1))).filter(ImageFilter.GaussianBlur(3 * s))
    return np.array(m).astype(float) / 255

def intensidad(t):
    """Brillo y centro del destello en el tiempo t: subida instantánea y bajada rápida, con un parpadeo."""
    tot = 0.0; cx = cy = 0.5; mejor = 0
    for i0, d, I, x, y in DESTELLOS:
        if i0 <= t < i0 + d + 0.25:
            u = t - i0
            v = I * (1.0 if u < d else math.exp(-(u - d) / 0.07)) * (0.75 + 0.25 * math.sin(u * 90))
            if v > mejor: mejor = v; cx, cy = x, y
            tot = max(tot, v)
    return tot, cx, cy

OSCURO = 0.14   # en reposo la nube queda un poco más oscura (cielo de tormenta) para que el destello resalte

def cuadro(base, m, t):
    I, cx, cy = intensidad(t)
    a0 = np.array(base).astype(float) / 255; a0[..., :3] *= (1 - OSCURO * m[..., None]); base = Image.fromarray((a0 * 255).astype(np.uint8), "RGBA")
    if I <= 0.01: return base
    h, w = m.shape; yy, xx = np.mgrid[0:h, 0:w]
    r = np.hypot((xx / w - cx), (yy / h - cy) * 1.1)
    luz = np.clip(1 - r / 0.5, 0, 1) ** 1.4 * I * 0.95 + 0.22 * I            # núcleo + resplandor general de la nube
    g = (luz * m)[..., None]
    col = np.array([205, 228, 255], float) / 255
    a = np.array(base).astype(float) / 255
    rgb = 1 - (1 - a[..., :3]) * (1 - np.clip(g * col, 0, 1))            # mezcla "pantalla": aclara sin quemar
    out = np.concatenate([rgb, a[..., 3:]], axis=2)
    return Image.fromarray((np.clip(out, 0, 1) * 255).astype(np.uint8), "RGBA")

def main():
    ent, sal = sys.argv[1], sys.argv[2]; lado = int(sys.argv[3]) if len(sys.argv) > 3 else 0
    src = Image.open(ent).convert("RGBA")
    if lado and max(src.size) > lado: src.thumbnail((lado, lado), Image.LANCZOS)
    m = mascara(src)
    mk = Image.new("RGBA", src.size, (255, 255, 255, 0)); mk.putalpha(Image.fromarray((m * 255).astype(np.uint8))); mk.save(sal + "-mascara.png", optimize=True)
    cuadro(src, m, 0.36).save(sal + "-estatico.png", optimize=True)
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
