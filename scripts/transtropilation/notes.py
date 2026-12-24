"""Find Len's translator's notes and tie each to its place in the text.

He writes them in small print at the end of a line ("... vineyard*.   *Cf. Orlinsky"),
on a line of their own, carried over to the next line, or in a text box. Some have
no asterisk. They must never end up inside the translation.
"""
import re
import extract

DOWN, UP, ARROWS = '↙↓\uf0af', '↖↑\uf0ad', '←→↙↓↖↑\uf0ad\uf0af'
TROPE_BOX = re.compile(r'^\W*(?:shalsh[ae]let|trope)\b|^\W*$', re.I)


def letters(chars):
    return [c for c in chars if c[0].isalpha()]


def small(chars):
    l = letters(chars)
    return len(l) >= 3 and sum(c[1]['size'] < 11 for c in l) >= len(l) / 2


def clean(text):
    text = re.sub(r'\s+', ' ', text.replace('\\', '')).strip(' *\u200b' + ARROWS)
    if text.startswith('[') and ']' not in text or text.startswith('[') and text.endswith(']'):
        text = text[1:].strip(' *')
    if text.endswith(']') and '[' not in text:
        text = text[:-1]
    return text.strip(' *' + ARROWS)


def split_starred(text):
    """'*one   **two' -> [(1, 'one'), (2, 'two')]"""
    parts = re.split(r'(?:^|(?<=\s))(\*+)(?=\s*\S)', text)
    out = [(0, parts[0])] if clean(parts[0]) else []
    return out + [(len(s), t) for s, t in zip(parts[1::2], parts[2::2]) if clean(t)]


def tail_note(line):
    """Position where a note begins in this line, or None."""
    text = ''.join(c[0] for c in line)
    last = max((i for i, c in enumerate(line) if c[2]), default=-1)      # notes carry no cantillation
    for m in re.finditer(r'\*+\s*(?=[^\s*])', text):
        if m.start() > last and (not m.start() or text[m.start() - 1] in ' \t[') and small(line[m.end():]):
            return m.start() - (m.start() > 0 and text[m.start() - 1] == '[')
    if last >= 0:                                                        # no asterisk: small print after a gap
        for m in re.finditer(r'(?:\s{2,}|\t|\s←)\s*←?\s*(?=[A-Za-z])', text):
            if m.start() > last and all(c[1]['size'] < 11 for c in letters(line[m.end():])) and small(line[m.end():]):
                return m.end()
    return None


