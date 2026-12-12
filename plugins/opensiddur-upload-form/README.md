# Open Siddur Upload Form

Companion plugin for the contributor upload form at https://opensiddur.org/upload/ (page 781), a
Contact Form 7 form. It splits the form into steps, shows follow-up questions only when they apply,
suggests existing categories and tags as you type, checks the conditional answers on the server, and
shows a thank-you panel after sending. See `readme.txt` for details.

## Files

| Path | What it is |
|---|---|
| `opensiddur-upload-form.php` | The plugin: hooks, server-side checks, the category/tag suggestion file |
| `assets/upload-form.js`, `assets/upload-form.css` | Steps, conditions, help tips, review, suggestions; styles |
| `contact-form-7/form-tab.txt` | Paste into the form's **Form** tab in Contact Form 7 |
| `contact-form-7/mail-tabs.txt` | Subject and body for the **Mail** and **Mail (2)** tabs, and suggested **Messages** |
| `contact-form-7/upload-page.html` | Content of the Upload page (page 781) |

The form's file fields use the project's own patched copy of CF7 Drop Uploader (2.4.2 or later),
which is not part of this repository.

## Keeping things in step

Contact Form 7 keeps the form and mail templates in the WordPress database, and the Upload page's
content is exported nightly to `pages/upload_(781).json`. The files here are the human-edited
sources: after changing one on the site, copy it back here (or the other way round).

The "To" address of the Mail tab is deliberately left out of `mail-tabs.txt`.
