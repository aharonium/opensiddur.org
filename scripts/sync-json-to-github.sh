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
#      hours). The work is done in parts of PART_MINUTES, and each part is
#      committed and pushed as soon as it is done, so if the host stops the
#      script, only the part it was in has to be done again;
#   3. writes Atahualpa's settings (theme/theme.txt) and the widgets
#      (theme/widgets.wie) with "wp opensiddur export-settings";
#   4. copies in posts.json, categories.json, tags.json and
#      contributors_by_id.json, which WP-Cron already rebuilds every night;
#   5. copies in the Hebrew Fonts page's data files (fonts.json,
#      positioning-results.json, coverage-results.json), and the public task
#      list (tasks.json) kept by the Open Siddur Project Tasks plugin;
#   6. commits whatever changed and pushes it to GitHub.
#
# If the host stops the export, the script waits and tries again. If the host
# stops this script itself, it can't report that; the next run does ("the run
# that started ... ended without a result") and carries on from there.
#
# The push uses the server's GitHub deploy key (~/.ssh), which never goes
# into the repository.
#
# Two cron jobs (server time, UTC):
#
#     17 8 * * *      the nightly run:   /bin/bash ~/bin/sync-json-to-github.sh
#     47 9-13 * * *   the safety net:    /bin/bash ~/bin/sync-json-to-github.sh --if-needed
#
# With --if-needed it does nothing, and logs nothing, if a run has already
# succeeded today or is still going.
#
# A full pass can also be started by hand, e.g. after a field is added to or
# removed from the export, or after a batch change that re-saves many posts.
# Run in the background, it carries on after the Terminal closes, and reports
# to the log as usual:
#
#     nohup /bin/bash ~/bin/sync-json-to-github.sh --all > /dev/null 2>&1 &
#
# Written by Aharon Varady for the Open Siddur Project

PHP="/opt/cpanel/ea-php84/root/usr/bin/php" #your php
WP="/usr/local/bin/wp" #your wp-cli
SITE="/home/.../your_site_root" #your site root
REPO="/home/.../opensiddur.org-repo" #the server's copy of the GitHub repository (outside your site root)
LOG="/home/.../logs/json-sync.log" #where this script reports what it did
LOCK="/home/.../tmp/json-sync.lock" #lock file, so two runs never overlap (the SAME one as in sync-weekly-digest-to-github.sh)
STATE="/home/.../tmp/json-sync.state" #where this script keeps track of how far it got
SITE_URL="https://opensiddur.org" #the site's address, so plugins that expect a web request know their host
BRANCH="master"
FULL_DAY="7" #day of the week for checking every post (1 = Monday ... 7 = Sunday)
PAUSE_MS="250" #how long to rest after each post, in thousandths of a second. Raise it (e.g. 1000) if the server is struggling
PART_MINUTES="20" #how long each part of the export takes, at most
TRIES="3" #how many times to try a part that the host stops
WAIT_MINUTES="5" #how long to wait before trying again
GIT_MINUTES="10" #how long a git pull or push may take

UPLOADS="$SITE/wp-content/uploads"

FORCE_ALL=""
IF_NEEDED=""
for ARG in "$@"; do
    case "$ARG" in
        --all)       FORCE_ALL="yes" ;;
        --if-needed) IF_NEEDED="yes" ;;
        *)           echo "Unknown option: $ARG (use --all or --if-needed)"; exit 2 ;;
    esac
done

log()  { echo "$*" >> "$LOG"; }
step() { log "[$(date +%H:%M:%S)] $*"; STEP="$*"; save_state; }

# What the next run needs to know. FULL is "yes" from when a full pass is due
# until its first part is done; after that, the export keeps its own list of
# the posts still to check. FULL_DATE is when the last full pass was begun.
save_state() {
    printf '%s\n' "STATUS=$STATUS_NOW" "STARTED=$STARTED" "STEP=$STEP" "FULL=$FULL" "FULL_DATE=$FULL_DATE" "LAST_SUCCESS=$LAST_SUCCESS" > "$STATE.new" \
        && mv -f "$STATE.new" "$STATE"
}
from_state() { [ -f "$STATE" ] && sed -n "s/^$1=//p" "$STATE" | head -n 1; }

