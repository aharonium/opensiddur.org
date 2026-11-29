# -*- coding: utf-8 -*-
"""
Computes, per font, which characters in the abgad + sample-script strings
that font's own cmap table doesn't contain, and writes the results to
data/coverage-results.json. custom-fonts-display.php reads that file for
both the per-line "Missing from this line" lists and the per-character
gray-out on the abgad/sample lines.

As of custom-fonts-display 0.28.0 this script NEVER writes fonts.json:
fonts.json holds only hand-edited details, and this script only reads it
for the list of fonts. Everything computed from a font file goes to
coverage-results.json; diacritic-positioning results live in
positioning-results.json (saved by charmap-batch.html). The plugin reads
all three.

PURE PYTHON STANDARD LIBRARY ONLY — no fontTools, no pip install, nothing
beyond `python3` itself (font_io.py, imported below, is the same). See
font_io.py's docstring for why (WOFF1/zlib vs. WOFF2/Brotli).

SAMPLE_STRINGS_VERSION: bump this — and CFD_SAMPLE_STRINGS_VERSION in
custom-fonts-display.php — every time ABGAD or SAMPLE_LINES changes below,
or the shape of missingChars changes. Each font's entry records the
version it was computed against; the plugin ignores an entry whose
version doesn't match its own, so forgetting to re-run this script after
an edit fails safe (no gray-out) instead of failing silently wrong.

Each font's entry in coverage-results.json holds:
- `missingChars`: per sample line (plus "abgad"), the characters the font
  lacks, each with its codepoint and Unicode name.
- `scriptTags`: from complete coverage of the Latin (simple), Latin
  (extended), Yiddish and Ladino sample lines — powers the Script filter.
- `fontVersion`/`fontVersionDate`: read from the font's own name-table
  nameID 5 ("Version string"). The plugin shows fonts.json's hand-edited
  `version` when it has one, and falls back to this when it's empty.
- `file`/`fileSize`/`fileModified`: which file was read (the .woff, else
  .ttf/.otf) and its size and date. If the file on the server no longer
  has that size, the plugin treats the entry as out of date and shows no
  gray-out for that font until this script is run again — so replacing a
  font file can't leave the page describing the old one.

Usage (all paths default to this plugin's own data/ folder):
    python3 generate_coverage.py \
        --fonts-dir /home/varadyne/public_html/opensiddur/wp-content/uploads/fonts

    # only some fonts (comma-separated slugs); other entries are kept
    python3 generate_coverage.py --fonts-dir ... --only simple-clm

    # show what would change without writing anything
    python3 generate_coverage.py --fonts-dir ... --dry-run

`--fonts-dir` is the folder holding {family}/{family}.woff for every font
(the site's /wp-content/uploads/fonts, or a local copy of it). See
--inspect below for troubleshooting a font that doesn't process cleanly.
"""
import argparse
import json
import re
import struct
import sys
import unicodedata
from datetime import datetime, timezone
from pathlib import Path

import font_io

# Bump alongside CFD_SAMPLE_STRINGS_VERSION in custom-fonts-display.php
# whenever ABGAD or SAMPLE_LINES changes — see module docstring.
SAMPLE_STRINGS_VERSION = 11

# Must match CFD_ABGAD and cfd_sample_lines() in custom-fonts-display.php
# exactly — coverage arrays are positional, so any drift here silently
# mis-colors glyphs (see SAMPLE_STRINGS_VERSION above).
ABGAD = ("\u05d0 \ufb21 \u05d1\u05f3 \u05d2 \u05d3 \ufb22 \u05d4 \ufb23 \u05d5 \u05d6 \u05d7 \u05d8 "
         "\u05d9 \u05ef \u05db \u05db\u05c7 \ufb24 \u05da \u05dc \ufb25 \u05de\u05be\u05dd \ufb26 "
         "\u05e0 \u05c6 \u05df \u05e1 \ufb20 \u05e2 \u05e4 \u05e3 \u05e6 \u05e5 \u05e7\u05f4 "
         "\u05e8 \ufb27 \u05e9 \u05ea \ufb28\u05c3")

