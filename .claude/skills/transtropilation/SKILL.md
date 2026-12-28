---
name: transtropilation
description: Convert Len Fellman's transtropilations (cantillated English Torah readings, haftarot, megillot) on opensiddur.org from his ODT files into Unicode two-column posts with the TransTrop font. Use when asked to convert, check, correct or publish any Len Fellman post, or to work on TransTrop or English text with Hebrew cantillation marks.
---

# Converting Len Fellman's transtropilations

Len's translations set English words to the cantillation of the Hebrew. In his ODT files each mark is a small vector drawing anchored to a letter. The scripts turn the drawings into Hebrew Unicode accents, check them against the Masoretic text, and lay out the post.

## Make a post

    pip install lxml fonttools brotli
    python3 scripts/transtropilation/build.py 22479 --out /tmp/transtrop

Post IDs may be listed together; `all` does every weekly parashah not yet converted. Megillot and haftarot are made by ID too: `mam.py` fetches their Hebrew from GitHub. Input comes from the post JSON in this repo, so check that the repo is up to date first. ODTs are downloaded from archive.org, which must be an allowed domain.

Each post gives three files: `-post.html` (paste into WordPress, Text view), `-preview.html` (open in a browser) and `-report.md`.

Then, for every post:
1. Read the report. Resolve everything under "Fix before publishing" by looking at the ODT or its PDF.
2. Look at the preview, especially rows with verses named in the report.
3. Give Aharon the post file, plus a short list of what needs his eye. Don't paste the whole report.

Never write to the live site. Aharon runs the bulk updates himself, with `scripts/apply-transtropilations.php`:

1. `build.py all --out ~/transtrop-out`; read the reports; check every trōp note against Len's page (render the ODT as a PDF; the pairing of words can be wrong as well as the mark, so read Len's word against the Hebrew word too; put corrections in `CORRECTED` in `convert.py`).
2. `publish.py ~/transtrop-out ID ID ...` fills `scripts/transtropilation/posts/` and makes `transtropilations.zip`, which he uploads to his home folder on the server and extracts there.
3. From the WordPress folder: `wp eval-file ~/transtropilations/apply-transtropilations.php` lists; `apply ID ID` or `apply all` changes; `restore ID` puts back. `replace ID` changes a post that he edited on purpose. It skips a post that has been edited since the repo's JSON copy was made, keeps a backup, and stops if anything but the content changes.

Posts named in `posts/by-hand.json` (9567, 41865, 55551, 70810, 70829) are kept by Aharon on the site. Never put them in a zip: `publish.py` refuses them, and the script on the server refuses them too, even with `replace`. For a correction to one of them, give him the passage to change. Add a post to that file when he says that he has revised it himself.

The JSON in the repo must be the latest nightly copy when `publish.py` runs, or edited posts will be skipped.

## Decisions already made (Aharon, December 2026)

- Post 23622 (Terumah) is the model for layout: introduction, table, recordings, source viewer, legacy downloads. `build.py` reproduces it.
- Hebrew in one column, English in the other, using the row divisions of Tzemaḥ Yoreh's colour-coded post for the same parashah.
- Leave out Yoreh's layers and commentary, to keep his work separate. They may be added later.
- Len's grey words are optional words that fill out the melody: `<span class="optional">`. His glosses, such as "(perhaps 100 lb.)", stay in the text the same way.
- Len's translator's notes become `[foot]…[/foot]`. Most have an asterisk, but some are only small print at the end of a line, or a text box with an arrow (`notes.py` handles all of these). Notes must never appear in the translation. Without an asterisk the place is a best guess, listed in the report under "Notes to check": give Aharon each of those.
- `[end aliyah]` stays where Len put it, as `<span class="instruction">`.
- Square brackets stay: they group the English words sung to one mark.
- Some of Len's words are grey in part ("divest*ment*", "sabbath year*s*"). That is deliberate: keep it.
- Don't correct Len's wording, spelling or marks. Report egregious misspellings for review. Terumah has been published with the trōp notes; edit its live text, never a rebuild, which would undo his corrections. He corrected "died" to "dyed" in Exodus 26:31, 26:36 and 27:16 himself, and approved the same change in Vayaqhel (23998, twice).
- Where Len has a different mark from the Hebrew's, add a footnote ("Len Fellman’s trōp differs here from the masoretic Hebrew text: he has …") (Aharon, 23 December 2026). `build.py` writes one per verse and lists them in the report. Check each against Len's PDF before sending. If the comparison has paired the wrong words, correct the verse in `CORRECTED` in `convert.py`. It covers a mark set in place of another. Aharon also wants a note where a mark can't be settled (27 December 2026). Marks he left out or added, usually because of a gloss or because two Hebrew words became one phrase, stay in the report only.
- Credit the Hebrew to Seth (Avi) Kadish's Miqra al pi ha-Mesorah in the introduction.

