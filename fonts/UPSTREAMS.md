# Where the fonts come from

Made from `upstreams.json` by `scripts/sync_upstream_fonts.py --table`. Edit that file, not this one.

Every week a GitHub job compares this folder with the projects below and, if something changed, opens a pull request. Nothing changes until it is merged, and nothing changes on the website until the changed font folders are uploaded.

## Updates proposed automatically

| Fonts | Upstream | Upstream activity | Here / upstream version | Notes |
|---|---|---|---|---|
| Vilna Sofer, Vilna Classic, Frank Sofer, Hadassah, Mekorot Rashi, Sofer Stam Ashkenaz, Sofer Stam Sefarad, Sofer Stam Sefarad Classic, and the Sofer versions of Keter Aram Tsova, Keter YG, Shofar, Taamey Ashkenaz, Taamey David, Frank Ruehl, David Libre, Noto Serif Hebrew, Noto Rashi Hebrew and DejaVu Sans | [soferbooks/sofer-fonts](https://github.com/soferbooks/sofer-fonts) | Active (Dec 2026) | version numbers are not raised; compared by file | Maintained by Mordechai Shaliehsaboo. Names are sometimes reused for new letters, so look at the fonts before merging. Fonts under "skip" are ones this folder does not carry: the Sofer versions of Simple CLM (merged by hand into the Open Siddur build). |

## Ready to add

| Fonts | Upstream | Upstream activity | Here / upstream version | Notes |
|---|---|---|---|---|
| TzviScript Block and Cursive (16 fonts) | [Hbleiberg/TzviScript](https://github.com/Hbleiberg/TzviScript) | Active, new (Dec 2026) | — / Block 1.006, Cursive 1.003 | Harrison Bleiberg, SIL OFL 1.1 with Reserved Font Names. To add: change "pending" to "sync", run the check, and add the fonts to the plugin's fonts.json. The web page would show the Solid font; all eight of each family are in the ZIP. |

## Watched, updated by hand

| Fonts | Upstream | Upstream activity | Here / upstream version | Notes |
|---|---|---|---|---|
| Aharoni, Caladings, David, Drugulin, Ellinia, Hadasim, Miriam, Miriam Mono, Nachlieli, Simple, Stam Ashkenaz, Stam Sefarad, Yehuda (all CLM); originals of Frank Ruehl, Keter YG and Shofar | [Culmus/hebrew-fonts](https://github.com/Culmus/hebrew-fonts) | Occasional (Aug 2024) | 0.140 / 0.140 (Caladings 0.133; Stam Ashkenaz and Sefarad 0.110) | Maxim Iorsh's own repository. It holds FontForge sources, not finished fonts, so take the fonts from the SourceForge release. Improvements to Simple CLM can be offered here as a pull request. |
| Anka, Comix No2, Dorian, Farissol, Gan, Gladia, Hillel, Horev, Journal, Ktav Yad, Lulav, Ozrad, Trashim (all CLM) | [Culmus/fancy-fonts](https://github.com/Culmus/fancy-fonts) | Empty so far (May 2025) |  | Set up by Maxim Iorsh, with only a licence file in it. Watched in case fonts arrive. |
| Taamey Frank CLM, and the marks of every Sofer font | [bdenckla/MAM-basics](https://github.com/bdenckla/MAM-basics) | Active (Dec 2026) | 0.110 / not compared | Ben Denckla's Taamey D, a corrected Taamey Frank CLM. Frank Sofer is made from it. |
| Noto Sans Hebrew, Noto Serif Hebrew, Noto Rashi Hebrew | [notofonts/hebrew](https://github.com/notofonts/hebrew) | Active (Oct 2026) | Sans 3.001 / 3.001; Serif 2.004 / 2.004; Rashi 1.007 / 1.007 | Sources only; finished fonts are attached to its releases. Serif and Rashi are here in the Sofer version. |
| Arimo | [googlefonts/arimo](https://github.com/googlefonts/arimo) | Active (Nov 2026) | 1.33 / 1.33 |  |
| Tinos | [googlefonts/tinos](https://github.com/googlefonts/tinos) | Active (Nov 2026) | 1.23 / 1.340 | Held at 1.23: in 1.340 the vowels and other marks are drawn off their letters (checked Dec 2026). |
| Cousine | [googlefonts/cousine](https://github.com/googlefonts/cousine) | Active (Jun 2026) | 1.241 / 1.241 |  |
| Frank Ruhl Libre | [Fontef/frankruhllibre](https://github.com/Fontef/frankruhllibre) | Quiet (Feb 2024) | 6.004 / 6.004 |  |
| David Libre | [meirsadan/david-hofshi](https://github.com/meirsadan/david-hofshi) | Quiet (Feb 2024) | 1.100 / 1.100 | Here in the Sofer version. |
| Heebo | [OdedEzer/heebo](https://github.com/OdedEzer/heebo) | Quiet (Nov 2023) | 3.100 / 3.100 |  |
| Miriam Libre | [simoncozens/miriam-libre](https://github.com/simoncozens/miriam-libre) | Quiet (Apr 2024) | 2.000 / 2.000 | The version Google Fonts uses. Michal Sahar's original (MichalSahar/Miriam-Libre) stopped at 1.000. |
| Rubik | [googlefonts/rubik](https://github.com/googlefonts/rubik) | Quiet (Jun 2023) | 2.300 / 2.300 | Upstream ships only variable fonts. The separate weights in the ZIP and the web font are made from them. |
| IBM Plex Sans Hebrew | [IBM/plex](https://github.com/IBM/plex) | Active; Hebrew unchanged since Jun 2024 | 1.3 / 1.3 |  |
| Gveret Levin | [AlefAlefAlef/gveret-levin](https://github.com/AlefAlefAlef/gveret-levin) | Quiet (Nov 2025) | 2.000 / 2.000 | Published by AlefAlefAlef itself. |
| Assistant | [TypeNetwork/Assistant](https://github.com/TypeNetwork/Assistant) | Quiet (font files); maintained | 3.000 / 3.000 | The version Google Fonts uses. Ben Nathan's original (hafontia-zz/Assistant) stopped at 2.001. |
| Amatic SC, Amatica SC | [googlefonts/AmaticSC](https://github.com/googlefonts/AmaticSC) | Quiet (Feb 2025) | SC 2.505 / 2.505; Amatica SC 2.000 (discontinued) |  |
| Varela Round | [avrahamcornfeld/Varela-Round-Hebrew](https://github.com/avrahamcornfeld/Varela-Round-Hebrew) | Dormant (2020) | 3.010 / 3.010 |  |
| Secular One | [googlefonts/secular](https://github.com/googlefonts/secular) | Quiet (font from Jun 2023) | 1.002 / 1.002 |  |
| Fredoka One | [googlefonts/Fredoka-One](https://github.com/googlefonts/Fredoka-One) | Dormant (2022) | 2.000 / 2.001 | Renamed Fredoka, with more weights. Held at 2.000: Fredoka is a redrawn, differently named font (checked Dec 2026). |
| Open Sans Hebrew | [googlefonts/opensans](https://github.com/googlefonts/opensans) | Quiet (font from Nov 2023) | 2.001 / 3.003 | The Hebrew is now part of Open Sans itself. The old separate Open Sans Hebrew is finished. Held at 2.001: 3.003 lacks geresh and gershayim and places vowels less well (checked Dec 2026). |
| FiraGO | [bBoxType/FiraGO](https://github.com/bBoxType/FiraGO) | Quiet (Nov 2025) | 1.001 / 1.001 |  |
| Hatkafa | [profesyonal/hatkafa-font](https://github.com/profesyonal/hatkafa-font) | Active, new (Sep 2026) | 1.003 / 1.003 |  |
| Solitreo | [ladinoprojects/solitreo](https://github.com/ladinoprojects/solitreo) | Dormant (2022) | 1.100 / 1.100 |  |
| Suez One | [MichalSahar/Suez](https://github.com/MichalSahar/Suez) | Dormant (2016) | 1.000 / 1.000 |  |
| Bellefair | [shinntype/bellefair](https://github.com/shinntype/bellefair) | Dormant (2017) | 1.003 / 1.003 |  |
| E Yehoash Esther | [MarnieRM/The-Evelyn-Yehoash-s-Esther-Font](https://github.com/MarnieRM/The-Evelyn-Yehoash-s-Esther-Font) | Dormant (Mar 2023) | 1.000 / not compared |  |
| Keter YG | [ibleaman/Keter-YG](https://github.com/ibleaman/Keter-YG) | Dormant (2018) | 0.103yg / 0.062 | Isaac Bleaman's branch of Yoram Gnat's font, which adds Yiddish. Not the original. |
| Mekorot Rashi, Mekorot Vilna | [googlefonts/mekorot](https://github.com/googlefonts/mekorot) | Active (Nov 2026) | 0.100 / 2.000 | Rebuilt by Google Fonts under the OFL. The old SourceForge files are kept there under archive/. |
| Cardo | [ryanfb/Cardo](https://github.com/ryanfb/Cardo) | Dormant (2015) | 1.045 / not compared | A mirror; David Perry's own site is the source. |
| OSP Le Patin Helvète | [osp/osp.foundry.le-patin-helvete](https://github.com/osp/osp.foundry.le-patin-helvete) | Dormant (2014) | 0.9 / 0.9 | A mirror kept by OSP. |
| Gentium Plus | [silnrsi/font-gentium](https://github.com/silnrsi/font-gentium) | Active (Dec 2026) | 1.504 / 7.000 | Not Hebrew. SIL's own repository; finished fonts are attached to its releases. |
| Doulos SIL | [silnrsi/font-doulos](https://github.com/silnrsi/font-doulos) | Quiet (Oct 2025) | 6.200 / 7.000 | Not Hebrew. SIL's own repository; finished fonts are attached to its releases. |
| Abyssinica SIL | [silnrsi/font-abyssinica](https://github.com/silnrsi/font-abyssinica) | Active (Nov 2026) | 1.200 / 2.300 | Not Hebrew. SIL's own repository; finished fonts are attached to its releases. |
| Scheherazade | [silnrsi/font-scheherazade](https://github.com/silnrsi/font-scheherazade) | Active (Dec 2026) | 1.005 / not compared | Not Hebrew. SIL's own repository; finished fonts are attached to its releases. |
| Liberation Sans, Liberation Serif | [liberationfonts/liberation-fonts](https://github.com/liberationfonts/liberation-fonts) | Dormant (2021) | 2.1.5 / 2.1.5 |  |
| DejaVu Sans | [dejavu-fonts/dejavu-fonts](https://github.com/dejavu-fonts/dejavu-fonts) | Dormant (2017) | 2.35 / 2.37 | Original of the Sofer version used here. |
| Gidole | [gidole/Gidole](https://github.com/gidole/Gidole) | Dormant (2016) | 2.1 / not compared | Not Hebrew. |
| pIqaD qolqoS | [dadap/pIqaD-fonts](https://github.com/dadap/pIqaD-fonts) | Dormant (2018) | 1.0 / not compared | Klingon. |

## Made or kept up by the Open Siddur Project

- Simple CLM (Open Siddur build): improvements can be offered to Culmus/hebrew-fonts
- TransTrop (made in this repository, `scripts/transtropilation/build_font.py`) and LatinTrop, its source
- Proto-Canaanite alternates 2 and 3

## No upstream repository found

Searched on GitHub, by name and author, in December 2026. GitLab and Codeberg were only covered through web search. Corrections are welcome.

| Fonts | Known source |
|---|---|
| Shlomo, Shlomo Stam, Shlomo SemiStam | Shlomo Orbach: sites.google.com/site/orlaeinayim |
| Ezra SIL | software.sil.org/ezra (finished; SIL has no public repository for it) |
| Dyslexia Hebrew | Jake Shoag: dyslex-kriyah.com |
| Alef | alef.hagilda.com (only repackagings on GitHub) |
| Keter Aram Tsova, Taamey Ashkenaz, Taamey David, Taamey Frank, Makabi YG, Shmulik, Frank Curled Lamed, Hebrew Samaritan and the ancient Semitic scripts (Yoram Gnat) | culmus.sourceforge.io |
| Linux Libertine, Linux Biolinum | SourceForge (finished in 2012). A living successor under another name: github.com/alerque/libertinus |
| FreeSans, FreeSerif, FreeMono | gnu.org/software/freefont (GNU Savannah; only mirrors on GitHub) |
| M+ 1p | The current M+ fonts (github.com/coz-m/MPLUS_FONTS) have no Hebrew, so do not update to them |
| Meldo Rashi, Meldo Solitreo | Nathan Gross: documentingjudeospanish.com |
| BenOr Rashi | David ben Or: sefaradizo.org |
| Shuneet | Michael Cunliffe Thompson: cunliffethompson.com |
| Mashkit, Refoyl, Nachlaot | Raphael Finkel: cs.uky.edu/~raphael/yiddish.html |
| Noot, Ptil, Carmelit | Amos Jerbi: amosjerbi.com |
| Carmela, Cryptic A | Nir Yenni |
| 4Q416, 4Q417, 4Q418, 4Q503 | University of Haifa, Scripta Qumranica Electronica (its GitHub account shows a database, no font repository found) |
| Romm Vilna | Ilan Elovitz |
| Reuben, ShArpie | Baruch Sienna |
| Nesher Gadol, Nesher Katon | Isaac Gantwerk Mayer |
| Felix007 | Felix Wasserstein |
| Asakim, Dragon, Nehama, Paskol | Printer Killer: Open Font Library |
| Migdal HaEmeq, Miri, Retro Perspective, Stop Motion, Tnua Libre | Elad Mordechai Mizrahi: Open Font Library |
| Looks Like S'pht, Squarish Sans CT | Christtrekker: SourceForge |
| Pfennig | Daniel Johnson (site gone; archived) |
