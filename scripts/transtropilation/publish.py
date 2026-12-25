"""Gather finished posts for scripts/apply-transtropilations.php.

    python3 build.py all --out ~/transtrop-out
    python3 publish.py ~/transtrop-out 22033 22053 ...

Writes posts/<id>.html and posts/manifest.json (each post's title, and the
MD5 of its content before and after), and transtropilations.zip in the output
folder: the script and the posts, ready to upload to the server.
"""
import hashlib
import json
import re
import sys
import zipfile
from pathlib import Path
import build

HERE = Path(__file__).parent
RENAMED = {22856: [('3:15-4:5', '3:15-4:1')], 31001: [('5:1-15', '5:2-15')]}      # titles corrected on 24 December 2026


def digest(text):
    """The same in apply-transtropilations.php."""
    return hashlib.md5(text.replace('\r\n', '\n').strip().encode()).hexdigest()


def main():
    out, ids = Path(sys.argv[1]).expanduser(), sorted(map(int, sys.argv[2:]))
    posts = HERE / 'posts'
    posts.mkdir(exist_ok=True)
    by_hand = json.loads((posts / 'by-hand.json').read_text(encoding='utf-8'))      # Aharon keeps these on the site himself
    if set(by_hand) & set(map(str, ids)):
        raise SystemExit('Kept by hand on the site, not to be published again: ' + ', '.join(sorted(set(by_hand) & set(map(str, ids)))))
    fellman, _ = build.load_posts()
    for i in ids:                                                 # texts by others, not among Len Fellman's
        if i not in fellman:
            d = json.loads(next((build.REPO / 'posts').rglob(f'*({i}).json')).read_text(encoding='utf-8'))
            fellman[i] = {**d, 'name': build.html.unescape(d['title'])}
    listed = posts / 'manifest.json'
    manifest = json.loads(listed.read_text(encoding='utf-8')) if listed.exists() else {}      # earlier runs stay, so they can be restored
    for i in ids:
        text = (out / f'{i}-post.html').read_text(encoding='utf-8')
        if re.search(r'(<span class="instruction">.</span>\s*){3}', text):
            raise SystemExit(f'{i}: a heading has been split into single letters')
        (posts / f'{i}.html').write_text(text, encoding='utf-8', newline='\n')
        name = re.sub(r'^\W+|: Chantable.*', '', build.html.unescape(fellman[i]['name']))
        for old, new in RENAMED.get(i, []):
            name = name.replace(old, new)
        manifest[str(i)] = dict(title=name, before=digest(fellman[i]['content_raw']), after=digest(text))
    (posts / 'manifest.json').write_text(json.dumps(dict(sorted(manifest.items())), ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    with zipfile.ZipFile(out / 'transtropilations.zip', 'w', zipfile.ZIP_DEFLATED) as z:
        z.write(HERE.parent / 'apply-transtropilations.php', 'transtropilations/apply-transtropilations.php')
        for p in sorted(posts.iterdir()):
            z.write(p, f'transtropilations/posts/{p.name}')
    print(len(ids), 'posts,', len(manifest), 'on the list')


if __name__ == '__main__':
    main()
