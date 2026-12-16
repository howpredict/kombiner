# -*- coding: utf-8 -*-
"""
Генерация графики для сайта «Фермерский рынок.66».

1) images/ph-<id>.svg  — матовые заглушки вместо фото (1200×900)
2) images/favicon.svg  — иконка сайта
3) images/og.jpg       — картинка превью для Telegram / ВК (1200×630)

Запуск:  python tools/make_assets.py
"""
import os
from PIL import Image, ImageDraw, ImageFont

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
IMG = os.path.join(ROOT, "images")
os.makedirs(IMG, exist_ok=True)

BRASS = (198, 160, 106)
BONE = (236, 229, 217)

PRODUCTS = [
    ("govyadina", "01", "#3d251c", "#1c1310",),
    ("svinina", "02", "#3a2621", "#1b1311"),
    ("baranina", "03", "#332e23", "#191713"),
    ("ptica", "04", "#382c1d", "#1a1612"),
    ("polufabrikaty", "05", "#352a19", "#191512"),
    ("kolbasy", "06", "#30231c", "#181312"),
    ("default", "—", "#332b22", "#1a1613"),
]

SVG = """<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 900" width="1200" height="900">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="{c1}"/>
      <stop offset="1" stop-color="{c2}"/>
    </linearGradient>
    <radialGradient id="r" cx="0.78" cy="0.12" r="0.8">
      <stop offset="0" stop-color="#c6a06a" stop-opacity="0.2"/>
      <stop offset="1" stop-color="#c6a06a" stop-opacity="0"/>
    </radialGradient>
    <filter id="n">
      <feTurbulence type="fractalNoise" baseFrequency="0.8" numOctaves="3" stitchTiles="stitch"/>
      <feColorMatrix type="saturate" values="0"/>
    </filter>
  </defs>

  <rect width="1200" height="900" fill="url(#g)"/>
  <rect width="1200" height="900" fill="url(#r)"/>
  <rect width="1200" height="900" filter="url(#n)" opacity="0.12"/>

  <g fill="none" stroke="#c6a06a" stroke-opacity="0.2" stroke-width="1">
    <circle cx="1180" cy="60" r="470"/>
    <circle cx="1180" cy="60" r="360"/>
  </g>

  <rect x="26" y="26" width="1148" height="848" fill="none"
        stroke="#c6a06a" stroke-opacity="0.32" stroke-width="1"/>

  <text x="1140" y="770" text-anchor="end" font-family="Georgia, serif"
        font-size="340" fill="#ece5d9" fill-opacity="0.09">{num}</text>

  <line x1="70" y1="86" x2="150" y2="86" stroke="#c6a06a" stroke-opacity="0.45" stroke-width="1"/>
  <text x="70" y="118" font-family="Georgia, serif" font-size="13"
        letter-spacing="3.6" fill="#ece5d9" fill-opacity="0.4">ФОТО</text>

  <text x="70" y="832" font-family="Georgia, serif" font-size="15"
        letter-spacing="4.4" fill="#c6a06a" fill-opacity="0.62">ФЕРМЕРСКИЙ РЫНОК.66</text>
  <text x="1130" y="832" text-anchor="end" font-family="Georgia, serif" font-size="12"
        letter-spacing="2.2" fill="#ece5d9" fill-opacity="0.28">1200 × 900</text>
</svg>
"""


def make_placeholders():
    for pid, num, c1, c2 in PRODUCTS:
        path = os.path.join(IMG, f"ph-{pid}.svg")
        with open(path, "w", encoding="utf-8") as f:
            f.write(SVG.format(c1=c1, c2=c2, num=num))
        print("ok", os.path.relpath(path, ROOT))


FAVICON = """<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">
  <rect width="64" height="64" fill="#141110"/>
  <rect x="6.5" y="6.5" width="51" height="51" fill="none" stroke="#c6a06a" stroke-opacity="0.55"/>
  <text x="32" y="43" text-anchor="middle" font-family="Georgia, serif" font-size="27"
        fill="#c6a06a">66</text>
</svg>
"""


