#!/bin/bash
#
# Sync JSON backups to GitHub
#
# Run nightly by a system cron job on the opensiddur.org server. It:
#   1. updates the server's copy of the aharonium/opensiddur.org repository
#      (git pull), so changes made on GitHub are never overwritten;
#   2. writes the per-post JSON backup files into it with
#      "wp opensiddur export-json" (opensiddur-site plugin), which fetches each
#      post from the site's export2json address like scripts/export_json.py:
#      only posts modified since the last run on weekdays, every post on
#      FULL_DAY or when run with --all (about 4,200 requests, roughly four
#      hours). If MAX_MINUTES is set
#      above 0, a run stops after that long and the next run picks up where it
#      stopped (0 = no limit);
#   3. writes Atahualpa's settings (theme/theme.txt) and the widgets
#      (theme/widgets.wie) with "wp opensiddur export-settings";
#   4. copies in posts.json, categories.json, tags.json and
#      contributors_by_id.json, which WP-Cron already rebuilds every night;
#   5. copies in the Hebrew Fonts page's data files (fonts.json,
#      positioning-results.json, coverage-results.json), and the public task
#      list (tasks.json) kept by the Open Siddur Project Tasks plugin;
#   6. commits whatever changed and pushes it to GitHub.
#
# The push uses the server's GitHub deploy key (~/.ssh), which never goes
# into the repository.
#
# A full pass can also be started by hand, e.g. after a field is added to or
# removed from the export, or after a batch change that re-saves many posts.
# Run in the background, it carries on after the Terminal closes, and reports
# to the log as usual:
#
#     nohup ~/bin/sync-json-to-github.sh --all > /dev/null 2>&1 &
#
# Written by Aharon Varady for the Open Siddur Project

PHP="/opt/cpanel/ea-php84/root/usr/bin/php" #your php
WP="/usr/local/bin/wp" #your wp-cli
SITE="/home/.../your_site_root" #your site root
REPO="/home/.../opensiddur.org-repo" #the server's copy of the GitHub repository (outside your site root)
LOG="/home/.../logs/json-sync.log" #where this script reports what it did
LOCK="/home/.../tmp/json-sync.lock" #lock file, so two runs never overlap
SITE_URL="https://opensiddur.org" #the site's address, so plugins that expect a web request know their host
BRANCH="master"
FULL_DAY="7" #day of the week for checking every post (1 = Monday ... 7 = Sunday)
MAX_MINUTES="0" #0 = no limit. Set it (e.g. 120) only if the host turns out to stop long runs: the export then stops after this long and the next run continues it

UPLOADS="$SITE/wp-content/uploads"

FORCE_ALL=""
if [ "$1" = "--all" ]; then
    FORCE_ALL="yes"
fi

(
    if ! flock -n 9; then
        echo "===== $(date) =====" >> "$LOG"
        echo "Skipped: previous sync is still running." >> "$LOG"
        echo >> "$LOG"
        exit 0
    fi

    echo "===== $(date) =====" >> "$LOG"
    if [ -n "$FORCE_ALL" ]; then
        echo "Full pass requested (--all)." >> "$LOG"
    fi
    SECONDS=0

    cd "$REPO" || { echo "Result: FAILURE (no repository at $REPO)" >> "$LOG"; exit 1; }

    # 1. Bring in anything committed on GitHub since the last run (an unpushed
    #    commit from a failed run is replayed on top of it). Files written but
    #    not committed, e.g. by an export run by hand, are set aside and put
    #    back afterwards (--autostash), so they go up with this run.
    if ! git pull --rebase --autostash --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
        git rebase --abort > /dev/null 2>&1
        echo "Result: FAILURE (git pull; see git's message above)" >> "$LOG"
        echo >> "$LOG"
        exit 1
    fi

    # 2. Per-post JSON files
    ARGS=(opensiddur export-json --dir="$REPO" --url="$SITE_URL" --max-minutes="$MAX_MINUTES")
    if [ "$(date +%u)" = "$FULL_DAY" ] || [ -n "$FORCE_ALL" ]; then
        ARGS+=(--all)
    fi
    NICE=(nice -n 19)
    if command -v ionice > /dev/null; then
        NICE+=(ionice -c 3)
    fi

    "${NICE[@]}" "$PHP" -d memory_limit=1024M "$WP" --path="$SITE" "${ARGS[@]}" >> "$LOG" 2>&1
    STATUS=$?
    if [ "$STATUS" -ne 0 ]; then
        # 137 = killed by the host (e.g. for running too long or using too much memory)
        echo "Result: FAILURE (wp opensiddur export-json, exit code $STATUS, after ${SECONDS}s; nothing committed)" >> "$LOG"
        echo >> "$LOG"
        git checkout --quiet -- posts pages 2>/dev/null
        git clean --quiet -fd -- posts pages 2>/dev/null
        exit 1
    fi

    # 3. Settings backups: Atahualpa's settings (theme/theme.txt) and the
    #    widgets (theme/widgets.wie). A failure here is logged; the post
    #    backups still go up.
    if ! "${NICE[@]}" "$PHP" "$WP" --path="$SITE" --url="$SITE_URL" opensiddur export-settings --dir="$REPO" >> "$LOG" 2>&1; then
        echo "Warning: wp opensiddur export-settings failed; theme.txt and widgets.wie left as they were." >> "$LOG"
        git checkout --quiet -- theme/theme.txt theme/widgets.wie 2>/dev/null
    fi

    # 4. The site-wide JSON files
    copy_if_changed() {
        if [ -f "$1" ] && ! cmp -s "$1" "$2"; then
            cp "$1" "$2"
        fi
    }
    copy_if_changed "$UPLOADS/posts.json"              "posts/posts.json"
    copy_if_changed "$UPLOADS/categories.json"         "categories and tags/categories.json"
    copy_if_changed "$UPLOADS/tags.json"               "categories and tags/tags.json"
    copy_if_changed "$UPLOADS/contributors_by_id.json" "contributors/contributors_by_id.json"

    # 5. The Hebrew Fonts page's data files
    FONTDATA="$SITE/wp-content/plugins/custom-fonts-display/data"
    for f in fonts.json positioning-results.json coverage-results.json; do
        copy_if_changed "$FONTDATA/$f" "plugins/custom-fonts-display/data/$f"
    done

    #    The project task list (opensiddur-tasks plugin). Only tasks.json:
    #    requests.json, beside it, holds visitors' contact details and stays
    #    on the server.
    if [ -f "$UPLOADS/opensiddur-tasks/tasks.json" ]; then
        mkdir -p tasks
        copy_if_changed "$UPLOADS/opensiddur-tasks/tasks.json" "tasks/tasks.json"
    fi

    # 6. Commit and push
    git add -A -- posts pages contributors "categories and tags" \
        theme/theme.txt theme/widgets.wie plugins/custom-fonts-display/data
    [ -f tasks/tasks.json ] && git add -- tasks/tasks.json
    if git diff --cached --quiet; then
        echo "No changes to commit." >> "$LOG"
    else
        COUNT=$(git diff --cached --name-only | wc -l)
        git commit --quiet -m "data: JSON backups $(date +%Y-%m-%d) ($COUNT files)" >> "$LOG" 2>&1
        if ! git push --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
            echo "Result: FAILURE (git push; the commit stays here and goes up with the next run)" >> "$LOG"
            echo >> "$LOG"
            exit 1
        fi
        echo "Committed and pushed $COUNT files." >> "$LOG"
    fi

    echo "Result: SUCCESS (${SECONDS}s)" >> "$LOG"
    echo >> "$LOG"

) 9>"$LOCK"
