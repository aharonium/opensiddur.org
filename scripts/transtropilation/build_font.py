"""Build TransTrop.ttf: Latin letters plus trōp mirrored for left-to-right text, at their Hebrew code points.

    pip install fonttools brotli skia-python skia-pathops
    python3 build_font.py LiberationSerif-Regular.ttf TransTrop.ttf

The trōp are drawn here as strokes. Their shapes, weight and distance from the letters follow the ones printed in
Jack Kessler's "English Leyning" (Kerem, 2014); see font-notes.md in the transtropilation skill. The ones that the
article doesn't use follow Jonathan Salzedo's LatinTrop in shape. Up to version 1.001 all came from LatinTrop.

Coordinates are in points of an 11.5 pt text, as in Kerem: x from the middle of the letter, y from the baseline.
"""
import math
import sys
import unicodedata as U
import pathops
import skia
from fontTools import subset
from fontTools.feaLib.builder import addOpenTypeFeaturesFromString
from fontTools.pens.cu2quPen import Cu2QuPen
from fontTools.pens.reverseContourPen import ReverseContourPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.ttLib import TTFont

BASE, OUT = sys.argv[1:3]
VERSION = '1.400'
UNIT = 2048 / 11.5
BACK = -450 / UNIT           # browsers shape the marks apart from the Latin letters and pass over the anchors: this alone puts them
                             # over the middle of an average vowel


def line(width, *points, cap=skia.Paint.kButt_Cap):
    """A stroke. Points are (x, y), or six numbers for a curve: two handles and an end."""
    return stroke(line_path(points), width, cap)


def line_path(points):
    p = skia.Path()
    p.moveTo(*points[0])
    for q in points[1:]:
        p.lineTo(*q) if len(q) == 2 else p.cubicTo(*q)
    return p


def stroke(p, width, cap=skia.Paint.kButt_Cap):
    q = skia.Path()
    skia.Paint(Style=skia.Paint.kStroke_Style, StrokeWidth=width, StrokeCap=cap, StrokeMiter=10).getFillPath(p, q, None, 40)
    return q


def ring(x, y, r, width):
    return stroke(skia.Path().addCircle(x, y, r), width)


def dot(x, y, r):
    return skia.Path().addCircle(x, y, r)


def shape(*points):
    p = skia.Path()
    p.addPoly([skia.Point(*q) for q in points], True)
    return p


def diamond(x, y, r):
    return shape((x, y + r), (x + r, y), (x, y - r), (x - r, y))


def flip(paths):
    return [q for p in paths for q in [skia.Path(p)] if q.transform(skia.Matrix().setScale(-1, 1)) or True]


def move(paths, dx, dy=0):
    out = []
    for p in paths:
        q = skia.Path(p)
        q.offset(dx, dy)
        out.append(q)
    return out


def nested(points, apart=2.0, pieces=6):
    """A curve with a shorter one inside it, the same distance away all along: for gershayim and merkha kefulah."""
    m = skia.PathMeasure(line_path(points), False)
    full = m.getLength()
    at = [m.getPosTan(full * (0.07 + 0.86 * i / pieces)) for i in range(pieces + 1)]
    (a, u), (b, v) = at[0], at[-1]
    side = math.copysign(1, u.x() * v.y() - u.y() * v.x())                              # the hollow side
    inner = [((p.x() - side * apart * t.y(), p.y() + side * apart * t.x()), (t.x(), t.y())) for p, t in at]
    curve = [inner[0][0]]
    for (p, t), (q, w) in zip(inner, inner[1:]):
        h = math.dist(p, q) / 3
        curve.append((p[0] + h * t[0], p[1] + h * t[1], q[0] - h * w[0], q[1] - h * w[1], *q))
    both = [line(1, *points), line(1, *curve)]
    left, right = min(p.getBounds().left() for p in both), max(p.getBounds().right() for p in both)
    return move(both, -(left + right) / 2)