finish() { # finish <done|failed> <message>
    STATUS_NOW="$1"
    [ "$1" = "done" ] && LAST_SUCCESS="$(date +%Y-%m-%d)"
    save_state
    log "Result: $2"
    log ""
    [ "$1" = "done" ] && exit 0
    exit 1
}

copy_if_changed() {
    if [ -f "$1" ] && ! cmp -s "$1" "$2"; then
        cp "$1" "$2"
    fi
}

# A file that was cut off while being written must not be committed.
drop_broken_json() {
    git ls-files -z --modified --others --exclude-standard -- posts pages \
        | "$PHP" -r '
            foreach ( explode( "\0", stream_get_contents( STDIN ) ) as $f ) {
                if ( substr( $f, -5 ) === ".json" && is_file( $f ) && null === json_decode( file_get_contents( $f ) ) ) {
                    echo $f, "\0";
                }
            }' \
        | while IFS= read -r -d '' FILE; do
            log "Warning: $FILE is not complete; left out."
            git checkout --quiet -- "$FILE" 2>/dev/null || rm -f -- "$FILE"
        done
}

commit_and_push() { # commit_and_push <note for the commit message>
    drop_broken_json
    git add -A -- posts pages contributors "categories and tags" \
        theme/theme.txt theme/widgets.wie plugins/custom-fonts-display/data >> "$LOG" 2>&1
    [ -f tasks/tasks.json ] && git add -- tasks/tasks.json
    if ! git diff --cached --quiet; then
        COUNT=$(git diff --cached --name-only | wc -l)
        if ! git commit --quiet -m "data: JSON backups $(date +%Y-%m-%d) ($COUNT files$1)" >> "$LOG" 2>&1; then
            finish failed "FAILURE (git commit; see git's message above. The files stay here for the next run)"
        fi
        log "Committed $COUNT files."
    fi
    # Also sends up a commit that an earlier run made but could not push
    if [ "$(git rev-list --count "origin/$BRANCH..HEAD" 2>/dev/null)" != "0" ]; then
        if ! timeout $(( GIT_MINUTES * 60 )) git push --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
            # Something may have been merged on GitHub in the meantime
            pull && timeout $(( GIT_MINUTES * 60 )) git push --quiet origin "$BRANCH" >> "$LOG" 2>&1 \
                || finish failed "FAILURE (git push; the commit stays here and goes up with the next run)"
        fi
        log "Pushed to GitHub."
    fi
}

# Bring in anything committed on GitHub since the last run (an unpushed commit
# from a failed run is replayed on top of it). Files written but not committed,
# e.g. by a run that was stopped, are set aside and put back afterwards
# (--autostash), so they go up with this run.
pull() {
    if ! timeout $(( GIT_MINUTES * 60 )) git pull --rebase --autostash --quiet origin "$BRANCH" >> "$LOG" 2>&1; then
        git rebase --abort > /dev/null 2>&1
        return 1
    fi
}

