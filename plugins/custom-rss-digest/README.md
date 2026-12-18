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
  the layout: the thumbnail (linked to the post) on the left, and on the right the title, a
  line "by *contributors* · *date*", and the excerpt (the manual excerpt, or the start of the
  text, cut to 40 words; `dir="auto"` so Hebrew runs right to left). Posts without a featured
  image get the text alone, or a fallback image if one is set.
- `media:thumbnail`, `media:content` and `enclosure` for the same image, for templates that
  place the image themselves (Zoho's `$[RI:IMAGE]$`).

## Coming up

An optional last item, "Coming up in Tevet 5787 and January 2027", links to categories for the
civil and Jewish months that fall in the 7 days after the week ends. The categories for each
month are listed on the settings page, one month per line:

    Nissan: 1234, 567
    January: 89

Jewish months: Tishrei, Heshvan, Kislev, Tevet, Shevat, Adar I, Adar, Adar II, Nissan, Iyyar,
Sivan, Tammuz, Av, Elul (common other spellings are accepted). In a leap year Adar II uses
Adar's list unless it has its own. Jewish dates come from PHP's intl extension, or its
calendar extension; each day counts by its civil date, so the evening a month begins counts
as the day before. Months with no categories listed are skipped, and the item is left out if
none of the months have any.

## Settings → Weekly Digest

The cutoff day, time and time zone; days per digest; newest or oldest first; feed title and
address; excerpt length; thumbnail size and display width; fallback image; whether each
description includes the title; the Coming up item; and the month lists. Below them, a
**preview** of the digest as the email will show it, for the current week or any week
ending on a chosen date, with a button to download that week's feed file.

## Email template

With "Put each title inside its description" on (the default), the item loop of the Zoho
template needs only the description:

    $[RSSITEMS:START:50]$
    $[RI:DESCRIPTION]$
    $[RSSITEMS:END]$

Remove `$[RI:TITLE]$` and `$[RI:IMAGE]$` from the loop, or they appear twice. Set the number
in `RSSITEMS:START` above the most resources a week is likely to have.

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