# the four curved strokes
QADMA = [line(1, (2.28, 14.23), (2.28, 14.23, -0.42, 13.27, -1.26, 11.87), (-1.99, 10.66, -2.28, 9.25, -2.28, 9.25))]
GERESH_LINE = [(2.49, 9.65), (2.49, 9.65, 1.52, 12.34, 0.13, 13.19), (-1.08, 13.92, -2.49, 14.21, -2.49, 14.21)]
GERESH = [line(1, *GERESH_LINE)]
TIPHA = [line(1, (-2.28, -9), (-2.28, -9, 0.42, -8.03, 1.26, -6.64), (1.99, -5.42, 2.28, -4.02, 2.28, -4.02))]
MERKHA_LINE = [(-2.49, -4.2), (-2.49, -4.2, -1.52, -6.9, -0.13, -7.74), (1.08, -8.48, 2.49, -8.77, 2.49, -8.77)]
MERKHA = [line(1, *MERKHA_LINE)]
MAHPAKH = [line(0.75, (-2.84, -4.05), (2.84, -5.82), (-2.84, -7.7))]
# Mahpakh and pashta have forms of their own, so that they can be told from yetiv and qadma. The idea is from the marks in Abbe Lyons's
# "Beyond Vietnam" haftarah (2018): a narrow, open triangle, and an upright stem with a hook. They are as tall as yetiv and qadma.
# Qadma keeps the long curve, since it is the mirror image of its partner, azla (geresh).
SHORT_MAHPAKH = [line(0.9, (-1.36, -4.05), (1.36, -5.875), (-1.36, -7.7))]
HOOK_PASHTA = [line(1, (1.27, 14.21), (-0.33, 13.9, -1.02, 12.85, -1.02, 11.4), (-1.02, 10.6, -0.87, 9.92, -0.79, 9.21))]
# Qadma and azla, and merkha and tipḥa, wrap a phrase between two long curves. A geresh, merkha or tipḥa that is not in such a pair has a
# shorter shape: pashta in the mirror, and the same below the line. The character is the same for both shapes.
SINGLE = [(-1.27, 14.21), (0.33, 13.9, 1.02, 12.85, 1.02, 11.4), (1.02, 10.6, 0.87, 9.92, 0.79, 9.21)]
def below(side):
    return [line(1, *[tuple(side * v if k % 2 == 0 else 5.23 - v for k, v in enumerate(p)) for p in SINGLE])]
ALONE = {0x59C: ('geresh.alone', [line(1, *SINGLE)]), 0x5A5: ('merkha.alone', below(-1)), 0x596: ('tipeha.alone', below(1))}
TELISHA = [ring(-0.37, 12.35, 1.77, 1.023), line(1.075, (0.5, 11.1), (2.14, 8.5))]                     # gedolah
TRIPLE = [(-1.75, 10.31), (1.75, 10.31), (0, 13.4)]
Z = [(0.35, -4.79), (-1.96, -4.79), (-1.95, -3.98), (2.06, -4.01), (-0.3, -7.38), (2.09, -7.38), (2.03, -8.19), (-2.09, -8.19)]

