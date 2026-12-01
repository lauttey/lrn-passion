"""
Make the fonts and logo the PDF receipts use (assets/pdf/). Run once, or again after changing a font:
    python3 tools/pdf_assets.py

- DM Sans Regular and Bold, and Lora SemiBold, as static TrueType files cut down to the characters a receipt needs.
  DM Sans has no peso sign, so one is built from its "P" with two bars.
- <font>.json: glyph id and width (per 1000 units) of every character, plus the font's vertical metrics,
  so includes/pdf.php can place text without reading the font file.
- logo.json: the Passion rose mark as PDF drawing commands.
Needs fontTools (pip install fonttools).
"""
import json
import os
import re
from fontTools.ttLib import TTFont
from fontTools.varLib import instancer
from fontTools import subset
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.ttLib.tables._g_l_y_f import GlyphComponent
from fontTools.svgLib.path import parse_path

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
FONTS = os.path.join(ROOT, "assets", "fonts")
OUT = os.path.join(ROOT, "assets", "pdf")

CHARS = list(range(0x20, 0x7F)) + list(range(0xA0, 0x100)) + [0x2013, 0x2014, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2026, 0x20B1, 0x2192]


def add_peso(font):
    """₱ = the P glyph plus two horizontal bars across its stem and bowl."""
    cmap = font.getBestCmap()
    if 0x20B1 in cmap:
        return
    glyf, hmtx = font["glyf"], font["hmtx"]
    p = cmap[ord("P")]
    pg = glyf[p]
    pg.recalcBounds(glyf)
    cap = pg.yMax
    stem = (pg.xMax - pg.xMin) * 0.17
    t = max(stem * 0.55, 34)
    x0, x1 = pg.xMin - stem * 0.9, pg.xMax + stem * 0.45
    pen = TTGlyphPen(glyf)
    for yc in (cap * 0.74, cap * 0.56):
        pen.moveTo((x0, yc - t / 2)); pen.lineTo((x1, yc - t / 2)); pen.lineTo((x1, yc + t / 2)); pen.lineTo((x0, yc + t / 2)); pen.closePath()
    bars = pen.glyph()
    glyf.glyphs["pesobars"] = bars
    font.glyphOrder.append("pesobars")
    peso = TTGlyphPen(glyf).glyph()
    peso.numberOfContours = -1
    peso.components = []
    for name in (p, "pesobars"):
        c = GlyphComponent()
        c.glyphName, c.x, c.y, c.flags = name, 0, 0, 0x4
        peso.components.append(c)
    glyf.glyphs["peso"] = peso
    font.glyphOrder.append("peso")
    font.setGlyphOrder(font.glyphOrder)
    hmtx.metrics["pesobars"] = (0, 0)
    hmtx.metrics["peso"] = hmtx.metrics[p]
    for t_ in font["cmap"].tables:
        if t_.isUnicode():
            t_.cmap[0x20B1] = "peso"


def make(src, wght, name):
    f = TTFont(os.path.join(FONTS, src))
    f.flavor = None
    axes = {"wght": wght}
    if "opsz" in [a.axisTag for a in f["fvar"].axes]:
        axes["opsz"] = 14
    f = instancer.instantiateVariableFont(f, axes)
    add_peso(f)
    path = os.path.join(OUT, name + ".ttf")
    f.save(path)
    opts = subset.Options()
    opts.layout_features = ["kern"]
    opts.name_IDs = ["*"]
    opts.notdef_outline = True
    opts.glyph_names = False
    s = subset.Subsetter(opts)
    f = TTFont(path)
    s.populate(unicodes=CHARS)
    s.subset(f)
    f.save(path)
    f = TTFont(path)
    upm = f["head"].unitsPerEm
    cmap = f.getBestCmap()
    order = f.getGlyphOrder()
    gid = {n: i for i, n in enumerate(order)}
    scale = 1000 / upm
    os2, hhea, head = f["OS/2"], f["hhea"], f["head"]
    metrics = {
        "name": f["name"].getDebugName(6) or name,
        "ascent": round(hhea.ascent * scale), "descent": round(hhea.descent * scale),
        "capHeight": round(getattr(os2, "sCapHeight", 700) * scale),
        "bbox": [round(v * scale) for v in (head.xMin, head.yMin, head.xMax, head.yMax)],
        "chars": {str(cp): [gid[g], round(f["hmtx"][g][0] * scale)] for cp, g in sorted(cmap.items())},
    }
    json.dump(metrics, open(os.path.join(OUT, name + ".json"), "w"), separators=(",", ":"))
    print(name, os.path.getsize(path), "bytes,", len(metrics["chars"]), "characters")


