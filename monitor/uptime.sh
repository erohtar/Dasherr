#!/usr/bin/env bash
# =============================================================================
#  uptime.sh  --  minimal Uptime-Kuma replacement (bash + cron)
# =============================================================================
#  Part of Dasherr, but entirely optional: the dashboard works without it, and
#  nothing here depends on the dashboard. It writes status.json, which Dasherr
#  reads if you point it there.
#
#  Install:
#      cp uptime.conf.sample uptime.conf   # then edit the targets
#      chmod 600 uptime.conf               # it holds notification tokens
#      crontab -e  ->  * * * * * bash /path/to/Dasherr/monitor/uptime.sh >> /path/to/data/cron.log 2>&1
#
#  Keep this directory OUTSIDE the webserver's document root - uptime.conf holds
#  secrets, and a webserver will happily serve it as plain text.
#
#  Always invoked as `bash uptime.sh` so no execute bit is required (the files
#  are written over an SMB mount from Windows, where chmod does not stick).
#
#  Usage:
#      bash uptime.sh                 one pass: check due targets, alert, report
#      bash uptime.sh --force         ignore per-target intervals, check all now
#      bash uptime.sh --report-only   rebuild status.json, run no checks
#      bash uptime.sh --test-notify   send a test message on every channel
#      bash uptime.sh --status        print current state as a table
#
#  Edit uptime.conf to add targets or channels. Check types live in
#  lib/checks.sh, notification channels in lib/notify.sh.
# =============================================================================

set -uo pipefail
export LC_ALL=C

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# --- config + libraries ------------------------------------------------------
# Notification secrets may come from the environment instead of the config file,
# which is usually easier under Docker. They have to be stashed first: the config
# ships with TELEGRAM_BOT_TOKEN="" and sourcing it would otherwise clobber them.
_env_telegram_token="${TELEGRAM_BOT_TOKEN:-}"
_env_telegram_chat="${TELEGRAM_CHAT_ID:-}"

if [ ! -f "$SCRIPT_DIR/uptime.conf" ]; then
    echo "uptime: $SCRIPT_DIR/uptime.conf not found - copy uptime.conf.sample to uptime.conf and edit it" >&2
    exit 2
fi

# shellcheck source=/dev/null
. "$SCRIPT_DIR/uptime.conf"

# A value set in the config wins; the environment fills in where it is blank.
TELEGRAM_BOT_TOKEN="${TELEGRAM_BOT_TOKEN:-$_env_telegram_token}"
TELEGRAM_CHAT_ID="${TELEGRAM_CHAT_ID:-$_env_telegram_chat}"

# UPTIME_DATA_DIR / UPTIME_WEB_DIR let a test run keep its files out of the way;
# in normal operation neither is set and the uptime.conf values apply.
#
# WEB_DIR falls back twice on purpose. Without the ${WEB_DIR:-...} inner default
# this line aborts under `set -u` with an unbound-variable error if a fresh
# uptime.conf omits WEB_DIR. The final default writes into Dasherr's own www/,
# so a clone plus a crontab line works with no configuration at all.
DATA_DIR="${UPTIME_DATA_DIR:-$SCRIPT_DIR/data}"
WEB_DIR="${UPTIME_WEB_DIR:-${WEB_DIR:-$SCRIPT_DIR/../www/uptime}}"
LOG_DIR="$DATA_DIR/log"
STATE_DIR="$DATA_DIR/state"
INCIDENTS_FILE="$DATA_DIR/incidents.csv"
PENDING_FILE="$DATA_DIR/pending_notifications.txt"
PRUNE_STAMP="$DATA_DIR/.last_prune"
LOCK_FILE="$DATA_DIR/.lock"

mkdir -p "$LOG_DIR" "$STATE_DIR"

# shellcheck source=/dev/null
. "$SCRIPT_DIR/lib/checks.sh"
# shellcheck source=/dev/null
. "$SCRIPT_DIR/lib/notify.sh"
# shellcheck source=/dev/null
. "$SCRIPT_DIR/lib/report.sh"

