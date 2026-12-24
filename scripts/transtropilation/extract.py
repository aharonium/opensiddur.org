"""Read a Len Fellman transtropilation ODT.

Len drew every cantillation mark as a small vector shape anchored in the text.
This module turns each shape into its Hebrew Unicode accent and works out which
letter it sits on. Result: visual lines of [character, style, marks].
"""
import math
import re
import zipfile
import collections
from pathlib import Path
from lxml import etree
from fontTools.ttLib import TTFont

PARSER = etree.XMLParser(resolve_entities=False, no_network=True, huge_tree=True)
SHAPES = {'custom-shape', 'g', 'line', 'frame'}
PASEQ = 0x5C0
BELOW = {0x591, 0x596, 0x59B, 0x5A3, 0x5A4, 0x5A5, 0x5A6, 0x5A7, 0x5AA, 0x5BD}

# Shape signature -> accent. Pairs that share a shape (pashta/qadma, mahpakh/yetiv)
# get the first of the two here; convert.py picks the right one from the Hebrew.
CODE = {
    'arc.V~270': 0x596,                     # tipha
    'arc.V~-114': 0x596,
    'arc.HV~270': 0x5A5,                    # merkha
    'g(arc.HV~270 arc.HV~270)': 0x5A6,      # merkha kefulah
    'g(arc.V~270 arc.V~270)': 0x5A6,
    'g(L- L|)': 0x5A3,                      # munah
    'g(dot dot)': 0x594,                    # zaqef qatan
    'g(g(dot dot) L|)': 0x595,              # zaqef gadol
    'g(L| g(dot dot))': 0x595,
    'g(dot dot dot)': 0x592,                # segol
    'g(L/ L\\ L- dot dot dot)': 0x592,       # segol with an arrow beside it
    'arc.H~-54': 0x599,                     # pashta or qadma
    'arc~-54': 0x59C,                       # geresh
    'g(arc~-54 arc~-54)': 0x59E,            # gershayim
    'g(arc.H~-54 arc.H~-54)': 0x59E,
    'L|': 0x5BD,                            # silluq; at text height it is a paseq
    'g(arc~-178 L|)': 0x591,                # etnahta
    'g(arc.V~-178 L|)': 0x5AA,              # yerah ben yomo
    'g(arc.HV~270 arc.H~270 L|)': 0x5AA,
    'g(L\\ L/)': 0x5A4,                     # mahpakh or yetiv
    'g(L/ L\\)': 0x5A4,
    'g(L\\ L/ L\\ L/ L\\ L/)': 0x593,       # shalshelet
    'flowchart-decision': 0x597,            # revia
    'g(arc.HV~270 dot)': 0x59B,             # tevir
    'g(free free.H)': 0x5A7,                # darga
    'g(free free)': 0x5A7,
    'g(arc~-173 arc.V~-159)': 0x5AE,        # zarqa
    'free': 0x5A1,                          # pazer
    'g(dot L\\)': 0x5A0,                    # telisha gedolah
    'g(dot L/)': 0x5A9,                     # telisha qetanah
    'g(g(dot L/) g(dot L\\))': 0x59F,       # qarnei farah
}


def q(e):
    return etree.QName(e).localname if isinstance(e.tag, str) else ''


def attr(e, name):
    return next((v for k, v in e.attrib.items() if etree.QName(k).localname == name), None)


def inch(v):
    return float(v.replace('in', '')) if v.endswith('in') else float(v.replace('cm', '')) / 2.54


def geometry(e):
    return next((c for c in e if q(c) == 'enhanced-geometry'), None)


def angles(g):
    m = (attr(g, 'modifiers') or '').split()
    return (float(m[0]), float(m[1])) if len(m) > 1 else None


def signature(e):
    t = q(e)
    if t == 'g':
        return 'g(' + ' '.join(signature(c) for c in e if q(c) in SHAPES) + ')'
    if t == 'line':
        dx = inch(attr(e, 'x2')) - inch(attr(e, 'x1'))
        dy = inch(attr(e, 'y2')) - inch(attr(e, 'y1'))
        return 'L' + ('|' if abs(dx) < .012 else '-' if abs(dy) < .012 else '/' if dx * dy < 0 else '\\')
    g = geometry(e) if t == 'custom-shape' else None
    if g is None:
        return t
    kind = attr(g, 'type')
    if kind == 'ellipse':
        return 'dot'
    kind = {'non-primitive': 'free', 'mso-spt100': 'arc'}.get(kind, kind)
    flip = ('H' if attr(g, 'mirror-horizontal') else '') + ('V' if attr(g, 'mirror-vertical') else '')
    a = angles(g) if kind == 'arc' else None
    # -90 is the same start angle as 270; a few arcs were nudged by hand
    start = f'~{270 if abs(a[0] + 90) <= 3 else round(a[0])}' if a else ''
    return kind + ('.' + flip if flip else '') + start


