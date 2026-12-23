"""Chapter 3 of Lamentations, which Len set to a special melody.

He numbers its verses in sets of three ("1-3") and marks no cantillation, only an
arrow on the syllable where the melody turns: one arrow to a verse. The verses are
divided here by the words that open the second and third of each set, so that each
can stand beside its Hebrew.
"""
import re

UP = '\ue000'                                        # Len's upward arrow comes from a symbol font
OPENINGS = {
    2: 'Me––he has', 3: 'Surely on me', 5: 'He has besieged', 6: 'He has made me dwell', 8: 'And when I cry', 9: 'He has blocked',
    11: 'He has filled my path', 12: 'He has directed', 14: 'I am a derision', 15: 'He has filled me up', 17: 'He has bereft', 18: 'I said,',
    20: 'My soul remembers', 21: 'Here’s what', 23: 'They are new', 24: '“My portion', 26: 'It is good to wait', 27: 'It is good that a man',
    29: 'to put his lips', 30: 'Let him offer', 32: 'He wounds', 33: 'For He is loathe', 35: 'To deny', 36: 'to deprive', 38: 'From the mouth',
    39: 'Of what should', 41: 'Let us lift', 42: 'We transgressed', 44: 'You covered', 45: 'You have made us', 47: 'Panic', 48: 'My eyes run',
    50: 'Until the Lord', 51: 'My eyes are sore', 53: 'They dropped', 54: 'The waters', 56: 'You then heard', 57: 'You drew near',
    59: 'Adonai, you see', 60: 'You have seen all', 62: 'The talk', 63: 'Observe', 65: 'Give them', 66: 'Pursue'}


def divide(lines, plain):
    """Number every verse of chapter 3."""
    text = [''.join(c[0] for c in l) for l in lines]
    at = [(n, re.match(r'\s*(?:3:)?(\d+)-(\d+)\s', t)) for n, t in enumerate(text)]
    starts = {int(m[1]): (n, m) for n, m in at if m}
    if sorted(starts) != list(range(1, 67, 3)):
        raise ValueError('chapter 3 of Lamentations isn’t numbered in sets of three')
    for v in sorted(OPENINGS, reverse=True):
        first = starts[v - (v - 1) % 3][0]
        where = [(n, text[n].index(OPENINGS[v])) for n in range(first, first + 14) if n < len(text) and OPENINGS[v] in text[n]]
        if not where:
            raise ValueError(f'can’t find the opening of Lamentations 3:{v}')
        n, i = where[0]
        lines[n][i:i] = [[c, plain, []] for c in f' 3:{v} ']
        text[n] = ''.join(c[0] for c in lines[n])
    for v, (n, m) in starts.items():
        lines[n][:m.end()] = [[c, plain, []] for c in f'3:{v} ']
    for l in lines:
        for i, c in enumerate(l):
            if c[0] == '\uf0ad':
                c[0] = UP
        for i in reversed(range(len(l) - 1)):
            if l[i][0] in '↗↘' + UP and l[i + 1][0].isalpha():
                l.insert(i + 1, [' ', plain, []])
    return lines
