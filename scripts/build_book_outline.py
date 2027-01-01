#!/usr/bin/env python3
"""Build the nested contents of a book for its resource page on opensiddur.org.

Reads one of the HTML books released at github.com/opensiddur/opensiddur-projects
together with that repository and opensiddur-processor's registry of text names,
and writes the outline that the opensiddur-site plugin shows:

    plugins/opensiddur-site/data/outlines/<post ID of the resource page>.json

Usage:
    python3 scripts/build_book_outline.py BOOK.html PROJECTS_DIR PROCESSOR_DIR POST_ID --edition NAME --release TAG --by SLUG

--by is whose book it is: the last part of their profile address on
opensiddur.org (opensiddur.org/profile/paltiel-birnbaum), which is also how
opensiddur-projects names them (urn:x-opensiddur:contributor:opensiddur.org/
paltiel-birnbaum). The page links only to posts that credit them.

Each item has he and/or en (its names), and maybe posts (opensiddur.org posts of
the same text, in any version; the plugin shows those that credit the book's
author and don't show the scan of another book) and items (what is nested in it). Needs only
Python's standard library.
"""
import argparse, collections, html, json, os, re

TEXT = 'urn:x-opensiddur:text:'

# Posts whose text has a name of its own there, though it is a text with a common name
SAME_TEXT = {
    'mishnah:avot/1': [23598], 'mishnah:avot/2': [32539], 'mishnah:avot/3': [32541],
    'siddur:shabbat/shacharit/shema/yotzer_or/festival/el_barukh': [12337],
    'prayer:ribbon_kol_haolamim_adon_kol_haneshamot': [15137],
    'mishnah:avot/4': [32551], 'mishnah:avot/5': [32553], 'mishnah:avot/6': [32543],
}

# Posts filed there under the name of a different text
NOT_TEXT = {'prayer:ribbon_kol_haolamim': {15137}}

# Posts of a whole section, by its English heading, for each book's resource page
SECTIONS = {14900: {'The Song of Songs': 15069, 'Shemoneh Esreh': 20304}}


def clean(fragment):
    fragment = re.sub(r'<(span|div|aside)[^>]*class="[^"]*(?:note|footnote)[^"]*"[^>]*>.*?</\1>', '', fragment, flags=re.S)
    text = html.unescape(re.sub(r'<[^>]+>', '', fragment))
    return re.sub(r'\s+', ' ', text.replace('\u2060', '')).strip()


def nice(text):
    """Headings printed in capitals, in ordinary title case."""
    if re.search(r'[a-z]', text) and not text.islower():
        return text
    small = {'a', 'an', 'and', 'at', 'for', 'in', 'of', 'on', 'or', 'the', 'to', 'with', 'from', 'by'}
    words = re.split(r'(\s+|-|–)', text.lower())
    out = [w if (w in small and i) else w[:1].upper() + w[1:] for i, w in enumerate(words)]
    return re.sub(r'\b(Ii|Iii|Iv|Vi)\b', lambda m: m.group(0).upper(), ''.join(out))


def posts_by_text(projects):
    """Text name -> opensiddur.org posts whose subject is that text."""
    out = collections.defaultdict(set, {k: set(v) for k, v in SAME_TEXT.items()})
    for name in os.listdir(os.path.join(projects, 'project')):
        try:
            xml = open(os.path.join(projects, 'project', name, 'index.xml'), encoding='utf8').read()
        except OSError:
            continue
        post = re.search(r'<tei:idno type="opensiddur\.org">(\d+)', xml)
        if post:
            for target in re.findall(r'<j:transclude[^>]*\btarget="(%s[^"@]+)' % TEXT, xml):
                out[target[len(TEXT):]].add(int(post.group(1)))
    for name, wrong in NOT_TEXT.items():
        out[name] -= wrong
    return out


def accounts(slug):
    """opensiddur.org user IDs of a person: some have one more for each role, such as translation."""
    with open(os.path.join(os.path.dirname(__file__), '..', 'contributors', 'contributors_by_id.json'), encoding='utf8') as f:
        people = json.load(f)
    own = [p for p in people.values() if p['author_slug'] == slug]
    if not own:
        raise SystemExit('No profile on opensiddur.org is called ' + slug)
    same = [p for p in people.values() if p['base_name'] == own[0]['base_name']]
    return {'urn': 'urn:x-opensiddur:contributor:opensiddur.org/' + slug,
            'name': re.sub(r'\s*\([^)]*\)$', '', own[0]['display_name']),
            'user_ids': sorted(int(p['author_id']) for p in same)}


def labels(processor):
    out = {}
    for kind in ('prayer', 'poem'):
        with open(os.path.join(processor, 'specs', 'urn_registry', kind + '.jsonl'), encoding='utf8') as f:
            for line in f:
                j = json.loads(line)
                out[j['urn'][len(TEXT):]] = (j.get('label_he', ''), j.get('label_en', ''))
    return out


