#!/usr/bin/env python3
"""Turn one of Len Fellman's transtropilation posts into a Unicode, two-column post.

    python3 scripts/transtropilation/build.py 23622
    python3 scripts/transtropilation/build.py all --out /tmp/transtrop

For each post ID it writes to the output folder:
    <id>-post.html     content to paste into WordPress (Text view)
    <id>-preview.html  the same, with its fonts, to open in a browser
    <id>-report.md     everything a person should look at before publishing
"All" means every weekly Torah parashah that has a colour-coded post to take the
Hebrew from and has not been converted yet. Nothing is sent to the site.
"""
import argparse
import base64
import collections
import html
import json
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
import audio as readings
import convert
import mam
import rows

REPO = Path(__file__).resolve().parents[2]
CREDIT = 'The Hebrew text is from Rabbi Dr. Seth (Avi) Kadish\'s <em><a href="/?p=7610">Miqra al pi ha-Mesorah</a></em>.'
PLACE = re.compile(r'\((\w+) (\d+):(\d+)')


def load_posts():
    fellman, layered = {}, {}
    for p in (REPO / 'posts/readings-and-sourcetexts').rglob('*.json'):
        if 'fellman' not in p.name and 'narrative' not in p.name:
            continue
        d = json.loads(p.read_text(encoding='utf-8'))
        d['name'] = html.unescape(d['title'])
        m = PLACE.search(d['name'])
        if 'color-coded' in d['name'] and m:
            layered[m.groups()] = d
        elif 'transtrop' in d['content_raw'].lower() or 'transtropilation' in d['tags']:
            fellman[d['post_id']] = d
    return fellman, layered


def is_parashah(d):
    return 'Torah Reading for Parashat' in d['name'] and 'Haftarah' not in d['name'] and PLACE.search(d['name'])


def fetch(url, path):
    if not path.exists():
        req = urllib.request.Request(urllib.parse.quote(html.unescape(url), safe=':/%?=&()'), headers={'User-Agent': 'opensiddur-transtropilation'})
        with urllib.request.urlopen(req, timeout=90) as r:
            data = r.read()
        if data[:2] != b'PK':
            raise ValueError('the download is not an ODT file')
        path.write_bytes(data)
    return path


def archive_files(item, cache={}):
    if item not in cache:
        with urllib.request.urlopen('https://archive.org/metadata/' + item, timeout=60) as r:
            cache[item] = [f['name'] for f in json.load(r).get('files', [])]
    return cache[item]


def repair_links(content):
    """Point Archive download links at files that exist. Returns content, notes."""
    notes = []
    if 'QoheletChapter9english' in content:                  # the file is numbered 09
        content = content.replace('QoheletChapter9english', 'QoheletChapter09english')
        notes.append('recording of Qohelet 9: link repaired')
    for url in dict.fromkeys(re.findall(r'href="(https?://archive\.org/download/[^"]+\.(?:odt|pdf))"', content)):
        item, name = urllib.parse.unquote(html.unescape(url)).split('/download/', 1)[1].split('/', 1)
        files = archive_files(item)
        if name in files:
            continue
        only = 'english only' in name.lower()
        same = [f for f in files if f[-4:].lower() == name[-4:].lower() and ('english only' in f.lower()) == only]
        if len(same) == 1:
            content = content.replace(url, f'https://archive.org/download/{item}/{urllib.parse.quote(same[0])}')
            notes.append(f'link repaired: “{name}” is now “{same[0]}”')
        else:
            notes.append(f'BROKEN LINK, no single match at the Archive: “{name}”')
    return content, notes


