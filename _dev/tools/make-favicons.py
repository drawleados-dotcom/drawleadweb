"""Builds the site's favicons from the Drawlead icon.

    python _dev/tools/make-favicons.py

Source: _dev/design/favicon-source.jpg, the green mark on a dark square.
Writes:
    favicon.ico                         16, 32 and 48 px; browsers ask for /favicon.ico on their own
    assets/favicon/icon-192.png         sharp tab icon on high-DPI screens, Android
    assets/favicon/apple-touch-icon.png 180 px, iPhone / iPad home screen

The mark keeps the source's size and position. Only the colours are cleaned
up: the source JPEG has noise and a slight dark vignette, so the mark is lifted
off it as a coverage mask (how far each pixel sits between the background and
the green) and redrawn in one flat green on one flat background. Edges keep
their anti-aliasing, and the small sizes come out crisp.

If the source changes, bump ?v= on the favicon links in templates/layout-start.php
so browsers drop the icon they cached.
"""
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "_dev" / "design" / "favicon-source.jpg"
GREEN = (43, 185, 115)  # #2BB973, the mark in the source
BG = (15, 15, 15)       # #0F0F0F, the square behind it


def coverage(path: Path) -> Image.Image:
    """How much of each source pixel is mark (0-255), on the source's own canvas."""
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

    return g.point(level)


def tile(mask: Image.Image, size: int) -> Image.Image:
    m = mask.resize((size, size), Image.LANCZOS)
    out = Image.new("RGB", (size, size), BG)
    out.paste(Image.new("RGB", (size, size), GREEN), (0, 0), m)
    return out


def main() -> None:
    mask = coverage(SRC)
    out_dir = ROOT / "assets" / "favicon"
    out_dir.mkdir(parents=True, exist_ok=True)

    # Each ICO size is drawn on its own rather than shrunk from the next one up.
    ico = [tile(mask, s) for s in (16, 32, 48)]
    ico[-1].save(ROOT / "favicon.ico", format="ICO", sizes=[(16, 16), (32, 32), (48, 48)], append_images=ico[:-1])

    tile(mask, 192).save(out_dir / "icon-192.png", optimize=True)
    tile(mask, 180).save(out_dir / "apple-touch-icon.png", optimize=True)


if __name__ == "__main__":
    main()
