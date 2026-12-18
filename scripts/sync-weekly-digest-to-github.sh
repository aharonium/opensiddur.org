#!/bin/bash
#
# Publish the weekly digest feed to GitHub
#
# Run early every Friday morning by a system cron job on the opensiddur.org
# server, before the RSS-to-email service sends the weekly email at 5 am New
# York time. It:
#   1. updates the server's copy of the aharonium/opensiddur.org repository
#      (git pull);
#   2. writes feeds/weekly-digest.xml with "wp opensiddur weekly-digest"
#      (Custom RSS Digest plugin): the resources published in the past week;
#   3. commits it and pushes it to GitHub, where the email service reads it at
#      https://raw.githubusercontent.com/aharonium/opensiddur.org/master/feeds/weekly-digest.xml
#
# It shares its lock with sync-json-to-github.sh, since both work in the same
# copy of the repository: if the JSON sync is running, this waits for it (up to
# WAIT_MINUTES) rather than running git beside it.
#
# It can also be run by hand at any time; it rebuilds the most recent week.
#
# The push uses the server's GitHub deploy key (~/.ssh), which never goes
# into the repository.
#
# Written by Aharon Varady for the Open Siddur Project

PHP="/opt/cpanel/ea-php84/root/usr/bin/php" #your php
WP="/usr/local/bin/wp" #your wp-cli
SITE="/home/.../your_site_root" #your site root
REPO="/home/.../opensiddur.org-repo" #the server's copy of the GitHub repository (outside your site root)
LOG="/home/.../logs/weekly-digest.log" #where this script reports what it did
LOCK="/home/.../tmp/json-sync.lock" #the SAME lock file as sync-json-to-github.sh
SITE_URL="https://opensiddur.org" #the site's address, so links in the feed are right
BRANCH="master"
FEED="feeds/weekly-digest.xml" #where the feed goes in the repository
WAIT_MINUTES="45" #how long to wait for a running JSON sync to finish

(
    echo "===== $(date) =====" >> "$LOG"
    if ! flock -w $(( WAIT_MINUTES * 60 )) 9; then
        echo "Result: FAILURE (the JSON sync held the lock for over $WAIT_MINUTES minutes; the feed was not updated)" >> "$LOG"
        echo >> "$LOG"
        exit 1
    fi
    SECONDS=0

    cd "$REPO" || { echo "Result: FAILURE (no repository at $REPO)" >> "$LOG"; exit 1; }

    # 1. Bring in anything committed on GitHub since the last run.
    if ! git pull --rebase --autostash --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
        git rebase --abort > /dev/null 2>&1
        echo "Result: FAILURE (git pull; see git's message above)" >> "$LOG"
        echo >> "$LOG"
        exit 1
    fi

    # 2. Write the feed.
    if ! "$PHP" "$WP" --path="$SITE" --url="$SITE_URL" opensiddur weekly-digest --file="$REPO/$FEED" >> "$LOG" 2>&1; then
        echo "Result: FAILURE (wp opensiddur weekly-digest; nothing committed)" >> "$LOG"
        echo >> "$LOG"
        git checkout --quiet -- "$FEED" 2>/dev/null
        exit 1
    fi

    # 3. Commit and push.
    git add -- "$FEED"
    if git diff --cached --quiet; then
        echo "No changes to commit." >> "$LOG"
    else
        COUNT=$(grep -c '<item>' "$FEED")
        git commit --quiet -m "feed: weekly digest $(date +%Y-%m-%d) ($COUNT items)" >> "$LOG" 2>&1
        # Up to three tries a minute apart, since the email goes out soon after.
        PUSHED=""
        for TRY in 1 2 3; do
            if git push --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
                PUSHED="yes"
                break
            fi
            sleep 60
            git pull --rebase --quiet origin "$BRANCH" >> "$LOG" 2>&1 || git rebase --abort > /dev/null 2>&1
        done
        if [ -z "$PUSHED" ]; then
            echo "Result: FAILURE (git push, three tries; the commit stays here and goes up with the next JSON sync)" >> "$LOG"
            echo >> "$LOG"
            exit 1
        fi
        echo "Committed and pushed $FEED ($COUNT items)." >> "$LOG"
    fi

    echo "Result: SUCCESS (${SECONDS}s)" >> "$LOG"
    echo >> "$LOG"

) 9>"$LOCK"