def sections(content):
    """Pull the reusable parts out of an unconverted post."""
    parts, rest = {}, content.replace('\r\n', '\n')
    if 'simhat-torah-morning-torah-reading' in rest and 'transtrop"' not in rest:       # laid out unlike the others
        rest = rest.replace('\n\nThis is an English', '\n\n<hr />\n\nThis is an English', 1)
        m = re.search(r'\n\nPlease visit the [^\n]*', rest)
        rest = rest.replace(m[0], '', 1).replace('<h3>Recordings</h3>', '<h3>Recordings</h3>' + m[0], 1)
    m = re.search(r'(<h3>Recordings</h3>.*?)<hr\s*/?>\s*<div class="english"[^>]*>(.*?)</div>\s*<table.*</table>', rest, re.S)
    if m:                                                    # an older layout, with a plain table to replace
        before, viewer, _ = re.split(r'(\[advanced_iframe.*?\])', rest[:m.start()], maxsplit=1, flags=re.S)
        rest = f'{before}\n<hr />\n{m[2].strip()}\n\n<hr />\n\n{m[1]}\n<h3>Source</h3>\n\n{viewer}\n{rest[m.end():]}'
    m = re.match(r'\s*(?:<style.*?</style>\s*)?(?:<strong>)?DOWNLOADS?:?(?:</strong>)?:?(.*?)<hr\s*/?>', rest, re.S | re.I)
    if m:
        parts['downloads'], rest = m[1].strip(), rest[m.end():]
    pieces = re.split(r'<h3>\s*(.*?)\s*</h3>', rest)
    parts['intro'] = re.sub(r'(<hr\s*/?>|&nbsp;|\s)+$', '', pieces[0]).strip()
    parts['other'] = {}
    for name, body in zip(pieces[1::2], pieces[2::2]):
        parts['other'][name] = re.sub(r'(<hr\s*/?>|&nbsp;|\s)+$', '', body).strip()
    m = re.search(r'\s*(\[advanced_iframe[^\]]*\])', parts['intro'])
    if m and 'Source' not in parts['other']:                 # older posts have the viewer in the introduction
        parts['intro'], parts['other']['Source'] = parts['intro'].replace(m[0], ''), m[1]
    m = re.search(r'\n\s*(Please visit .*? for audio recordings.*)', parts.get('downloads', '').replace('</a>for', '</a> for'), re.S)
    if m:
        parts['downloads'] = parts['downloads'].replace('</a>for', '</a> for').replace(m[0], '').strip()
        parts['other'].setdefault('Recordings', f'<div class="english" lang="eng-Latn" style="font-size: 1.2em;">\n{m[1].strip()}\n</div>')
    return parts


MELODIES = {21894: 'The words in bold are chanted to a special melody, “the cantillation of the Creation”. The last line of each section is chanted by the congregation. '
                   'Len uses the cantillation system of Portnoy and Wolff in <em>The Art of Cantillation</em>.',
            31527: 'Len uses the cantillation system of Portnoy and Wolff in <em>The Art of Cantillation</em>.',
            23716: 'This megillah is sung to the <em>trōp</em> melodies in Joshua R. Jacobson\'s <em>Chanting the Hebrew Bible</em> (1st ed. 2002), '
                   'including special melodies for some “exceptional” verses inspired by midrash.'}        # from the head of his files


def name_sources(intro, post):
    """Put the sources that Len's file names (sources.md) in place of the general list."""
    listed = (REPO / '.claude/skills/transtropilation/sources.md').read_text(encoding='utf-8')
    m = re.search(rf'^\| {post} \|[^|]*\| (This translation[^|]*?) \|', listed, re.M)
    at = intro.find('This translation is based on')
    if m and at >= 0:
        intro = intro[:at] + re.sub(r'(?:the )?(Stone Edition Tanach|Jerusalem Bible|New English Bible|New King James Bible|Living Torah)', lambda t: '<em>The ' + t[1] + '</em>', m[1])
    if post in MELODIES:
        intro += ' ' + MELODIES[post]
    return intro


def quote_len(intro):
    """Give Len's own words, where he says "I" or "my", as a quotation (Aharon, 24 December 2026)."""
    m = re.search(r'\s*(This translation is based on the following translations:.*?\bI also use\b.*?Jonah</em>\.)', intro, re.S)
    if m:
        words = m[1].replace(', also my source for topic headings', '')          # the headings aren't in the table
        return f'{intro[:m.start()]}\n\nLen writes, “{words}”{intro[m.end():]}'
    m = re.search(r'\n\n(The goal was to create an English reading.*third melody\.)', intro, re.S)                # Eikhah
    if m:
        return f'{intro[:m.start()]}\n\nLen writes:\n\n<blockquote>{m[1]}</blockquote>{intro[m.end():]}'
    return intro


def halves(chars, opening):
    """Divide a verse where the English words "opening" begin."""
    text = ''.join(c['ch'] if len(c['ch']) == 1 and not c['foot'] else '\x00' for c in chars)
    at = text.index(opening)
    return chars[:at], chars[at:]


def portion(chars, openings, part):
    """Part '', 'b', 'c' ... of a verse that is divided between rows; openings are the words that begin b, c ..."""
    n = ' bcdef'.index(part or ' ')
    for words in openings[:n]:
        chars = halves(chars, words)[1]
    return halves(chars, openings[n])[0] if n < len(openings) else chars