def make_favicon():
    path = os.path.join(IMG, "favicon.svg")
    with open(path, "w", encoding="utf-8") as f:
        f.write(FAVICON)
    print("ok", os.path.relpath(path, ROOT))

    # apple-touch-icon 180x180
    size, s = 180, 4
    im = Image.new("RGB", (size * s, size * s), (20, 17, 16))
    d = ImageDraw.Draw(im)
    d.rectangle([18 * s, 18 * s, size * s - 18 * s, size * s - 18 * s],
                outline=(198, 160, 106), width=2 * s)
    f = ImageFont.truetype(os.path.join(FONTS, "georgia.ttf"), int(size * 0.5 * s))
    d.text((size * s / 2, size * s / 2 - 4 * s), "66", font=f, fill=(198, 160, 106), anchor="mm")
    png_path = os.path.join(IMG, "favicon.png")
    im.resize((size, size), Image.LANCZOS).save(png_path, optimize=True)
    print("ok", os.path.relpath(png_path, ROOT))


FONTS = r"C:\Windows\Fonts"
GEORGIA = os.path.join(FONTS, "georgia.ttf")
GEORGIA_I = os.path.join(FONTS, "georgiai.ttf")
SEGOE = os.path.join(FONTS, "segoeui.ttf")
SEGOE_SB = os.path.join(FONTS, "seguisb.ttf")


def tracked(draw, xy, text, font, fill, tracking=0.0):
    x, y = xy
    for ch in text:
        draw.text((x, y), ch, font=font, fill=fill)
        x += draw.textlength(ch, font=font) + tracking
    return x


def make_og():
    W, H, S = 1200, 630, 2
    img = Image.new("RGB", (W * S, H * S), (20, 17, 16))
    d = ImageDraw.Draw(img)

    # матовый градиент
    for y in range(H * S):
        t = y / (H * S)
        r = int(31 - 17 * t)
        g = int(24 - 13 * t)
        b = int(21 - 11 * t)
        d.line([(0, y), (W * S, y)], fill=(r, g, b))

    # мягкое латунное свечение
    glow = Image.new("RGB", (W * S, H * S), (0, 0, 0))
    gd = ImageDraw.Draw(glow)
    gd.ellipse([int(W * S * 0.55), int(-H * S * 0.45), int(W * S * 1.35), int(H * S * 0.75)],
               fill=(76, 60, 38))
    glow = glow.filter(__import__("PIL.ImageFilter", fromlist=["GaussianBlur"]).GaussianBlur(180 * S // 2))
    img = Image.blend(img, Image.blend(img, glow, 0.55), 0.55)
    d = ImageDraw.Draw(img)

    # рамка
    m = 40 * S
    d.rectangle([m, m, W * S - m, H * S - m], outline=(198, 160, 106), width=S)

    f_brand = ImageFont.truetype(SEGOE_SB, 20 * S)
    f_lead = ImageFont.truetype(GEORGIA, 62 * S)
    f_sub = ImageFont.truetype(GEORGIA_I, 26 * S)
    f_small = ImageFont.truetype(SEGOE, 19 * S)

    tracked(d, (110 * S, 120 * S), "ФЕРМЕРСКИЙ РЫНОК.66", f_brand, (198, 160, 106), 7 * S)

    d.text((110 * S, 190 * S), "Мясо, за которым", font=f_lead, fill=(236, 229, 217))
    d.text((110 * S, 262 * S), "возвращаются тридцать лет", font=f_lead, fill=(236, 229, 217))

    d.text((110 * S, 380 * S), "Розница и опт · Екатеринбург", font=f_sub, fill=(198, 160, 106))

    d.line([(110 * S, 470 * S), (400 * S, 470 * S)], fill=(198, 160, 106), width=S)

    tracked(d, (110 * S, 500 * S), "ГОВЯДИНА · СВИНИНА · БАРАНИНА · ПТИЦА · ПОЛУФАБРИКАТЫ", f_small,
            (236, 229, 217, 150), 3 * S)

    img = img.resize((W, H), Image.LANCZOS)
    path = os.path.join(IMG, "og.jpg")
    img.save(path, "JPEG", quality=90, optimize=True, progressive=True)
    print("ok", os.path.relpath(path, ROOT))


if __name__ == "__main__":
    make_placeholders()
    make_favicon()
    make_og()