# --- single-instance lock ----------------------------------------------------
# Re-exec under flock so a slow run can never overlap the next cron tick.
if command -v flock >/dev/null 2>&1 && [ -z "${UPTIME_LOCKED:-}" ]; then
    export UPTIME_LOCKED=1
    exec flock -n "$LOCK_FILE" bash "${BASH_SOURCE[0]}" "$@"
fi

# =============================================================================
#  state helpers
# =============================================================================
#  One file per target: status<TAB>consec_fails<TAB>since<TAB>last_check<TAB>alerted<TAB>latency<TAB>detail
#    status  : up | down | unknown
#    since   : epoch the current status began (for a DOWN, the FIRST failure)
#    alerted : 1 once a DOWN alert has been sent for this outage

read_state() {
    local f="$STATE_DIR/$1.state"
    STATE_STATUS="unknown"; STATE_CONSEC=0; STATE_SINCE=0
    STATE_CHECK=0; STATE_ALERTED=0; STATE_LATENCY=0; STATE_DETAIL=""
    [ -f "$f" ] || return 0
    IFS=$'\t' read -r STATE_STATUS STATE_CONSEC STATE_SINCE STATE_CHECK \
                      STATE_ALERTED STATE_LATENCY STATE_DETAIL < "$f"
    : "${STATE_STATUS:=unknown}" "${STATE_CONSEC:=0}" "${STATE_SINCE:=0}"
    : "${STATE_CHECK:=0}" "${STATE_ALERTED:=0}" "${STATE_LATENCY:=0}" "${STATE_DETAIL:=}"
}

write_state() {
    printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$2" "$3" "$4" "$5" "$6" "$7" "$8" \
        > "$STATE_DIR/$1.state"
}

# --- misc helpers ------------------------------------------------------------
sanitize() {   # strip commas/tabs/newlines so CSV fields stay well formed
    printf '%s' "$1" | tr ',\t\r\n' ';   ' | cut -c1-160
}

human_duration() {
    local s="$1" d h m
    d=$(( s / 86400 )); h=$(( (s % 86400) / 3600 ))
    m=$(( (s % 3600) / 60 ));  s=$(( s % 60 ))
    if   [ "$d" -gt 0 ]; then printf '%dd %dh %dm' "$d" "$h" "$m"
    elif [ "$h" -gt 0 ]; then printf '%dh %dm' "$h" "$m"
    elif [ "$m" -gt 0 ]; then printf '%dm %ds' "$m" "$s"
    else                      printf '%ds' "$s"
    fi
}

log_check() {  # epoch, target, up(1/0), latency_ms, detail
    printf '%s,%s,%s,%s,%s,%s\n' \
        "$1" "$(date -Iseconds -d "@$1" 2>/dev/null || date -Iseconds)" \
        "$2" "$3" "$4" "$(sanitize "$5")" \
        >> "$LOG_DIR/checks-$(date +%Y-%m).csv"
}

log_incident() {  # epoch, target, event, duration_s, detail
    printf '%s,%s,%s,%s,%s,%s\n' \
        "$1" "$(date -Iseconds -d "@$1" 2>/dev/null || date -Iseconds)" \
        "$2" "$3" "$4" "$(sanitize "$5")" \
        >> "$INCIDENTS_FILE"
}

prune_logs() {  # keep RETENTION_MONTHS of monthly CSVs, once per day
    local today keep
    today=$(date +%Y-%m-%d)
    [ "$(cat "$PRUNE_STAMP" 2>/dev/null)" = "$today" ] && return 0
    keep=$(( ${RETENTION_MONTHS:-3} ))
    ls -1 "$LOG_DIR"/checks-*.csv 2>/dev/null | head -n -"$keep" | while IFS= read -r f; do
        [ -n "$f" ] && rm -f "$f"
    done
    printf '%s\n' "$today" > "$PRUNE_STAMP"
}