### Parashot (24 December 2026)

- Where Tzemaḥ Yoreh's post divides a verse between rows, Len's English is divided at the same place (`DIVIDED` in `rows.py`).
- Yitro and va'Etḥanan: Len gives the Ten Commandments twice. The upper cantillation stands in the reading; the lower follows in rows of its own at the end of the table. Len counts "I am YHWH" and "There will not be for you" as two verses, so the Hebrew verse numbers from there to the end of the chapter are Len's, one more than in the Hebrew post. Each version is compared with the same cantillation in Miqra al pi ha-Mesorah. They are headed "The Ten Commandments, cantillation system no. 1 (Aseret haDibrot ta’amei ha-elyon)" and "no. 2 (… ha-taḥton)", with the same two remarks of Len’s (from va’Etḥanan) on a line below in both posts, and Len's note on his source as a footnote. His second set of verse numbers ("13a (14)") and his names and numbers for the commandments are left out.
- Spelling slips Aharon approved are corrected from `slips.py`. Others in later runs: list them and ask.
- Slips in the Hebrew posts put right in ours only: Exodus 33:4–5 in order; Leviticus 25:31 numbered once; the number of Deuteronomy 32:29.
- 140 of the 142 were published by 24 December 2026; the last two, Vayishlaḥ (22662) and Simḥat Torah (21894), are ready in `posts/`. Genesis 35:22 has two trōps, one for each way of dividing it: `two_ways` in `convert.py` takes them apart and `way_rows` in `build.py` gives each its own row, with its name in the instruction class in both columns and Len's note on the first. In Simḥat Torah the words in bold take a special melody (`SUNG`); bold is ignored in every other post.

## Haftarot, megillot and festival readings (Aharon, 23 December 2026)