def attach(lines, frames):
    """Take the notes out of the lines and hang them on their asterisks.

    Returns (lines, unplaced boxes, things to report)."""
    found, report, boxes, previous = [], [], [], None
    lines = [list(l) for l in lines]
    first = next((n for n, l in enumerate(lines) if any(c[2] for c in l)), 0)
    for n, line in enumerate(lines):
        if n < first:
            continue
        text = ''.join(c[0] for c in line)
        m = re.search(r'\[\s*[↙↓][^\]]*\]', text)                         # "[↙trope: ...]" inside a line
        if m:
            found.append(dict(line=n, stars=0, raw=m[0], row=n + 1, x=sum(extract.width(*c[:2]) for c in line[:m.start()])))
            del line[m.start():m.end()]
        at = tail_note(line)
        if at is None:
            text = ''.join(c[0] for c in line)
            if set(text) & set(DOWN + UP) and not any(c[2] for c in line) and small(line):   # "↙ trope: ..." on its own line
                indent = next(i for i, c in enumerate(line) if c[0] in DOWN + UP)
                found.append(dict(line=n, stars=0, raw=text, row=n + (1 if set(text) & set(DOWN) else -1), x=sum(extract.width(*c[:2]) for c in line[:indent])))
                lines[n] = []
                continue
            if previous == n - 1 and found and text.strip() and not any(c[2] for c in line) and small(line) and not re.match(r'\s*[(\d]', text) \
                    and (re.search(r'\[[^\]]*$|:\s*$', found[-1]['raw']) or 'http' in text):
                found[-1]['raw'] += ' ' + text.strip()                   # the note runs on
                lines[n], previous = [], n
            continue
        raw = ''.join(c[0] for c in line[at:]).strip()
        if raw.count(']') > raw.count('[') and '*' not in raw:           # the end of a bracketed alternative
            continue
        del line[at:]
        if previous == n - 1 and found and not raw.lstrip('[').startswith('*'):
            found[-1]['raw'] += ' ' + raw
        else:
            found += [dict(line=n, stars=s, raw=t) for s, t in split_starred(raw.lstrip('['))]
        previous = n
    for n, text, row, x in frames:
        if '*' in text and text.lstrip().startswith('*'):
            found += [dict(line=row, stars=s, raw=t) for s, t in split_starred(re.sub(r'\s+', ' ', text).strip())]
        elif TROPE_BOX.search(text) or not re.search('[A-Za-z]{3}', text):
            boxes.append(text)
        else:
            row += 1 if set(text) & set(DOWN) else 0
            found.append(dict(line=n, stars=0, raw=text, row=row, x=x if set(text) & set(ARROWS) else None))
    anchors = []
    for n, line in enumerate(lines):
        if n < first or not any(c[2] for c in line):
            continue
        i = 0
        while i < len(line):
            if line[i][0] == '*':
                j = i
                while j < len(line) and line[j][0] == '*':
                    j += 1
                anchors.append(dict(line=n, char=line[i], stars=j - i, used=False, word=re.sub(r'.*\W(?=\w)', '', ''.join(c[0] for c in line[:i]))))
                del line[i + 1:j]
            i += 1
    for note in sorted(found, key=lambda x: (x['stars'] == 0, x['line'])):
        text = clean(note['raw'])
        near = [a for a in anchors if not a['used'] and a['stars'] == note['stars'] and -8 <= a['line'] - note['line'] <= 3]
        if near and note['stars']:
            a = min(near, key=lambda a: (abs(a['line'] - note['line']) + (.5 if a['line'] > note['line'] else 0)))
            for a in [a] + [b for b in near if b is not a and b['word'] == a['word'] and abs(b['line'] - a['line']) <= 2]:   # the same word starred twice
                a['used'] = True
                a['char'][1] = {**a['char'][1], 'foot': text}
            continue
        n = next((k for k in range(min(note.get('row', note['line']), len(lines) - 1), -1, -1) if any(c[2] for c in lines[k])), None)
        while lines[n][-1][0].isspace() or lines[n][-1][0] in ARROWS:
            lines[n].pop()
        at = len(lines[n])
        if note.get('x') is not None:                                    # an arrow: the word it points to
            x = at = 0
            while at < len(lines[n]) and x < note['x']:
                x += extract.width(*lines[n][at][:2])
                at += 1
            while at < len(lines[n]) and not lines[n][at][0].isspace():
                at += 1
        lines[n].insert(at, ['*', {**lines[n][at - 1][1], 'foot': text}, []])
        report.append(f'“{text}” has no asterisk; placed after “{"".join(c[0] for c in lines[n][max(0, at - 26):at]).strip()}”')
    for a in anchors:
        both = next((x for x in found if x['stars'] == a['stars'] and abs(x['line'] - a['line']) <= 2 and 'melodies' in x['raw']), None)
        if not a['used'] and both:                                       # one note, "*Special melodies", for two asterisks
            a['used'] = True
            a['char'][1] = {**a['char'][1], 'foot': clean(both['raw'])}
        if not a['used']:
            line = ''.join(c[0] for c in lines[a['line']])
            report.append(f'asterisk without a note, taken out: “{line.strip()[:60]}”')
            a['char'][1] = {**a['char'][1], 'drop': True}
    return lines, boxes, report
