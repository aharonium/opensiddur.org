"""Match a transtropilation to the Masoretic Hebrew, verse by verse and mark by mark."""
import re
import html
import collections
import difflib
import extract
import lamentations
import mam
import notes
import slips

NAMES = {0x591: 'etnaḥta', 0x592: 'segol', 0x593: 'shalshelet', 0x594: 'zaqef qatan', 0x595: 'zaqef gadol', 0x596: 'tipḥa',
         0x597: 'revia', 0x598: 'zarqa', 0x599: 'pashta', 0x59A: 'yetiv', 0x59B: 'tevir', 0x59C: 'geresh', 0x59D: 'geresh muqdam',
         0x59E: 'gershayim', 0x59F: 'qarnei farah', 0x5A0: 'telisha gedolah', 0x5A1: 'pazer', 0x5A3: 'munaḥ', 0x5A4: 'mahpakh',
         0x5A5: 'merkha', 0x5A6: 'merkha kefulah', 0x5A7: 'darga', 0x5A8: 'qadma', 0x5A9: 'telisha qetanah',
         0x5AA: 'yeraḥ ben yomo', 0x5AE: 'zarqa', 0x5BD: 'silluq', 0x5C0: 'paseq'}
SAME = {0x5A8: 0x599, 0x59A: 0x5A4, 0x598: 0x5AE, 0x59D: 0x59C}   # accents Len draws alike
REPEATED = {0x599, 0x5AE, 0x592, 0x5A9, 0x5A0}                    # may be doubled to show the stress
PLAIN = dict(size=12, italic=False, caps=False, grey=False, under=False)


def shape(c):
    return SAME.get(c, c)


def number(s):
    v = dict(zip('אבגדהוזחטיכלמנסעפצקרשת', [*range(1, 10), *range(10, 100, 10), 100, 200, 300, 400]))
    return sum(v.get(x, 0) for x in s)


LAYERS = {'p', 'h', 'j', 'e', 'b', 'c', 'd1', 'd2', 'dp', 'u'}


def own_notes_only(cell, odd):
    """Keep footnotes about the Hebrew text; leave out commentary on its layers."""
    def note(m):
        if re.search('[\u05b0-\u05bc]', m[1]):          # it discusses the pointed text
            return m[0]
        odd.append('English footnote left out of the Hebrew: “' + ' '.join(re.sub('<.*?>', '', m[1]).split()[:8]) + '…”')
        return ''
    return re.sub(r'\[foot\](.*?)\[/foot\]', note, cell, flags=re.S)


def drop_layers(cell, odd):
    """Remove the layer spans (and stray closing tags), keep every other span."""
    if re.search('<span[א-ת]', cell):
        odd.append('broken tag: <span…</sup> instead of <sup>…</sup>')
        cell = re.sub('<span(?=[א-ת])', '<sup>', cell)
    fixed = re.sub(r'(?<!<sup>)(?<![א-ת])([א-ת]{1,3})</sup>', r'<sup>\1</sup>', cell)
    if fixed != cell:
        odd.append('a verse number has </sup> but no <sup>')
        cell = fixed
    out, stack = '', []
    for t in re.split(r'(<span[^>]*>|</span>)', cell):
        if t.startswith('<span'):
            m = re.search(r'class="([^"]*)"', t)
            stack.append(bool(m and m[1] in LAYERS))
            out += '' if stack[-1] else t
        elif t == '</span>':
            out += '' if not stack or stack.pop() else t
        else:
            out += t
    tail = '</span>' * stack.count(False)
    return re.sub(r'\s*</div>$', lambda m: tail + m[0], out) if tail else out


def sup_number(t):
    w = re.sub('<.*?>', '', t).replace('מפטיר', '').split()
    return number(w[-1]) if w and len(w[-1]) <= 3 else 0


def written(words):
    """A pattern that finds these unpointed words in pointed text."""
    return ''.join(re.escape(c) + '(?:[\u0591-\u05bd\u05bf-\u05c7\u200d]|&#x200d;)*' if '\u05d0' <= c <= '\u05ea' else re.escape(c) for c in words)


def renumber(content, post):
    """Where the numbers in the Hebrew post are slips, or follow another system than Len's."""
    def change(pattern, new):
        nonlocal content
        content, n = re.subn(pattern, new, content, flags=re.S)
        if n != 1:
            raise ValueError(f'the Hebrew of post {post} has changed: {n} matches where one was expected')
    if post == 23849:                                                # Exodus 33:4 stands after 33:5, for the sake of the layers
        change(r'(<sup>ה</sup>(?:(?!<).)*?) ?\*(<sup>ד</sup>(?:(?!<).)*?) ?\* ?(?=<sup>ו</sup>)', r'\2 \1 ')
    if post == 24993:                                                # Leviticus 25:31 is numbered twice
        change('<sup>לא</sup>&nbsp;(?=' + written('חמה') + ')', '')
    if post == 27381:                                                # Deuteronomy 32:29 has run into its first word
        change('כט(?=' + written('לו') + ')', '<sup>כט</sup>&nbsp;')
    if post in COMMANDMENTS:                                         # "I am YHWH" and "There will not be for you" are two verses in Len's numbering
        at = re.search(written('לא־יהיה־לך'), content).start()
        last = number(re.findall(r'<sup>([א-ת]+)</sup>', content[:at])[-1])
        out = [content[:at], f'<sup>{mam.numeral(last + 1)}</sup>&nbsp;']
        for part in re.split(r'(<sup>[א-ת]+</sup>)', content[at:]):
            if last and re.fullmatch(r'<sup>[א-ת]+</sup>', part):
                n = number(part[5:-6])
                last = n if n > last else 0                          # the next chapter
                part = f'<sup>{mam.numeral(n + 1)}</sup>' if last else part
            out.append(part)
        content = ''.join(out)
    return content


