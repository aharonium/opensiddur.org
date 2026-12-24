"""Hebrew text and paragraph breaks from Miqra al pi ha-Mesorah.

Used for haftarot, megillot and festival readings. The data is Ben Denckla's
parsed copy of the Hebrew Wikisource edition, CC BY-SA 4.0:
https://github.com/bdenckla/MAM-basics/tree/main/MAM-parsed
"""
import json
import re
import urllib.parse
import urllib.request
import rows as templates

COMMIT = '1f8dce91c8e32b4355a96a068b20c1e325582be9'          # the version these posts were made from
URL = f'https://raw.githubusercontent.com/bdenckla/MAM-basics/{COMMIT}/MAM-parsed/plus/'

BOOKS = {'Genesis': 'A1-Genesis', 'Exodus': 'A2-Exodus', 'Leviticus': 'A3-Levit', 'Numbers': 'A4-Numbers', 'Deuteronomy': 'A5-Deuter',
         'Joshua': 'B1-Joshua', 'Judges': 'B2-Judges', '1 Samuel': 'BA-Samuel/שמ"א', '2 Samuel': 'BA-Samuel/שמ"ב',
         '1 Kings': 'BC-Kings/מל"א', '2 Kings': 'BC-Kings/מל"ב', 'Isaiah': 'C1-Isaiah', 'Jeremiah': 'C2-Jeremiah', 'Ezekiel': 'C3-Ezekiel',
         'Song of Songs': 'E1-Song of Songs', 'Ruth': 'E2-Ruth', 'Lamentations': 'E3-Lamentations', 'Ecclesiastes': 'E4-Ecclesiastes', 'Esther': 'E5-Esther',
         **{en: 'CA-The-12-Minor-Prophets/' + he for en, he in
            {'Hosea': 'הושע', 'Joel': 'יואל', 'Amos': 'עמוס', 'Obadiah': 'עבדיה', 'Jonah': 'יונה', 'Micah': 'מיכה',
             'Habakkuk': 'חבקוק', 'Zechariah': 'זכריה', 'Malachi': 'מלאכי'}.items()}}
WHOLE = {24467: 'Song of Songs', 31527: 'Ruth', 20739: 'Lamentations', 21753: 'Ecclesiastes', 23716: 'Esther', 27471: 'Jonah'}

REPEAT = {'Lamentations': '5:21', 'Ecclesiastes': '12:13', 30377: '66:23', 30403: '3:23'}                               # sung again after the last verse

BREAKS = {'פפ', 'פפפ', 'סס', 'ססס'}
SPACE = BREAKS | {'מ:ששש', 'ר3', 'ר4', '__'}
KAFUL = 'כפול'                                              # both cantillations together
SILENT = {'מ:ספר חדש', 'מ:אין פרשה בתחילת פרק', 'מ:רווח בתרי עשר בפסוק הראשון', 'מ:אין רווח של פרשה בתחילת פרשת השבוע', 'ש'}


def commandments(book, chapter, first, last, cache, which):
    """The Ten Commandments in one cantillation, as one string: which is 'א' for the lower, 'ב' for the upper."""
    global KAFUL
    KAFUL = which
    try:
        return ' '.join(text(load(book, cache)[str(chapter)][str(v)][2]) for v in range(first, last + 1))
    finally:
        KAFUL = 'כפול'


def text(x):
    """Running text of a node. An unknown template is an error, never a guess."""
    if isinstance(x, str):
        return ' ' if x == '__' else x
    if isinstance(x, list):
        return ''.join(map(text, x))
    name, p = x['tmpl_name'], x.get('tmpl_params', {})
    if name in ('נוסח', 'מ:הערה-2', 'מ:קו״כ-אם-2', 'מ:סילוק לפני געיה'):
        return text(p['1'])
    if name == 'מ:אות-מיוחדת-במילה':
        return text(p['2'])
    if name == 'מ:קמץ':
        return text(p['ד'])
    if name == 'מ:כפול':                                        # two cantillations, combined
        return text(p[KAFUL])
    if name in ('כו״ק', 'קו״כ', 'מ:כו״ק מיוחד'):              # [ketiv] qere, as in the parashah posts
        return f"[{text(p['1'])}] {text(p['2'])}"
    if name == 'קרי ולא כתיב':
        return text(p['2'])
    if name == 'כתיב ולא קרי':
        return f"[{text(p['2'])}]"
    if name in ('מ:לגרמיה-2', 'מ:פסק'):
        return ' ׀ '
    if name == 'מ:נו״ן הפוכה':
        return text(p['1']) + ' '
    if name in SPACE:
        return ' '
    if name in SILENT:
        return ''
    raise ValueError(f'the Hebrew has a template that mam.py doesn’t know: {name}')