(
    if ! flock -n 9; then
        [ -n "$IF_NEEDED" ] && exit 0
        log "===== $(date) ====="
        log "Skipped: previous sync is still running."
        log ""
        exit 0
    fi

    LAST_SUCCESS="$(from_state LAST_SUCCESS)"
    if [ -n "$IF_NEEDED" ] && [ "$LAST_SUCCESS" = "$(date +%Y-%m-%d)" ]; then
        exit 0
    fi

    log "===== $(date) ====="
    [ -n "$IF_NEEDED" ] && log "No successful run yet today, so trying again (--if-needed)."
    SECONDS=0

    # Did the last run end without a result?
    OLD_STATUS="$(from_state STATUS)"
    FULL="$(from_state FULL)"
    FULL_DATE="$(from_state FULL_DATE)"
    if [ "$OLD_STATUS" = "running" ]; then
        log "Note: the run that started $(from_state STARTED) ended without a result; something stopped the script. Last step: $(from_state STEP)"
        log "      Last sign of life: $(date -r "$STATE")"
    fi

    # A full pass is due on FULL_DAY, once: not again if today's was stopped
    # partway, since the export then knows which posts are left.
    if [ -n "$FORCE_ALL" ]; then
        FULL="yes"
        log "Full pass requested (--all)."
    elif [ "$(date +%u)" = "$FULL_DAY" ] && [ "$FULL_DATE" != "$(date +%Y-%m-%d)" ]; then
        FULL="yes"
        log "Full pass: every post is checked today."
    elif [ "$FULL" = "yes" ]; then
        log "Full pass: still due from an earlier run."
    fi

    [ "$FULL" = "yes" ] && FULL_DATE="$(date +%Y-%m-%d)"

    STATUS_NOW="running"
    STARTED="$(date '+%Y-%m-%d %H:%M:%S')"
    trap 'log "[$(date +%H:%M:%S)] Told to stop (signal) during: $STEP"; finish failed "FAILURE (stopped by a signal after ${SECONDS}s)"' TERM INT HUP

    cd "$REPO" || finish failed "FAILURE (no repository at $REPO)"

    # Tidy up after a git command that was cut off. Nothing else is using this
    # copy of the repository now, since this run holds the lock.
    if [ -f .git/index.lock ] && [ -n "$(find .git/index.lock -mmin +10)" ]; then
        rm -f .git/index.lock
        log "Removed a git lock file left by a run that was stopped."
    fi
    if [ -d .git/rebase-merge ] || [ -d .git/rebase-apply ]; then
        git rebase --abort >> "$LOG" 2>&1
        log "Cleared a git pull left unfinished by a run that was stopped."
    fi

    # 1. Bring in what is new on GitHub
    step "git pull"
    pull || finish failed "FAILURE (git pull; see git's message above, or it took over $GIT_MINUTES minutes)"

    # 2. Per-post JSON files, in parts
    NICE=(nice -n 19)
    if command -v ionice > /dev/null; then
        NICE+=(ionice -c 3)
    fi

    PART=1
    while true; do
        TRY=1
        while true; do
            ARGS=(opensiddur export-json --dir="$REPO" --url="$SITE_URL" --max-minutes="$PART_MINUTES" --pause="$PAUSE_MS")
            [ "$FULL" = "yes" ] && ARGS+=(--all)
            step "export, part $PART$([ "$TRY" -gt 1 ] && echo ", try $TRY")"

            OUTPUT="$STATE.output"
            "${NICE[@]}" "$PHP" -d memory_limit=1024M "$WP" --path="$SITE" "${ARGS[@]}" > "$OUTPUT" 2>&1
            CODE=$?
            cat "$OUTPUT" >> "$LOG"

            [ "$CODE" -eq 0 ] && break

            # 128 and up = stopped from outside (137 = killed, e.g. by the host).
            # The files written so far are good, and stay for the next try.
            if [ "$CODE" -lt 128 ]; then
                rm -f "$OUTPUT"
                finish failed "FAILURE (wp opensiddur export-json, exit code $CODE, after ${SECONDS}s; the files written stay here, not committed)"
            fi
            log "The export was stopped from outside (exit code $CODE), after ${SECONDS}s."
            if [ "$TRY" -ge "$TRIES" ]; then
                rm -f "$OUTPUT"
                finish failed "FAILURE (the export was stopped $TRIES times; the next run carries on from here)"
            fi
            TRY=$(( TRY + 1 ))
            log "Trying again in $WAIT_MINUTES minutes."
            sleep $(( WAIT_MINUTES * 60 ))
        done

        FULL="no" # from here on, the export knows what is left
        save_state
        MORE=""
        grep -q 'left for the next run' "$OUTPUT" && MORE="yes"
        rm -f "$OUTPUT"
        [ -z "$MORE" ] && break

        step "commit and push, part $PART"
        commit_and_push ", part $PART"
        PART=$(( PART + 1 ))
        if [ "$PART" -gt 60 ]; then
            finish failed "FAILURE (still not finished after 60 parts; the next run carries on from here)"
        fi
    done

    # 3. Settings backups: Atahualpa's settings (theme/theme.txt) and the
    #    widgets (theme/widgets.wie). A failure here is logged; the post
    #    backups still go up.
    step "settings and site-wide files"
    if ! "${NICE[@]}" "$PHP" "$WP" --path="$SITE" --url="$SITE_URL" opensiddur export-settings --dir="$REPO" >> "$LOG" 2>&1; then
        log "Warning: wp opensiddur export-settings failed; theme.txt and widgets.wie left as they were."
        git checkout --quiet -- theme/theme.txt theme/widgets.wie 2>/dev/null
    fi

    # 4. The site-wide JSON files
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
    step "commit and push"
    commit_and_push ""

    finish done "SUCCESS (${SECONDS}s)"

) 9>"$LOCK"