COMMANDMENTS = {23422: ('Exodus', 20, 13), 26413: ('Deuteronomy', 5, 17)}
OPEN = '\ue000'                                                      # a verse that has no silluq in the upper cantillation


def commandments(letters, post, cache, which):
    """The Ten Commandments in one cantillation, verse by verse in Len's numbering: words to compare, and text to show.

    letters: the verses in any cantillation. Len sings the upper; the Hebrew post shows both at once, which can't be compared."""
    book, chapter, last = COMMANDMENTS[post]
    first = 2 if chapter == 20 else 6
    source = iter(re.sub('\u034f', '', mam.commandments(book, chapter, first, last, cache, which)).split())
    only = lambda s: re.sub('[^א-ת]', '', s)
    verses, shown = collections.OrderedDict(), {}
    for v in range(first, last + 2):
        key, out, see = f'{chapter}:{v}', [], []
        want = only(''.join(letters[key]))
        while len(only(''.join(out))) < len(want):
            w = next(source)
            see.append(w)
            if w == '׀':
                out[-1] += ' ׀'
            elif w[0] != '[':                                        # the ketiv
                out.append(w)
        if only(''.join(out)) != want:
            raise ValueError(f'{key}: the Hebrew differs from Miqra al pi ha-Mesorah')
        if '\u05bd' not in out[-1].split('־')[-1]:
            out[-1] += OPEN
        verses[key], shown[key] = out, ' '.join(see)
    return verses, shown


# The verses of the lower cantillation that share a row, one commandment to a row
TOGETHER = {23422: ((2,), (3, 4, 5, 6), (7,), (8, 9, 10, 11), (12,), (13,), (14,)),
            26413: ((6,), (7,), (8, 9, 10), (11,), (12, 13, 14, 15), (16,), (17,), (18,))}


def lower(verses, post, cache):
    """The verses and rows of the second version at the end of Len's file."""
    chapter = COMMANDMENTS[post][1]
    words, shown = commandments(verses, post, cache, 'א')
    if post == 23422:                                                # Len has the other form of "I am YHWH", which ends with a silluq
        for whole, other in zip((words, shown), commandments(verses, post, cache, 'ב')):
            whole['20:2'] = other['20:2']
    rows = []
    for group in TOGETHER[post]:
        cells = [(f'{mam.numeral(chapter)} ' if group == TOGETHER[post][0] else '') + f'<sup>{mam.numeral(v)}</sup>&nbsp;' + shown[f'{chapter}:{v}'] for v in group]
        rows.append(('<div class="liturgy" lang="heb-Hebr">\n' + ' '.join(cells) + '\n</div>', [f'{chapter}:{v}' for v in group]))
    return words, rows, []


def hebrew(content, chapter, post=None, cache=None):
    """Verses and rows from a colour-coded parashah post; the layers are dropped.

    A row that goes on with the verse of the row above has "22b" and so on for its key."""
    content = re.sub(r'↓↑ ?|(?<=>)\*|\*(?= ?<)', '', renumber(content, post))       # signs that belong to the layers
    verses, rows, last, odd, parts = collections.OrderedDict(), [], 0, [], set()
    for r in re.findall(r'<tr>.*?</tr>', content, re.S):
        m = re.search(r'<div class="liturgy"[^>]*>(?:(?!</div>|</?td|<div).)*', r, re.S)
        if not m:
            continue
        cell = re.sub(r'[ \t]{2,}', ' ', drop_layers(own_notes_only(m[0], odd).rstrip() + '\n</div>', odd))
        cell = re.sub(r'(?<=[\s>])(\d+)\u200f? (?=<sup>)', lambda n: mam.numeral(int(n[1])) + ' ', cell).replace('å', '')     # a chapter number in figures; a slip
        if not r[m.end():].startswith('</div>'):
            odd.append('a Hebrew cell is missing its closing tags, near “' + ' '.join(re.sub('<.*?>', '', cell).split()[:4]) + '”')
        row, key = [], None
        body = re.sub(r'\[foot\].*?\[/foot\]|<mark>.*?</mark>|<(?!sup)[^>]*>', '', cell, flags=re.S)
        ahead = body.split('<sup>')[0]
        if last and re.search('[א-ת][^א-ת]*[\u0591-\u05ae\u05bd\u05be]', ahead):
            key = f'{chapter}:{last}'                                # goes on with the verse of the row above
            part = next(p for p in 'bcdef' if key + p not in parts)
            parts.add(key + part)
            row.append(key + part)
        numbers = [n for n in map(sup_number, re.findall(r'<sup>.*?</sup>', cell)) if n]
        for t in re.findall(r'<sup>[^<]*</sup>|<mark>.*?</mark>|<[^>]+>|[^<]+', re.sub(r'\[foot\].*?\[/foot\]', '', cell, flags=re.S)):
            if t.startswith('<sup'):
                v = sup_number(t)
                if not v:
                    continue
                numbers.pop(0)
                if last and v not in (1, last + 1) and not (numbers and numbers[0] == v + 1 and v > last):   # mistyped
                    raw = re.sub('<.*?>', '', t)
                    if numbers and numbers[0] == last + 1:
                        odd.append(f'stray number {raw} after {chapter}:{last}')
                        continue
                    odd.append(f'{raw} where {chapter}:{last + 1} was expected')
                    v = last + 1
                chapter += v < last
                last, key = v, f'{chapter}:{v}'
                if key not in verses:
                    verses[key] = []
                    row.append(key)
            elif not t.startswith('<') and key:
                words = verses[key]
                for w in html.unescape(t).replace('\xa0', ' ').split():
                    if re.search('[א-ת]', w):
                        if words and '׃' in words[-1] and numbers and numbers[0] == last + 2 and re.search('[\u0591-\u05ae]', w):
                            last += 1                           # this verse has lost its number
                            key = f'{chapter}:{last}'
                            odd.append(f'no number on {key}')
                            verses[key] = words = []
                            row.append(key)
                        if not (words and '׃' in words[-1] and post not in COMMANDMENTS) and re.search('[\u0591-\u05ae\u05bd\u05be]', w):
                            words.append(w)
                    elif w == '׀' and words:
                        words[-1] += ' ׀'
        if row:
            rows.append((cell, row))
    for k in [k for k, w in verses.items() if not w]:           # a chapter number set like a verse number
        del verses[k]
    if post in COMMANDMENTS:
        verses.update(commandments(verses, post, cache, 'ב')[0])
    return verses, [(c, [k for k in ks if k.rstrip('bcdef') in verses]) for c, ks in rows], odd


