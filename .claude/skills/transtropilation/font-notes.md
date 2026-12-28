# TransTrop 1.1 and the trōp in Kerem

Version 1.100 (December 2026) redraws all the trōp after the ones in Kerem, with `scripts/transtropilation/build_font.py`. To release a change: raise VERSION, build, put woff, woff2 and zip (TTF + OFL.txt) in `fonts/TransTrop`, and raise `?v=` in the @font-face of custom-fonts.css.

- Browsers shape the Hebrew marks apart from the Latin letters and pass over the anchors. Each mark is therefore drawn 450 units back, over an average vowel; the anchors only refine that in LibreOffice.
- Gershayim and merkha kefulah (1.101): the inner curve is a parallel of the outer one, 2 pt away, and shorter. Aharon asked that the two never touch.
- The marks start 0.32 em below the baseline. An underline at 0.15 em fits between them and the letters.
- Line height is 2.5em (Kerem has 2.6). The Hebrew beside it has the same.

The rest of these notes was written before that version and describes 1.001.

Aharon wanted the shapes and spacing of the trōp in Jack Kessler's "English Leyning" (Kerem, Fall 2014, pp. 25-28; PDF at archive.org, item english-leyning-bringing-new-meaning-to-the-torah-service-jack-kessler-2014) emulated closely in the next version. The trōp there are vector drawings, so they can be read exactly (pdfplumber: curves, lines, rects).

Measured in x-heights of the text font (Kerem: Minion 11.5 pt; TransTrop: marks on "o"). Position is from the baseline, up is positive. Number of examples in brackets.

| Trōp | Position, Kerem | Position, 1.001 | Size, Kerem | Size, 1.001 |
|---|---|---|---|---|
| pashta/qadma (42) | 1.96 to 2.92 | 1.47 to 2.2 | 0.88 × 0.96 | 0.75 × 0.73 |
| zaqef qatan (22) | 2.05 to 2.99 | 1.6 to 2.2 | 0.13 × 0.94 | 0.22 × 0.61 |
| mahpakh (14) | -1.38 to -0.64 | -0.74 to -0.13 | 1.15 × 0.74 | 0.96 × 0.61 |
| tipḥa (23) | -1.72 to -0.76 | -0.82 to -0.13 | 0.88 × 0.96 | 0.72 × 0.69 |
| munaḥ (25) | -1.46 to -0.74 | -0.81 to -0.13 | 0.74 × 0.72 | 0.64 × 0.67 |
| zaqef gadol (6) | 1.82 to 2.77 | 1.59 to 2.2 | 0.6 × 0.95 | 0.48 × 0.61 |
| etnaḥta (7) | -1.71 to -0.78 | -0.77 to -0.11 | 0.87 × 0.93 | 0.74 × 0.67 |
| geresh (6) | 1.87 to 2.75 | 1.46 to 2.19 | 0.96 × 0.88 | 0.77 × 0.73 |
| darga (3) | -1.54 to -0.63 | -0.72 to -0.11 | 0.81 × 0.81 | 0.65 × 0.61 |
| revia (3) | 1.52 to 2.1 | 1.47 to 2.27 | 0.58 × 0.58 | 0.63 × 0.8 |
| merkha (6) | -1.65 to -0.77 | -0.78 to -0.09 | 0.96 × 0.88 | 0.71 × 0.69 |
| pazer (2) | 1.69 to 2.56 | 1.41 to 2.19 | 0.61 × 0.87 | 0.56 × 0.79 |
| telisha gedolah (2) | 1.52 to 2.61 | 1.44 to 2.23 | 0.83 × 1.09 | 0.77 × 0.79 |
| tevir (2) | -1.39 to -0.6 | -0.79 to -0.1 | 0.78 × 0.79 | 0.71 × 0.69 |

- Kerem's marks stand clear of the letters, including below descenders. Those of 1.001 touch them, and mahpakh runs into the tail of y.
- Kerem's are heavier. Pashta, geresh, merkha and tipḥa are thick strokes with a slight bend, not hairline arcs.
- Pazer and telisha gedolah are bold; munaḥ has a heavier upright; the sof pasuq is two diamonds.
- Not in the article: gershayim, zarqa, segol, telisha qetanah, silluq, paseq, and the rare ones. Kessler's Megillah (post 18913) shows the first four in the same style.
- Marks that stand higher and lower need more line height (.transtrop is 2em now).
- TransTrop has no ↗ ↑ ↘, which Len's Lamentation (post 24841) uses.

## Version 1.200 (27 December 2026)

- Mahpakh (U+05A4) is a narrow open triangle and pashta (U+0599) an upright stem with a hook, after the marks in Abbe Lyons's haftarah from "Beyond Vietnam" (2018), at Aharon's request. Until then they had the glyphs of yetiv and qadma.
- They are exactly as tall as yetiv and qadma, which are unchanged. Qadma must keep its curve, because it is paired with azla (geresh).
- `?v=` in `custom-fonts.css` goes up with the version.

## Version 1.400 (28 December 2026)

- Qadma–azla and merkha–tipḥa are pairs that wrap a phrase, drawn as long curves. A geresh, merkha or tipḥa outside such a pair has a shorter shape: pashta in the mirror (`geresh.alone`), and the same below the line (`merkha.alone`, `tipeha.alone`). The idea is Aharon's. (1.300, with the geresh alone, was in the repository only.)
- The characters stay the same. Aharon and Claude decided against U+059D (geresh muqdam) for the single geresh, because that is another accent, of Psalms, Proverbs and Job.
- Two ways to the shapes. `calt` finds them from the marks before and after, but Chrome and LibreOffice shape the text after each mark on its own, so it doesn't work there yet; the curve stays. `ss01` asks for them: `includes/trop.php` of the plugin opensiddur-site puts `<span class="unpaired">` round the letter when a page is displayed, and `custom-fonts.css` sets `ss01` on it. In LibreOffice, choose the font as `TransTrop:ss01` for that letter.
- Never put the span in a post. To show a long curve alone, as in the table of post 35573, use `class="transtrop paired"`.
- Gershayim and merkha kefulah stay as they are.
