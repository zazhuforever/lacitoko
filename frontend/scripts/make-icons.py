"""Membuat ikon PWA Jaya Mulya dari logo toko.
Jalankan dari folder frontend: python3 scripts/make-icons.py <path-logo-asli.png>
(logo asli: gambar persegi, latar putih). Hasil: public/icons/*.png dan public/brand/*.png"""
import sys
from PIL import Image, ImageDraw
import numpy as np

src = sys.argv[1] if len(sys.argv) > 1 else "public/brand/logo.png"
im = Image.open(src).convert("RGBA")
w, h = im.size
tmp = im.copy()
for pt in [(2, 2), (w - 3, 2), (2, h - 3), (w - 3, h - 3)]:
    ImageDraw.floodfill(tmp, pt, (255, 0, 255, 0), thresh=18)
a = np.array(tmp); arr = np.array(im)
arr[(a[:, :, 0] == 255) & (a[:, :, 1] == 0) & (a[:, :, 2] == 255), 3] = 0
full = Image.fromarray(arr); full = full.crop(full.getbbox())

def icon(size: int, maskable: bool) -> Image.Image:
    bg = Image.new("RGBA", (size, size), (255, 255, 255, 255))
    f = full.copy(); f.thumbnail((int(size * (0.62 if maskable else 0.84)),) * 2, Image.LANCZOS)
    bg.alpha_composite(f, ((size - f.width) // 2, (size - f.height) // 2))
    return bg.convert("RGB")

for name, size, maskable in [("icon-192", 192, False), ("icon-512", 512, False), ("icon-maskable-512", 512, True), ("apple-touch-icon", 180, True)]:
    icon(size, maskable).save(f"public/icons/{name}.png", optimize=True)
print("ikon dibuat")