def hebrew_marks(words):
    out = []
    for i, w in enumerate(words):
        seen = set()
        for ch in map(ord, w):
            if ch in NAMES and ch != 0x5BD:
                if shape(ch) in seen and shape(ch) in REPEATED:
                    continue
                seen.add(shape(ch))
                out.append((0x5AE if ch == 0x598 else ch, i))
        if i == len(words) - 1 and OPEN not in w:
            out.append((0x5BD, i))
    return out


def align(a, b):
    n, m = len(a), len(b)
    cost = [[i + j if not i * j else 0 for j in range(m + 1)] for i in range(n + 1)]

    def swap(i, j):
        return 0 if shape(a[i - 1]) == shape(b[j - 1]) else 1.6
    for i in range(1, n + 1):
        for j in range(1, m + 1):
            cost[i][j] = min(cost[i - 1][j - 1] + swap(i, j), cost[i - 1][j] + 1, cost[i][j - 1] + 1)
    i, j, pairs = n, m, []
    while i or j:
        if i and j and abs(cost[i][j] - cost[i - 1][j - 1] - swap(i, j)) < 1e-9:
            i, j = i - 1, j - 1
            pairs.append((i, j))
        elif i and abs(cost[i][j] - cost[i - 1][j] - 1) < 1e-9:
            i -= 1
            pairs.append((i, None))
        else:
            j -= 1
            pairs.append((None, j))
    return pairs[::-1]


def find_verses(lines, order):
    """Best in-order pairing of the numbers in Len's text with the expected verses.

    Copes with a number that is missing, mistyped or in mid-line.
    """
    tokens = []
    for n, line in enumerate(lines):
        text = ''.join(c[0] for c in line)
        for m in re.finditer(r'(?<![\d:.-])(?:(\d+)\s?[:.]\s?)?(\d+)(?:-\d+|\s?&\s?\d+)?(?![\d:]|\s?lb|alt|-\d|\s?(?:to|–)\s?\d)', text):
            first = not text[:m.start()].strip()
            if m[1] or first or re.search(r'[\s\],.;:?!”’a-z]$', text[:m.start()]):
                tokens.append((n, m.start(), m.end() + len(re.match(r'(?: repeated\b)?', text[m.end():])[0]), m[1], m[2], 3 if m[1] and first else 2 if first or m[1] else 1))
    keys = [k.rstrip('*').split(':') for k in order]        # * a verse sung again at the end
    n, m = len(keys), len(tokens)
    best = [[0] * (m + 1) for _ in range(n + 1)]

    def score(i, j):
        t = tokens[j]
        return t[5] if t[4] == keys[i][1] and t[3] in (None, keys[i][0]) else 0
    for i in range(n - 1, -1, -1):
        for j in range(m - 1, -1, -1):
            s = score(i, j)
            best[i][j] = max(best[i + 1][j], best[i][j + 1], s + best[i + 1][j + 1] if s else 0)
    i = j = 0
    found = collections.defaultdict(list)
    while i < n and j < m:
        s = score(i, j)
        if s and best[i][j] == s + best[i + 1][j + 1]:
            found[tokens[j][0]].append((tokens[j][1], tokens[j][2], order[i]))
            i, j = i + 1, j + 1
        elif best[i][j] == best[i][j + 1]:
            j += 1
        else:
            i += 1
    return found


LABEL = '\ufffc'
GREEK = str.maketrans('ΑΒΔΕΗΚΛΜΝΟΡΣςΤΥ', 'ABDEHKLMNORSVTU')        # one label was typed in a Greek font


def lift_labels(lines):
    """Replace each speaker's name with one character that carries it."""
    for line in lines:
        i = 0
        while i < len(line):
            j = i
            while j < len(line) and line[j][1]['size'] < 11 and not line[j][2] and (line[j][0].isupper() or line[j][0] == 'ς' or line[j][0].isspace()):
                j += 1
            if extract.is_label(line[i:j]):
                name = ' '.join(''.join(c[0] for c in line[i:j]).translate(GREEK).split())
                del line[i:j]
                line.insert(i - 1 if i and line[i - 1][0] == '[' else i, [LABEL, {**PLAIN, 'speaker': name}, []])   # a bracket belongs to what follows
            i += 1
    return lines


