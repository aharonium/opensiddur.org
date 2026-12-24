"""Match a transtropilation to the Masoretic Hebrew, verse by verse and mark by mark."""
import re
import html
import collections
import extract
import lamentations
import notes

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


def hebrew(content, chapter):
    """Verses and rows from a colour-coded parashah post; the layers are dropped."""
    verses, rows, last, odd = collections.OrderedDict(), [], 0, []
    for r in re.findall(r'<tr>.*?</tr>', content, re.S):
        m = re.search(r'<div class="liturgy"[^>]*>(?:(?!</div>|</?td|<div).)*', r, re.S)
        if not m:
            continue
        cell = re.sub(r'[ \t]{2,}', ' ', drop_layers(own_notes_only(m[0], odd).rstrip() + '\n</div>', odd))
        if not r[m.end():].startswith('</div>'):
            odd.append('a Hebrew cell is missing its closing tags, near “' + ' '.join(re.sub('<.*?>', '', cell).split()[:4]) + '”')
        row, key = [], None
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
                        if not (words and '׃' in words[-1]) and re.search('[\u0591-\u05ae\u05bd\u05be]', w):
                            words.append(w)
                    elif w == '׀' and words:
                        words[-1] += ' ׀'
        if row:
            rows.append((cell, row))
    for k in [k for k, w in verses.items() if not w]:           # a chapter number set like a verse number
        del verses[k]
    return verses, [(c, [k for k in ks if k in verses]) for c, ks in rows], odd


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
        if i == len(words) - 1:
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
    return {**dict(ch=ch, marks=[], under=False, opt=False, it=False, note=False, foot=None, speaker=None, differs=None), **k}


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
        d = letter(c, foot=st.get('foot'), speaker=st.get('speaker'), marks=list(mk), under=st['under'] and c.isalpha() and not note, it=st['italic'] and c != ' ', note=note, opt=st['grey'] and not note and c not in '[]* ')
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
    for h, e in align([m for m, _ in heb], [m for _, m in marks]):
        if e is None:
            missing.append((NAMES[heb[h][0]], words[heb[h][1]]))
            continue
        i, m = marks[e]
        cp = heb[h][0] if h is not None else m
        if h is None or shape(cp) != shape(m):
            extra.append(f'{NAMES[m]} on “{word(i)}”')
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
            if cp == 0x599 and n and len(ws[n]) > 1 and i == ws[n][0]:
                i = ws[n - 1][-1]                        # pashta closes a word
            if cp == 0x59A and n + 1 < len(ws) and i == ws[n][-1]:
                i = ws[n + 1][0]                         # yetiv opens one
        new[i].append(cp)
    for i, d in enumerate(r):
        d['marks'] = new.get(i, [])
    notable = [(m, word(j), cp, w) for j, m, cp, w in differs]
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


# Where the comparison pairs the wrong words. Key: a word of the reading's first verse, and the verse.
CORRECTED = {('קֹהֶ֣לֶת', '11:3'): [(0x5A4, 'clouds', 0x5A5, 'הֶעָבִ֥ים')],
             ('קֹהֶ֣לֶת', '12:4'): []}                              # Len leaves out "when the sound of the mill is low"


def difference(items):
    """Our own note where Len's mark is not the one in the Hebrew."""
    def both(l):
        return ', '.join(l[:-1]) + ' and ' + l[-1] if len(l) > 1 else l[0]
    ours = both([f'{NAMES[m]} on “{w}”' for m, w, _, _ in items])
    theirs = both([f'{NAMES[cp]} (<span class="hebrew" lang="heb-Hebr">{h.strip("׃׀ ")}</span>)' for _, _, cp, h in items])
    return f'[foot]Len Fellman’s trōp differs here from the masoretic Hebrew text: he has {ours}, where Miqra al pi ha-Mesorah has {theirs}.[/foot]'


def render(r):
    """HTML for one verse: optional words > italics, aliyah notes, footnotes."""
    out, state = '', [False] * 4
    tags = [('<span class="instruction">', '</span>'), ('<u>', '</u>'), ('<span class="optional">', '</span>'), ('<em>', '</em>')]
    for d in r + [letter('')]:
        want = [d['note'], d['under'], d['opt'], d['it']]
        if want != state:
            first = next(i for i in range(4) if want[i] != state[i])
            for i in (3, 2, 1, 0):
                if i >= first and state[i]:
                    out, state[i] = out + tags[i][1], False
            for i in range(4):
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


def convert(odt, source):
    """source: (verses, rows, slips), from hebrew() or mam.reading()."""
    verses, rows, odd = source
    lines, frames, problems = extract.load(odt)
    lines, boxes, noted = notes.attach(lines, frames)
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
    for k, names in lead.items():
        result[k]['lead'] = [spoken(n) for n in names]
    for (first, k), items in CORRECTED.items():
        if first in ''.join(verses[order[0]]) and result.get(k, {}).get('differs'):
            c = next(c for c in result[k]['chars'] if c['differs'])
            c['differs'] = result[k]['differs'] = items
    return dict(verses=result, rows=rows, order=order, headings=headings, numbering=odd, speakers=sorted(named, key=lambda n: order.index(n[0])),
                boxes=boxes, notes=noted, problems=[p for p in problems if isinstance(p, str)],
                strays=[f'{NAMES[p[1]]}, {p[2]} inches below the word it is attached to' for p in problems if not isinstance(p, str)], absent=[k for k in order if k not in result])