MARKS = {
    0x591: [line(1.02, (2.25, -8.75), (2.25, -7.5, 1.24, -6.13, 0, -6.13), (-1.24, -6.13, -2.25, -7.5, -2.25, -8.75)),
            line(1.075, (0, -3.93), (0, -6.2))],                                                        # etnaḥta
    0x592: [dot(x, y, 0.91) for x, y in TRIPLE],                                                        # segol
    0x593: [line(0.8, (-0.9, 14.6), (0.9, 13.5), (-0.9, 12.4), (0.9, 11.3), (-0.9, 10.2), (0.9, 9.1))],  # shalshelet
    0x594: [dot(0, 14.48, 0.91), dot(0, 10.31, 0.91)],                                                  # zaqef qatan
    0x595: [dot(0.95, 13.59, 0.8), dot(0.95, 10.16, 0.8), line(0.62, (-1.35, 9.4), (-1.35, 14.35))],    # zaqef gadol
    0x596: TIPHA,
    0x597: [diamond(0, 11.0, 1.6)],                                                                     # revia
    0x59B: [line(0.9, (-2.01, -3.7), (-2.01, -3.7, -2.13, -5.76, -0.98, -6.76), (0.13, -7.72, 2.01, -7.76, 2.01, -7.76)),
            dot(0.7, -4.95, 0.75)],                                                                     # tevir
    0x599: HOOK_PASHTA, 0x5A8: QADMA,                                                                   # pashta, qadma
    0x59A: MAHPAKH, 0x5A4: SHORT_MAHPAKH,                                                                    # yetiv, mahpakh
    0x59C: GERESH,
    0x59E: nested(GERESH_LINE),                                                   # gershayim
    0x5AE: [line(1, (-3, 13.6), (-2.7, 9.6, -0.9, 10.1, 0, 11.7), (0.9, 13.3, 2.7, 13.8, 3, 9.8))],     # zarqa
    0x598: None,                                                                                        # the same
    0x59F: move(TELISHA, -1.95) + move(flip(TELISHA), 1.95),                                            # qarnei farah
    0x5A0: TELISHA,
    0x5A9: flip(TELISHA),                                                                               # telisha qetanah
    0x5A1: [line(1.02, (1.53, 13.22), (1.56, 12.53), (1.53, 11.43, 1.2, 10.85, 0.65, 10.46), (0.11, 10.06, -1.56, 10.31, -1.56, 10.31)),
            line(1.075, (-1.28, 13.25), (-1.28, 8.75))],                                                # pazer
    0x5A3: [line(0.9, (-1.9, -3.75), (-1.9, -7.48), (1.9, -7.48))],                                     # munaḥ
    0x5A5: MERKHA,
    0x5A6: nested(MERKHA_LINE),                                                   # merkha kefulah
    0x5A7: [shape(*Z)],                                                                                 # darga
    0x5AA: [line(1.02, (-2.25, -3.7), (-2.0, -5.2, -1.1, -6.3, 0, -6.3), (1.1, -6.3, 2.0, -5.2, 2.25, -3.7)),
            line(1.075, (0, -6.3), (0, -8.6))],                                                         # yeraḥ ben yomo
    0x5BD: [line(1.075, (0, -3.75), (0, -8.2))],                                                        # silluq
}
MARKS[0x598] = MARKS[0x5AE]
HEAD = 0.9                                                                                              # arrowheads
SPACING = {                                                                                             # and their widths
    0x5C0: ([line(0.95, (1.4, -0.9), (1.4, 7.6))], 2.8),                                                # paseq
    0x5C3: ([diamond(2.0, 6.5, 1.55), diamond(2.0, 0.75, 1.55)], 4.0),                                  # sof pasuq
    0x2197: ([line(HEAD, (0.8, 0.6), (5.6, 5.4)), line(HEAD, (2.0, 5.7), (5.9, 5.7), (5.9, 1.8))], 6.8),
    0x2198: ([line(HEAD, (0.8, 6.0), (5.6, 1.2)), line(HEAD, (2.0, 0.9), (5.9, 0.9), (5.9, 4.8))], 6.8),
}