def split_verses(lines, order):
    body = next((n for n, l in enumerate(lines) if any(c[2] for c in l)), 0)      # below the title
    lines = lines[body:]
    found, out, headings, cur = find_verses(lines, order), collections.OrderedDict(), [], None
    if order[0] not in [cut[2] for cuts in found.values() for cut in cuts]:           # the first verse is often left unnumbered
        found[0] = [(0, 0, order[0])] + found.get(0, [])
    for n, line in enumerate(lines):
        text = ''.join(c[0] for c in line)
        if not text.strip():
            continue
        cuts = found.get(n, [])
        if not cuts and not any(c[2] for c in line) and any(ch.isalpha() for ch in text):
            m = re.fullmatch(r'\s*Chapter \d+\s*(\[.*\])?\s*', text, re.I)
            if m:
                if m[1] and cur:                                              # "[special melody--see note below]"
                    out[cur].append([LABEL, {**PLAIN, 'speaker': m[1]}, []])
                continue
            if not cur or not out[cur] or any(0x5BD in c[2] for c in out[cur]):   # the last verse has ended
                headings.append((cur, text.strip()))
                continue
        start = 0
        for a, b, key in cuts + [(len(line), len(line), None)]:
            if cur and a > start:
                if out[cur]:
                    out[cur].append([' ', PLAIN, []])
                out[cur] += line[start:a]
            if key:
                cur, start = key, b
                out[cur] = []
    # a name at the end of a verse introduces the next one
    lead, keys = {}, list(out)
    for k, following in zip(keys, keys[1:]):
        while out[k] and (out[k][-1][0] == LABEL or out[k][-1][0].isspace()):
            c = out[k].pop()
            if c[0] == LABEL:
                lead.setdefault(following, []).insert(0, c[1]['speaker'])
    return out, headings, lead


def letter(ch=' ', **k):
    return {**dict(ch=ch, marks=[], strong=False, under=False, opt=False, it=False, note=False, foot=None, speaker=None, differs=None), **k}


def tidy(chars):
    """Normalise spacing. Returns letters and a list of what was changed."""
    text = ''.join(c[0] for c in chars)
    asides = [(m.start(), m.end()) for m in re.finditer(r'\[\s*end (?:(?:of )?aliyah|sepher melody|melody)\s*\]|\[\s*(?:end|final)\b[^\]]*\bmelod[^\]]*\]', text, re.I)]
    out, changes = [], []
    for i, (c, st, mk) in enumerate(chars):
        if c == '\xad' or st.get('drop') or c in notes.ARROWS:
            continue
        c = {'\t': ' ', '\xa0': ' ', '|': '׀'}.get(c, c)            # Len sometimes typed the paseq
        note = any(a <= i < b for a, b in asides)
        c = c.upper() if st['caps'] and c.isalpha() else c
        d = letter(c, strong=bool(st.get('strong')) and not note, foot=st.get('foot'), speaker=st.get('speaker'), marks=list(mk), under=st['under'] and c.isalpha() and not note, it=st['italic'] and c != ' ', note=note, opt=st['grey'] and not note and c not in '[]* ')
        prev = out[-1]['ch'] if out else ' '
        if c == ' ' and prev == ' ':
            continue
        if c in ',.;:' and prev == ' ' and not note and out:
            out.pop()
        if out and out[-1]['foot'] and c.isalpha():
            out.append(letter())
        if prev == ']' and c.isalpha() and not note and not text[i:].startswith('trodden'):        # "[robbed and down]trodden"
            changes.append(f'space added after “]” before “{c}”')
            out.append(letter())
        word = ''.join(x['ch'] for x in out[-12:]).split(' ')[-1]
        if c == '[' and prev not in ' —–([“‘' + LABEL and word != 'be':
            changes.append(f'space added after “{word}”')
            out.append(letter())
        if c == ']' and note and prev == ' ':
            out.pop()
        out.append(d)
    while out and out[-1]['ch'] == ' ':
        out.pop()
    words = [out[m.start():m.end()] for m in re.finditer(r'[^\W\d_]+', ''.join(x['ch'] for x in out))]
    for before, word, after in zip([[]] + words, words, words[1:] + [[]]):     # grey that overran a phrase, or fell short, by one letter
        grey = [x['opt'] for x in word]
        if len(word) > 1 and (grey[0] and before and before[-1]['opt'] or grey[-1] and after and after[0]['opt']) and sum(grey) in (1, len(word) - 1):
            for x in word:
                x['opt'] = sum(grey) > 1 or len(word) == 2 and x['opt']
    last = None                                                      # an underline runs on over spaces and brackets
    for i, x in enumerate(out):
        if x['ch'].isalpha():
            if x['under'] and last is not None:
                for y in out[last + 1:i]:
                    y['under'] = not y['note'] and not y['foot']
            last = i if x['under'] else None
    for m in re.finditer('u+', ''.join('u' if x['under'] else '-' for x in out)):      # one word underlined is only stress
        if not any(x['ch'] == ' ' for x in out[m.start():m.end()]):
            for x in out[m.start():m.end()]:
                x['under'] = False
    for a, b, c in zip(out, out[1:], out[2:]):
        if b['ch'] == ' ':
            b['opt'], b['it'] = a['opt'] and c['opt'], a['it'] and c['it']
    return out, changes


