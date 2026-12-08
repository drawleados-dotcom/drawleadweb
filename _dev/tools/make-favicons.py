"""Builds the site's favicons from the Drawlead mark.

    python _dev/tools/make-favicons.py

Source: _dev/design/favicon-source.jpg (the green mark on white).
Writes:
    favicon.ico                         16, 32 and 48 px; browsers ask for /favicon.ico on their own
    assets/favicon/icon-192.png         sharp tab icon on high-DPI screens, Android
    assets/favicon/apple-touch-icon.png 180 px, white tile (iOS shows transparency as black)

The white background is made transparent, and so are the white pencil details
inside the mark, as in assets/home10/logos/drawlead-mark.webp. Edges keep their
anti-aliasing: each pixel's opacity is worked out from how far it sits between
white and the brand green, and every pixel is painted that green.
"""
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "_dev" / "design" / "favicon-source.jpg"
GREEN = (53, 180, 113)  # #35B471, the mark's colour


def mark_rgba(path: Path) -> Image.Image:
    """The mark on a transparent background, cropped to its edges."""
    src = Image.open(path).convert("RGB")
    out = Image.new("RGBA", src.size)
    px, dst = src.load(), out.load()
    w, h = src.size
    for y in range(h):
        for x in range(w):
            r, g, b = px[x, y]
            # Red and blue sit far from white in the green, so they measure
            # coverage best: 0 on white, 1 on the full green.
            a = ((255 - r) / (255 - GREEN[0]) + (255 - b) / (255 - GREEN[2])) / 2
            a = max(0.0, min(1.0, a))
            # JPEG noise: speckle in the white background and inside the green
            if a < 0.04:
                a = 0.0
            elif a > 0.94:
                a = 1.0
            dst[x, y] = GREEN + (round(a * 255),)
    return out.crop(out.getchannel("A").getbbox())


def square(mark: Image.Image, size: int, pad: float = 0.0, bg=(0, 0, 0, 0)) -> Image.Image:
    """The mark centred on a size x size canvas, `pad` = margin as a share of the side."""
    inner = round(size * (1 - 2 * pad))
    scale = inner / max(mark.size)
    alpha = mark.getchannel("A").resize((max(1, round(mark.width * scale)), max(1, round(mark.height * scale))), Image.LANCZOS)
    m = Image.new("RGBA", alpha.size, GREEN + (255,))
    m.putalpha(alpha)  # one flat colour compresses far better than resized RGB
    canvas = Image.new("RGBA", (size, size), bg)
    canvas.alpha_composite(m, ((size - m.width) // 2, (size - m.height) // 2))
    return canvas


def main() -> None:
    mark = mark_rgba(SRC)
    out_dir = ROOT / "assets" / "favicon"
    out_dir.mkdir(parents=True, exist_ok=True)

    # Each ICO size is drawn on its own rather than shrunk from the next one up.
    ico = [square(mark, s) for s in (16, 32, 48)]
    ico[-1].save(ROOT / "favicon.ico", format="ICO", sizes=[(16, 16), (32, 32), (48, 48)], append_images=ico[:-1])

    square(mark, 192).save(out_dir / "icon-192.png", optimize=True)
    square(mark, 180, pad=0.12, bg=(255, 255, 255, 255)).convert("RGB").save(out_dir / "apple-touch-icon.png", optimize=True)


if __name__ == "__main__":
    main()