def recordings(text, post):
    """Recordings of whole chapters: {chapter: {'Hebrew': url, 'English': url}}. One in both languages counts as English."""
    found = collections.defaultdict(dict)
    for url in re.findall(r'https?://[^\s"<]+\.mp3', text):
        name = urllib.parse.unquote(url).split('/')[-1]
        m = re.search(r'ch(?:apter|\.) ?0*(\d+)', name, re.I)
        if not m:
            return {}
        found[m[1]]['English' if 'english' in name.lower() else 'Hebrew'] = url
        if post == 21753:                                    # the Archive has the Hebrew too, never linked in the post
            folder, file = url.rsplit('/', 1)
            found[m[1]]['Hebrew'] = f"{folder}/{file.replace('English', 'Hebrew').replace('english', 'hebrew')}"
    return found


def row(hebrew, english):
    return '\n'.join(['<tr><td style="vertical-align:top;">', hebrew + '</td>', '', '<td style="vertical-align:top;">',
                      '<div class="english transtrop" lang="eng-Latn">', english, '</div></td></tr>'])


def chapter_row(c, audio):
    """A chapter's heading, with its recordings: the Hebrew above the Hebrew, the transtropilation above the English."""
    def cell(heading, language):
        return heading + (f'\n&nbsp;\n{audio[c][language]}' if audio.get(c, {}).get(language) else '')
    n = mam.numeral(int(c))
    n = n + '׳' if len(n) == 1 else f'{n[:-1]}״{n[-1]}'
    return row(f'<div class="liturgy" lang="heb-Hebr">\n{cell("פרק " + n, "Hebrew")}\n</div>', cell(f'Chapter {c}', 'English'))


def recording_row(english, hebrew, urls):
    """A recording, under the citation of its verses if it has one. A column without a recording is empty."""
    def cell(citation, language):
        return (f'<span class="citation">{citation}</span>\n' if citation else '') + urls[language] if language in urls else ''
    return row(f'<div class="liturgy" lang="heb-Hebr">\n{cell(hebrew, "Hebrew")}\n</div>', cell(english, 'English'))


def start_rows(rows, starts):
    """Divide a row wherever one of these verses is inside it."""
    out = []
    for heb, keys in rows:
        cuts = [n for n, k in enumerate(keys) if n and k in starts]
        if cuts:
            m = re.fullmatch(r'(<div[^>]*>\s*)(.*?)(\s*</div>)', heb, re.S)
            at = [x.start() for x in re.finditer(r'(?:<mark>[^<]*</mark>\s*)?(?:[א-ת״׳]{1,4} )?<sup>', m[2])]
            if keys[0][-1] in 'bcdef':
                at.insert(0, 0)
            if len(at) != len(keys):
                raise ValueError(f'can’t divide the row that begins at {keys[0]}')
            for a, b in zip([0] + cuts, cuts + [len(keys)]):
                part = m[2][at[a] if a else 0:at[b] if b < len(keys) else None].strip()
                if len(re.findall(r'<(?!br|/)', part)) != part.count('</'):
                    raise ValueError(f'the row that begins at {keys[0]} can’t be divided at {keys[a]} without breaking a tag')
                out.append((m[1] + part + m[3], keys[a:b]))
        else:
            out.append((heb, keys))
    return out


# Len gives the Ten Commandments twice; the headings, and his notes on his sources (Aharon, 24 December 2026)
HASCHEL = 'http://bible.ort.org/books/torahd5.asp?action=displaypage&amp;book=2&amp;chapter=20&amp;verse=2&amp;portion=17'
NAME = 'The Ten Commandments, cantillation system no. {} (<em>Aseret haDibrot ta’amei ha-{}</em>)'
ONE, TWO = NAME.format(1, 'elyon'), NAME.format(2, 'taḥton')
PUBLIC = 'Used for public reading. Silluq at (and only at) the end of each of the commandments 2 to 10.'
PRIVATE = 'Sung to the written <em>pasukim</em>, used for private reading. A silluq at the end of each conventionally-numbered short <em>pasuk</em>.'
# post: the first verse, then for each system its heading and the line below it
VERSIONS = {
    23422: ('20:2',
            (ONE + '[foot]This cantillation is taken from the Stone Edition Tanach. It is also used in ‘Navigating the Bible II’. (A recording in English by Len accompanies this file. '
             f'It is modelled on the reading by Cantor Moshe Haschel in ‘Navigating the Bible II’: <a href="{HASCHEL}">{HASCHEL}</a>)[/foot]',
             PUBLIC),
            (TWO, PRIVATE)),
    26413: ('5:6',
            (ONE, PUBLIC),
            (TWO + '[foot]Cantillation from the Stone Edition Tanach, Sefer Devarim p. 441.[/foot]',
             PRIVATE)),
}


