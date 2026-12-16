# -*- coding: utf-8 -*-
"""
Визитки «Фермерский рынок.66» — макет под печать.

Формат: 90x50 мм + вылеты 2 мм => 94x54 мм, 300 dpi (1110x638 px).
Рендер в 4x и уменьшение — чтобы текст был гладким.

Выход (папка cards/):
  vizitka-lice.png         — лицевая сторона, 300 dpi
  vizitka-oborot.png       — обратная сторона, 300 dpi
  vizitka-90x50-pechat.pdf — 2 страницы CMYK, с TrimBox/BleedBox
  vizitka-prevyu.jpg       — превью для показа

Запуск: python tools/make_cards.py
"""
import os
import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageFilter

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, "cards")
os.makedirs(OUT, exist_ok=True)

DPI = 300
MM = DPI / 25.4                                        # 11.81 px в мм
W_MM, H_MM = 94.0, 54.0                                # с вылетами
W, H = int(round(W_MM * MM)), int(round(H_MM * MM))    # 1110 x 638
BLEED = int(round(2 * MM))                             # 24 px
S = 4                                                  # супер-сэмплинг

FONTS = r"C:\Windows\Fonts"
GEORGIA = os.path.join(FONTS, "georgia.ttf")
GEORGIA_I = os.path.join(FONTS, "georgiai.ttf")
SEGOE = os.path.join(FONTS, "segoeui.ttf")
SEGOE_SB = os.path.join(FONTS, "seguisb.ttf")

COAL = (20, 17, 16, 255)
BONE = (236, 229, 217, 255)
BRASS = (198, 160, 106, 255)
MUTED = (150, 142, 130, 255)

# --- контакты: заменить на настоящие -------------------------------------
PHONE = "+7 (912) 000-00-00"
TELEGRAM = "@username"
AVITO_NAME = "avito.ru/username"
CITY = "ЕКАТЕРИНБУРГ"
HOURS = "ежедневно, 9:00–20:00"
SITE = "fermerskiy-rynok66.ru"
# -------------------------------------------------------------------------


def px(v):
    return int(round(v * S))


def font(path, size):
    return ImageFont.truetype(path, px(size))


def track(d, xy, s, fnt, fill, spacing=0.0):
    """Текст с разрядкой. Возвращает ширину в px макета."""
    widths = [d.textlength(ch, font=fnt) for ch in s]
    x, y = px(xy[0]), px(xy[1])
    for ch, w in zip(s, widths):
        d.text((x, y), ch, font=fnt, fill=fill)
        x += w + px(spacing)
    return (sum(widths) + px(spacing) * max(0, len(s) - 1)) / S


def txt(d, xy, s, fnt, fill, anchor=None):
    d.text((px(xy[0]), px(xy[1])), s, font=fnt, fill=fill, anchor=anchor)


def base():
    """Матовая подложка с мягким светом и зерном."""
    img = Image.new("RGBA", (W * S, H * S), COAL)

    glow = Image.new("RGBA", img.size, (0, 0, 0, 0))
    gd = ImageDraw.Draw(glow)
    gd.ellipse([px(W * 0.55), px(-H * 0.55), px(W * 1.45), px(H * 0.95)],
               fill=(70, 56, 38, 255))
    glow = glow.filter(ImageFilter.GaussianBlur(px(26)))
    img = Image.alpha_composite(
        img, Image.blend(Image.new("RGBA", img.size, (0, 0, 0, 0)), glow, 0.5))

    rgb = img.convert("RGB")
    rng = np.random.default_rng(11)
    noise = rng.normal(0, 13, (rgb.size[1], rgb.size[0], 1)).repeat(3, axis=2)
    arr = np.clip(np.asarray(rgb, dtype=np.float32) + noise, 0, 255).astype(np.uint8)
    noisy = Image.fromarray(arr, "RGB").convert("RGBA")
    return Image.blend(img, noisy, 0.5)


def ghost(img, s, xy, size, alpha=44):
    """Крупная латунная цифра-водяной знак."""
    layer = Image.new("RGBA", img.size, (0, 0, 0, 0))
    d = ImageDraw.Draw(layer)
    d.text((px(xy[0]), px(xy[1])), s, font=font(GEORGIA, size), fill=(198, 160, 106, alpha))
    return Image.alpha_composite(img, layer)


def logo_mark(d, x, y, size, fs):
    d.rectangle([px(x), px(y), px(x + size), px(y + size)],
                outline=(198, 160, 106, 170), width=max(1, px(0.22)))
    txt(d, (x + size / 2, y + size / 2 - size * 0.04), "66",
        font(GEORGIA, fs), BRASS, anchor="mm")


# ------------------------------------------------------------------ ЛИЦО

def front():
    img = base()
    img = ghost(img, "66", (735, 268), 415, 44)
    d = ImageDraw.Draw(img)

    logo_mark(d, 95, 95, 100, 42)

    f_name = font(GEORGIA, 68)
    txt(d, (224, 86), "ФЕРМЕРСКИЙ", f_name, BONE)
    txt(d, (224, 158), "РЫНОК", f_name, BONE)

    d.line([px(95), px(276), px(392), px(276)], fill=(198, 160, 106, 125), width=max(1, px(0.2)))

    f_sub = font(SEGOE_SB, 16)
    track(d, (97, 298), "МЯСО С ФЕРМЫ · ЕКАТЕРИНБУРГ", f_sub, BRASS, 3.4)

    txt(d, (95, 496), "более 30 лет на рынке", font(GEORGIA_I, 22), MUTED)

    return img


