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
| `includes/json-data.php` | Builds `categories.json`, `contributors_by_id.json`, `posts.json`, `tags.json` in `wp-content/uploads/` (daily cron + admin download pages) | author-contributions, contributor-activity-heatmap, creative-commons-generator, custom-contributors-index, custom-license-index, featured-contributors |
| `includes/user-taxonomies.php` | User categories and user tags | |
| `includes/post-metadata.php` | Year range admin column; saves `date_src_*_year` / `date_trans_*_year` post meta | creative-commons-generator |
| `includes/languages-scripts.php` | Languages & Scripts metabox (`languages_meta`, `scripts_meta`), admin column, `/languages-scripts/` rewrite | languages-scripts-admin, languages-scripts-index, enhanced-category-description |
| `includes/queries.php` | `tag_ID` / `user_ID` redirects, author and category page filtering, ordering, license page query vars, `?w=` guard | |
| `includes/seo.php` | Dublin Core meta tags, archive page head tags, Yoast SEO title and breadcrumb changes | |
| `includes/search.php` | Hebrew-aware indexing and query cleaning for Ajax Search Pro | |
| `includes/integrations.php` | Contact Form 7, YARPP, Jetpack, Scriptless Social Sharing, Sefaria linker | |
| `includes/frontend.php` | Trims block-library CSS and dashicons for visitors; allows HTML in category descriptions | |
| `includes/admin.php` | Default admin colour scheme; more memory for WordPress exports | |

The modules load in the same order the code had in `functions.php`, so hooks
that share a priority still run in the same order.

## Configuration

In `wp-config.php`:

```php
define( 'OPENSIDDUR_EXPORT_KEY', '...at least 32 random characters...' );
```

Without it, exports work only for logged-in users who can edit posts.