def heading_row(hebrew, english):
    return row(f'<div class="liturgy" lang="heb-Hebr">\n<span class="instruction">{hebrew}</span>\n</div>', '<br />\n'.join(f'<span class="instruction">{x}</span>' for x in english))


WAYS = [('הטעמה מדרשית:', 'Midrashic emphasis reading (read as one verse):'),
        ('הטעמה פשוטה:', "Alternate 'simple' reading (read as two verses):")]


def way_rows(hebrew, english):
    """Genesis 35:22 twice, each reading under its name. Len's note, in a box beside both, goes with the first."""
    english = [e.strip() for e in english]
    note = re.search(r'\[foot\]Note: Verse 22.*?\[/foot\]', english[1], re.S)[0]
    english = [english[0] + note, english[1].replace(note, '')]
    label = '<span class="instruction">{}</span><br />\n'
    return [row(f'<div class="liturgy" lang="heb-Hebr">\n{label.format(names[0])}<sup>כב</sup>&nbsp;{h}\n</div>', label.format(names[1]) + e)
            for names, h, e in zip(WAYS, hebrew, english)]


def table(r, post=None, audio=None, passages=()):
    """audio: recordings() for a whole book, whose chapters then have rows of their own; None for a parashah or haftarah."""
    out = ['<table style="margin-left: auto; margin-right: auto;" class="draggable toggleable-table">',
           '<thead><tr><th style="text-align: right;">Source (Hebrew)</th><th style="text-align: left;">Transtropilation (English)</th></tr></thead>', '<tbody>']
    chapter, body = None, []
    above = collections.defaultdict(list)
    if post in VERSIONS:
        above[VERSIONS[post][0]].append(heading_row('עשרת הדברות בטעם העליון', VERSIONS[post][1]))
    for number, verse, text in HEADS:
        if number == post:
            above[verse].append(row('<div class="liturgy" lang="heb-Hebr">\n\n</div>', f'<span class="instruction">{text}</span>'.replace('&', '&amp;')))
    for verse, *rest in passages:
        above[verse].append(recording_row(*rest))
    for heb, keys in start_rows(r['rows'], above):
        body += above[keys[0]]
        cells, two_ways = [], None
        for k in keys:
            k, part = re.fullmatch(r'(.*?)([b-f]?)', k).groups()
            divided = rows.DIVIDED.get((post, k), ())[1:]
            if part:
                if divided:                                          # otherwise the whole verse is in the row above
                    cells.append(convert.render(portion(r['verses'][k]['chars'], divided, part)).removeprefix('<br />\n').strip())
            elif k in r['verses']:
                chars = r['verses'][k]['chars']
                chars = portion(chars, divided, '') if divided else chars
                c, v = k.rstrip('*').split(':')
                lead = ''.join(convert.SPEAKER.format(n) for n in r['verses'][k].get('lead', []))
                cells.append((lead if cells else lead.removeprefix('<br />\n')) + (f'{c} ' if c != chapter and audio is None else '') + f"<sup>{v}</sup>&nbsp;{convert.render(chars)}")
                chapter = c
                if k in r.get('other way', {}):
                    two_ways = r['hebrew ways'], [cells.pop(), f"<sup>{v}</sup>&nbsp;{convert.render(r['other way'][k]['chars'])}"]
        first = keys[0].rstrip('*b').split(':')
        if audio is not None:
            heb = re.sub(r'(^|\n)[א-ת״׳]+ (?=<sup>)', r'\1', heb)
            if first[1] == '1' and keys[0][-1] != 'b':
                body.append(chapter_row(first[0], audio))
        if two_ways:                                                 # each in a row of its own, after the rest of this one
            before, sup, _ = heb.partition('<sup>כב</sup>')
            assert sup and cells
            body.append(row(before.strip() + '\n</div>', ' '.join(cells)))
            body += way_rows(*two_ways)
            continue
        body.append(row(heb, ' '.join(cells)))
    if 'lower' in r:
        body.append(heading_row('עשרת הדברות בטעם התחתון', VERSIONS[post][2]))
        for n, (heb, keys) in enumerate(r['lower']['rows']):
            c = keys[0].split(':')[0]
            body.append(row(heb, ' '.join(('' if n or k != keys[0] else c + ' ') + f"<sup>{k.split(':')[1]}</sup>&nbsp;{convert.render(r['lower']['verses'][k]['chars'])}" for k in keys)))
    body = '\n\n\n'.join(body).replace('[ end ', '[end ')
    return '\n'.join(out) + '\n' + body + '\n</tbody></table>'


