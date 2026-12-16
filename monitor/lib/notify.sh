# =============================================================================
#  lib/notify.sh  --  one function per notification channel
# =============================================================================
#  Contract: notify_<channel> "message"  returns 0 on success, non-zero on
#  failure. Failures are queued in $PENDING_FILE and retried on the next run,
#  so an alert raised while the internet is down still arrives afterwards.
#
#  To add a channel: write notify_<name>() here, then add <name> to
#  NOTIFY_CHANNELS in uptime.conf. Nothing else needs to change.
# =============================================================================

notify_telegram() {
    local msg="$1" resp esc

    [ -n "${TELEGRAM_BOT_TOKEN:-}" ] && [ -n "${TELEGRAM_CHAT_ID:-}" ] || return 1

    # JSON body over stdin, not --data-urlencode on the command line: passing
    # UTF-8 (emoji, em dashes) as an argument gets mangled by the codepage
    # conversion in Windows builds of curl. stdin is byte-exact everywhere.
    esc=$(printf '%s' "$msg" \
            | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' \
            | tr -d '\000-\010\013\014\016-\037' \
            | awk '{ printf "%s%s", (NR > 1 ? "\\n" : ""), $0 }')

    resp=$(printf '{"chat_id":"%s","text":"%s","disable_web_page_preview":true}' \
                "$TELEGRAM_CHAT_ID" "$esc" \
            | curl -s --max-time 15 -H "Content-Type: application/json" -d @- \
                "https://api.telegram.org/bot${TELEGRAM_BOT_TOKEN}/sendMessage" 2>/dev/null) || return 1

    [ -n "${UPTIME_DEBUG:-}" ] && echo "telegram: $resp" >&2

    case "$resp" in
        *'"ok":true'*) return 0 ;;
        *)             return 1 ;;
    esac
}

# --- dispatcher --------------------------------------------------------------
# Sends to every channel in NOTIFY_CHANNELS. Queues whatever fails.
notify_all() {
    local msg="$1" ch failed=0 flat

    flat=$(printf '%s' "$msg" | awk '{ printf "%s%s", (NR>1 ? "\\n" : ""), $0 }')

    for ch in "${NOTIFY_CHANNELS[@]}"; do
        if ! type "notify_${ch}" >/dev/null 2>&1; then
            echo "notify: no notify_${ch}() defined -- check uptime.conf" >&2
            continue
        fi
        if ! "notify_${ch}" "$msg"; then
            printf '%s\t%s\n' "$ch" "$flat" >> "$PENDING_FILE"
            failed=1
        fi
    done
    return "$failed"
}

# --- retry queue -------------------------------------------------------------
# Called once at the start of every run, before any new checks.
flush_pending() {
    local tmp ch flat msg kept=0

    [ -s "$PENDING_FILE" ] || return 0
    tmp="${PENDING_FILE}.tmp"
    : > "$tmp"

    while IFS=$'\t' read -r ch flat; do
        [ -n "$ch" ] || continue
        msg=$(printf '%b' "$flat")
        if type "notify_${ch}" >/dev/null 2>&1 && "notify_${ch}" "$msg"; then
            continue
        fi
        printf '%s\t%s\n' "$ch" "$flat" >> "$tmp"
        kept=1
    done < "$PENDING_FILE"

    if [ "$kept" -eq 1 ]; then
        mv -f "$tmp" "$PENDING_FILE"
    else
        rm -f "$tmp" "$PENDING_FILE"
    fi
}