# =============================================================================
#  the check pass
# =============================================================================
run_pass() {
    local force="$1"
    local entry name type spec interval fails_before
    local now result status latency detail up_flag
    local consec since alerted msg dur

    for entry in "${TARGETS[@]}"; do
        case "$entry" in ''|'#'*) continue ;; esac
        IFS='|' read -r name type spec interval fails_before <<< "$entry"
        [ -n "$name" ] && [ -n "$type" ] && [ -n "$spec" ] || continue
        : "${interval:=60}" "${fails_before:=2}"

        now=$(date +%s)
        read_state "$name"

        # honour each target's own interval (cron ticks every minute).
        # 5s of slack so a 60s target is not skipped by scheduling jitter.
        if [ "$force" != "1" ] && [ "$STATE_CHECK" -gt 0 ] \
           && [ $(( now - STATE_CHECK )) -lt $(( interval - 5 )) ]; then
            continue
        fi

        result=$(run_check "$type" "$spec")
        read -r status latency detail <<< "$result"
        [ "$status" = "up" ] || status="down"
        [ -n "$latency" ] || latency=0

        up_flag=0; [ "$status" = "up" ] && up_flag=1
        log_check "$now" "$name" "$up_flag" "$latency" "$detail"

        consec="$STATE_CONSEC"; since="$STATE_SINCE"; alerted="$STATE_ALERTED"

        if [ "$status" = "up" ]; then
            if [ "$STATE_STATUS" = "down" ] && [ "$alerted" = "1" ]; then
                dur=$(( now - since ))
                msg="🟢 [${HOSTNAME_LABEL}] ${name} is UP again — was down $(human_duration "$dur")"
                notify_all "$msg"
                log_incident "$now" "$name" "UP" "$dur" "recovered after $(human_duration "$dur")"
            fi
            [ "$STATE_STATUS" = "up" ] || since="$now"
            consec=0; alerted=0
        else
            consec=$(( consec + 1 ))
            [ "$STATE_STATUS" = "down" ] || since="$now"
            if [ "$consec" -ge "$fails_before" ] && [ "$alerted" != "1" ]; then
                msg="🔴 [${HOSTNAME_LABEL}] ${name} is DOWN (${type} ${spec}) — ${detail}"
                notify_all "$msg"
                log_incident "$now" "$name" "DOWN" 0 "$detail"
                alerted=1
            fi
        fi

        write_state "$name" "$status" "$consec" "$since" "$now" "$alerted" "$latency" "$(sanitize "$detail")"
    done
}

print_status() {
    local entry name type spec rest since_txt
    printf '%-12s %-8s %-8s %-12s %s\n' TARGET STATUS LATENCY SINCE DETAIL
    for entry in "${TARGETS[@]}"; do
        case "$entry" in ''|'#'*) continue ;; esac
        IFS='|' read -r name type spec rest <<< "$entry"
        [ -n "$name" ] || continue
        read_state "$name"
        if [ "${STATE_SINCE:-0}" -gt 0 ]; then
            since_txt=$(human_duration $(( $(date +%s) - STATE_SINCE )))
        else
            since_txt="-"
        fi
        printf '%-12s %-8s %-8s %-12s %s\n' \
            "$name" "$STATE_STATUS" "${STATE_LATENCY}ms" "$since_txt" "$STATE_DETAIL"
    done
}

# =============================================================================
#  entry point
# =============================================================================
main() {
    local mode="run" force=0

    case "${1:-}" in
        --report-only) mode="report" ;;
        --test-notify) mode="test" ;;
        --status)      mode="status" ;;
        --force)       force=1 ;;
        "")            ;;
        *) echo "unknown option: $1 (see the header of $0)" >&2; exit 2 ;;
    esac

    case "$mode" in
        status)
            print_status
            ;;
        test)
            if notify_all "✅ [${HOSTNAME_LABEL}] uptime.sh test message — notifications are working."; then
                echo "test notification sent on: ${NOTIFY_CHANNELS[*]}"
            else
                echo "test notification FAILED (queued for retry in $PENDING_FILE)" >&2
                exit 1
            fi
            ;;
        report)
            generate_report && echo "status.json written to $(_resolve_web_dir)"
            ;;
        run)
            flush_pending
            run_pass "$force"
            prune_logs
            generate_report
            ;;
    esac
}

main "$@"
