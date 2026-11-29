# -*- coding: utf-8 -*-
"""
Removes computed fields from fonts.json, so it holds only hand-edited
details. As of custom-fonts-display 0.28.0 those fields live elsewhere:

  --missing-chars        removes `missingChars`. Now in data/coverage-results.json,
                          written by generate_coverage.py.
  --script-tags          removes `scriptTags`. Also in coverage-results.json.
  --style-tags           removes `styleTags`, which the plugin derives from `style`
                          on every page load (cfd_derive_style_tags()).
  --positioning-errors   MOVES `positioningErrors` into positioning-results.json,
                          as each font's "manual" list, then removes it from
                          fonts.json. The plugin shows the checker's results plus
                          the manual entries the checker can't test (maqaf,
                          t'amim, and sheva na / dagesh hazaq when the checking
                          browser lacked Unicode 18.0); for a font never checked,
                          it shows all of them. charmap-batch.html keeps "manual"
                          when it saves a new result. A font that already has a
                          "manual" list in positioning-results.json keeps it.
  --meta                 removes the computed `_meta` keys: sampleStringsVersion,
                          positioningChecked, scriptTagTitles, styleTagTitles
                          (the plugin keeps all of these itself now).
  --all                  all of the above.

Run generate_coverage.py first, and check the fonts page, before stripping
missingChars or scriptTags: until data/coverage-results.json exists, the
plugin still falls back to these fields in fonts.json.

Before writing, each file it changes is copied to <name>.bak beside it.

Usage:
    python3 strip_derived_fields.py --all
    python3 strip_derived_fields.py --all --dry-run
"""
import argparse
import json
import shutil
from pathlib import Path

HERE = Path(__file__).resolve().parent
META_KEYS = ("sampleStringsVersion", "positioningChecked", "scriptTagTitles", "styleTagTitles")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--fonts-json", type=Path, default=HERE / "data" / "fonts.json")
    ap.add_argument("--positioning-json", type=Path, default=HERE / "data" / "positioning-results.json")
    ap.add_argument("--missing-chars", action="store_true", help="remove missingChars from every font")
    ap.add_argument("--script-tags", action="store_true", help="remove scriptTags from every font")
    ap.add_argument("--style-tags", action="store_true", help="remove styleTags from every font")
    ap.add_argument("--positioning-errors", action="store_true",
                    help="move positioningErrors into positioning-results.json as 'manual'")
    ap.add_argument("--meta", action="store_true", help="remove computed _meta keys")
    ap.add_argument("--all", action="store_true", help="all of the above")
    ap.add_argument("--dry-run", action="store_true", help="report what would change, write nothing")
    args = ap.parse_args()
    if args.all:
        args.missing_chars = args.script_tags = args.style_tags = args.positioning_errors = args.meta = True
    if not (args.missing_chars or args.script_tags or args.style_tags or args.positioning_errors or args.meta):
        ap.error("nothing to do — pass --all, or one or more of --missing-chars --script-tags "
                 "--style-tags --positioning-errors --meta")

    data = json.loads(args.fonts_json.read_text(encoding="utf-8"))
    removed = {"missingChars": 0, "scriptTags": 0, "styleTags": 0}
    fields = [f for f, on in (("missingChars", args.missing_chars), ("scriptTags", args.script_tags),
                              ("styleTags", args.style_tags)) if on]
    for font in data["fonts"]:
        for field in fields:
            if font.pop(field, None) is not None:
                removed[field] += 1

    moved, kept, results = 0, [], None
    if args.positioning_errors:
        if args.positioning_json.exists():
            results = json.loads(args.positioning_json.read_text(encoding="utf-8"))
        else:
            results = {"fonts": {}}
        per_font = results.setdefault("fonts", {})
        for font in data["fonts"]:
            if "positioningErrors" not in font:
                continue
            errors = font.pop("positioningErrors") or []
            entry = per_font.setdefault(font["family"], {})
            if "manual" in entry:
                if entry["manual"] != errors:
                    kept.append(font["slug"])
                continue
            entry["manual"] = errors
            moved += 1

    meta_removed = []
    if args.meta:
        for key in META_KEYS:
            if data.get("_meta", {}).pop(key, None) is not None:
                meta_removed.append(key)

    for field in fields:
        print(f"removed {field} from {removed[field]} font(s)")
    if args.positioning_errors:
        print(f"moved positioningErrors of {moved} font(s) into {args.positioning_json.name} as 'manual'")
        if kept:
            print(f"  {len(kept)} font(s) already had a 'manual' list there, which was kept: {', '.join(kept)}")
    if args.meta:
        print("removed _meta keys: " + (", ".join(meta_removed) or "none present"))

    if args.dry_run:
        print("\n--dry-run: nothing written")
        return
    if results is not None:
        _backup(args.positioning_json)
        args.positioning_json.write_text(json.dumps(results, ensure_ascii=False, indent=2), encoding="utf-8")
    _backup(args.fonts_json)
    args.fonts_json.write_text(json.dumps(data, ensure_ascii=False, indent=2), encoding="utf-8")
    print("\nwrote " + ", ".join(p.name for p in ([args.positioning_json] if results is not None else []) + [args.fonts_json])
          + " (previous versions saved as .bak)")


def _backup(path: Path):
    if path.exists():
        shutil.copy2(path, path.with_name(path.name + ".bak"))


if __name__ == "__main__":
    main()