def glyph(paths):
    """The union of the paths, as one TrueType glyph."""
    whole = pathops.Path()
    for p in paths:
        one = pathops.Path()
        pen = one.getPen()
        here = None
        for verb, pts in p:
            pts = [(q.x() * UNIT, q.y() * UNIT) for q in pts]
            if verb == skia.Path.kMove_Verb:
                if here:
                    pen.closePath()
                pen.moveTo(pts[0]); here = True
            elif verb == skia.Path.kLine_Verb:
                pen.lineTo(pts[1])
            elif verb == skia.Path.kQuad_Verb:
                pen.qCurveTo(*pts[1:])
            elif verb == skia.Path.kConic_Verb:                      # quarter circles: two quadratics each
                a, b, c = pts
                w = p_weight
                m1 = ((a[0] + w * b[0]) / (1 + w), (a[1] + w * b[1]) / (1 + w))
                m2 = ((c[0] + w * b[0]) / (1 + w), (c[1] + w * b[1]) / (1 + w))
                pen.qCurveTo(m1, ((m1[0] + m2[0]) / 2, (m1[1] + m2[1]) / 2))
                pen.qCurveTo(m2, c)
            elif verb == skia.Path.kCubic_Verb:
                pen.curveTo(*pts[1:])
            elif verb == skia.Path.kClose_Verb:
                pen.closePath(); here = None
        if here:
            pen.closePath()
        one.simplify(fix_winding=True)
        whole.addPath(one)
    whole.simplify(fix_winding=True)
    tt = TTGlyphPen(None)
    whole.draw(Cu2QuPen(tt, 1.0, reverse_direction=False))
    return tt.glyph()


p_weight = 2 ** 0.5 / 2                                                                                 # of a quarter circle

f = TTFont(BASE)
o = subset.Options()
o.layout_features = []; o.hinting = False; o.name_IDs = ['*']; o.notdef_outline = True; o.glyph_names = True
o.legacy_kern = True; o.drop_tables += ['GSUB', 'GPOS', 'GDEF']
s = subset.Subsetter(o)
s.populate(unicodes=[*range(0x20, 0x7f), *range(0xa0, 0x250), 0x259, *range(0x2b0, 0x370), *range(0x1e00, 0x1f00),
                     *range(0x2010, 0x2040), 0x20ac, 0x2122, 0x2191, 0x25cc])
s.subset(f)


def add(cp, name, gl, width):
    f.setGlyphOrder(f.getGlyphOrder() + [name])
    f['glyf'][name] = gl
    gl.recalcBounds(f['glyf'])
    f['hmtx'][name] = (width, gl.xMin)
    for t in f['cmap'].tables:
        if t.isUnicode():
            t.cmap[cp] = name


for cp, paths in MARKS.items():
    add(cp, f'trop_{cp:04X}', glyph(move(paths, BACK)), 0)
for cp, (paths, width) in SPACING.items():
    add(cp, f'uni{cp:04X}', glyph(paths), round(width * UNIT))

for name, paths in ALONE.values():
    f.setGlyphOrder(f.getGlyphOrder() + [name])
    f['glyf'][name] = gl = glyph(move(paths, BACK))
    gl.recalcBounds(f['glyf'])
    f['hmtx'][name] = (0, gl.xMin)

# Each mark is centred on the letter it follows, at the same height for all; only a very tall or deep letter pushes it away.
fea = ['languagesystem DFLT dflt;', 'languagesystem latn dflt;', 'languagesystem hebr dflt;']
fea += [f'markClass trop_{cp:04X} <anchor -450 0> @{"UP" if paths_y > 0 else "DOWN"};'
        for cp in MARKS for paths_y in [f['glyf'][f'trop_{cp:04X}'].yMin]]
fea += ['markClass geresh.alone <anchor -450 0> @UP;', 'markClass merkha.alone <anchor -450 0> @DOWN;', 'markClass tipeha.alone <anchor -450 0> @DOWN;']
fea.append('feature mark { lookup L {')
done = set()
for cp, g in f.getBestCmap().items():
    if g in done or (U.category(chr(cp))[0] not in 'LN' and cp != 0x25cc) or g.startswith('trop_'):
        continue
    gl = f['glyf'][g]
    if gl.numberOfContours == 0:
        continue
    done.add(g)
    c = (gl.xMin + gl.xMax) // 2
    fea.append(f'pos base {g} <anchor {c} {max(0, gl.yMax - 1480)}> mark @UP <anchor {c} {min(0, gl.yMin + 480)}> mark @DOWN;')
