# Open Siddur Project Tasks

A public request form, an admin-managed task queue, and a public task list for opensiddur.org.
Data is stored in two JSON files, not in the WordPress database:

| File | Holds | Public? |
|---|---|---|
| `requests.json` | Visitor submissions and volunteer offers, including names and contact details | **Private.** Blocked from download and never copied to GitHub; backed up by UpdraftPlus. |
| `tasks.json` | Approved tasks and the category list | Readable by anyone on the site, and committed to the GitHub repo nightly. Hidden tasks are included, so "hidden" means "not shown on the site", not "secret". |

## Setup

1. **Where the data lives.** By default both files are kept in `wp-content/uploads/opensiddur-tasks/`.
   That folder is included in UpdraftPlus backups, and plugin updates never touch it. The plugin writes
   an `.htaccess` file there that blocks downloads of everything except `tasks.json`, so `requests.json`
   stays private and `tasks.json` can be read at
   `https://opensiddur.org/wp-content/uploads/opensiddur-tasks/tasks.json`.

   Don't put the data inside the plugin's own folder: uploading a new version of the plugin deletes that folder.

   To use another folder, define `OPENSIDDUR_TASKS_DATA_DIR` in wp-config.php with its full path.
   (A folder outside `public_html` is not backed up by UpdraftPlus.)

   The nightly sync script (`scripts/sync-json-to-github.sh`) copies `tasks.json` from that folder into the
   repository as `tasks/tasks.json` and commits it with the other backups. `requests.json` is never copied.
   (To also copy `tasks.json` somewhere else on every save, define `OPENSIDDUR_TASKS_REPO_FILE` with a full file path.)

2. **Upload and activate** the plugin zip (Plugins → Add New → Upload Plugin).

3. **Create two pages:**
   - "Request Form", containing `[opensiddur_task_request]`
   - "Current tasks", containing `[opensiddur_tasks]`. For finished work, add `[opensiddur_tasks status="done"]`
     on the same page under its own heading, or on a page of its own.

4. **Project Tasks → Settings:** paste the Request Form page's address, and adjust the categories.

5. **Optional but recommended: Cloudflare Turnstile.** In the Cloudflare dashboard, go to Turnstile → Add widget,
   for opensiddur.org, mode "Managed". Then add the two keys to wp-config.php (never to the GitHub repo):

   ```php
   define( 'OPENSIDDUR_TURNSTILE_SITE_KEY', '...' );
   define( 'OPENSIDDUR_TURNSTILE_SECRET_KEY', '...' );
   ```

## Shortcodes

- `[opensiddur_task_request]` — the request form. With `?volunteer=<task id>` in the address it becomes
  a "volunteer for this task" form. The task list links to it that way.
- `[opensiddur_tasks]` — visible active tasks in priority order, with title search, and category, lead and status
  filters (the lead filter includes "Help wanted"), sortable columns, and a "What the categories mean" legend. Pointing at a
  category name shows its meaning too.
  - `status="done"` (or `queued`, `in_progress`, `stalled`, `declined`, `all`)
  - Statuses: Queued, In progress, Stalled (tried and stuck; still shown as active so volunteers can pick it up), Done, Declined.
  - `category="item-request,item-correction"` — only these categories
  - `show_filters="no"`
  - `empty="Nothing here yet."` — text shown when there are no tasks

## Anti-spam on the form

- Hidden honeypot field (bots that fill it get a fake "thank you")
- JavaScript must run, and the form must be open at least 4 seconds
- At most 5 submissions per visitor per hour
- No more than 5 links per submission
- New submissions are refused while 500 are waiting for review
- Cloudflare Turnstile, if its keys are defined

None of this depends on page caching, so it works with W3TC and Cloudflare caching the form page.

## Admin

**Project Tasks** in the admin menu shows a red count when requests are waiting for review.

- **All tasks** — sort by any column, search titles, filter by lead or category, and switch views (Active, each status,
  Hidden, All). The arrows in the Priority column move a task to the top, up, down or to the bottom. Active tasks move
  among active tasks, and finished or declined tasks among themselves.
  - **Quick edit** (under each title) opens the title, lead, status, category and visibility in place.
  - **Bulk actions** on ticked tasks: show, hide, set status, set lead, set category, delete. For "Set lead" and
    "Set category", fill in the boxes under the filters first. Tick "Apply to all … tasks matching" to change
    every task in the current view and filters, across all pages.
  - **Screen Options** (top right) sets how many tasks show per page.
  - The lead box suggests site users as you type, shown as "Name (ID)"; picking one links the lead to that account.
    Any other text is saved as a plain name. Empty means "Help wanted".
- **Requests** — the private inbox. Open a request to edit it into a task, then press "Approve and add to tasks".
  You can also mark it handled, or delete it as spam. For a volunteer offer, "Set as lead on that task" puts their
  name on the task.
- **Settings** — categories (one per line as `slug | Label | What it means`), the request page address, and a
  status panel showing where the files are kept. Category meanings are stored in `tasks.json` with the categories.

Whenever the task list changes, the plugin clears the cached copy of every published page that contains
`[opensiddur_tasks]` from W3 Total Cache. If Cloudflare caches HTML for those pages, purge them there too,
or hook the action `opensiddur_tasks_changed` (it receives the page IDs).
