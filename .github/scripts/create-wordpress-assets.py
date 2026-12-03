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
    # Supersample the square icon for crisp edges at both WordPress sizes.
    scale = 4
    canvas = size * scale
    image = Image.new("RGB", (canvas, canvas), (8, 20, 54))
    d = ImageDraw.Draw(image)

    def box(coords):
        return tuple(int(value * scale) for value in coords)

    d.rounded_rectangle(box((10, 10, size-10, size-10)), radius=int(size*.16*scale), fill=(17, 42, 91))
    # Main application panel and bright navigation rail.
    d.rounded_rectangle(box((20, 22, size-20, size-22)), radius=int(size*.105*scale), fill=(20, 48, 101), outline=(40, 132, 255), width=max(2, int(size*.012*scale)))
    d.rounded_rectangle(box((20, 22, size*.39, size-22)), radius=int(size*.09*scale), fill=(8, 91, 226))
    d.rectangle(box((size*.31, 22, size*.39, size-22)), fill=(8, 91, 226))

    # Three simple navigation symbols.
    white = (248, 251, 255)
    cyan = (23, 213, 239)
    d.rounded_rectangle(box((size*.105, size*.22, size*.17, size*.28)), radius=int(size*.012*scale), fill=white)
    d.polygon([box((size*.09, size*.23))[0:2], box((size*.137, size*.175))[0:2], box((size*.185, size*.23))[0:2]], fill=white)
    d.rounded_rectangle(box((size*.105, size*.455, size*.18, size*.53)), radius=int(size*.018*scale), fill=white)
    d.rectangle(box((size*.13, size*.43, size*.155, size*.55)), fill=white)
    d.ellipse(box((size*.12, size*.70, size*.17, size*.75)), outline=white, width=max(2, int(size*.012*scale)))
    for y in (size*.25, size*.49, size*.73):
        d.ellipse(box((size*.22, y, size*.255, y+size*.035)), fill=cyan)

    # Menu rows on the content side.
    for y, width in ((.20, .43), (.68, .39), (.80, .35)):
        d.rounded_rectangle(box((size*.47, size*y, size*(.47+width), size*(y+.095))), radius=int(size*.025*scale), fill=(46, 76, 132))
        d.rounded_rectangle(box((size*.51, size*(y+.035), size*(.51+width*.55), size*(y+.06))), radius=int(size*.012*scale), fill=(220, 232, 255))

    # Dashed drop target.
    x1, y1, x2, y2 = box((size*.45, size*.39, size*.91, size*.63))
    dash = max(2, int(size*.025*scale))
    for x in range(x1+dash, x2-dash, dash*2):
        d.rounded_rectangle((x, y1, min(x+dash, x2), y1+dash), radius=dash//2, fill=(112, 159, 221))
        d.rounded_rectangle((x, y2-dash, min(x+dash, x2), y2), radius=dash//2, fill=(112, 159, 221))
    for y in range(y1+dash, y2-dash, dash*2):
        d.rounded_rectangle((x1, y, x1+dash, min(y+dash, y2)), radius=dash//2, fill=(112, 159, 221))
        d.rounded_rectangle((x2-dash, y, x2, min(y+dash, y2)), radius=dash//2, fill=(112, 159, 221))

    # Highlighted draggable menu item.
    d.rounded_rectangle(box((size*.49, size*.455, size*.89, size*.585)), radius=int(size*.035*scale), fill=(255, 183, 15))
    d.rounded_rectangle(box((size*.55, size*.505, size*.79, size*.535)), radius=int(size*.015*scale), fill=(255, 247, 218))

    # White pointer and motion cue.
    pointer = [box((size*.82, size*.56)), box((size*.91, size*.66)), box((size*.875, size*.665)), box((size*.90, size*.73)), box((size*.875, size*.74)), box((size*.85, size*.68)), box((size*.825, size*.71))]
    d.polygon(pointer, fill=white, outline=(9, 24, 58))
    d.line([box((size*.82, size*.30)), box((size*.85, size*.36)), box((size*.83, size*.40))], fill=white, width=max(3, int(size*.018*scale)), joint="curve")
    d.polygon([box((size*.83, size*.40)), box((size*.80, size*.36)), box((size*.86, size*.36))], fill=white)

    return image.resize((size, size), Image.Resampling.LANCZOS)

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