SAMPLE_LINES = {
    'Numerals & Mathematical Operators': '№ ∅ ☉ 0 ¼ ½ ¾ 1 2 3 4 5 6 7 8 9 Ⅰ Ⅱ Ⅲ Ⅳ Ⅴ Ⅵ Ⅶ Ⅷ Ⅸ Ⅹ Ⅼ Ⅽ Ⅾ Ⅿ ℸ ℷ ℶ ℵ ∞ ≈ ﬩ × ° ≠ ₪',
    'Punctuation': '« » “ ⹂ „ ” ‽ ; : ⸿ § ¶ ☜ ☞ ☝ ☟ ◦ · ▪ ⹝ ⸗ — – ‒ ⁂ ◌ ❦ ❧',
    'Miscellaneous Symbols': '✍︎ 👂︎ 💬︎ 🧏︎ 🗣︎ 🤦︎ 🧎︎ 🧘︎ ☠︎',
    'File Symbols': '🗀︎ 🕮︎ 📖︎ 📜︎ 📃︎ 🗍︎ 📚︎ 🗎︎ 🗐︎',
    'Religious Signifiers': '🖖︎ 🪬︎ ✡︎ 🔯︎ 🟌︎ ꙳︎ 🕍︎ 🕎︎ 🧿︎ ⌘︎ ☥︎ ⚕︎ ☤︎ ⚚︎ ☬︎ ☸︎ ֍︎ ֎︎ ࿋︎ ☩︎ ۞︎ ﷻ︎ ☯︎ 🔥︎ ♛︎ ⚡︎',
    'Meteorology, Astronomy, and Angelology': '☁︎ ⛈︎ ☔︎ 🌈︎ 🌀︎ ☄︎ 🪐︎ 🌌︎ 🎡︎ 🌐︎ 🗺︎ ☀︎ 🌑︎ 🌒︎ 🌓︎ 🌔︎ 🌕︎ 🌖︎ 🌗︎ 🌘︎ ☽︎ ☾︎ ☿︎ 🌟︎ ♁︎ ⚔︎ ♃︎ ♄︎ ♅︎ ♆︎ ♇︎ ♈︎ ♉︎ ♊︎ ♋︎ ♌︎ ♍︎ ♎︎ ♏︎ ♐︎ ♑︎ ♒︎ ♓︎ ⛎︎',
    'Gender Symbols': '⚲︎ ♀︎ ♂︎ ⚥︎ ⚧︎',
    'Latin (simple)': 'Aa Bb Cc Dd Ee Ff Gg Hh Ii Jj Kk Ll Mm Nn Oo Pp Qq Rr Ss Tt Uu Vv Ww Xx Yy Zz',
    'Latin (extended)': 'Ăă Ââ Ḇḇ Éé Èè Ɛɛ Əə Ȝȝ Ŋŋ Ḥḥ ʰ Ḳḳ Ƙƙ Íí Ōō Šš Śś Ṭṭ þ Ūū Ẓẓ',
    'Yiddish': 'אַ אָ װ ױ יִ (יִ) ײ ײַ (ײַ) בֿ כֿ פֿ',
    'Ladino': 'ﭏ בﬞ גﬞ דﬞ זﬞ טﬞ פﬞ ףﬞ קﬞ שﬞ',
}



_VERSION_NUM_RE = re.compile(r"[Vv]ersion\s+([0-9]+\.[0-9]+(?:\.[0-9]+)?)")
_LEADING_NUM_RE = re.compile(r"^\s*([0-9]+\.[0-9]+(?:\.[0-9]+)?)")
_ISO_DATE_RE = re.compile(r"(\d{4}-\d{2}-\d{2})")
_YEAR_RE = re.compile(r"(19|20)\d{2}")


def parse_version_string(raw: str):
    """'Version 2.001;PS 002.001;hotconv 1.0.70;...' -> ('2.001', None)
    '1.10;2019-03-02' -> ('1.10', '2019-03-02')
    Best-effort: some fonts embed no date at all, in which case the
    second element is None — that's expected, not an error."""
    version = None
    m = _VERSION_NUM_RE.search(raw)
    if m:
        version = m.group(1)
    else:
        m2 = _LEADING_NUM_RE.match(raw)
        if m2:
            version = m2.group(1)

    date = None
    dm = _ISO_DATE_RE.search(raw)
    if dm:
        date = dm.group(1)
    else:
        ym = _YEAR_RE.search(raw)
        if ym:
            date = ym.group(0)

    return version, date