# --------------------------------------------------------------- ОБОРОТ

def back():
    img = base()
    d = ImageDraw.Draw(img)

    f_label = font(SEGOE_SB, 13)
    f_phone = font(GEORGIA, 50)
    f_val = font(GEORGIA, 27)
    f_txt = font(SEGOE, 16)

    x = 95

    track(d, (x, 95), "ТЕЛЕФОН", f_label, BRASS, 4.4)
    txt(d, (x - 2, 118), PHONE, f_phone, BONE)

    track(d, (x, 240), "TELEGRAM", f_label, BRASS, 4.4)
    txt(d, (x - 2, 262), TELEGRAM, f_val, BONE)

    track(d, (x, 340), "АВИТО", f_label, BRASS, 4.4)
    txt(d, (x - 2, 362), AVITO_NAME, f_val, BONE)

    txt(d, (x - 2, 500), SITE, font(GEORGIA, 20), BRASS)

    d.line([px(588), px(95), px(588), px(543)],
           fill=(198, 160, 106, 75), width=max(1, px(0.2)))

    x2 = 626
    track(d, (x2, 95), "ГОРОД", f_label, BRASS, 4.4)
    txt(d, (x2 - 2, 117), CITY, font(GEORGIA, 22), BONE)

    track(d, (x2, 165), "ВРЕМЯ", f_label, BRASS, 4.4)
    txt(d, (x2 - 2, 187), HOURS, f_txt, MUTED)

    track(d, (x2, 235), "РОЗНИЦА И ОПТ", f_label, BRASS, 4.4)
    txt(d, (x2 - 2, 257), "опт — от 10 кг", f_txt, MUTED)

    logo_mark(d, 918, 442, 78, 34)

    return img


# ------------------------------------------------------------------ ВЫВОД

def save_all():
    f = front().convert("RGB").resize((W, H), Image.LANCZOS)
    b = back().convert("RGB").resize((W, H), Image.LANCZOS)

    f.save(os.path.join(OUT, "vizitka-lice.png"), dpi=(DPI, DPI), optimize=True)
    b.save(os.path.join(OUT, "vizitka-oborot.png"), dpi=(DPI, DPI), optimize=True)

    pdf_path = os.path.join(OUT, "vizitka-90x50-pechat.pdf")
    f.convert("CMYK").save(pdf_path, save_all=True,
                           append_images=[b.convert("CMYK")], resolution=DPI)

    try:
        from pypdf import PdfReader, PdfWriter
        from pypdf.generic import RectangleObject

        pt = 72 / 25.4
        reader = PdfReader(pdf_path)
        writer = PdfWriter()
        for page in reader.pages:
            writer.add_page(page)
            out = writer.pages[-1]
            out.mediabox = RectangleObject([0, 0, W_MM * pt, H_MM * pt])
            out.bleedbox = RectangleObject([0, 0, W_MM * pt, H_MM * pt])
            out.trimbox = RectangleObject([2 * pt, 2 * pt, (W_MM - 2) * pt, (H_MM - 2) * pt])
        with open(pdf_path, "wb") as fh:
            writer.write(fh)
        print("PDF ok: 2 pages, 94x54 mm, TrimBox 90x50 mm, CMYK")
    except Exception as exc:  # noqa: BLE001
        print("PDF boxes:", exc)

    # ---------- превью ----------
    pw, ph = 1680, 1060
    bg = Image.new("RGB", (pw, ph))
    bd = ImageDraw.Draw(bg)
    for y in range(ph):
        t = y / ph
        bd.line([(0, y), (pw, y)], fill=(int(33 - 14 * t), int(28 - 12 * t), int(25 - 11 * t)))

    SCALE = 0.60

    def place(card, pos, angle):
        small = card.resize((int(W * SCALE), int(H * SCALE)), Image.LANCZOS)
        rot = small.rotate(angle, expand=True, resample=Image.BICUBIC)
        alpha = rot.split()[3]
        shadow = Image.new("RGBA", rot.size, (0, 0, 0, 0))
        shadow.putalpha(alpha.filter(ImageFilter.GaussianBlur(18)).point(lambda v: int(v * 0.55)))
        bg.paste(shadow, (pos[0] + 12, pos[1] + 20), shadow)
        bg.paste(rot, pos, rot)

    place(b.convert("RGBA"), (150, 280), -5)
    place(f.convert("RGBA"), (830, 300), 4)

    cap = ImageDraw.Draw(bg)
    fc = ImageFont.truetype(SEGOE_SB, 20)
    caption = "90 x 50 ММ  ·  300 Г/М2  ·  МАТОВАЯ ЛАМИНАЦИЯ  ·  2 СТОРОНЫ"
    ws = [cap.textlength(ch, font=fc) for ch in caption]
    total = sum(ws) + 3.2 * (len(caption) - 1)
    cx = (pw - total) / 2
    for ch, w in zip(caption, ws):
        cap.text((cx, 900), ch, font=fc, fill=(198, 160, 106))
        cx += w + 3.2

    bg.save(os.path.join(OUT, "vizitka-prevyu.jpg"), quality=93, optimize=True)
    print("saved:", ", ".join(sorted(os.listdir(OUT))))


if __name__ == "__main__":
    save_all()