def match(chars, words):
    r, changes = tidy(chars)
    marks = [(i, m) for i, d in enumerate(r) for m in d['marks']]
    heb = hebrew_marks(words)
    # words of the English, as lists of positions
    ws, cur = [], []
    for i, d in enumerate(r + [letter()]):
        if d['ch'].isalpha() or cur and d['ch'] in "’'-":
            cur.append(i)
        elif cur:
            ws.append(cur)
            cur = []
    where = {i: n for n, w in enumerate(ws) for i in w}

    def word(i):
        return ''.join(r[x]['ch'] for x in ws[where[i]]) if i in where else '?'
    new, missing, extra, bars, differs = collections.defaultdict(list), [], [], [], []
    pairs = align([m for m, _ in heb], [m for _, m in marks])
    for h, e in pairs:                                   # an unmatched pashta before a geresh and the like is a qadma
        if e is not None and marks[e][1] == 0x599 and (h is None or shape(heb[h][0]) != shape(0x599)):
            if e + 1 < len(marks) and marks[e + 1][1] in (0x59C, 0x5A9, 0x5A7):
                marks[e] = (marks[e][0], 0x5A8)

    yetivs = {marks[e][0] for h, e in pairs if h is not None and e is not None and heb[h][0] == 0x59A}

    def before(i, n):                                    # a pashta drawn over the start of a word belongs to the word before
        return n and len(ws[n]) > 1 and i == ws[n][0] and not (i in yetivs and r[i - 1]['ch'] == '[')

    def sits(i, m):
        n = where.get(i)
        return word(ws[n - 1][-1]) if m == 0x599 and before(i, n) else word(i)
    for h, e in pairs:
        if e is None:
            missing.append((NAMES[heb[h][0]], words[heb[h][1]]))
            continue
        i, m = marks[e]
        cp = heb[h][0] if h is not None else m
        if h is None or shape(cp) != shape(m):
            extra.append(f'{NAMES[m]} on “{sits(i, m)}”')
            if h is not None:
                missing.append((NAMES[cp], words[heb[h][1]]))
                if extract.PASEQ not in (cp, m):
                    differs.append((i, m, cp, words[heb[h][1]]))
            cp = m
        if cp == extract.PASEQ:
            bars.append(i)
            continue
        n = where.get(i)
        if n is not None:
            if cp == 0x599 and before(i, n):
                i = ws[n - 1][-1]                        # pashta closes a word
            if cp == 0x59A and n + 1 < len(ws) and i == ws[n][-1]:
                i = ws[n + 1][0]                         # yetiv opens one
            if cp == 0x5A0 and n + 1 < len(ws) and i == ws[n][-1] and ''.join(x['ch'] for x in r[i + 1:ws[n + 1][0]]).strip():
                i = ws[n + 1][0]                         # and so does telisha gedolah, at the start of a phrase
        new[i].append(cp)
    for i, d in enumerate(r):
        d['marks'] = new.get(i, [])
    notable = [(m, sits(j, m), cp, w) for j, m, cp, w in differs]
    if differs:
        i = max(d[0] for d in differs)
        i = ws[where[i]][-1] if i in where else i
        while i + 1 < len(r) and r[i + 1]['ch'] in '],.;:!?”’)':
            i += 1
        r[i]['differs'] = notable
    for i in sorted(bars, reverse=True):                 # paseq goes in the nearer gap
        w = ws[where[i]] if i in where else [i]
        if len(w) > 1 and w.index(i) >= len(w) / 2:
            j = w[-1] + 1
            while j < len(r) and r[j]['ch'] not in ' —–':
                j += 1
        else:
            j = w[0]
            while j and r[j - 1]['ch'] not in ' —–':
                j -= 1
        before = j and r[j - 1]['ch'] == ' '
        after = j < len(r) and r[j]['ch'] == ' '
        r[j:j] = ([] if before else [letter()]) + [letter('׀')] + ([] if after else [letter()])
    for _ in range(sum(d['ch'] == '׀' for d in r) - len(bars)):     # typed ones count as marks too
        k = next((k for k, x in enumerate(missing) if x[0] == 'paseq'), None)
        if k is not None:
            missing.pop(k)
    depth, bad = 0, False
    for d in r:
        depth += (d['ch'] == '[') - (d['ch'] == ']')
        bad |= depth not in (0, 1)
    if bad or depth:
        changes.append('brackets don’t pair up')
    return dict(chars=r, differs=notable, missing=missing, extra=extra, changes=changes, hebrew=len(heb), english=len(marks))


SPEAKER = '<br />\n<span class="instruction">{}</span> '
ARROWS = {a: b + '\ufe0e' for a, b in (('↗', '↗'), ('↘', '↘'), (lamentations.UP, '↑'))}        # as text, not as emoji