def _codepoints_of(text: str) -> set:
    return {ord(c) for c in text if c != " "}


def script_tags_for(codepoints: set) -> list:
    """Every font in this catalogue supports Hebrew by definition, so
    that's not worth its own tag. Every axis here is derived the same
    way — full coverage of a specific named sample line, not a
    separately-maintained constant — so a line's content is the single
    source of truth for both what's displayed and what's required for
    its tag. "Latin (simple)" happens to be exactly the 52 basic A-Za-z
    letters, same as the old hardcoded BASIC_LATIN_LETTERS check this
    replaces. Multiple tags can apply at once — a font can be both
    "hebrew-latin" and "yiddish", for instance."""
    tags = ["hebrew-latin"] if _codepoints_of(SAMPLE_LINES["Latin (simple)"]) <= codepoints else ["hebrew-only"]
    if _codepoints_of(SAMPLE_LINES["Latin (extended)"]) <= codepoints:
        tags.append("latin-extended")
    if _codepoints_of(SAMPLE_LINES["Yiddish"]) <= codepoints:
        tags.append("yiddish")
    if _codepoints_of(SAMPLE_LINES["Ladino"]) <= codepoints:
        tags.append("ladino")
    return tags


SCRIPT_TAG_TITLES = {
    "hebrew-latin": "Latin (simple)",
    "hebrew-only": "Hebrew only",
    "latin-extended": "Latin (extended)",
    "yiddish": "Yiddish",
    "ladino": "Ladino",
}


def missing_chars_for(codepoints: set, text: str, seen: set) -> list:
    """Character/codepoint/name for each char in `text` NOT in `codepoints`
    — this is what powers the "Missing Characters" line the plugin
    renders, AND (as of schemaVersion 0.9.0) the only data source for
    per-character gray-out too — see cfd_missing_codepoint_set() in
    custom-fonts-display.php. `seen` is shared across all calls for one
    font (abgad + every sample line) so a codepoint appearing in more
    than one string is only reported once, not once per string.
    unicodedata.name() is stdlib — no external character-name database
    needs fetching."""
    out = []
    for ch in text:
        cp = ord(ch)
        # variation selectors (VS15 U+FE0E used for text/line-art
        # presentation, per the site's own convention of following an
        # emoji entity with &#xFE0E;) are invisible selectors, not glyphs
        # — a font lacking one in its cmap has no visible-rendering
        # consequence, so don't clutter the missing-characters list with it
        if cp in codepoints or ch == " " or cp in seen or 0xFE00 <= cp <= 0xFE0F:
            continue
        seen.add(cp)
        try:
            name = unicodedata.name(ch)
        except ValueError:
            name = None  # unassigned/unnamed codepoint — rare here
        out.append({"char": ch, "codepoint": f"U+{cp:04X}", "name": name})
    return out


