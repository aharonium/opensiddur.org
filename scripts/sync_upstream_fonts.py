#!/usr/bin/env python3
"""Compare fonts/ with the projects its fonts come from.

Reads fonts/upstreams.json. For every source with a "repo":

  policy "sync"    listed under "families". When a family's files change
                   upstream, its folder is rebuilt: the originals inside
                   {family}.zip are replaced (anything else in the ZIP is
                   kept), and {family}.woff and {family}.woff2 are made from
                   the font named by "web". A font that was edited here is
                   never overwritten; it is reported instead.
  policy "watch"   nothing is changed. Changes upstream are only reported.
  policy "pending" listed, but not checked. Change it to "sync" to add the
                   fonts.

"reviewed" is the upstream commit this folder was last compared with. The
script moves it forward, so each change is reported once.

This never touches the plugin's fonts.json. After the changed folders are
uploaded to the site, run generate_coverage.py and charmap-batch.html there
as for any replaced font.

Usage:
  python3 scripts/sync_upstream_fonts.py                 check, rebuild, write report.md
  python3 scripts/sync_upstream_fonts.py --dry-run       check only, change nothing
  python3 scripts/sync_upstream_fonts.py --only sofer    one source
  python3 scripts/sync_upstream_fonts.py --upload-dir X  also copy the changed folders to X
  python3 scripts/sync_upstream_fonts.py --table         only rewrite fonts/UPSTREAMS.md

Needs git, fonttools and brotli (so not for the web host, which has no pip).
"""
import argparse
import hashlib
import io
import json
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
FONTS = ROOT / "fonts"
MANIFEST = FONTS / "upstreams.json"
TABLE = FONTS / "UPSTREAMS.md"
FONT = re.compile(r"\.(ttf|otf)$", re.I)
LICENCE = re.compile(r"(licen[cs]e|copyright|ofl|copying|gnu-gpl)", re.I)
MAGIC = (b"\x00\x01\x00\x00", b"OTTO", b"true")


def git(repo, *args, text=True):
    done = subprocess.run(["git", "-C", str(repo), "-c", "core.quotepath=off", *args],
                          capture_output=True, check=True)
    return done.stdout.decode("utf-8", "replace") if text else done.stdout


def tree(repo, commit):
    """{path: blob hash} for one commit."""
    out = {}
    for line in git(repo, "ls-tree", "-r", "-z", commit).split("\0"):
        if line:
            meta, path = line.split("\t", 1)
            out[path] = meta.split()[2]
    return out


def blob_hash(data):
    """The hash git gives a file with these contents."""
    return hashlib.sha1(b"blob %d\0" % len(data) + data).hexdigest()


def read_zip(path):
    if not path.exists():
        return {}
    with zipfile.ZipFile(path) as archive:
        return {i.filename: (i, archive.read(i)) for i in archive.infolist() if not i.is_dir()}


