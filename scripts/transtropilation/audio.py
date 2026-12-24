"""Recordings of a parashah or haftarah: which verses each covers, in which language.

A recording has a row of its own above the verse where it starts. One of a few
verses has its citation over the link; one of the whole reading has none, since its
place at the top of the table says so. A column without a recording stays empty.
Where Hebrew and English are recorded separately, a further recording that mixes
the two stays in the Recordings section (Aharon, 24 December 2026).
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


def words_of(*parts):
    return ' '.join(parts)


def find(text, order):
    """Where each recording goes: (rows, what stays in the section, what to check).

    order: the verses of the reading, as '26:1'.
    A row: (verse, english citation, hebrew citation, {'Hebrew': url, 'English': url}); no citations if it is the whole reading."""
    known, found, check, extra, whole = [tuple(map(int, k.rstrip('*').split(':'))) for k in order], {}, [], {}, set()
    fits = lambda r: r and r[1] in known and r[2] in known and known.index(r[1]) <= known.index(r[2])
    items = []
    for m in re.finditer(r'([^\n]*)\n?\s*(https?://[^\s"<]+\.mp3)', text.replace('\r', '')):
        label, name = re.sub('<[^>]*>', '', m[1]).strip(), urllib.parse.unquote(m[2]).split('/')[-1]
        words = label + ' ' + name
        both = 'Hebrew' in words and 'English' in words and not re.search(r'\((?:Hebrew|English)\)', words)
        items.append((m, label, name, 'both' if both else 'Hebrew' if re.search(r'\(Hebrew\)', words) else 'English'))
    apart = {'Hebrew', 'English'} <= {x[3] for x in items}
    stay = re.findall(r'^\s*(Please visit [^\n]*)', text, re.M) if any('melod' in x[2] for x in items) else []
    stay += [x[0][0].strip() for x in items if apart and x[3] == 'both']
    for m, label, name, language in items:
        a, b = verses(label), verses(name)
        if a and b and a != b:
            check.append(f'the label says {cite(*a)[0]}, the file name {cite(*b)[0]}')
        if apart and language == 'both':
            continue
        if not a and not b and re.search('melod', words_of(label, name), re.I):
            stay.append(m[0].strip())                                  # a melody, not a passage
            continue
        r, language = next((x for x in (a, b) if fits(x)), None), language.replace('both', 'English')
        if not r:
            return [], [text], check + [f'can’t place “{name}”']
        if language in found.get(r, {}):
            return [], [text], check + [f'two recordings of {cite(*r)[0]}']
        found.setdefault(r, {})[language] = m[2]
        jump = re.search(r'\d, (\d+)v(\d+)-(\d+)\)', name)            # "Isaiah 27v6-28v13, 29v22-23"
        title = re.search(r'\((?!Hebrew|English)[^)]*\)', label)       # "(Shirat ha-Yam :: the Song of the Sea)"
        end = r[2]
        if jump:
            c, v, w = map(int, jump.groups())
            end = c, w
            extra[r] = f', {c}:{v}-{w}', f', {mam.numeral(c)}:{mam.numeral(v)}-{mam.numeral(w)}'
        elif title:
            extra[r] = ' ' + title[0], ''
        if (r[1], end) == (known[0], known[-1]):
            whole.add(r)
    rows = []
    for r, urls in sorted(found.items(), key=lambda x: known.index(x[0][1])):
        cited = ('', '') if r in whole else tuple(x + y for x, y in zip(cite(*r), extra.get(r, ('', ''))))
        rows.append((f'{r[1][0]}:{r[1][1]}', *cited, urls))
    return rows, stay, check