def starts_paragraph(x):
    if isinstance(x, list):
        return any(map(starts_paragraph, x))
    if isinstance(x, dict):
        return x['tmpl_name'] in BREAKS or x['tmpl_name'] == 'נוסח' and starts_paragraph(x['tmpl_params']['1'])
    return False


def numeral(n):
    out = ''
    for v, l in ((400, 'ת'), (300, 'ש'), (200, 'ר'), (100, 'ק'), (90, 'צ'), (80, 'פ'), (70, 'ע'), (60, 'ס'), (50, 'נ'), (40, 'מ'), (30, 'ל'), (20, 'כ')):
        while n >= v:
            out, n = out + l, n - v
    return out + ({15: 'טו', 16: 'טז'}.get(n) or ('י' if n >= 10 else '') + ' אבגדהוזחט'[n % 10].strip())


def load(book, cache):
    file, _, part = BOOKS[book].partition('/')
    path = cache / f'mam-{file}.json'
    if not path.exists():
        with urllib.request.urlopen(URL + urllib.parse.quote(file + '.json'), timeout=120) as r:
            path.write_bytes(r.read())
    return next(b['chapters'] for b in json.loads(path.read_text(encoding='utf-8'))['book39s'] if not part or b['sub_book_name'] == part)


def bare(word):
    return re.sub('[^א-ת־]', '', word)


def reading(book, ranges, cache, post=None):
    """Verses and rows, in the same form as convert.hebrew(). ranges: [((ch, v), (ch, v)), ...] or None for the book.

    A whole book takes its rows from rows.py, or failing that from its chapters and paragraphs."""
    chapters = load(book, cache)
    every = [(int(c), int(v)) for c, vs in chapters.items() for v in vs]
    starts = set(templates.ROWS[post][1] or ['%d:%d' % k for k in every]) if post in templates.ROWS else None
    verses, rows, shown = {}, [], None
    for first, last in ranges or [(every[0], every[-1])]:
        row = None
        for c, v in [k for k in every if first <= k <= last]:
            space, _, body = chapters[str(c)][str(v)]
            line = re.sub(r'\s+', ' ', text(body)).strip()
            verses[f'{c}:{v}'] = [w for w in re.sub(r' ׀', '\x00׀', line).replace('\x00', ' ').split(' ') if w]
            if row is None or (starts_paragraph(space) or not ranges and v == 1 if starts is None else f'{c}:{v}' in starts):
                row = ([], [])
                rows.append(row)
            second = None
            if (post, f'{c}:{v}') in templates.DIVIDED:
                words = line.split(' ')
                at = next(i for i, w in enumerate(words) if bare(w).startswith(templates.DIVIDED[post, f'{c}:{v}'][0]))
                line, second = ' '.join(words[:at]), ' '.join(words[at:])
            row[0].append((f'{numeral(c)} ' if c != shown else '') + f'<sup>{numeral(v)}</sup>&nbsp;{line}')
            row[1].append(f'{c}:{v}')
            if second:
                row = ([second], [f'{c}:{v}b'])
                rows.append(row)
            shown = c
    again = REPEAT.get(post) or not ranges and REPEAT.get(book)
    if again in verses and list(verses)[-1] != again:
        verses[again + '*'] = verses[again]
        line = next(x for cells, keys in rows for x, k in zip(cells, keys) if k == again)
        rows.append(([line], [again + '*']))
    for k, words in verses.items():
        out = []
        for w in words:
            if w == '׀' and out:
                out[-1] += ' ׀'
            elif re.search('[א-ת]', w) and re.search('[\u0591-\u05ae\u05bd\u05be]', w):       # leaves out the ketiv
                out.append(w)
        verses[k] = out
    return verses, [('<div class="liturgy" lang="heb-Hebr">\n' + ' '.join(cells) + '\n</div>', keys) for cells, keys in rows], []