ALT = '<span class="optional"><em>alt. tr.:</em></span> [<span class="optional"><em>Eloheicha</em> your God\u0597</span>]'
WHO = '[<span class="optional">Who is</span> your God\u0597]'
CHANT = '<em>Chant v. 12 to the Lamentations melody</em></span>'

# Notes that ended up beside the text, and what to have instead
MOVED = [(22662, 'paragraphin the', 'paragraph in the'), (22662, 'whetherthe verse', 'whether the verse'), (22662, 'separate verses.https://judaism.stackexchange.com/questions/4904/what-is-the-proper-way-to-read-genesis-3522', 'separate verses. (<a href="https://judaism.stackexchange.com/questions/4904/what-is-the-proper-way-to-read-genesis-3522">Source</a>)'),
         (22856, '(I Kings 3:15-4:5)', '(I Kings 3:15-4:1)'), (31001, '(Joshua 3:5-7, 5:1-15, 6:1, and 6:27)', '(Joshua 3:5-7, 5:2-15, 6:1, and 6:27)'),
         (23422, ' ' + ALT, ''), (23422, WHO, WHO + '[foot]<em>alt. tr.:</em> [<em>Eloheicha</em> your God\u0597][/foot]'),
         (26289, '<span class="optional">' + CHANT, '<span class="instruction">' + CHANT),
         (26231, 'portion=43[/foot]. )', 'portion=43[/foot].')]


def compose(content, r, post):
    p, audio = sections(content), None
    if post in mam.WHOLE:
        audio = recordings(p['other'].get('Recordings', ''), post)
        if audio or not re.search('https?:', p['other'].get('Recordings', '')):
            p['other'].pop('Recordings', None)
    passages, name = [], next((n for n in p['other'] if n.startswith('Recording')), None)
    if post not in mam.WHOLE and name and '.mp3' in p['other'][name]:
        passages, stay, r['audio'] = readings.find(p['other'][name], r['order'])
        p['other'][name] = '\n\n'.join(stay)
        if not stay:
            del p['other'][name]
    p['intro'] = quote_len(name_sources(p['intro'], post))
    intro = p['intro'] if 'Miqra al pi ha-Mesorah' in p['intro'] else p['intro'] + ('\n\n' if '\n\n' in p['intro'] and 'Len writes, ' not in p['intro'] else ' ') + CREDIT
    out = [f'<div class="english" lang="eng-Latn" style="font-size: 1.2em;">\n{intro}\n</div>', '<hr />', table(r, post, audio, passages or ()), '<hr />']
    names = sorted(p['other'], key=lambda n: ('record' not in n.lower(), 'source' not in n.lower()))
    out += [f"<h3>{n}</h3>\n\n{p['other'][n]}" for n in names]
    if p.get('downloads'):
        out.append('<h3>Legacy downloads</h3>\n\n' + p['downloads'])
    text = '\n\n'.join(out) + '\n\n&nbsp;'
    for number, old, new in MOVED:
        if number == post:
            if text.count(old) != 1:
                raise ValueError(f'“{old[:40]}” is not where it was')
            text = text.replace(old, new)
    return text


