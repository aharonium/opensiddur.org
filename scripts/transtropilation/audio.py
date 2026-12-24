"""Recordings of a parashah or haftarah: which verses each covers, in which language.

A recording has a row of its own above the verse where it starts, with the
citation over the player. One that covers the whole reading is therefore the
first row of the table (Aharon, 24 December 2026).
"""
import re
import urllib.parse
import mam

HEBREW = {'Genesis': 'בראשית', 'Exodus': 'שמות', 'Leviticus': 'ויקרא', 'Numbers': 'במדבר', 'Deuteronomy': 'דברים', 'Joshua': 'יהושע',
          'Judges': 'שופטים', '1 Samuel': 'שמואל א׳', '2 Samuel': 'שמואל ב׳', '1 Kings': 'מלכים א׳', '2 Kings': 'מלכים ב׳',
          'Isaiah': 'ישעיהו', 'Jeremiah': 'ירמיהו', 'Ezekiel': 'יחזקאל', 'Hosea': 'הושע', 'Hoshea': 'הושע', 'Amos': 'עמוס',
          'Mikhah': 'מיכה', 'Ḥabaquq': 'חבקוק', 'Zekharyah': 'זכריה', 'Malakhi': 'מלאכי'}
# As typed in some file names: the spelling used in the titles
SPELLING = {'Habaquq': 'Ḥabaquq', 'Zekhariah': 'Zekharyah', 'II Kings': '2 Kings'}
BOOK = '|'.join(sorted([*HEBREW, *SPELLING], key=len, reverse=True))


def verses(text):
    """'Exodus 26v1-30' or 'Exodus 26:1-30' -> ('Exodus', (26, 1), (26, 30)), or None."""
    m = re.search(rf'({BOOK}) (?:ch\. )?(\d+)(?:(?:[v:]|, )(\d+)(?:\s*(?:-|–|to)\s*(?:(\d+)(?:[v:]|, ))?(\d+))?)?', text)
    if not m or not m[3]:
        return None
    c, v = int(m[2]), int(m[3])
    more = re.match(r'(?: and \d+v\d+)?-(\d+)', text[m.end():])            # "3:16-4:1-4", "3v16-22 and 4v1-4"
    also = re.match(r' and (\d+)v\d+-(\d+)', text[m.end():])
    end = (int(also[1]), int(also[2])) if also else (int(m[4] or c), int(more[1] if more else m[5] or v))
    return SPELLING.get(m[1], m[1]), (c, v), end


def cite(book, start, end):
    """The citation in English and in Hebrew."""
    n = lambda x: mam.numeral(x)
    same = start[0] == end[0]
    english = f'{book} {start[0]}:{start[1]}' + ('' if start == end else f'-{end[1]}' if same else f'-{end[0]}:{end[1]}')
    hebrew = f'{HEBREW[book]} {n(start[0])}:{n(start[1])}' + ('' if start == end else f'-{n(end[1])}' if same else f'-{n(end[0])}:{n(end[1])}')
    return english, hebrew


def find(text, order):
    """[(verse, english citation, hebrew citation, {'Hebrew': url, 'English': url})], and what to check.

    order: the verses of the reading, as '26:1'. Returns None if some recording can't be placed."""
    known, found, check, extra = [tuple(map(int, k.split(':'))) for k in order], {}, [], {}
    fits = lambda r: r and r[1] in known and r[2] in known and known.index(r[1]) <= known.index(r[2])
    for m in re.finditer(r'([^\n]*)\n?\s*(https?://[^\s"<]+\.mp3)', text.replace('\r', '')):
        label, name = re.sub('<[^>]*>', '', m[1]).strip(), urllib.parse.unquote(m[2]).split('/')[-1]
        a, b = verses(label), verses(name)
        if a and b and a != b:
            check.append(f'the label says {cite(*a)[0]}, the file name {cite(*b)[0]}')
        r = next((x for x in (a, b) if fits(x)), None)
        if not r:
            return None, check + [f'can’t place “{name}”']
        words = label + ' ' + name
        language = 'Hebrew' if 'Hebrew' in words and 'English' not in words else 'English'
        if re.search(r'\(English\)', words) or not re.search('Hebrew|English', words):
            language = 'English'
        if language in found.get(r, {}):
            return None, check + [f'two recordings of {cite(*r)[0]}']
        found.setdefault(r, {})[language] = m[2]
        jump = re.search(r'\d, (\d+)v(\d+)-(\d+)\)', name)            # "Isaiah 27v6-28v13, 29v22-23"
        title = re.search(r'\((?!Hebrew|English)[^)]*\)', label)       # "(Shirat ha-Yam :: the Song of the Sea)"
        if jump:
            c, v, w = map(int, jump.groups())
            extra[r] = f', {c}:{v}-{w}', f', {mam.numeral(c)}:{mam.numeral(v)}-{mam.numeral(w)}'
        elif title:
            extra[r] = ' ' + title[0], ''
    return [(f'{r[1][0]}:{r[1][1]}', *(a + b for a, b in zip(cite(*r), extra.get(r, ('', '')))), urls) for r, urls in sorted(found.items(), key=lambda x: known.index(x[0][1]))], check
