# Custom Dates

The header of opensiddur.org's date archive pages (`/2018/`, `/2018/03/`,
`/2018/03/?week=3`, `/2018/?week=11`, `/2018/03/14/`), as the `[custom_dates]` shortcode. The child theme's
`index.php` places it at the top of every date page.

On the left:

- links to the nearest earlier and later year, month or day that has published resources
- the page title ("Resources published in March 2018"), with the year or month linked
- on year pages, the months that have resources, with counts, and the year's week numbers
  (1–53) with those that have resources linked; on month, week and day pages, a calendar of
  the month with the days that have resources linked (the current day marked) and, to the
  left of each row, a link to that week of the month ("first week", "second week" …)
- under those, **Project progress** for the period: resources published, size of text
  published, and contributors (and how many published for the first time), each compared
  with the previous calendar period, plus the running total at the end of the period
  against the total before it

On the right (below, on screens 768px wide or less):

- **Contributors** in the period: thumbnails with each name and number of resources,
  alphabetical by last name. A thumbnail or name links to the same date page listing
  only that contributor's resources (`?col=<user ID>`), with a "(clear filter)" link.
  A person with several accounts (e.g. "Name" and "Name (translations)", linked by
  `sibling_ids` in `contributors_by_id.json`) shows as one thumbnail with a yellow ring
  and their combined count; hovering, tapping or pressing Enter opens it into a
  thumbnail per account, each with its role, count and filter link.
  Drawn by `fc_render_contributors()` in the Featured Contributors plugin (1.4 or
  later); without it the contributors are listed by name.

## Week pages

Weeks run Sunday to Saturday, like the rows of the calendar, and come in two numberings
that exist side by side:

- **Weeks of a month** (1–6): `/2010/12/?week=3` is the third week of December 2010,
  12–18 December. Week N is row N of the month's calendar, so the first and last weeks
  are cut off at the month's edges (the first week of December 2018 is 1 December alone).
- **Weeks of a year** (1–53; 54 in a leap year that starts on a Saturday):
  `/2010/?week=51` is the 51st week of 2010, also 12–18 December. Week 1 starts on 1 January,
  so a week that crosses a month's end stays whole (the 49th week of 2010 is
  28 November – 4 December); only the first and last weeks of the year are cut off.

A week page has the same header as other date pages, with links to the previous and next
week that have resources (in the same numbering), the progress figures compared with the
week before, and the week's contributors. The title of a week of a month links to the
week of the year it falls in. The `?col=` contributor filter works on week pages too.
An invalid `?week=` (such as `?week=7` on a month page) is ignored and the whole month
or year shows.

Each week page has a feed: the date archive's feed with the same `?week=`
(`/2010/12/feed/?week=3`, `/2010/feed/?week=51`), titled with the week, and the page's
`<head>` links to it so feed readers can find it.

## Shortcode attributes

| Attribute | Default | |
|---|---|---|
| `stats` | `true` | Show the progress figures |
| `contributors` | `true` | Show the contributor thumbnails |
| `thumb_size` | `100` | Thumbnail size in pixels |
| `limit` | `49` | Most thumbnails shown at first (a person's grouped accounts count as one); those with the most resources show, and "and N more contributors" reveals the rest in place (without JavaScript it reloads the page with `?contributors=all`); `0` shows all |
| `show_names` | `true` | Print names and counts under thumbnails |

Outside a date archive the shortcode outputs nothing.

## How the figures are counted

- **Resources**: published posts, by `post_date` (the same dates WordPress uses for the
  date archives). Figures describe what is published now: a post unpublished later no
  longer counts toward the month it first appeared in.
- **Text**: the stored size of the posts' content in bytes (Hebrew letters take two bytes
  each, as on disk). Images and attached files are not counted.
- **Contributors**: users with the `contributor` or `author` role credited on a post
  (its Co-Authors Plus authors, or its post author when it has none). A contributor is
  counted in the total from the date of their first published post.

## Caching

The plugin reads every published post's date, size and credited users in three queries
and keeps that index as the `cdates_index_v2` transient for 12 hours. It is cleared when
a post is published, unpublished, updated while published or deleted, when co-authors
change, and when a user's role changes. W3 Total Cache's page cache may still serve an
older copy of a date page until that page's cache expires. Week pages have a query
string (`?week=`), which W3 Total Cache leaves uncached unless "Cache URIs with query
string variables" is turned on.
