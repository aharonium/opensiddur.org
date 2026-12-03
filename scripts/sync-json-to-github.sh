#!/bin/bash
#
# Sync JSON backups to GitHub
#
# Run nightly by a system cron job on the opensiddur.org server. It:
#   1. updates the server's copy of the aharonium/opensiddur.org repository
#      (git pull), so changes made on GitHub are never overwritten;
#   2. writes the per-post JSON backup files into it with
#      "wp opensiddur export-json" (opensiddur-site plugin): only posts
#      modified since the last run on weekdays, every post on FULL_DAY;
#   3. copies in posts.json, categories.json, tags.json and
#      contributors_by_id.json, which WP-Cron already rebuilds every night;
#   4. commits whatever changed and pushes it to GitHub.
#
# The push uses the server's GitHub deploy key (~/.ssh), which never goes
# into the repository.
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
ADMIN_CONTEXT="1" #1 = render posts as the export2json web export does (from wp-admin)

UPLOADS="$SITE/wp-content/uploads"

(
    if ! flock -n 9; then
        echo "===== $(date) =====" >> "$LOG"
        echo "Skipped: previous sync is still running." >> "$LOG"
        echo >> "$LOG"
        exit 0
    fi

    echo "===== $(date) =====" >> "$LOG"
    SECONDS=0

    cd "$REPO" || { echo "Result: FAILURE (no repository at $REPO)" >> "$LOG"; exit 1; }

    # 1. Bring in anything committed on GitHub since the last run (an unpushed
    #    commit from a failed run is replayed on top of it)
    if ! git pull --rebase --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
        git rebase --abort > /dev/null 2>&1
        echo "Result: FAILURE (git pull; a change on GitHub conflicts with the server copy)" >> "$LOG"
        echo >> "$LOG"
        exit 1
    fi

    # 2. Per-post JSON files
    ARGS=(opensiddur export-json --dir="$REPO" --url="$SITE_URL")
    if [ "$(date +%u)" = "$FULL_DAY" ]; then
        ARGS+=(--all)
    fi
    REQUIRE=()
    if [ "$ADMIN_CONTEXT" = "1" ]; then
        REQUIRE=(--require="$REPO/scripts/wp-admin-context.php")
    fi
    NICE=(nice -n 19)
    if command -v ionice > /dev/null; then
        NICE+=(ionice -c 3)
    fi

    if ! "${NICE[@]}" "$PHP" -d memory_limit=1024M "$WP" --path="$SITE" "${REQUIRE[@]}" "${ARGS[@]}" >> "$LOG" 2>&1; then
        echo "Result: FAILURE (wp opensiddur export-json; nothing committed)" >> "$LOG"
        echo >> "$LOG"
        git checkout --quiet -- posts pages 2>/dev/null
        git clean --quiet -fd -- posts pages 2>/dev/null
        exit 1
    fi

    # 3. The site-wide JSON files
    copy_if_changed() {
        if [ -f "$1" ] && ! cmp -s "$1" "$2"; then
            cp "$1" "$2"
        fi
    }
    copy_if_changed "$UPLOADS/posts.json"              "posts/posts.json"
    copy_if_changed "$UPLOADS/categories.json"         "categories and tags/categories.json"
    copy_if_changed "$UPLOADS/tags.json"               "categories and tags/tags.json"
    copy_if_changed "$UPLOADS/contributors_by_id.json" "contributors/contributors_by_id.json"

    # 4. Commit and push
    git add -A -- posts pages contributors "categories and tags"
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