fea.append('} L; } mark;')

# The shapes for marks outside a pair, in two ways:
# ss01  whoever sets the text asks for them (on opensiddur.org, includes/trop.php of the plugin opensiddur-site)
# calt  the font finds them, looking up to 60 letters away: the mark before a geresh is not a qadma, the mark before a tipḥa is not a
#       merkha, the mark after a merkha is not a tipḥa. In December 2026 Chrome and LibreOffice shape the text after each mark on its own,
#       so that the font sees no other mark and the curve stays. That is why the rules look for another mark, not for the lack of a
#       partner: where they can't work, nothing is drawn wrongly.
marks = [f'trop_{cp:04X}' for cp in MARKS] + [n for n, _ in ALONE.values()] + ['uni05C3']
for name, partner in (('QADMA', 'trop_05A8'), ('MERKHA', 'trop_05A5'), ('TIPHA', 'trop_0596')):
    fea.append(f'@NOT_{name} = [' + ' '.join(g for g in marks if g != partner) + '];')
fea.append('@LETTER = [' + ' '.join(g for g in f.getGlyphOrder() if g not in marks and g != '.notdef') + '];')
fea.append('lookup ALONE { ' + ' '.join(f'sub trop_{cp:04X} by {n};' for cp, (n, _) in ALONE.items()) + ' } ALONE;')
fea.append('feature calt {')
fea += ['lookup G {'] + ['sub @NOT_QADMA ' + '@LETTER ' * n + "trop_059C' lookup ALONE;" for n in range(61)] + ['} G;']
fea += ['lookup T {'] + ['sub @NOT_MERKHA ' + '@LETTER ' * n + "trop_0596' lookup ALONE;" for n in range(61)] + ['} T;']
fea += ['lookup M {'] + ["sub trop_05A5' lookup ALONE " + '@LETTER ' * n + '@NOT_TIPHA;' for n in range(61)] + ['} M;']
fea.append('} calt;')
fea.append('feature ss01 { featureNames { name "Geresh, merkha and tipha outside a pair"; }; lookup ALONE; } ss01;')
addOpenTypeFeaturesFromString(f, '\n'.join(fea))

names = {
    0: 'Latin letters: digitized data copyright (c) 2010 Google Corporation; copyright (c) 2012 Red Hat, Inc. Cantillation marks: '
       'copyright (c) 2026 the Open Siddur Project.',
    1: 'TransTrop', 2: 'Regular', 3: VERSION + ';OpenSiddur;TransTrop-Regular', 4: 'TransTrop', 5: 'Version ' + VERSION, 6: 'TransTrop-Regular',
    10: 'Latin letters with mirrored Masoretic cantillation marks at their Hebrew Unicode code points, for cantillated text in left-to-right '
        'scripts. The marks are modeled on those in Jack Kessler\'s "English Leyning" (Kerem, 2014) and on LatinTrop by Jonathan Salzedo; '
        'letters from an SIL OFL serif font.',
    11: 'https://opensiddur.org',
    13: 'This Font Software is licensed under the SIL Open Font License, Version 1.1. This license is available with a FAQ at: https://openfontlicense.org',
    14: 'https://openfontlicense.org'}
f['name'].names = [n for n in f['name'].names if n.nameID > 255]                                    # keep the name of ss01
for i, v in names.items():
    f['name'].setName(v, i, 3, 1, 0x409)
f['OS/2'].achVendID = 'OSPJ'
f['head'].fontRevision = float(VERSION)
# tall enough that lines of trōp don't run into each other in a word processor
h, o2 = f['hhea'], f['OS/2']
h.ascent = o2.usWinAscent = o2.sTypoAscender = 3140
h.descent = o2.sTypoDescender = -1800
o2.usWinDescent = 1800
h.lineGap = o2.sTypoLineGap = 0
f.save(OUT)
print(len(f.getGlyphOrder()), 'glyphs;', len(MARKS), 'marks; version', VERSION)
