"""Build glyphrun.ttf, the TrueType test font with glyphs reachable only by glyph index.

Run with fontTools installed: python3 make_glyphrun_font.py
The font has 2048 units per em. The glyphs a_b and c.alt have no cmap entry: a GSUB
ligature and a GSUB single substitution reach them. c.alt and c.swash have the same
advance, so hmtx holds 8 long metrics for 9 glyphs and c.swash takes the last advance.
The glyphs are rectangles; only the glyph indices, advances, cmap and GSUB matter.
"""

import os

from fontTools.fontBuilder import FontBuilder
from fontTools.pens.ttGlyphPen import TTGlyphPen

GLYPHS = [
    # name, advance width
    (".notdef", 1024),
    ("space", 512),
    ("a", 1100),
    ("b", 1150),
    ("c", 1000),
    ("acutecomb", 0),
    ("a_b", 2000),
    ("c.alt", 1300),
    ("c.swash", 1300),
]

CMAP = {
    0x0020: "space",
    0x0061: "a",
    0x0062: "b",
    0x0063: "c",
    0x0301: "acutecomb",
}

FEATURES = """
languagesystem DFLT dflt;
languagesystem latn dflt;
feature liga { sub a b by a_b; } liga;
feature salt { sub c by c.alt; } salt;
"""


def box(width):
    pen = TTGlyphPen(None)
    left, right = (100, width - 100) if width > 0 else (-400, -100)
    if width != 512:
        pen.moveTo((left, 0))
        pen.lineTo((left, 1400))
        pen.lineTo((right, 1400))
        pen.lineTo((right, 0))
        pen.closePath()
    return pen.glyph()


def main():
    names = [name for name, _ in GLYPHS]
    fb = FontBuilder(2048, isTTF=True)
    fb.setupGlyphOrder(names)
    fb.setupCharacterMap(CMAP)
    fb.setupGlyf({name: box(width) for name, width in GLYPHS})
    fb.setupHorizontalMetrics({name: (width, 100) for name, width in GLYPHS})
    fb.setupHorizontalHeader(ascent=1600, descent=-450)
    fb.setupNameTable({"familyName": "Glyph Run Test", "styleName": "Regular", "psName": "GlyphRunTest-Regular"})
    fb.setupOS2(sTypoAscender=1600, sTypoDescender=-450, usWinAscent=1600, usWinDescent=450, fsType=0)
    fb.setupPost()
    fb.addOpenTypeFeatures(FEATURES)
    fb.save(os.path.join(os.path.dirname(os.path.abspath(__file__)), "glyphrun.ttf"))


if __name__ == "__main__":
    main()
