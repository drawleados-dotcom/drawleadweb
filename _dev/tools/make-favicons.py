"""Builds the site's favicons from the Drawlead icon.

    python _dev/tools/make-favicons.py

Source: _dev/design/favicon-source.jpg, the green mark on a dark square.
Writes:
    favicon.ico                         16, 32 and 48 px; browsers ask for /favicon.ico on their own
    assets/favicon/icon-192.png         sharp tab icon on high-DPI screens, Android
    assets/favicon/apple-touch-icon.png 180 px, iPhone / iPad home screen, on white
                                        (iOS shows a transparent icon on black)

Only the mark is kept: the dark square is dropped, and so are the dark pencil
details and gaps inside the mark, which become see-through. The mark is lifted
off the source as a coverage mask (how far each pixel sits between the
background and the green, which also drops the JPEG noise), trimmed to its
edges, and redrawn in one flat green. Edges keep their anti-aliasing.

If the source changes, bump ?v= on the favicon links in templates/layout-start.php
so browsers drop the icon they cached.
"""
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "_dev" / "design" / "favicon-source.jpg"
GREEN = (43, 185, 115)  # #2BB973, the mark in the source
BG = (15, 15, 15)       # #0F0F0F, the square behind it in the source (dropped)


def coverage(path: Path) -> Image.Image:
    """How much of each source pixel is mark (0-255), trimmed to the mark's edges."""
    src = Image.open(path).convert("RGB")
    g = src.getchannel("G")  # green is where the mark and background differ most
    lo, hi = BG[1], GREEN[1]

    def level(v: int) -> int:
        a = (v - lo) / (hi - lo)
        if a < 0.06:    # noise and vignette in the background
            return 0
        if a > 0.94:    # noise inside the green
            return 255
        return round(a * 255)

    mask = g.point(level)
    return mask.crop(mask.getbbox())


def icon(mask: Image.Image, size: int, pad: float = 0.0, bg=None) -> Image.Image:
    """The mark centred on a size x size square, `pad` = margin as a share of the side.
    Transparent around the mark unless `bg` is given."""
    inner = round(size * (1 - 2 * pad))
    scale = inner / max(mask.size)
    m = mask.resize((max(1, round(mask.width * scale)), max(1, round(mask.height * scale))), Image.LANCZOS)
    alpha = Image.new("L", (size, size), 0)
    alpha.paste(m, ((size - m.width) // 2, (size - m.height) // 2))
    out = Image.new("RGBA", (size, size), GREEN + (255,))
    out.putalpha(alpha)
    if bg is None:
        return out
    tile = Image.new("RGBA", (size, size), bg + (255,))
    tile.alpha_composite(out)
    return tile.convert("RGB")


def main() -> None:
    mask = coverage(SRC)
    out_dir = ROOT / "assets" / "favicon"
    out_dir.mkdir(parents=True, exist_ok=True)

    # Each ICO size is drawn on its own rather than shrunk from the next one up.
    ico = [icon(mask, s) for s in (16, 32, 48)]
    ico[-1].save(ROOT / "favicon.ico", format="ICO", sizes=[(16, 16), (32, 32), (48, 48)], append_images=ico[:-1])

    icon(mask, 192).save(out_dir / "icon-192.png", optimize=True)
    icon(mask, 180, pad=0.12, bg=(255, 255, 255)).save(out_dir / "apple-touch-icon.png", optimize=True)


if __name__ == "__main__":
    main()