# Where the comparison pairs the wrong words. Key: the post and the verse.
CORRECTED = {(21753, '11:3'): [(0x5A4, 'clouds', 0x5A5, 'הֶעָבִ֥ים')],
             # "I am YHWH": Len has the upper cantillation that joins this verse to the next; Miqra's is another of the accepted ones
             (23422, '20:2'): [], (26413, '5:6'): [],
             (26413, '5:14'): [],                    # the same is true of the lower cantillation here
             (22053, '8:15'): [(0x5A3, 'spoke', 0x5A5, 'וַיְדַבֵּ֥ר'), (0x594, 'Elohim', 0x596, 'אֱלֹהִ֖ים'), (0x596, 'Noah', 0x5A5, 'אֶל־נֹ֥חַ')],
             (22123, '15:5'): [(0x594, 'heavens', 0x597, 'הַשָּׁמַ֗יְמָה'), (0x5A3, 'count', 0x599, 'וּסְפֹר֙')],
             (22221, '18:31'): [(0x5A3, 'found', 0x5A5, 'יִמָּצְא֥וּן'), (0x596, 'said', 0x599, 'וַיֹּ֙אמֶר֙')],
             (22761, '38:8'): [(0x596, 'marriage', 0x5A3, 'וְיַבֵּ֣ם')],
             (22968, '50:10'): [(0x594, 'HaAtad', 0x597, 'הָאָטָ֗ד')],
             (23241, '12:39'): [(0x5A3, 'had', 0x5A4, 'וְלֹ֤א')],
             (23704, '29:29'): [(0x5A5, 'and', 0x596, 'וּלְמַלֵּא־בָ֖ם')],
             (23849, '34:33'): [(0x5A5, 'When', 0x5A3, 'וַיְכַ֣ל'), (0x596, 'finished', 0x594, 'מֹשֶׁ֔ה'), (0x5A3, 'speaking', 0x596, 'מִדַּבֵּ֖ר')],
             (23998, '36:32'): [(0x597, 'bars', 0x599, 'בְרִיחִם֙'), (0x599, 'boards', 0x5A3, 'לְקַרְשֵׁ֣י')],
             (24432, '13:49'): [(0x594, 'woof', 0x599, 'אוֹ־בָעֵ֙רֶב֙')],
             (25364, '4:40'): [(0x5A5, 'They', 0x599, 'וַיִּֽהְיוּ֙'), (0x596, 'number', 0x594, 'פְּקֻ֣דֵיהֶ֔ם')],
             (26059, '27:15'): [(0x5A5, 'Then', 0x5A3, 'וַיְדַבֵּ֣ר'), (0x596, 'Moses', 0x594, 'מֹשֶׁ֔ה'), (0x5A5, 'to', 0x596, 'אֶל־יְהֹוָ֖ה')],
             (26231, '33:9'): [(0x5A8, 'they', 0x5A3, 'שְׁתֵּ֣ים'), (0x59C, 'twelve', 0x59E, 'עֶשְׂרֵ֞ה')],
             (26996, '21:14'): [(0x5A5, 'you', 0x5A3, 'לֹא־תִתְעַמֵּ֣ר'), (0x596, 'her', 0x594, 'בָּ֔הּ')],
             (26996, '24:7'): [(0x5A8, 'If', 0x5A3, 'כִּי־יִמָּצֵ֣א'), (0x59C, 'man', 0x597, 'אִ֗ישׁ')],
             (27388, '33:29'): [(0x5A5, 'your', 0x5A3, 'מָגֵ֣ן')],
             (24194, '4:35'): [(0x5A3, 'removed', 0x5A5, 'יוּסַ֥ר')],
             (25788, '13:8'): [(0x5A3, 'tribe', 0x5A5, 'לְמַטֵּ֥ה'), (0x594, 'Ephraim', 0x596, 'אֶפְרָ֖יִם'), (0x596, 'Hoshea', 0x5A5, 'הוֹשֵׁ֥עַ')],
             (22221, '20:16'): [], (24194, '5:21'): [], (25364, '5:13'): [],               # only a mark repeated on a gloss
             (22662, '32:23'): [(0x595, 'crossed', 0x594, 'וַֽיַּעֲבֹ֔ר')],
             # haftarot
             (28343, '1:11'): [(0x5A9, 'indeed', 0x5A3, 'כִּ֣י')],
             (28521, '37:21'): [(0x594, 'Elohim', 0x592, 'יֱהֹוִה֒')],
             (31018, '7:16'): [(0x595, 'throne', 0x594, 'כִּֽסְאֲךָ֔')],
             (31257, '20:9'): [(0x591, 'among', 0x594, 'לְעֵינֵיהֶ֔ם')],
             (31407, '32:14'): [(0x5A0, 'This', 0x5A9, 'כֹּה־אָמַר֩'), (0x5A0, 'the', 0x5A1, 'הָאֵ֡לֶּה'), (0x591, 'here', 0x594, 'הַזֶּ֔ה')],
             (32921, '1:2'): [], (33032, '9:16'): [],                # a mark that slipped to another word; a gloss
             (21753, '12:4'): []}                              # Len leaves out "when the sound of the mill is low"


def correct(verse, items):
    """Put these differences in place of the ones found, with the note after the last word named."""
    chars = verse['chars']
    for c in chars:
        c['differs'] = None
    verse['differs'] = items
    if not items:
        return
    mark, name = items[-1][:2]
    text = ''.join(c['ch'] if len(c['ch']) == 1 else '\x00' for c in chars)
    at = [m.end() for m in re.finditer(r'(?<!\w)' + re.escape(name) + r'(?!\w)', text) if any(shape(x) == shape(mark) for c in chars[m.start():m.end()] for x in c['marks'])]
    if not at:
        raise ValueError(f'no {NAMES[mark]} on “{name}”')
    i = at[-1] - 1
    while i + 1 < len(chars) and chars[i + 1]['ch'] in '],.;:!?”’)':
        i += 1
    chars[i]['differs'] = items


def difference(items):
    """Our own note where Len's mark is not the one in the Hebrew."""
    def both(l):
        return ', '.join(l[:-1]) + ' and ' + l[-1] if len(l) > 1 else l[0]
    ours = both([f'{NAMES[m]} on “{w}”' for m, w, _, _ in items])
    theirs = both([f'{NAMES[cp]} (<span class="hebrew" lang="heb-Hebr">{h.strip("׃׀ " + OPEN)}</span>)' for _, _, cp, h in items])
    return f'[foot]Len Fellman’s trōp differs here from the masoretic Hebrew text: he has {ours}, where Miqra al pi ha-Mesorah has {theirs}.[/foot]'


def render(r):
    """HTML for one verse: optional words > italics, aliyah notes, footnotes."""
    out, state = '', [False] * 5
    tags = [('<strong>', '</strong>'), ('<span class="instruction">', '</span>'), ('<u>', '</u>'), ('<span class="optional">', '</span>'), ('<em>', '</em>')]
    for d in r + [letter('')]:
        want = [d['strong'], d['note'], d['under'], d['opt'], d['it']]
        if want != state:
            first = next(i for i in range(5) if want[i] != state[i])
            for i in (4, 3, 2, 1, 0):
                if i >= first and state[i]:
                    out, state[i] = out + tags[i][1], False
            for i in range(5):
                if want[i] and not state[i]:
                    out, state[i] = out + tags[i][0], True
        if d['speaker']:
            out += SPEAKER.format(d['speaker'])
            continue
        ch = ARROWS.get(d['ch']) or html.escape(d['ch'], quote=False)
        out += f"[foot]{html.escape(d['foot'], quote=False)}[/foot]" if d['foot'] else ch + ''.join(map(chr, d['marks']))
        if d['differs']:
            out += difference(d['differs'])
    return out


