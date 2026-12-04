# Title markers

Open Siddur Project post titles can begin with an emoji that says what kind of resource the post is, so visitors can tell at a glance, for example, a scanned printed book from a sourcesheet. A flag inside a title gives a prayer's national context.

In the database, and in the JSON backups, a marker is always written as its **uppercase hexadecimal entity**, e.g. `&#x1F4D6;`. It's never the emoji character itself, a lowercase entity like `&#x1f4d6;`, or a decimal entity like `&#128214;`. That way titles with the same marker sort together.

The Open Siddur Site Functions plugin keeps it so:
- **On save:** WordPress's editors turn an entity into the character when a post is saved, and the plugin turns it back.
- **For existing titles:** `wp opensiddur normalize-title-markers` does the same for the whole catalog.

The list below is also in code, as `opensiddur_resource_types()` in `includes/resource-types.php`. Keep the two in step. A type's slug (the `resource_type` column) is stored in the database and the JSON backups, so a meaning or a marker can change but a slug should not.

## At the start of a title: the kind of resource

| Marker | Entity | `resource_type` | Meaning |
|---|---|---|---|
| 💬 | `&#x1F4AC;` | `canonical-haftarah-megillah` | Canonical haftarot and megillot |
| 📃 | `&#x1F4C3;` | `noncanonical-reading` | A non-canonical work: extracanonical megillot and haftarot, and other texts outside the Tanakh that are read, studied or used rather than prayed (apocrypha, midrash, mussar, esoteric and magical texts, modern readings) |
| 📄 | `&#x1F4C4;` | `single-source` | A single source, or a dvar tefilah |
| 📕 | `&#x1F4D5;` | `scholarly-work` | A scholarly work about the Open Siddur Project |
| 📖 | `&#x1F4D6;` | `scanned-print-book` | A book we have from scans of a printed edition |
| 🕮 | `&#x1F56E;` | `digital-book` | A book published digitally, which we have as a Unicode text edition |
| 📜 | `&#x1F4DC;` | `torah-reading` | Torah readings (not haftarot) |
| 📰 | `&#x1F4F0;` | `periodical-article` | A newspaper or periodical article |
| 🗍 | `&#x1F5CD;` | `print-original` | A digital original made for print: a PDF booklet or handout meant for paper (haggadot, madrikhim, tiqunim, seder booklets) |
| 🗎 | `&#x1F5CE;` | `web-original` | A digital original from the web, never formatted for print |
| 🗐 | `&#x1F5D0;` | `sourcesheet` | A sourcesheet: multiple sources |
| ☞ | `&#x261E;` | `index-page` | A site index page (for now; how index pages are made and linked is to be rethought) |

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

## The `resource_type` field

The kind of resource is recorded in the post's **Resource type** field (meta key `resource_type`), a menu in the sidebar of the post and page editors. The field is the record; the marker in the title is set from it:

- **Choosing a type** and saving puts that type's marker at the start of the title, replacing any other.
- **None of these** removes the marker.
- **Not yet classified** (empty) leaves the title alone. If the title starts with a marker, saving fills the field from it, so a marker typed into a title is recorded.
- Once the field is set, it wins: a different marker typed into the title is replaced on save.

`wp opensiddur backfill-resource-types` fills the field for existing posts from the markers already in their titles (run `wp opensiddur normalize-title-markers` first). `wp opensiddur set-resource-type <type> <ids>...` sets the type, and the title's marker, for a list of posts at once. The Posts and Pages lists have a **Type** column and a filter, including **Not yet classified**.

`posts.json` and each post's JSON file have `resource_type`: `null` when not yet classified, otherwise `{"slug", "meaning", "marker"}` (`marker` is `null` for `none`).