def ink(e):
    """Horizontal part of an arc's box that is really drawn."""
    g = geometry(e)
    a = angles(g) if g is not None and attr(g, 'type') == 'mso-spt100' else None
    if not a:
        return 0, 1
    vb = [float(v) for v in attr(g, 'viewBox').split()]
    start, end = a
    while end < start:
        end += 360
    xs = [(10800 + 10800 * math.cos(math.radians(start + (end - start) * k / 40)) - vb[0]) / (vb[2] or 1) for k in range(41)]
    lo, hi = min(xs), max(xs)
    if lo < -.05 or hi > 1.05:
        return 0, 1
    return (1 - hi, 1 - lo) if attr(g, 'mirror-horizontal') else (lo, hi)


def box(e):
    """Centre x and mean y of a drawing, in inches."""
    xs, ys = [], []
    for d in e.iter():
        if q(d) == 'custom-shape' and attr(d, 'x'):
            x, w = inch(attr(d, 'x')), inch(attr(d, 'width'))
            lo, hi = ink(d)
            xs += [x + lo * w, x + hi * w]
            ys.append(inch(attr(d, 'y')))
        elif q(d) == 'line':
            xs += [inch(attr(d, 'x1')), inch(attr(d, 'x2'))]
            ys += [inch(attr(d, 'y1')), inch(attr(d, 'y2'))]
    return ((min(xs) + max(xs)) / 2, sum(ys) / len(ys)) if xs else (0, 0)


_font = TTFont(Path(__file__).resolve().parents[2] / 'fonts/TransTrop/TransTrop.woff')
_cmap, _hmtx = _font.getBestCmap(), _font['hmtx']   # same letter widths as Len's Times New Roman


def width(ch, st):
    size = st['size']
    if st['caps'] and ch.islower():
        ch, size = ch.upper(), size * .8
    return _hmtx[_cmap.get(ord(ch), 'space')][0] / 2048 * size / 72


def is_label(line):
    """A line in small capitals naming the speaker, as in the Song of Songs."""
    l = [c for c in line if c[0].isalpha()]
    return len(l) >= 6 and all(c[0].isupper() or c[0] == 'ς' for c in l) and all(c[1]['size'] < 11 for c in l)