def events(book):
    """Headings and named texts in order: ('h', level, he, en) or ('t', name)."""
    pattern = re.compile(r'<h([1-6])([^>]*data-heading-level="(\d)"[^>]*)>(.*?)</h\1>|\bid="%s([^"]+)"' % TEXT, re.S)
    primary, translated = [], []
    early = []  # names of sections that have opened but shown no words yet
    last = 0

    def flush():
        # Translations follow the headings they translate; extra ones come first
        # and have no Hebrew of their own
        extra = max(len(translated) - len(primary), 0)
        for level, text in translated[:extra]:
            yield ('h', level, '', text)
        for i, (level, text) in enumerate(primary):
            en = translated[extra + i][1] if extra + i < len(translated) else ''
            if re.search('[\u05d0-\u05ea]', text):
                yield ('h', level, text, en)
            else:
                yield ('h', level, '', en or text)
        primary.clear()
        translated.clear()

    for m in pattern.finditer(book):
        gap = book[last:m.start()]
        gap = gap[gap.find('>') + 1:] if early else ''
        if early and re.search(r'\w', re.sub(r'<[^>]*>?', '', gap)):
            yield from early
            early.clear()
        last = m.end()
        if m.group(1):
            is_translation = 'head-translation' in m.group(2)
            if not is_translation and translated:
                yield from flush()
            (translated if is_translation else primary).append((int(m.group(3)), clean(m.group(4))))
        else:
            if primary or translated:
                yield from flush()
                yield from early
                early.clear()
            early.append(('t', m.group(5)))
    yield from flush()
    yield from early


def build(book, posts, names, sections):
    root = {'items': []}
    stack = [(0, root)]
    most = collections.Counter()  # text -> most parts of it printed in one place
    for e in events(book):
        if e[0] == 'h':
            _, level, he, en = e
            node = {'he': he, 'en': nice(en), 'texts': [], 'items': []}
            while stack[-1][0] >= level:
                stack.pop()
            stack[-1][1]['items'].append(node)
            stack.append((level, node))
        elif len(stack) > 1:
            kind, _, rest = e[1].partition(':')
            node = stack[-1][1]
            if kind in ('prayer', 'poem'):
                work = kind + ':' + rest.split('/')[0]
                found = [t for t in node['texts'] if t['work'] == work]
                if not found:
                    found = [{'work': work, 'posts': set(), 'parts': set()}]
                    node['texts'].append(found[0])
                    # Where it stands among the sections nested in this one
                    found[0]['at'] = len(node['items'])
                text = found[0]
                text['posts'] |= posts.get(e[1], set())
                text['parts'].add(rest.split('/')[1] if '/' in rest else '')
                most[work] = max(most[work], len(text['parts']))
            elif e[1] in SAME_TEXT:
                node['own'] = node.get('own', set()) | posts[e[1]]
            elif kind == 'mishnah':
                # Posts of a whole chapter
                node['own'] = node.get('own', set()) | posts.get(kind + ':' + '/'.join(rest.split('/')[:2]), set())

    seen = {}

    def finish(node):
        own = node.pop('own', set())
        if node['en'] in sections:
            own |= {sections[node['en']]}
        psalm = re.match(r'Psalms? (\d+)(?![\d:])', node['en'])
        if psalm:
            own |= posts.get('bible:psalms/' + psalm.group(1), set())
        texts = node.pop('texts')
        for t in texts:
            # Posts of the whole text belong here only if most of it is here, not
            # where the book prints one part of it
            if '' in t['parts'] or len(t['parts']) >= max(3, most[t['work']] / 2):
                t['posts'] |= posts.get(t['work'], set())
        scripture = re.search(r'\d:\d', node['en'])
        children = [finish(c) for c in node['items']]
        if len(texts) == 1 and not (scripture and texts[0]['posts']):
            own |= texts[0]['posts']
        else:
            for t in reversed(texts):
                he, en = names.get(t['work'], ('', ''))
                if not en or len(en) > 45:  # a description, not a name
                    en = t['work'].split(':')[1].replace('_', ' ')
                en = nice(en)
                if len(he.split()) > 5:
                    he = ' '.join(he.split()[:4]) + '…'
                if en.lower() == node['en'].lower():  # the heading already names it
                    own |= t['posts']
                    continue
                leaf = {'he': he, 'en': en}
                if t['posts']:
                    leaf['posts'] = sorted(t['posts'])
                children.insert(t['at'], leaf)
        out = {k: node[k] for k in ('he', 'en') if node[k]}
        # A section printed again later in the book has the same posts
        key = (node['he'], node['en'])
        own |= seen.get(key, set())
        seen[key] = own
        if own:
            out['posts'] = sorted(own)
        if children:
            out['items'] = children
        return out

    return [finish(n) for n in root['items']]


def main():
    a = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    for name in ('book', 'projects', 'processor'):
        a.add_argument(name)
    a.add_argument('post', type=int)
    a.add_argument('--edition', required=True)
    a.add_argument('--release', required=True)
    a.add_argument('--by', required=True)
    a = a.parse_args()
    items = build(open(a.book, encoding='utf8').read(), posts_by_text(a.projects), labels(a.processor), SECTIONS.get(a.post, {}))
    out = os.path.join(os.path.dirname(__file__), '..', 'plugins', 'opensiddur-site', 'data', 'outlines', '%d.json' % a.post)
    with open(out, 'w', encoding='utf8') as f:
        json.dump({'post': a.post, 'edition': a.edition, 'release': a.release, 'by': accounts(a.by), 'items': items}, f, ensure_ascii=False, indent=1)
        f.write('\n')

    def count(nodes):
        return sum(1 + count(n.get('items', [])) for n in nodes)

    def every(nodes):
        for n in nodes:
            yield from n.get('posts', [])
            yield from every(n.get('items', []))
    print(count(items), 'items;', len(set(every(items))), 'posts;', len(items), 'at the top level')


if __name__ == '__main__':
    main()
