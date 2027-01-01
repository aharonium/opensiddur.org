# Open Siddur Site Functions

Site features for [opensiddur.org](https://opensiddur.org) that used to live in
the Atahualpa theme's `functions.php`. Keeping them in a plugin means they keep
working whatever theme the site uses, and the Open Siddur custom plugins that
depend on them have one stable place to depend on.

Other plugins can test for `defined( 'OPENSIDDUR_SITE_VERSION' )`.

| File | What it does | Used by |
|---|---|---|
| `includes/helpers.php` | `extract_license_url()`, `custom_get_category_image()`, `get_category_image()`, `os_load_json()` | creative-commons-generator, custom-category-grid, the theme's postinfo |
| `includes/exports.php` | Per-post JSON / XML / HTML / ODT exports and the all-IDs list via `admin-post.php`, restricted to logged-in editors or requests carrying `OPENSIDDUR_EXPORT_KEY` | `scripts/export_json.py` |
| `includes/title-markers.php` | The title-marker legend in code (`opensiddur_title_markers()`), a save filter that keeps markers as uppercase hex entities, and `wp opensiddur normalize-title-markers`. The legend itself is [TITLE-MARKERS.md](TITLE-MARKERS.md). | — |
| `includes/resource-types.php` | The **Resource type** field (`resource_type`, an ACF select registered in code), which sets each title's marker on save; the Type column and filter in the Posts and Pages lists; `wp opensiddur backfill-resource-types`. The list of types, `opensiddur_resource_types()`, is the one list of start-of-title markers in code. | `json-data.php`, `exports.php` |
| `includes/json-backups.php` | `wp opensiddur export-json` (writes the per-post backup files into the server's copy of this repository; run nightly by `scripts/sync-json-to-github.sh`), and links from each post to its file on GitHub: a `<link rel="alternate">` in the head and the `%json-backup-link%` post-footer placeholder | `scripts/sync-json-to-github.sh`, the child theme's postinfo |
| `includes/editions.php` | The post footer's **Original scan** line (the book's page at the Internet Archive, with its uploaded PDF and IIIF manifest, on posts whose Resource type is a scanned book) and **Digital edition** line (the PDF and HTML from the latest [opensiddur-projects](https://github.com/opensiddur/opensiddur-projects) release). Updated once a day by WP-Cron, or by `wp opensiddur update-editions`. The wording is in `opensiddur_editions_labels()`; books that can't be matched to a post automatically go in `opensiddur_editions_post_overrides()`. Shown by the same `%json-backup-link%` placeholder as the JSON link | `json-backups.php` |
| `includes/resource-index.php` | The post footer's **Found in** line: the page for the book a prayer comes from, and what comes before and after it there, also given in the head as schema.org `isPartOf` data. Read from the index lists in the body of scanned-book posts (one entry per line, list item or table row), or else from a shared Internet Archive scan. Rebuilt once a day, soon after a scanned-book post is saved, or by `wp opensiddur update-indexes` | `json-backups.php` |
| `includes/resource-outline.php` | A nested, collapsible table of contents for a whole book, between the body and the footer of its resource page, with links to posts of the same texts that credit the same author or translator. Shown where `data/outlines/<post ID>.json` exists; those files are made by `scripts/build_book_outline.py` from the opensiddur-projects books | `resource-index.php` |
| `includes/original-source.php` | Where a prayer first appeared: optional "Original source" fields in the post editor (ACF), a footer line where they are filled in, and `original_source` in the post's JSON file (with a dated guess from `found_in`, marked as assumed, where they are empty) | `resource-index.php`, ACF |
| `includes/json-data.php` | Builds `categories.json`, `contributors_by_id.json`, `posts.json`, `tags.json` in `wp-content/uploads/` (daily cron + admin download pages) | author-contributions, contributor-activity-heatmap, creative-commons-generator, custom-contributors-index, custom-license-index, featured-contributors |
| `includes/json-regenerate.php` | The **Regenerate JSON** buttons on those download pages: each adds a WP-Cron job, so the work isn't cut off by Cloudflare's time limit, and shows how it is getting on | `json-data.php`, `scripts/run-wp-cron.sh` |
| `includes/user-taxonomies.php` | User categories and user tags | |
| `includes/post-metadata.php` | Year range admin column; saves `date_src_*_year` / `date_trans_*_year` post meta | creative-commons-generator |
| `includes/languages-scripts.php` | Languages & Scripts metabox (`languages_meta`, `scripts_meta`), admin column, `/languages-scripts/` rewrite | languages-scripts-admin, languages-scripts-index, enhanced-category-description |
| `includes/queries.php` | `tag_ID` / `user_ID` redirects, author and category page filtering, ordering, license page query vars, `?w=` guard | |
| `includes/seo.php` | Dublin Core meta tags, archive page head tags, Yoast SEO title and breadcrumb changes | |
| `includes/search.php` | Hebrew-aware indexing and query cleaning for Ajax Search Pro | |
| `includes/integrations.php` | Contact Form 7, YARPP, Jetpack, Scriptless Social Sharing, Sefaria linker | |
| `includes/frontend.php` | Trims block-library CSS and dashicons for visitors; allows HTML in category descriptions | |
| `includes/trop.php` | In cantillated English (class `transtrop`), marks each geresh without a qadma, and each merkha or tipḥa outside a merkha–tipḥa pair, so that the font TransTrop can draw them differently. Posts themselves don't change. To show the long curve by itself, use `class="transtrop paired"` | |
| `includes/admin.php` | Default admin colour scheme; more memory for WordPress exports | |

The modules load in the same order the code had in `functions.php`, so hooks
that share a priority still run in the same order.

## Configuration

In `wp-config.php`:

```php
define( 'OPENSIDDUR_EXPORT_KEY', '...at least 32 random characters...' );
```

Without it, exports work only for logged-in users who can edit posts.

`wp opensiddur export-json` fetches each post from that same export address,
through Cloudflare, so it also needs the two values `scripts/export_json.py`
keeps in `export_json.secrets`:

```php
define( 'OPENSIDDUR_BACKUP_CLIENT', '...' ); // the User-Agent the Cloudflare rule expects
define( 'OPENSIDDUR_BACKUP_SECRET', '...' ); // sent as X-OpenSiddur-Backup
```

```php
define( 'OPENSIDDUR_JSON_REPO_DIR', '/home/USER/opensiddur.org-repo' );
```

The server's copy of this repository, kept up to date by
`scripts/sync-json-to-github.sh`. Posts link to their JSON backup on GitHub
only when this is set and the post's file is in that copy.

## JSON backup files

Each published post and page has a file at
`posts/<category path>/<slug>_(<post ID>).json` (or under `pages/`). Since
version 1.1.0 each file also has `author_id`, `category_terms` and `tag_terms`
(each `{"id", "name"}`), and an `id` for every coauthor, matching the IDs in
`posts.json`, `tags.json`, `categories.json` and `contributors_by_id.json`.
`content` is the post as rendered on the site (shortcodes and footnotes
processed); `content_raw` is the post as stored in the database. Since
version 1.3.0 each file (and each entry in `posts.json`) also has
`resource_type` (see [TITLE-MARKERS.md](TITLE-MARKERS.md)).

A file is rewritten only when something besides `last_updated` changes, so
`last_updated` is the date of the last change that reached the file.
