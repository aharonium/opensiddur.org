# Custom RSS Digest

Builds the weekly digest feed for opensiddur.org's weekly email: an RSS file listing the
resources published in the past week, each with its featured image beside its title,
contributors, date and excerpt. A Friday cron job writes it to this repository as
[`feeds/weekly-digest.xml`](../../feeds/weekly-digest.xml), and the RSS-to-email service
(Zoho Campaigns) reads it from

    https://raw.githubusercontent.com/aharonium/opensiddur.org/master/feeds/weekly-digest.xml

so the email no longer depends on the service getting through Cloudflare to the site's own
feed.

## The week

Each digest covers the seven days up to a fixed cutoff, by default **Friday 2:30 am New York
time**: a build takes the latest cutoff before it and the week before that. Rebuilding on
the same Friday gives the same week, and each week starts where the last one ended, so a
post is never missed or sent twice. A post published between the cutoff and the 5 am email
goes into the next week's digest.

Posts count by their publication date (`post_date_gmt`). Drafts, scheduled posts and pages
are left out. A week with no resources gives a feed with no items, and no email goes out.

## Each item

- `title`, `link`, `guid` (the permalink), `pubDate`, `dc:creator` for each contributor
  (Co-Authors Plus), and `category`. Title markers stored as entities (`&#x1F4D6;`) become
  the emoji themselves.
- `description` and `content:encoded`: a two-cell table, styled inline so email programs keep
  the layout: the thumbnail (linked to the post) on the left, and on the right a line
  "by *contributors* · *date*" and the excerpt (`dir="auto"` so Hebrew runs right to left).
  A hand-written excerpt is shown in full, keeping its italics and bold; otherwise the start
  of the post's text, cut to 40 words. The title can be put inside too, above the
  contributors (off by default, since the Open Siddur email template shows the title itself). Posts without a featured
  image get the text alone, or a fallback image if one is set.
- `media:thumbnail`, `media:content` and `enclosure` for the same image, for templates that
  place the image themselves (Zoho's `$[RI:IMAGE]$`).

## Dates heading

The first item gives the digest's dates in the civil and Jewish calendars, e.g.
"18–25 December 2026 | 8–15 Tevet 5787" (or "24 Kislev – 1 Tevet 5787" across a change of
month). The email template shows it as a heading linked to the month's date page
(`/2026/12/`); below it, a line gives the week's number of resources and links the date page
of each civil month in the week. It can be turned off in the settings.

## Resources from last week

An optional item after the week's resources lists the resources of the week before, each with
a small thumbnail, its title and contributors: for when a week's email wasn't sent. It can be
off, in the digest for one chosen week only (it appears there and in no other), or in every
week's digest. Its title can include the date that week ended (`%s`). A week with no new
resources but this item still gets an email.

## Coming up

An optional last item, "Coming up in Tevet 5787 and January 2027", links to categories and
posts for the days of the 7 days after the week ends, as the month lists on the settings
page give them: one for Jewish months, one for civil months, one for Islamic months
(Umm al-Qura calendar). One line per month, or per part of a month:

    Nissan: 1216, 409, 1078
    Tishrei 1-10: 5090, 406                    # the Days of Awe
    Tevet 13: https://opensiddur.org/?p=31723  # Megillat Lincoln
    December 24: 6788, 4637

A number is a category ID; `p` and a number (`p31723`), or a link ending in `?p=` and a
number, is a post. Everything after ` #` is a note. A line with a day or days applies only
when one of them falls in the coming days; a line without, whenever any day of the month
does. Links appear in the order the months come, each only once; categories with no
published posts and unpublished posts are skipped. A post shows its short title: the English
after " | ", up to " — ".

Jewish months: Tishrei, Heshvan, Kislev, Tevet, Shevat, Adar I, Adar, Adar II, Nissan, Iyyar,
Sivan, Tammuz, Av, Elul (common other spellings are accepted). In a leap year Adar II uses
Adar's lines unless it has its own; Adar I has only its own. Jewish dates come from PHP's intl
extension, or its calendar extension; Islamic dates need intl. Each day counts by its civil
date, so the evening a date begins counts as the day before.

## Settings → Weekly Digest

The cutoff day, time and time zone; days per digest; newest or oldest first; feed title and
address; excerpt length; thumbnail size and display width; fallback image; whether each
description includes the title; the Coming up item; and the month lists (lines it can't read
are listed at the top of the page). Below them, a
**preview** of the digest as the email will show it, for the current week or any week
ending on a chosen date, with a button to download that week's feed file.

## Email template

In the Open Siddur template, everything between the two thin orange lines comes from the
feed, item by item, in the feed's order; what is above and below them is fixed in the
template. The item loop shows the title itself, then the description:

    $[RSSITEMS:START:20]$
    <h2><a href="http://$[RI:LINK]$">$[RI:TITLE]$</a></h2>
    $[RI:DESCRIPTION]$
    $[RSSITEMS:END]$

so "Put each title inside its description" stays off, and the preview shows the title the
same way. For a template whose loop has only `$[RI:DESCRIPTION]$`, turn it on. Links inside
the descriptions use the link colour setting (the template's blue, `#2980b9`).

## WP-CLI

    wp opensiddur weekly-digest --file=<path> [--end=<date>]
    wp opensiddur weekly-digest --stdout [--end=<date>]

`--end` ends the week at a date (at the cutoff time) or date and time instead of at the
latest cutoff, e.g. `--end=2026-12-11` for the week before.

## Publishing it

[`scripts/sync-weekly-digest-to-github.sh`](../../scripts/sync-weekly-digest-to-github.sh),
run by a system cron job at 07:47 UTC on Fridays (2:47 am New York time in winter, 3:47 am in
summer):

    47 7 * * 5 /bin/bash /home/varadyne/bin/sync-weekly-digest-to-github.sh

It pulls the server's copy of the repository, writes the feed, commits and pushes it, and
reports to `~/logs/weekly-digest.log`. It shares `sync-json-to-github.sh`'s lock, so the two
never run git in the same copy at once.

Requires PHP 7.4 or later (intl or calendar extension for the Coming up item). Written with
the help of Claude by Anthropic.
