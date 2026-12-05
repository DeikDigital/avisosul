#!/usr/bin/env python3
"""Aclara el rayo del logo (amarillo más claro, sin resplandor): solo toca los píxeles del rayo, no la nube
ni el triángulo de alerta. Conserva las sombras de las facetas. Uso: python3 tools/rayo_claro.py archivo.png [...]"""
import sys, numpy as np
from PIL import Image

def aclarar(im):
    a = np.array(im.convert("RGBA")).astype(float) / 255
    r, g, b, al = a[..., 0], a[..., 1], a[..., 2], a[..., 3]
    mx = a[..., :3].max(2); mn = a[..., :3].min(2); sat = (mx - mn) / (mx + 1e-6)
    rayo = (al > 0.1) & (sat > 0.35) & (g >= r * 0.55) & (b < g)               # amarillo-naranja; el triángulo es más rojo
    # tono hacia amarillo limón cálido, un poco menos saturado y más luminoso, manteniendo las luces y sombras de cada cara
    luz = mx[rayo]
    v = np.clip(luz / np.percentile(luz, 90), 0, 1) ** 2.2                      # cara de frente clara; las caras en sombra siguen oscuras (volumen)
    obj = np.array([1.0, 0.85, 0.33])                                            # amarillo claro (#FFD954 aprox.) en la cara iluminada
    nuevo = obj[None, :] * v[:, None]
    nuevo[:, 2] = np.clip(nuevo[:, 2] + (1 - sat[rayo]) * 0.15, 0, 1)
    a[..., :3][rayo] = np.clip(nuevo, 0, 1)
    return Image.fromarray((a * 255).astype(np.uint8), "RGBA")

for f in sys.argv[1:]:
    im = Image.open(f); fmt = "WEBP" if f.endswith(".webp") else "PNG"
    out = aclarar(im)
    if im.mode != "RGBA" and fmt == "PNG": out = out.convert(im.mode) if im.mode in ("RGB",) else out
    out.save(f, fmt, **({"quality": 92} if fmt == "WEBP" else {"optimize": True}))
    print("listo", f)