def report(d, r, url, source, links):
    v = r['verses']
    ok = sum(not (x['missing'] or x['extra']) for x in v.values())
    bare = [k for k, x in v.items() if not x['english']]
    out = [f"# {d['name']}", '', f"Post {d['post_id']}. Hebrew and rows from {source}. ODT: {html.unescape(url)}", '',
           f"- {len(v)} of {len(r['order'])} verses found; {ok} match the Hebrew mark for mark",
           *([f'- {len(bare)} verses have no marks in Len’s file: {bare[0]} to {bare[-1]}'] if bare else []),
           f"- Marks: {sum(x['english'] for x in v.values())} in the English, {sum(x['hebrew'] for x in v.values())} in the Hebrew"]

    def section(title, items):
        if items:
            out.extend(['', f'## {title}', ''] + [f'- {i}' for i in items])
    section('Fix before publishing', [f'verse {k} has no English: its number is missing or mistyped in the ODT, so its words are inside the verse before' for k in r['absent']] + r['problems'])
    section('Recordings to check', r.get('audio', []))
    section('Download links', links)
    section('Slips in the source of the Hebrew, ' + source, r['numbering'])
    section('Notes added where Len’s trōp differs from the Hebrew', [f"{k}: " + re.sub('<.*?>', '', convert.difference(x['differs'])[6:-7]) for k, x in v.items() if x['differs']])
    section('Notes to check', r['notes'])
    section('Left out of the table: topic headings', [f'after {k}: {t}' for k, t in r['headings']])
    section('Speakers and melodies, shown as instructions', [f'before {k}: {n}' for k, n in r['speakers']])
    section('Left out of the table: text boxes', r['boxes'])
    section('Brackets that don’t pair up', [k for k, x in v.items() if any('brackets' in c for c in x['changes'])])
    section('Stray marks left out', r['strays'])
    section('Spacing changed', [f"{k}: {'; '.join(c for c in x['changes'] if 'brackets' not in c)}" for k, x in v.items() if any('brackets' not in c for c in x['changes'])])
    rows = [f"| {k} | {', '.join(f'{a} {b}' for a, b in x['missing']) or '–'} | {', '.join(x['extra']) or '–'} |" for k, x in v.items() if x['english'] and (x['missing'] or x['extra'])]
    if rows:
        out += ['', '## Marks that don’t pair with the Hebrew', '', 'Usually Len’s own choice or a gloss with its own marks. Kept as he placed them.', '',
                '| Verse | Hebrew mark with no match | Len’s mark with no match |', '|---|---|---|'] + rows
    return '\n'.join(out) + '\n'


def preview(d, body):
    def font(name):
        return base64.b64encode((REPO / f'fonts/{name}/{name}.woff2').read_bytes()).decode()
    body = re.sub(r'\[foot\](.*?)\[/foot\]', lambda m: f'<sup title="{html.escape(re.sub("<.*?>", "", m[1]))}">*</sup>', body, flags=re.S)
    body = re.sub(r'\[advanced_iframe.*?\]', '<p>(embedded viewer)</p>', body, flags=re.S)
    body = re.sub(r'(?m)^(https?://\S+\.mp3)$', r'<audio controls src="\1"></audio>', body)
    return f'''<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{html.escape(d['name'])}</title><style>
@font-face{{font-family:TransTrop;src:url(data:font/woff2;base64,{font('TransTrop')})}}@font-face{{font-family:Shofar;src:url(data:font/woff2;base64,{font('Shofar')})}}
body{{max-width:1150px;margin:0 auto;padding:20px;font:16px/1.5 serif}}td{{width:50%;padding:0 12px;border-top:1px solid #ddd}}
.liturgy,.transtrop{{font-size:1.5em;line-height:2em;margin-top:28px}}.liturgy{{font-family:Shofar;direction:rtl;text-align:justify}}.transtrop{{font-family:TransTrop}}
.transtrop u{{text-underline-offset:.4em;text-decoration-thickness:1px}}.optional{{color:#5f5f5f}}.instruction{{font-size:.7em;background:#f4efdc}}sup{{line-height:0}}</style></head><body><h1>{html.escape(d['name'])}</h1>{body}</body></html>'''


def ranges(name):
    """'(1 Kings 8:54-9:1)' -> '1 Kings', [((8, 54), (9, 1))]. Only plain references are understood."""
    names = {'Ovadiah': 'Obadiah', 'Zekharyah': 'Zechariah', 'Hoshea': 'Hosea', 'Malakhi': 'Malachi', 'Mikhah': 'Micah', 'Ḥabaquq': 'Habakkuk'}
    m = re.search(r'\((?:[^():]*?[:,] )?((?:[12] )?[^\W\d]+) (\d+:\d[^()\[\]]*)\)', name)
    if not m or names.get(m[1], m[1]) not in mam.BOOKS:
        raise ValueError('the reference in the title isn’t one that build.py understands')
    out, c = [], None
    for part in re.split(r'\s*(?:&|[,;]?\s+and\s|,|;)\s*', m[2]):
        p = re.fullmatch(r'(?:(\d+):)?(\d+)(?:[-–](?:(\d+):)?(\d+))?', part.strip())
        if part.strip() and not p:
            raise ValueError(f'can’t read “{part}” in the title')
        if p:
            c = int(p[1] or c)
            first = c, int(p[2])
            c = int(p[3] or c)
            out.append((first, (c, int(p[4] or p[2]))))
    return names.get(m[1], m[1]), out


