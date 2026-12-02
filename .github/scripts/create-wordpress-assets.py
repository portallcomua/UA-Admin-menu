#!/usr/bin/env python3
"""Create original WordPress.org icon and banner artwork for UA Admin Menu."""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

OUT = Path("wordpress.org-assets")
OUT.mkdir(parents=True, exist_ok=True)

NAVY = (20, 35, 56)
BLUE = (42, 105, 170)
CYAN = (75, 190, 210)
WHITE = (248, 251, 255)
MUTED = (184, 204, 225)
ORANGE = (245, 160, 70)


def font(size, bold=False):
    candidates = [
        "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf" if bold else "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
        "/usr/share/fonts/truetype/liberation2/LiberationSans-Bold.ttf" if bold else "/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf",
    ]
    for item in candidates:
        if Path(item).exists():
            return ImageFont.truetype(item, size)
    return ImageFont.load_default()


def draw_icon(size):
    image = Image.new("RGB", (size, size), NAVY)
    d = ImageDraw.Draw(image)
    pad = int(size * .13)
    radius = int(size * .16)
    d.rounded_rectangle((pad, pad, size-pad, size-pad), radius=radius, fill=BLUE)
    left = int(size * .29)
    top = int(size * .27)
    row_h = int(size * .105)
    gap = int(size * .075)
    for i, width in enumerate((.47, .38, .43)):
        y = top + i * (row_h + gap)
        d.rounded_rectangle((left, y, left + int(size*width), y + row_h), radius=int(size*.035), fill=WHITE)
        d.rounded_rectangle((left + int(size*.055), y + int(row_h*.30), left + int(size*.10), y + int(row_h*.70)), radius=int(size*.015), fill=CYAN)
    d.rounded_rectangle((int(size*.64), int(size*.64), int(size*.78), int(size*.78)), radius=int(size*.04), fill=ORANGE)
    return image


def draw_banner(width, height):
    image = Image.new("RGB", (width, height), NAVY)
    d = ImageDraw.Draw(image)
    # Subtle geometric panels.
    d.rounded_rectangle((int(width*.67), -int(height*.35), int(width*1.08), int(height*1.35)), radius=int(height*.22), fill=(26, 49, 75))
    d.rounded_rectangle((int(width*.73), int(height*.13), int(width*.96), int(height*.87)), radius=int(height*.08), fill=BLUE)
    scale = width / 1544
    x = int(width*.785)
    y = int(height*.25)
    for i, w in enumerate((.13, .105, .12, .09)):
        yy = y + i * int(height*.14)
        d.rounded_rectangle((x, yy, x+int(width*w), yy+int(height*.075)), radius=int(height*.025), fill=WHITE if i != 2 else CYAN)
    d.rounded_rectangle((x+int(width*.17), y+int(height*.32), x+int(width*.205), y+int(height*.40)), radius=int(height*.02), fill=ORANGE)
    title_font = font(max(22, int(height*.19)), True)
    subtitle_font = font(max(13, int(height*.065)))
    d.text((int(width*.075), int(height*.27)), "UA Admin Menu", font=title_font, fill=WHITE)
    d.text((int(width*.078), int(height*.55)), "Organize your WordPress dashboard", font=subtitle_font, fill=MUTED)
    d.rounded_rectangle((int(width*.078), int(height*.72), int(width*.37), int(height*.735)), radius=int(height*.01), fill=CYAN)
    return image


draw_icon(128).save(OUT / "icon-128x128.png", optimize=True)
draw_icon(256).save(OUT / "icon-256x256.png", optimize=True)
draw_banner(772, 250).save(OUT / "banner-772x250.png", optimize=True)
draw_banner(1544, 500).save(OUT / "banner-1544x500.png", optimize=True)
print("Created WordPress.org icon and banner PNGs.")