def spoken(name):
    """THE DAUGHTERS OF JERUSALEM -> The Daughters of Jerusalem:"""
    return name.replace('note below', 'note above') if name[0] == '[' else name.title().replace(' Of ', ' of ') + ':'


# Slips in Len's files that Aharon asked to have corrected: post, the words the line begins with or holds, old, new, how many lines
FIXES = [(30377, '[23 repeated]', '[23 repeated]', '23', 1), (30403, '23 (repeated)', '23 (repeated)', '23', 1),       # verses sung again
         (23570, 'Then went up Moses', '24:19', '24:9', 1),          # Exodus 24:9 and Deuteronomy 14:22 are misnumbered
         (26741, '[You shall surely] tithe', '4:22', '14:22', 1),
         (24832, 'comma◦nded', '◦n', 'n', 1),                         # a stray sign inside a word
         (23998, '[died in blue-violet]', 'died', 'dyed', 2)]


# Two marks drawn close together that are one: post, the words on the line, the word, the mark read, the mark meant
DOUBLE = [(24353, 'in fact never been', 'been', 0x5A5, 0x5A6), (22772, '[For is not] [this man]', 'this man', 0x5A5, 0x5A6)]


def plain(chars):
    return ''.join(c['ch'] if len(c['ch']) == 1 and not c['foot'] else '\x00' for c in chars)


def one_numbering(chars):
    """Take out Len's second set of verse numbers, "13a (14)", and his note on it (Aharon, 24 December 2026)."""
    chars[:] = [c for c in chars if not (c['foot'] and 'verse-numbering systems' in c['foot'])]
    for m in reversed(list(re.finditer(r'(?<!\S)(?:\d+[a-d]\s*)?\(-?\d+\)\s*', plain(chars)))):
        if any(c['marks'] for c in chars[m.start():m.end()]):
            raise ValueError(f'“{m[0]}” carries trōp')
        del chars[m.start():m.end()]


def respell(verse, k, old, new, times):
    """Correct a slip in a verse or its notes. The marks keep their letters."""
    chars, pattern, done = verse['chars'], r'(?<!\w)' + re.escape(old) + r'(?!\w)', 0
    for m in reversed(list(re.finditer(pattern, plain(chars)))):
        part, fresh = chars[m.start():m.end()], []
        for op, a, b, c, d in difflib.SequenceMatcher(None, old, new, autojunk=False).get_opcodes():
            if op == 'equal':
                fresh += part[a:b]
                continue
            like = part[min(a, len(part) - 1)]
            fresh += [{**like, 'ch': x, 'marks': [], 'foot': None, 'differs': None} for x in new[c:d]]
            lost = [y for x in part[a:b] for y in x['marks']]
            if lost:
                (fresh[-1] if d > c else fresh[-1] if fresh else part[b])['marks'] += lost
            if any(x['differs'] for x in part[a:b]):
                fresh[-1]['differs'] = next(x['differs'] for x in part[a:b] if x['differs'])
        chars[m.start():m.end()] = fresh
        done += 1
    for c in chars:
        if c['foot']:
            c['foot'], n = re.subn(pattern, new, c['foot'])
            done += n
        if c['differs']:
            c['differs'] = [(a, new if w == old else w, b, h) for a, w, b, h in c['differs']]
    if done != times:
        raise ValueError(f'{k}: “{old}” found {done} times, not {times}')


# Files that go on to another reading or a note: post, how that part begins
CUT = {22772: 'Second Shabbat of Chanukah', 31254: 'Reading for Sephardim', 26306: 'From ‘Chanting the Hebrew Bible', 30385: 'Robert Alter’s note in'}
# Notes that stand at the end of the file: post, what it replaces in the text, its title
ENDNOTES = [(30385, '[see note below] ', 'Robert Alter’s note in ‘The Hebrew Bible’ on 1 Samuel 15:31: ')]


SUNG = {21894}                                                        # where bold is a special melody


def two_ways(lines, source, post):
    """Genesis 35:22 is read as one verse or as two, with a trōp for each; Len gives both. Takes the second out of the lines."""
    verses, rows, odd = source
    text = [''.join(c[0] for c in l) for l in lines]
    one = next(n for n, t in enumerate(text) if t.startswith('22 ') and 'הטעמה' in t)
    two = next(n for n, t in enumerate(text) if t.startswith('22alt'))
    end = next(n for n, t in enumerate(text) if t.startswith('22a N'))
    for n in one, two:
        at = text[n].index('[And it was')
        lines[n] = [['22 '[k], lines[n][0][1], []] for k in range(3)] + lines[n][at:]
    verses = collections.OrderedDict(verses)
    verses['35:22'] = 'וַיְהִ֗י בִּשְׁכֹּ֤ן יִשְׂרָאֵל֙ בָּאָ֣רֶץ הַהִ֔וא וַיֵּ֣לֶךְ רְאוּבֵ֗ן וַיִּשְׁכַּב֙ אֶת־בִּלְהָה֙ פִּילֶ֣גֶשׁ אָבִ֔יו וַיִּשְׁמַ֖ע יִשְׂרָאֵ֑ל וַיִּֽהְי֥וּ בְנֵֽי־יַעֲקֹ֖ב שְׁנֵ֥ים עָשָֽׂר׃'.split()
    other = collections.OrderedDict({'35:22': 'וַיְהִ֗י בִּשְׁכֹּ֤ן יִשְׂרָאֵל֙ בָּאָ֣רֶץ הַהִ֔וא וַיֵּ֣לֶךְ רְאוּבֵ֔ן וַיִּשְׁכַּ֕ב אֶת־בִּלְהָ֖ה פִּילֶ֣גֶשׁ אָבִ֑יו וַיִּשְׁמַ֖ע יִשְׂרָאֵֽל׃'.split()})
    return lines[:two] + lines[next(n for n, t in enumerate(text) if n > end and t.startswith('23 ')):], (verses, rows, odd), lines[two:end], (other, [], [])