HERE = Path(__file__).resolve().parent


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--fonts-json", type=Path, default=HERE / "data" / "fonts.json",
                    help="the font list (read only); default: data/fonts.json")
    ap.add_argument("--fonts-dir", type=Path,
                    help="folder holding {family}/{family}.woff for every font")
    ap.add_argument("--coverage-json", type=Path, default=HERE / "data" / "coverage-results.json",
                    help="where to write the results; default: data/coverage-results.json")
    ap.add_argument("--only", help="comma-separated slugs to (re)compute; default: all")
    ap.add_argument("--inspect", type=Path, metavar="FONT_FILE",
                    help="diagnostic mode: dump this font's cmap subtables "
                         "(platform/encoding/format) and exit — no fonts.json needed")
    ap.add_argument("--dry-run", action="store_true",
                    help="report what would change, but don't write coverage-results.json")
    args = ap.parse_args()

    if args.inspect:
        inspect_font(args.inspect)
        return
    if not args.fonts_dir:
        ap.error("--fonts-dir is required unless using --inspect")

    fonts = json.loads(args.fonts_json.read_text(encoding="utf-8"))["fonts"]
    only = set(args.only.split(",")) if args.only else None
    if only:
        unknown = only - {f["slug"] for f in fonts}
        if unknown:
            ap.error("not a slug in fonts.json: " + ", ".join(sorted(unknown)))

    if args.coverage_json.exists():
        coverage = json.loads(args.coverage_json.read_text(encoding="utf-8"))
    else:
        coverage = {"fonts": {}}
    old = coverage.get("fonts", {})
    families = [f["family"] for f in fonts]

    entries = compute_coverage(args.fonts_dir, fonts, only)

    # Keep entries for fonts not recomputed this run; drop fonts no longer in fonts.json
    new_fonts = {}
    for fam in families:
        if fam in entries:
            new_fonts[fam] = entries[fam]
        elif fam in old:
            new_fonts[fam] = old[fam]
    dropped = sorted(set(old) - set(families))

    out = {
        "generatedAt": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "sampleStringsVersion": SAMPLE_STRINGS_VERSION,
        "fonts": new_fonts,
    }

    changed = [fam for fam in entries if _comparable(old.get(fam)) != _comparable(entries[fam])]
    print(f"\n{len(entries)} font(s) computed; {len(changed)} changed since the last run"
          + (f"; {len(dropped)} dropped (no longer in fonts.json): {', '.join(dropped)}" if dropped else ""))
    for fam in changed:
        print(f"  {fam}: {_describe_change(old.get(fam), entries[fam])}")

    # The plugin shows fonts.json's version when it has one; point out where it disagrees with the file
    for f in fonts:
        e = entries.get(f["family"])
        if e and e.get("fontVersion") and f.get("version") and f["version"] != e["fontVersion"]:
            print(f"  note: {f['slug']}: fonts.json says version {f['version']!r}, "
                  f"the font file says {e['fontVersion']!r}")

    if args.dry_run:
        print(f"\n--dry-run: {args.coverage_json} not written")
    else:
        args.coverage_json.write_text(json.dumps(out, ensure_ascii=False, indent=2), encoding="utf-8")
        print(f"\nwrote {args.coverage_json}")


def _comparable(entry):
    """An entry without the fields that change on every run (dates)."""
    if not entry:
        return None
    return {k: v for k, v in entry.items() if k not in ("computedAt", "fileModified")}


def _describe_change(old, new):
    if not old:
        return "new"
    parts = []
    if old.get("fileSize") != new.get("fileSize"):
        parts.append(f"font file {old.get('fileSize')} -> {new.get('fileSize')} bytes")
    o = {m["codepoint"] for v in (old.get("missingChars") or {}).values() for m in v}
    n = {m["codepoint"] for v in (new.get("missingChars") or {}).values() for m in v}
    if n - o:
        parts.append("now missing " + " ".join(chr(int(c[2:], 16)) for c in sorted(n - o)))
    if o - n:
        parts.append("no longer missing " + " ".join(chr(int(c[2:], 16)) for c in sorted(o - n)))
    if old.get("scriptTags") != new.get("scriptTags"):
        parts.append(f"script tags {old.get('scriptTags')} -> {new.get('scriptTags')}")
    if old.get("sampleStringsVersion") != new.get("sampleStringsVersion"):
        parts.append(f"sample strings v{old.get('sampleStringsVersion')} -> v{new.get('sampleStringsVersion')}")
    if old.get("fontVersion") != new.get("fontVersion"):
        parts.append(f"font version {old.get('fontVersion')} -> {new.get('fontVersion')}")
    return "; ".join(parts) or "updated"


