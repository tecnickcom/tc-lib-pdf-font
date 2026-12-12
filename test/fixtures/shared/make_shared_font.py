"""Build sharedtest.ttf, the TrueType test font with glyphs mapped from two codepoints.

Run with fontTools installed: python3 make_shared_font.py
The font has no cmap format 14 subtable. The glyphs are rectangles; only the glyph
indices, advances and cmap matter.
"""

import os

from fontTools.fontBuilder import FontBuilder
from fontTools.pens.ttGlyphPen import TTGlyphPen

GLYPHS = [
    # name, advance width
    (".notdef", 500),
    ("space", 250),
    ("bar", 300),
    ("dot", 320),
    ("H", 640),
    ("i", 280),
]

CMAP = {
    0x0020: "space",
    0x00A0: "space",
    0x007C: "bar",
    0x2223: "bar",
    0x00B7: "dot",
    0x2219: "dot",
    0x0048: "H",
    0x0069: "i",
}


def box(width):
    pen = TTGlyphPen(None)
    if width > 250:
        pen.moveTo((50, 0))
        pen.lineTo((50, 700))
        pen.lineTo((width - 50, 700))
        pen.lineTo((width - 50, 0))
        pen.closePath()
    return pen.glyph()


def main():
    names = [name for name, _ in GLYPHS]
    fb = FontBuilder(1000, isTTF=True)
    fb.setupGlyphOrder(names)
    fb.setupCharacterMap(CMAP)
    fb.setupGlyf({name: box(width) for name, width in GLYPHS})
    fb.setupHorizontalMetrics({name: (width, 50) for name, width in GLYPHS})
    fb.setupHorizontalHeader(ascent=800, descent=-200)
    fb.setupNameTable({"familyName": "Shared Test", "styleName": "Regular", "psName": "SharedTest-Regular"})
    fb.setupOS2(sTypoAscender=800, sTypoDescender=-200, usWinAscent=800, usWinDescent=200, fsType=0)
    fb.setupPost()
    fb.save(os.path.join(os.path.dirname(os.path.abspath(__file__)), "sharedtest.ttf"))


if __name__ == "__main__":
    main()