- Hebrew: Miqra al pi ha-Mesorah. Its data, taken from Hebrew Wikisource, is on GitHub: `bdenckla/MAM-basics`, folder `MAM-parsed/plus`, one JSON file per book (CC BY-SA 4.0). Wikisource itself limits automated requests.
- Rows (Aharon's rule):
  - Parashot follow Tzemaḥ Yoreh's posts.
  - Megillot and Jonah follow a comparative post already on the site. `rows.py` lists which post, and its breaks.
  - Where the site has no such post, rows follow Miqra al pi ha-Mesorah: chapters and paragraph breaks for a whole book (Qohelet), paragraph breaks for a haftarah. In its data, a verse whose first field holds `פפ`, `פפפ`, `סס` or `ססס` starts a paragraph.
  - Before converting a haftarah, look for another post of the same reading with a Hebrew table.
  - Don't use Len's own breaks: many are only the tops of his pages.
- Shir haShirim (24467) was the first made this way and is the model. The others have not been built or checked yet. `build.py` reads the verses from the title; six or so titles, such as those with two rites, are refused and need their ranges given by hand.
- In Shir haShirim Len typed the speakers' names ("THE BELOVED") as hidden text, which his PDFs don't show. Aharon wants them, just before the verse number on the same line: `<span class="instruction">The Beloved:</span> <sup>8</sup>`.
- Eikhah (20739): `lamentations.py` divides chapter 3, which Len numbered in sets of three with a melody arrow in place of cantillation, into single verses. The rows keep his sets of three, as the site's other Eikhah posts do. The arrows stay. 5:21 is repeated after 5:22, as he has it. "[final melody]" and "[special melody]" are instructions. The post has four ODTs; use the English-only one, whose wording is that of the live post. The two later "stanza" files change chapter 3 to gender-neutral wording.
- Qohelet (21753), Jonah (27471), Rut (31527) and Esther (23716) are built too. A few rows begin in mid-verse, as in the posts they follow: see `DIVIDED` in `rows.py`.
- "[end of chapter melody]" is an instruction. Qohelet repeats 12:13 at the end, as Len has it.
- Len underlines the words that take a special melody (Esther, B'midbar, Mas'ei, the Song of the Sea): kept as `<u>`. His notes "*Special melody" become footnotes.
- Haftarot and festival Torah readings (24 December 2026), 78 posts, in `build.py`: `PARTS` for readings the title doesn't give plainly, `FESTIVAL` for Torah readings (Hebrew and rows from the parashah posts, with the festival's own aliyot, from Len's headings), `HEADS` for headings and his remarks on who begins and ends where, `CUT` and `ENDNOTES` in `convert.py` for files that hold more than the reading. Rows of other posts: Yom Kippur (3914), Ḥabaquq (37102), Jeremiah 1 and 2 (57379).
- Aharon corrected two titles: Miqets (22856) ends at 1 Kings 4:1, and the first day of Pesaḥ (31001) has Joshua 5:2-15.
- Write "Zion", as Len does, not the site's usual "Ẓíōn": these texts already carry many diacritics (Aharon, 23 December 2026).
- Layout of a whole book (Aharon's model: Shir haShirim, 24 December 2026; `build.py` reproduces it exactly):
  - Each chapter opens with a row of its own: "פרק א׳" and "Chapter 1", then `&nbsp;`, then the recording. The Hebrew recording goes in the Hebrew column, the transtropilation in the other. No separate Recordings section, and no chapter number before verse 1.
  - Rut's recordings hold both languages and are in the transtropilation column. Eikhah has English only; Jonah has none, so its chapter rows have headings only. Qohelet's Hebrew recordings were at the Archive but not in the old post.
- Recordings in parashot and haftarot (Aharon, 24 December 2026; `audio.py`):
  - A recording of the whole reading has its own row at the top of the table: only the link, no citation.
  - A recording of a few verses has its own row just above the first of them, dividing a row if need be: `<span class="citation">Exodus 26:1-30</span>` and the link on the next line, with no `&nbsp;` between.
  - A column with no recording is left empty, without a citation. Hebrew recordings go in the Hebrew column. One in both languages goes in the transtropilation column.
  - If the Hebrew and the English are recorded separately and there is also a recording that mixes them (Shlaḥ, 25788), the mixed one stays in a Recordings section below the table.
- Where the introduction has Len speaking in the first person, quote him: a new paragraph, `Len writes, “This translation is based on … Jonah.”`, then the credit for the Hebrew. Leave out "also my source for topic headings". `quote_len()` in `build.py` does this. Don't quote sentences we wrote from `sources.md`.
- Leave two blank lines between table rows, in every post: he finds the HTML easier to read.
- A ketiv/qere is written `[ketiv] qere`, as elsewhere on the site.
- A few readings, such as Shlaḥ (25791) and Vayishlaḥ (28445), have no break in the edition and make a single row.

## The source paragraph

It should name the sources that Len names in his ODT. `sources.md`, beside this file, lists them for every haftarah and megillah, with the sentence to use. The Torah parashot name no sources in their files. The paragraph in those posts follows Len's general list (see `sources.md`), so keep it, and tell Aharon if a note cites someone it doesn't list.

## What to know about the marks

- Len mirrored the marks for left-to-right text, so TransTrop's glyphs are mirrored too. In an ordinary Hebrew font merkha and tipḥa look swapped. Never use TransTrop for Hebrew.
- He draws pashta and qadma alike, and mahpakh and yetiv alike. The Hebrew decides which one it is, except that before a geresh, darga or telisha qetanah the curve is a qadma. Since TransTrop 1.200 (27 December 2026) the font tells them apart: mahpakh and pashta have narrower shapes, after Abbe Lyons. Qadma keeps the long curve, the mirror image of azla.
- Where the Hebrew does not settle it (a mark that the Hebrew has as yetiv, but Len has a pashta next; or as mahpakh, but no pashta follows), the Hebrew's character stays and a note says that it can be read either way.
- An upright bar below the line is silluq; at text height it is a paseq (U+05C0).
- **Don't rebuild a published post.** On 27 December 2026 the texts in `posts/` were corrected by hand against Len's pages: marks that had slid past the end of a line or down to the next one were put back on their words; tipḥa, geresh, gershayim and telisha qetanah drawn in the gap after a word were moved back to that word (mostly Numbers 19–25, Isaiah 54 and Lamentations); copies outside the margins were dropped. `extract.py` still attaches such marks to the nearest letter, so a rebuild would undo this. Edit the live text instead.
- Len's files hold stray marks: copies lying exactly on top of another, which are dropped silently, and marks attached to one word but drawn inches down the page, which are listed in the report under "Stray marks left out".
- Zarqa is U+05AE, not U+0598.
- The list of shapes is `CODE` in `extract.py`. An unknown shape is reported, never guessed: identify it from the Hebrew, then add it. The rare ones (shalshelet, qarnei farah, yeraḥ ben yomo, merkha kefulah) were identified from where they fall.
- About 7 verses in 10 match the Hebrew exactly. Most of the rest are Len's choice: a gloss with its own marks, one mark for two, or an untranslated אֵת. A verse with many mismatches in a row more likely means a missed verse number.
- The Decalogue (Exodus 20, Deuteronomy 5) has two sets of accents and will show many mismatches.

## Cantillated English by others

Purim 2021 (35786), Nevertheless She Persisted (18946), Jack Kessler's Esther (18913) and Lamentations "chapter 6" (20649) were converted from the marks already in the posts. 35786 used LatinTrop's codes. In the other three the marks had been chosen by their look in a Hebrew font, so mirrored pairs were exchanged: merkha/tipḥa, pashta or qadma/geresh, the two telishas. 18946 and 18913 were read again from the scans at archive.org. "I Have a Dream" (18599) was read from Rabbi Markus's marked pages, the King excerpts (18621) from the vector drawings in Kerem, and Len's Lamentation on the Holocaust (24841) from his PDF, in the wording of his ODT. Notes for the next version of the font are in `font-notes.md`.

These texts have no Hebrew to decide between pashta and qadma, or mahpakh and yetiv, so the sequence does (checked against the scans, 27 December 2026). After a mahpakh the curve is always a pashta, whatever follows. Before geresh, or in telisha qetanah–qadma–mahpakh, qadma–merkha–tevir and qadma–darga–tevir, it is a qadma. Kessler leaves "Haman" unmarked, so a mahpakh before it has no pashta. Merkha before etnaḥta is Rabbi Markus's own habit, and HIAS's (20649); munaḥ before silluq is HIAS's too.

Spell it "silluq", with two l's (Aharon, 27 December 2026: a dagesh is doubled, not the Academy's modern-Hebrew "siluq").

Six files in `posts/` were corrected by hand on 24 December 2026, so building them again would lose it: 23314, 25637, 26231 and 23716 (underlines that began or ended a letter short), 21440 (Len's aliyah labels, taken for verse numbers) and 23055 (his "2, 3, & 4").

The Birmingham letter (41865), the Rainbow Haftarah (9567, Kessler's marks added to the English already in the post) and the Scroll of Happenings from Nightwords (published by hand as its own post, 70829, so not in `posts/`) were read from the scans at archive.org on 24 December 2026. The marks in Nightwords are characters of a font, TeamimForNightwords, so they can be read exactly. Its Genesis passage is Everett Fox's; he has given the project permission. Rabbi Markus's two bars under a last word are silluq. By Kessler and Prager a double curve open to the right is gershayim. In all of these the telisha with its tail to the right is gedolah. The Declaration of Independence (70810) was pasted in as a new post and is not in `posts/`.

## Not settled yet

- **Topic headings.** Many of Len's files have headings from the Jerusalem Bible. They are left out of the table and listed in the report. Ask Aharon.
- **Exodus 20 and Deuteronomy 5.** Which accents to check against.

## Files

- `scripts/transtropilation/extract.py`: ODT to text and marks
- `scripts/transtropilation/notes.py`: the translator's notes
- `scripts/transtropilation/convert.py`: matching to the Hebrew, verse division, HTML
- `scripts/transtropilation/mam.py`: Hebrew and paragraph breaks from Miqra al pi ha-Mesorah
- `scripts/transtropilation/audio.py`: where recordings go in parashot and haftarot
- `scripts/transtropilation/rows.py`: row breaks for the megillot
- `scripts/transtropilation/lamentations.py`: chapter 3 of Eikhah
- `scripts/transtropilation/build.py`: the command above; also repairs renamed Archive links
- `scripts/transtropilation/publish.py`, `posts/`: the finished posts for the next bulk update, and the zip for the server
- `scripts/apply-transtropilations.php`: the WP-CLI script that puts them in the database
- `scripts/transtropilation/build_font.py`: makes TransTrop from LatinTrop and Liberation Serif
- `.transtrop` styles: `theme/atahualpa-opensiddur/css/custom-fonts.css`

After changing a script, rebuild 23622 from its content before 23 December 2026 (in git history) and compare it with the live post. Only deliberate changes should show.