# Readings that build.py can't take from the title: the book and verses of each part
PARTS = {22856: [('1 Kings', (3, 15), (4, 1))],                       # the title says 4:5; Len's text ends at 4:1
         31001: [('Joshua', (3, 5), (3, 7)), ('Joshua', (5, 2), (5, 15)), ('Joshua', (6, 1), (6, 1)), ('Joshua', (6, 27), (6, 27))],     # not 5:1
         27454: [('Hosea', (14, 2), (14, 10)), ('Micah', (7, 18), (7, 20)), ('Joel', (2, 15), (2, 27))],
         28346: [('Hosea', (11, 7), (12, 12)), ('Hosea', (12, 13), (14, 10))],
         30377: [('Isaiah', (66, 1), (66, 24))],
         30415: [('1 Kings', (7, 13), (7, 26)), ('1 Kings', (7, 40), (7, 50))],
         31254: [('Amos', (9, 7), (9, 15))],
         31257: [('Ezekiel', (20, 2), (20, 20))]}
# Headings, and Len's remarks on who begins and ends where: post, the verse below, the text
HEADS = [(21190, '21:1', 'First day of Rosh haShanah'), (21190, '22:1', 'Second day of Rosh haShanah'), (21190, '29:1', 'Maftir for both days'),
         (27454, '14:2', 'Hoshea 14:2-10'), (27454, '7:18', 'Mikhah 7:18-20'), (27454, '2:15', 'Yoel 2:15-27'),
         (28346, '11:7', 'Nusaḥ Sefarad'), (28346, '12:13', 'Nusaḥ Ashkenaz'),
         (30415, '7:13', 'Sepharadim'), (30415, '7:40', 'Ashkenazim (and for the second Shabbat of Ḥanukkah)'),
         (30373, '12:1', 'Ashkenazim begin here.'), (30397, '36:37', 'Ashkenazim continue to verse 38.'),
         (30400, '45:18', 'Sepharadim begin here.'), (30400, '46:16', 'Sepharadim continue to verse 18.'),
         (31001, '5:2', 'Sepharadim begin here.'), (31004, '23:4', 'Some begin here.'), (31018, '6:20', 'Sepharadim conclude above.'),
         (32924, '3:4', 'Ashkenazim conclude:'), (32924, '4:1', 'Sepharadim conclude:'),
         (33032, '9:22', 'Verses 22 & 23 are chanted with regular haftarah trope.')]
# Where Len's own headings begin a public reading other than the parashah's
ALIYOT = {21190: {'21:1': 'ראשון', '21:5': 'שני', '21:13': 'שלישי', '21:22': 'רביעי', '21:28': 'חמישי',
                  '22:1': 'ראשון', '22:4': 'שני', '22:9': 'שלישי', '22:15': 'רביעי', '22:20': 'חמישי', '29:1': 'מפטיר'},
          21440: {'16:1': 'ראשון', '16:7': 'שני', '16:12': 'שלישי', '16:18': 'רביעי', '16:25': 'חמישי', '16:31': 'ששי'}}
# Torah readings for festivals: the parashah posts that their Hebrew and rows come from
FESTIVAL = {21190: [('Genesis', (21, 1), (21, 34)), ('Genesis', (22, 1), (22, 24)), ('Numbers', (29, 1), (29, 6))],
            21440: [('Leviticus', (16, 1), (16, 34))],
            21894: [('Genesis', (1, 1), (2, 3))],
            21763: [('Exodus', (33, 12), (34, 26))]}


def first_book(post, k, parts):
    c = int(k.split(':')[0])
    return next(b for b, first, last in parts if first[0] <= c <= last[0])


def mark_aliyah(heb, n, name):
    at = [m.start() for m in re.finditer(r'(?:[א-ת״׳]{1,4} )?<sup>', heb)][n]
    return heb[:at] + f'<mark>{name}</mark> ' + heb[at:]