def compute_coverage(fonts_dir: Path, fonts, only):
    """Returns {family: entry} for every font whose file could be read."""
    entries, skipped, warnings = {}, [], []
    now = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    for font in fonts:
        if only and font["slug"] not in only:
            continue

        font_path, warning = font_io.find_font_file(fonts_dir, font["family"])
        if warning:
            warnings.append((font["slug"], warning))
        if font_path is None:
            skipped.append((font["slug"], "no .woff/.ttf/.otf found"))
            continue

        try:
            codepoints = font_io.font_codepoints(font_path)
        except Exception as e:
            skipped.append((font["slug"], f"{font_path.name}: {e}"))
            continue

        if not codepoints:
            skipped.append((font["slug"], f"{font_path.name}: no usable cmap subtable found "
                                          f"(run --inspect {font_path} to see what it does have)"))
            continue

        # missingChars is a dict keyed by sample-line label (plus "abgad");
        # each line gets its own dedup set, so a codepoint missing from two
        # lines is reported under both and each line's list is complete.
        missing = {"abgad": missing_chars_for(codepoints, ABGAD, set())}
        for label, text in SAMPLE_LINES.items():
            missing[label] = missing_chars_for(codepoints, text, set())

        stat = font_path.stat()
        entry = {
            "file": font_path.name,
            "fileSize": stat.st_size,
            "fileModified": datetime.fromtimestamp(stat.st_mtime, timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
            "computedAt": now,
            "sampleStringsVersion": SAMPLE_STRINGS_VERSION,
            "scriptTags": script_tags_for(codepoints),
            "missingChars": missing,
        }

        # The font's own version string (name ID 5), e.g. "Version 2.001;..."
        try:
            names = font_io.font_name_table(font_path)
        except Exception:
            names = {}
        raw_version = names.get(font_io.NAME_ID_VERSION)
        if raw_version:
            version, date = parse_version_string(raw_version)
            if version:
                entry["fontVersion"] = version
            if date:
                entry["fontVersionDate"] = date

        entries[font["family"]] = entry

    if warnings:
        print(f"\n{len(warnings)} processed via a case-insensitive fallback — fix fonts.json:", file=sys.stderr)
        for slug, msg in warnings:
            print(f"  {slug}: {msg}", file=sys.stderr)
    if skipped:
        print(f"\nskipped {len(skipped)} (their previous entries, if any, are kept):", file=sys.stderr)
        for slug, reason in skipped:
            print(f"  {slug}: {reason}", file=sys.stderr)
    return entries


def inspect_font(path: Path):
    if not path.exists():
        print(f"'{path}' does not exist according to Python — this is worth trusting over a "
              f"visual read of the path, since lookalike characters or stray whitespace in a "
              f"filename are easy to miss by eye but exact-match here.")
        parent = path.parent
        if parent.is_dir():
            print(f"\nActual contents of {parent}:")
            for entry in sorted(parent.iterdir()):
                print(f"  {entry.name!r}")
        else:
            print(f"\n{parent} doesn't exist either. Contents of {parent.parent}:")
            if parent.parent.is_dir():
                for entry in sorted(parent.parent.iterdir()):
                    print(f"  {entry.name!r}")
        return

    data = path.read_bytes()
    print(f"{path.name}: {len(data)} bytes, header: {data[:16].hex()}  (first 4 bytes as text: {data[:4]!r})")
    if data[:4] not in (b"wOFF", b"wOF2", b"\x00\x01\x00\x00", b"OTTO", b"true", b"typ1"):
        print("^ that signature doesn't match WOFF1, WOFF2, or raw TTF/OTF — this file likely "
              "isn't a font this script (or any font loader) can read as-is. Common culprits: "
              "an .eot file saved with a .woff extension, a corrupted/truncated download, or an "
              "HTML error page saved in place of the real font.")
        return

    try:
        tables = font_io.load_tables(path)
    except Exception as e:
        print(f"signature looked valid but parsing still failed: {e}")
        return
    print(f"{len(tables)} table(s): {sorted(t.decode('latin-1') for t in tables.keys())}")
    if b"cmap" not in tables:
        print("no 'cmap' table at all — this font can't drive coverage detection")
        return
    cmap_data = tables[b"cmap"]
    version, num_tables = struct.unpack(">HH", cmap_data[:4])
    print(f"cmap: version={version} numTables={num_tables}")
    pos = 4
    for i in range(num_tables):
        platform_id, encoding_id, offset = struct.unpack(">HHI", cmap_data[pos:pos + 8])
        pos += 8
        fmt = struct.unpack(">H", cmap_data[offset:offset + 2])[0]
        supported = "supported" if fmt in font_io.FORMAT_PARSERS else "NOT SUPPORTED by this script"
        print(f"  subtable {i}: platform={platform_id} encoding={encoding_id} "
              f"format={fmt} offset={offset}  [{supported}]")


if __name__ == "__main__":
    main()