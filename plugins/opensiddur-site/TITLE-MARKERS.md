# Title markers

Open Siddur Project post titles can begin with an emoji that says what kind of resource the post is, so visitors can tell at a glance, for example, a scanned printed book from a sourcesheet. A flag inside a title gives a prayer's national context.

In the database, and in the JSON backups, a marker is always written as its **uppercase hexadecimal entity**, e.g. `&#x1F4D6;`. It's never the emoji character itself, a lowercase entity like `&#x1f4d6;`, or a decimal entity like `&#128214;`. That way titles with the same marker sort together.

The Open Siddur Site Functions plugin keeps it so:
- **On save:** WordPress's editors turn an entity into the character when a post is saved, and the plugin turns it back.
- **For existing titles:** `wp opensiddur normalize-title-markers` does the same for the whole catalog.

The list below is also in code, as `opensiddur_title_markers()` in `includes/title-markers.php`. Keep the two in step.

## At the start of a title: the kind of resource

| Marker | Entity | Meaning |
|---|---|---|
| 💬 | `&#x1F4AC;` | Canonical haftarot and megillot |
| 📃 | `&#x1F4C3;` | Non-canonical haftarot, megillot and other public readings |
| 📄 | `&#x1F4C4;` | A single source, or a dvar tefilah |
| 📕 | `&#x1F4D5;` | A scholarly work about the Open Siddur Project |
| 📖 | `&#x1F4D6;` | A book we have from scans of a printed edition |
| 🕮 | `&#x1F56E;` | A book published digitally, which we have as a Unicode text edition |
| 📜 | `&#x1F4DC;` | Torah readings (not haftarot) |
| 📰 | `&#x1F4F0;` | A newspaper or periodical article |
| 🗍 | `&#x1F5CD;` | A digital original made for print: a PDF booklet or handout meant for paper (haggadot, madrikhim, tiqunim, seder booklets) |
| 🗎 | `&#x1F5CE;` | A digital original from the web, never formatted for print |
| 🗐 | `&#x1F5D0;` | A sourcesheet: multiple sources |
| ☞ | `&#x261E;` | A site index page (for now; how index pages are made and linked is to be rethought) |

A title has at most one of these, followed by a space.

## Inside a title: national or global context

A country's flag is written as its two regional-indicator entities:

| Context | Entities |
|---|---|
| Austria | `&#x1F1E6;&#x1F1F9;` |
| Canada | `&#x1F1E8;&#x1F1E6;` |
| France | `&#x1F1EB;&#x1F1F7;` |
| Germany | `&#x1F1E9;&#x1F1EA;` |
| Hungary | `&#x1F1ED;&#x1F1FA;` |
| Ireland | `&#x1F1EE;&#x1F1EA;` |
| Israel | `&#x1F1EE;&#x1F1F1;` |
| Italy | `&#x1F1EE;&#x1F1F9;` |
| the Netherlands | `&#x1F1F3;&#x1F1F1;` |
| Palestine | `&#x1F1F5;&#x1F1F8;` |
| Poland | `&#x1F1F5;&#x1F1F1;` |
| Portugal | `&#x1F1F5;&#x1F1F9;` |
| Romania | `&#x1F1F7;&#x1F1F4;` |
| Russia | `&#x1F1F7;&#x1F1FA;` |
| Ukraine | `&#x1F1FA;&#x1F1E6;` |
| United States | `&#x1F1FA;&#x1F1F8;` |
| United Kingdom | `&#x1F1EC;&#x1F1E7;` |
| European Union | `&#x1F1EA;&#x1F1FA;` |
| United Nations | `&#x1F1FA;&#x1F1F3;` |
| Global / international | `&#x1F310;` (🌐) |

## Not markers

Other symbols in titles are left exactly as they are, whether written as characters or entities. These include decorative ones such as ♡ ☽ ✍ ❧, and text in other scripts such as Gothic, Ugaritic, Sabaic or cuneiform.

A variation selector right after a marker is kept, written as an entity: `&#xFE0E;` for text style, as on the 📕 posts, or `&#xFE0F;` for emoji style.

## Next

The kind of resource is to be recorded in a custom field, with the title marker set from it automatically.