def load(path):
    """Return (lines, frames, problems)."""
    z = zipfile.ZipFile(path)
    content = etree.fromstring(z.read('content.xml'), PARSER)
    styles = {}
    for root in (etree.fromstring(z.read('styles.xml'), PARSER), content):
        for s in root.iter():
            if q(s) == 'style':
                d = {'parent': attr(s, 'parent-style-name')}
                for c in s:
                    for k in ('color', 'font-size', 'font-weight', 'font-style', 'font-variant', 'text-underline-style', 'vertical-rel', 'horizontal-rel', 'line-height'):
                        if attr(c, k):
                            d[k] = attr(c, k)
                styles[attr(s, 'name')] = d

    def look(name, key):
        seen = set()
        while name in styles and name not in seen:
            seen.add(name)
            if key in styles[name]:
                return styles[name][key]
            name = styles[name]['parent']

    def style(name, para):
        size = look(name, 'font-size') or look(para, 'font-size') or '12pt'
        colour = (look(name, 'color') or look(para, 'color') or '#000000').lower()
        rgb = [int(colour[i:i + 2], 16) for i in (1, 3, 5)] if re.fullmatch('#[0-9a-f]{6}', colour) else [0, 0, 0]
        return dict(size=float(size[:-2]) if size.endswith('pt') else 12.0, italic=look(name, 'font-style') == 'italic',
                    bold=(look(name, 'font-weight') or look(para, 'font-weight')) == 'bold',
                    caps=look(name, 'font-variant') == 'small-caps',
                    under=(look(name, 'text-underline-style') or 'none') != 'none',
                    grey=max(rgb) - min(rgb) < 24 and 0x40 <= rgb[0] <= 0xC0)

    body = next(e for e in content.iter() if q(e) == 'text' and 'office' in e.tag)
    lines, pending, frames, problems = [], [], [], []
    for p in body.iter():
        if q(p) not in ('p', 'h') or any(q(a) in SHAPES for a in p.iterancestors()):
            continue
        para, cur, x, first = attr(p, 'style-name'), [], 0, len(lines)
        pct = look(para, 'line-height') or '150%'
        pitch = .192 * float(pct[:-1]) / 100 if pct.endswith('%') else .288

        def add(text, st):
            nonlocal cur, x
            for c in text or '':
                if c == '\n':
                    lines.append(cur)
                    cur, x = [], 0
                    continue
                w = width(c, st)
                cur.append(([c, st, []], x, x + w))
                x += w

        def walk(n, st):
            add((n.text or '').replace('\n', ' '), st)
            for c in n:
                t = q(c)
                if t in SHAPES:
                    if t == 'frame':
                        note = ''.join(c.itertext()).strip()
                        if note:
                            y = inch(attr(c, 'y') or '0in') + inch(attr(c, 'height') or attr(c, 'min-height') or '0.2in') / 2
                            row = first + int(max(0, y) / pitch) if look(attr(c, 'style-name'), 'vertical-rel') == 'paragraph' else len(lines)
                            frames.append((len(lines), note, row, inch(attr(c, 'x') or '0in')))
                    else:
                        s = signature(c)
                        if s in CODE:
                            sn = attr(c, 'style-name')
                            pending.append((len(lines), first, pitch, x, CODE[s], box(c), look(sn, 'vertical-rel'), look(sn, 'horizontal-rel')))
                        elif 'rectangle' not in s and 'frame' not in s:
                            problems.append(f'unknown shape {s} near “{"".join(k[0][0] for k in cur)[-30:]}”')
                elif t == 'line-break':
                    add('\n', st)
                elif t == 's':
                    add(' ' * int(attr(c, 'c') or 1), st)
                elif t == 'tab':
                    add('\t', st)
                elif t in ('note', 'annotation'):
                    frames.append((len(lines), ' '.join(''.join(c.itertext()).split()), len(lines), x))
                elif t != 'soft-page-break':
                    walk(c, style(attr(c, 'style-name'), para) if t == 'span' else st)
                add((c.tail or '').replace('\n', ' '), st)
        start = len(pending)
        walk(p, style(para, para))
        lines.append(cur)
        sizes = collections.Counter(c[0][1]['size'] for l in lines[first:] for c in l if c[0][0].isalpha())
        if pct.endswith('%'):                        # lines are as far apart as their type is large
            pitch *= (sizes.most_common(1)[0][0] if sizes else style(para, para)['size']) / 12
            pending[start:] = [(m[0], m[1], pitch, *m[3:]) for m in pending[start:]]

    labels = {i for i, l in enumerate(lines) if is_label([c for c, _, _ in l])}
    full = [i for i, l in enumerate(lines) if i not in labels and any(c[0].isalpha() for c, _, _ in l)]
    for li, first, pitch, ax, cp, (bx, y), vrel, hrel in pending:
        if y < -2:                                   # lost far down the page, over other words or none
            problems.append(('stray', cp, round(-y)))
            continue
        x = bx if hrel in ('paragraph', 'paragraph-content') else ax + bx
        target = li
        if vrel in ('paragraph', 'paragraph-content'):
            target = max(0, first + math.floor((y - (.1 if cp in BELOW else -.06)) / pitch))
        elif cp == 0x5BD and y > 0:
            cp = PASEQ                               # a bar at text height
        elif cp not in BELOW and y < -.1:            # anchored on one line, drawn on the next
            down = li + max(1, round((.06 - y) / pitch))
            target = next((i for i in full if i >= down), li)
        if target >= len(lines):
            target = li
        if target not in full and target not in labels and vrel in ('paragraph', 'paragraph-content'):       # an empty line
            target = next((i for i in full if i > target), li) if cp not in BELOW else next((i for i in reversed(full) if i < target), li)
        if target in labels:                         # nothing is sung on a speaker's name
            target = next((i for i in full if i > target), li) if cp not in BELOW else next((i for i in reversed(full) if i < target), li)
        best = None
        for c, l, r in lines[target]:
            if not c[0].isalpha():
                continue
            d = 0 if l <= x <= r else min(abs(x - l), abs(x - r))
            if cp in (0x5A5, 0x5A0) and x > r or cp in (0x596, 0x5A9) and x < l:
                d += .02                             # these lead into, or close, a word
            if best is None or d < best[0]:
                best = d, c
        if best is None:
            problems.append(f'accent U+{cp:04X} has no letter on its line')
        else:
            if not any(m[0] == cp and (c is best[1] or abs(m[1] - x) < .08) for c, _, _ in lines[target] for m in c[2]):   # else a second copy on top
                best[1][2].append((cp, x))
    out = []
    for l in lines:
        for c, _, _ in l:
            c[2] = [m[0] for m in sorted(c[2], key=lambda m: m[1])]
        out.append([c for c, _, _ in l])
    return out, frames, problems