def festival(parts, layered, cache, post):
    """The Hebrew of some verses, with its rows, out of the colour-coded parashah posts."""
    verses, rows, odd = collections.OrderedDict(), [], []
    for book, first, last in parts:
        for (name, c, _), p in layered.items():
            if name != book or int(c) > first[0]:
                continue
            found, cells, notes = convert.hebrew(p['content_raw'], int(c), None, cache)
            if '%d:%d' % first in found and '%d:%d' % last in found:
                break
        else:
            raise ValueError(f'no parashah post holds {book} {first}')
        at = lambda k: tuple(map(int, re.sub('[a-f]$', '', k).split(':')))
        inside = [k for k in found if first <= at(k) <= last]
        following = next((k for k in found if at(k) > last), None)
        for heb, keys in start_rows(cells, {inside[0], following}):
            if first <= at(keys[0]) <= last:
                heb = re.sub(r'<mark>[^<]*</mark>\s*', '', heb)              # the aliyot of the parashah
                if keys[0] == inside[0] and first[1] != 1:           # the chapter, where the reading starts inside one
                    heb = re.sub(r'(?=<sup>)', mam.numeral(first[0]) + ' ', heb, count=1)
                for k, name in ALIYOT.get(post, {}).items():
                    if k in keys and book == first_book(post, k, parts):
                        heb = mark_aliyah(heb, keys.index(k), name)
                rows.append((heb, keys))
        verses.update((k, found[k]) for k in inside)
        odd += notes
    return verses, rows, odd


def hebrew_source(d, layered, cache):
    i = d['post_id']
    if i in FESTIVAL:
        return festival(FESTIVAL[i], layered, cache, i), 'the parashah posts'
    if i in PARTS:
        verses, rows = collections.OrderedDict(), []
        for book, first, last in PARTS[i]:
            v, r, _ = mam.reading(book, [(first, last)], cache, i)
            verses.update(v)
            rows += r
        return (verses, rows, []), 'Miqra al pi ha-Mesorah'
    m = is_parashah(d)
    if m:
        if m.groups() not in layered:
            raise ValueError('no colour-coded parashah post to take the Hebrew from')
        p = layered[m.groups()]
        return convert.hebrew(p['content_raw'], int(m[2]), d['post_id'], cache), f"post {p['post_id']}"
    book, parts = (mam.WHOLE[d['post_id']], None) if d['post_id'] in mam.WHOLE else ranges(d['name'])
    return mam.reading(book, parts, cache, d['post_id']), 'Miqra al pi ha-Mesorah'


def main():
    a = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    a.add_argument('posts', nargs='+', help='post IDs, or "all"')
    a.add_argument('--out', type=Path, default=Path.home() / 'transtrop-out', help='output folder (default: transtrop-out in your home folder)')
    a.add_argument('--odt', type=Path, help='use this ODT instead of downloading (one post only)')
    o = a.parse_args()
    o.out.mkdir(parents=True, exist_ok=True)
    fellman, layered = load_posts()
    ids = [i for i, d in sorted(fellman.items()) if is_parashah(d) and 'transtrop"' not in d['content_raw']] if o.posts == ['all'] else [int(i) for i in o.posts]
    failed = 0
    for i in ids:
        try:
            d = fellman.get(i)
            if d is None:
                raise ValueError('not one of Len Fellman’s transtropilation posts')
            if 'transtrop"' in d['content_raw']:
                raise ValueError('already converted')
            source, credit = hebrew_source(d, layered, o.out)
            content, fixed = repair_links(d['content_raw'])
            broken = [n.split('“')[1][:-1] for n in fixed if n.startswith('BROKEN')]
            links = [u for u in dict.fromkeys(re.findall(r'href="([^"]+\.odt)"', content))
                     if not any(b in urllib.parse.unquote(html.unescape(u)) for b in broken)]
            if not links and not o.odt:
                raise ValueError('no working ODT link')
            links.sort(key=lambda u: 'english only' not in urllib.parse.unquote(u).lower())
            url = links[0] if links else '(given by hand)'
            try:
                odt = o.odt or fetch(url, o.out / f'{i}.odt')
            except urllib.error.HTTPError as e:
                raise ValueError(f'the ODT link is broken ({e.code}): {html.unescape(url)}')
            r = convert.convert(odt, source, i, o.out)
            body = compose(content, r, i)
            (o.out / f'{i}-post.html').write_text(body, encoding='utf-8')
            (o.out / f'{i}-preview.html').write_text(preview(d, body), encoding='utf-8')
            (o.out / f'{i}-report.md').write_text(report(d, r, url, credit, fixed), encoding='utf-8')
            ok = sum(not (x['missing'] or x['extra']) for x in r['verses'].values())
            print(f"{i}  {len(r['verses'])}/{len(r['order'])} verses, {ok} exact  {d['name'][2:70]}")
        except (ValueError, OSError) as e:
            failed += 1
            print(f'{i}  NOT DONE: {e}')
    sys.exit(bool(failed))


if __name__ == '__main__':
    main()