def rebuild(family, web, old, new, when):
    """Write {family}.zip, .woff and .woff2. Files not in `new` keep their place and date."""
    from fontTools.ttLib import TTFont
    folder = FONTS / family
    folder.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(folder / f"{family}.zip", "w", zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for name in sorted(set(old) | set(new), key=str.lower):
            date = when if name in new else old[name][0].date_time
            info = zipfile.ZipInfo(name, date)
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            archive.writestr(info, new[name] if name in new else old[name][1])
    if web not in new:
        return  # only documents changed, so the web fonts stay as they are
    data = new[web]
    for flavor in ("woff", "woff2"):
        font = TTFont(io.BytesIO(data), recalcTimestamp=False)
        font.flavor = flavor
        font.save(folder / f"{family}.{flavor}")


def plain(text):
    """Upstream commit messages are other people's text: no @mentions, links or markup."""
    return re.sub(r"[`<>\[\]|]", " ", text).replace("@", "(at)").replace("#", "no. ")[:160]


def describe(data):
    from fontTools.ttLib import TTFont
    font = TTFont(io.BytesIO(data), lazy=True)
    version = (font["name"].getDebugName(5) or "no version").split(";")[0].strip()
    return version, set(font.getBestCmap() or {})


def compare(old, new):
    try:
        new_version, new_chars = describe(new)
        if old is None:
            return new_version
        old_version, old_chars = describe(old)
    except Exception as error:  # a damaged font must not stop the other checks
        return f"could not be read: {plain(str(error))}"
    note = new_version if old_version == new_version else f"{old_version} → {new_version}"
    lost, gained = sorted(old_chars - new_chars), sorted(new_chars - old_chars)
    for label, chars in (("**no longer has**", lost), ("adds", gained)):
        if chars:
            shown = " ".join(f"U+{c:04X}" for c in chars[:12])
            note += f"; {label} {len(chars)} character(s): {shown}" + (" …" if len(chars) > 12 else "")
    return note


def check(source, workdir, args):
    """Returns the report lines for one source."""
    repo = Path(workdir) / source["id"]
    subprocess.run(["git", "clone", "-q", "--bare", "--filter=blob:none", "--", source["repo"], str(repo)],
                   check=True, capture_output=True, timeout=600)
    head = git(repo, "rev-parse", "HEAD").strip()
    reviewed = source.get("reviewed")
    now = tree(repo, head)
    before = {}
    if reviewed:
        try:
            before = tree(repo, reviewed)
        except subprocess.CalledProcessError:
            reviewed = None
    lines, blocked = [], False
    if source.get("reviewed") and not reviewed:
        lines.append("- ⚠ upstream rewrote its history, so what changed cannot be listed. Please compare by hand.")

    if source["policy"] == "sync":
        when = tuple(int(x) for x in git(repo, "log", "-1", "--format=%cd",
                                         "--date=format-local:%Y %m %d %H %M %S", head).split())
        known = set(source.get("skip", []))
        for family, spec in source["families"].items():
            known |= set(spec["zip"].values())
            old = read_zip(FONTS / family / f"{family}.zip")
            new, notes, held = {}, [], []
            for name, upstream in spec["zip"].items():
                if upstream not in now:
                    held.append(f"`{upstream}` was renamed or removed upstream")
                    continue
                mine = blob_hash(old[name][1]) if name in old else None
                if mine == now[upstream]:
                    continue
                is_font = bool(FONT.search(upstream))
                if is_font and mine and mine != before.get(upstream) and not args.accept_upstream:
                    held.append(f"`{name}` was changed here")
                    continue
                data = git(repo, "cat-file", "blob", now[upstream], text=False)
                if is_font and data[:4] not in MAGIC:
                    held.append(f"`{upstream}` is not a font file any more")
                    continue
                new[name] = data
                if is_font:
                    notes.append(f"`{name}` ({compare(old[name][1] if name in old else None, data)})")
                elif old and mine is None and LICENCE.search(name):
                    notes.append(f"adds the missing `{name}`")
            if held:
                lines.append(f"- ⚠ **{family}** left as it is: " + "; ".join(held) + ".")
                blocked = True
            elif notes:  # a new README alone is not worth a pull request
                lines.append(f"- {'**' + family + '**' if old else '**' + family + '** (new)'}: " + ", ".join(notes))
                if not args.dry_run:
                    rebuild(family, spec["web"], old, new, when)
                    if args.upload_dir:
                        shutil.copytree(FONTS / family, Path(args.upload_dir) / family, dirs_exist_ok=True)
        for path in sorted(p for p in now if FONT.search(p) and p not in known and p not in before):
            lines.append(f"- upstream has a new font that is not listed here: `{plain(path)}`")

    if reviewed != head:
        watched = tuple(source.get("watch", [""]))
        changed = sorted(p for p in set(now) | set(before)
                         if now.get(p) != before.get(p) and p.startswith(watched)) if reviewed else []
        if source["policy"] == "watch" and changed:
            shown = ", ".join(f"`{plain(p)}`" for p in changed[:8])
            lines.append(f"- {len(changed)} file(s) changed: {shown}" + (" …" if len(changed) > 8 else ""))
        licences = [p for p in set(now) | set(before) if reviewed and now.get(p) != before.get(p)
                    and LICENCE.search(p.rsplit("/", 1)[-1]) and not FONT.search(p)]
        if licences and lines:
            lines.append("- ⚠ licence files changed, please read: " + ", ".join(f"`{plain(p)}`" for p in sorted(licences)))
        if lines and reviewed:
            subjects = git(repo, "log", "--format=%ad %s", "--date=short", f"{reviewed}..{head}").splitlines()
            lines += ["", "  Upstream's own notes:"] + [f"  - {plain(s)}" for s in subjects[:10]]
            if source["repo"].startswith("https://github.com/"):
                lines += ["", f"  [Compare upstream]({source['repo']}/compare/{reviewed[:12]}...{head[:12]})"]
        # If something was held back, keep comparing against the old commit next time.
        # A watched repo that changed only elsewhere is not news, so its pin stays put too.
        if not blocked and lines and not args.dry_run:
            source["reviewed"] = head
    return lines


def write_table(manifest):
    label = {"sync": "Updates proposed automatically", "watch": "Watched, updated by hand",
             "pending": "Ready to add"}
    out = ["# Where the fonts come from", "",
           "Made from `upstreams.json` by `scripts/sync_upstream_fonts.py --table`. Edit that file, not this one.", "",
           "Every week a GitHub job compares this folder with the projects below and, if something changed, "
           "opens a pull request. Nothing changes until it is merged, and nothing changes on the website until "
           "the changed font folders are uploaded.", ""]
    for policy in ("sync", "pending", "watch"):
        out += [f"## {label[policy]}", "", "| Fonts | Upstream | Upstream activity | Here / upstream version | Notes |",
                "|---|---|---|---|---|"]
        for s in manifest["sources"]:
            if s["policy"] == policy:
                name = re.sub(r"^https://(github\.com/)?", "", s["repo"])
                out.append(f"| {s['fonts']} | [{name}]({s['repo']}) | {s['activity']} | {s.get('versions', '')} | {s.get('notes', '')} |")
        out.append("")
    out += ["## Made or kept up by the Open Siddur Project", "", *[f"- {line}" for line in manifest["our_own"]], ""]
    out += ["## No upstream repository found", "", manifest["unconnected_note"], "", "| Fonts | Known source |", "|---|---|"]
    out += [f"| {u['fonts']} | {u['source']} |" for u in manifest["unconnected"]]
    TABLE.write_text("\n".join(out) + "\n", encoding="utf-8")


def main():
    parser = argparse.ArgumentParser(description="Compare fonts/ with its upstream projects.")
    parser.add_argument("--dry-run", action="store_true")
    parser.add_argument("--only", metavar="ID")
    parser.add_argument("--accept-upstream", action="store_true")
    parser.add_argument("--upload-dir", metavar="DIR")
    parser.add_argument("--table", action="store_true")
    parser.add_argument("--report", default="report.md")
    args = parser.parse_args()
    manifest = json.loads(MANIFEST.read_text(encoding="utf-8"))
    if args.table:
        write_table(manifest)
        return 0
    if args.only and args.only not in {s["id"] for s in manifest["sources"]}:
        parser.error(f"no source called {args.only!r} in upstreams.json")

    report, failed = [], []
    with tempfile.TemporaryDirectory() as workdir:
        for source in manifest["sources"]:
            if source["policy"] == "pending" or (args.only and source["id"] != args.only):
                continue
            try:
                lines = check(source, workdir, args)
            except (subprocess.CalledProcessError, subprocess.TimeoutExpired) as error:
                print(f"could not check {source['id']}: {error}", file=sys.stderr)
                failed.append(source["id"])
                continue
            print(f"{source['id']}: {'changes' if lines else 'nothing new'}")
            if lines:
                report += [f"### {source['fonts']}", "", *lines, ""]
    if failed:
        report += ["### Could not be reached", "", *[f"- {name}" for name in failed], ""]
    if not args.dry_run:
        MANIFEST.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
        write_table(manifest)
    Path(args.report).write_text("\n".join(report) or "Nothing new upstream.\n", encoding="utf-8")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
