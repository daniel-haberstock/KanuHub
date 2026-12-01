"""
Generiert die PWA-Icons aus dem Kanuhub-Logo.
Quelle: kh-logo-source.png (= fahrtenbuch/assets/kanuhub-logo.png)
Hintergrund: #0d4d4a (CLUB_COLOR_PRIMARY)
"""
from PIL import Image
from pathlib import Path

HERE = Path(__file__).parent
SRC = HERE / "kh-logo-source.png"
BG = (255, 255, 255, 255)  # weisser Hintergrund fuer optimalen Kontrast mit dem Logo

def make_icon(size: int, out: Path, logo_ratio: float = 0.82):
    canvas = Image.new("RGBA", (size, size), BG)
    logo = Image.open(SRC).convert("RGBA")
    target = int(size * logo_ratio)
    w, h = logo.size
    scale = target / max(w, h)
    new = (max(1, round(w * scale)), max(1, round(h * scale)))
    logo = logo.resize(new, Image.LANCZOS)
    x = (size - new[0]) // 2
    y = (size - new[1]) // 2
    canvas.paste(logo, (x, y), logo)
    canvas.save(out, "PNG", optimize=True)
    print(f"wrote {out.name} ({size}x{size})")

if __name__ == "__main__":
    # logo_ratio 0.72 fuer 512px (maskable safe-zone), groesser fuer kleinere Sizes
    make_icon(192, HERE / "icon-192.png", logo_ratio=0.82)
    make_icon(512, HERE / "icon-512.png", logo_ratio=0.72)
    make_icon(64,  HERE.parent.parent.parent / "favicon.png", logo_ratio=0.92)