class PdfPen:
    """Collects path commands in PDF syntax (y flipped, scaled)."""
    def __init__(self, s):
        self.s, self.ops = s, []
    def _p(self, pt):
        return f"{pt[0] * self.s:.2f} {-pt[1] * self.s:.2f}"
    def moveTo(self, pt): self.ops.append(self._p(pt) + " m"); self.cur = pt
    def lineTo(self, pt): self.ops.append(self._p(pt) + " l"); self.cur = pt
    def curveTo(self, *pts):
        self.ops.append(" ".join(self._p(p) for p in pts) + " c"); self.cur = pts[-1]
    def qCurveTo(self, *pts):
        # quadratic to cubic
        p0, (c, e) = self.cur, pts[-2:]
        c1 = (p0[0] + 2 / 3 * (c[0] - p0[0]), p0[1] + 2 / 3 * (c[1] - p0[1]))
        c2 = (e[0] + 2 / 3 * (c[0] - e[0]), e[1] + 2 / 3 * (c[1] - e[1]))
        self.curveTo(c1, c2, e)
    def closePath(self): self.ops.append("h")
    def endPath(self): pass


def logo():
    """Rose mark from assets/images/logo-mark.svg, 64 units square, as PDF commands with the origin at its top left."""
    svg = open(os.path.join(ROOT, "assets", "images", "logo-mark.svg")).read()
    parts = []
    parts.append("0.118 0.039 0.071 rg 32 -32 m " + circle(32, 32, 32) + " f")
    for m in re.finditer(r'<path d="([^"]+)"([^>]*)/>', svg):
        d, attrs = m.group(1), m.group(2)
        w = re.search(r'stroke-width="([\d.]+)"', attrs)
        pen = PdfPen(1)
        parse_path(d, pen)
        fill = 'fill="#E4508A"' in attrs
        parts.append(f"0.894 0.314 0.541 RG 0.894 0.314 0.541 rg {float(w.group(1)) if w else 3} w 1 J 1 j " + " ".join(pen.ops) + (" B" if fill else " S"))
    json.dump({"size": 64, "ops": "\n".join(parts)}, open(os.path.join(OUT, "logo.json"), "w"))
    print("logo ok")


def circle(cx, cy, r):
    k = 0.5523 * r
    y = lambda v: f"{-v:.2f}"
    return (f"{cx + r} {y(cy)} m {cx + r} {y(cy + k)} {cx + k} {y(cy + r)} {cx} {y(cy + r)} c "
            f"{cx - k} {y(cy + r)} {cx - r} {y(cy + k)} {cx - r} {y(cy)} c "
            f"{cx - r} {y(cy - k)} {cx - k} {y(cy - r)} {cx} {y(cy - r)} c "
            f"{cx + k} {y(cy - r)} {cx + r} {y(cy - k)} {cx + r} {y(cy)} c")


if __name__ == "__main__":
    os.makedirs(OUT, exist_ok=True)
    make("DMSans-Variable.woff", 400, "dmsans-regular")
    make("DMSans-Variable.woff", 700, "dmsans-bold")
    make("Lora-Variable.woff", 600, "lora-semibold")
    logo()