def cut(lines, post):
    if post in CUT:
        text = [''.join(c[0] for c in l).strip() for l in lines]
        at = next(n for n, t in enumerate(text) if t.startswith(CUT[post]))
        for number, mark, title in ENDNOTES:
            if number == post:
                body = ' '.join(t for t in text[at + 1:] if t).replace('”Samuel', '“Samuel', 1)
                line = next(l for l, t in zip(lines[:at], text) if mark.strip() in t)
                i = ''.join(c[0] for c in line).index(mark)
                del line[i:i + len(mark)]
                line.append(['*', {**PLAIN, 'foot': title + body}, []])
        lines = lines[:at]
    return lines


def fix(lines, post):
    for line in lines:
        for c in line:
            if post in SUNG and c[1].get('bold'):
                c[1] = {**c[1], 'strong': True}
            if '\uf020' <= c[0] <= '\uf07e':                           # brackets and spaces typed in a symbol font
                c[0] = chr(ord(c[0]) - 0xF000)
    for number, words, name, old, new in DOUBLE:
        if number == post:
            line = next(l for l in lines if words in ''.join(c[0] for c in l))
            at = ''.join(c[0] for c in line).index(name)
            c = next(c for c in line[at:at + len(name)] if old in c[2])
            c[2] = [new if m == old else m for m in c[2]]
    for number, words, old, new, times in FIXES:
        if number == post:
            texts = [''.join(c[0] for c in l) for l in lines]
            at = [(n, t.index(old)) for n, t in enumerate(texts) if words in t and old in t]
            if len(at) != times:
                raise ValueError(f'expected “{old}” in {times} line(s) with “{words}”, found {len(at)}')
            for n, i in at:
                kept = lines[n][i:i + len(old)]
                fresh = [[c, kept[0][1], []] for c in new]
                for k, c in enumerate(kept):                       # keep any marks on the word
                    fresh[min(k, len(new) - 1)][2] += c[2]
                lines[n][i:i + len(old)] = fresh
    return lines


def convert(odt, source, post=None, cache=None):
    """source: (verses, rows, slips), from hebrew() or mam.reading()."""
    lines, frames, problems = extract.load(odt)
    lines = fix(lines, post)
    lines, boxes, noted = notes.attach(lines, frames)
    lines = cut(lines, post)
    if post == 22662:
        lines, source, second, other = two_ways(lines, source, post)
        r = parse(lines, source, post, boxes, noted, problems)
        r['other way'] = parse(second, other, post, [], [], [], False)['verses']
        r['hebrew ways'] = [' '.join(source[0]['35:22']).split(' וַיִּֽהְי֥וּ')[0], ' '.join(other[0]['35:22'])]
        return r
    if post not in COMMANDMENTS:
        return parse(lines, source, post, boxes, noted, problems)
    text = [''.join(c[0] for c in l) for l in lines]
    second = [n for n, t in enumerate(text) if t.startswith('The Ten Commandments –')][-1]
    topic = [re.match(r'\s*(The Ten Commandments –|[v.\d\s-]*\d(st|nd|rd|th)( to \d+th)? commandments? –)', t) for t in text]
    r = parse([l for l, t in zip(lines[:second], topic) if not t], source, post, boxes, noted, problems)
    r['lower'] = parse([l for l, t in zip(lines[second:], topic[second:]) if not t], lower(source[0], post, cache), post, [], [], [], False)
    return r


def parse(lines, source, post, boxes, noted, problems, whole=True):
    verses, rows, odd = source
    lines = lift_labels(lines)
    order = list(verses)
    if '3:66' in verses and '5:21*' in verses:
        lines = lamentations.divide(lines, PLAIN)
    english, headings, lead = split_verses(lines, order)
    named = [(k, spoken(n)) for k, names in lead.items() for n in names]
    for k, line in english.items():
        for i in reversed([i for i, c in enumerate(line) if c[0] == LABEL]):
            named.append((k, spoken(line[i][1]['speaker']) + ' (inside the verse)'))
            j = i + 2 if line[i + 1:i + 2] and line[i + 1][0] == '[' else i + 1
            while j < len(line) and line[j][0].isspace():
                del line[j]                                      # the line break after the name
            line[i][1]['speaker'] = spoken(line[i][1]['speaker'])
    result = collections.OrderedDict((k, match(c, verses[k])) for k, c in english.items())
    if post in COMMANDMENTS:
        for k in result:
            one_numbering(result[k]['chars'])
    for number, k, old, new, times in slips.SLIPS:
        if number == post and whole and k in result:
            respell(result[k], k, old, new, times)
    for k, names in lead.items():
        result[k]['lead'] = [spoken(n) for n in names]
    for (number, k), items in CORRECTED.items():
        if number == post and result.get(k, {}).get('differs'):
            correct(result[k], items)
    return dict(verses=result, rows=rows, order=order, headings=headings, numbering=odd, speakers=sorted(named, key=lambda n: order.index(n[0])),
                boxes=boxes, notes=noted, problems=[p for p in problems if isinstance(p, str)],
                strays=[f'{NAMES[p[1]]}, {p[2]} inches below the word it is attached to' for p in problems if not isinstance(p, str)], absent=[k for k in order if k not in result])
