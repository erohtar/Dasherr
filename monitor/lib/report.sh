# =============================================================================
#  lib/report.sh  --  aggregates the CSV logs into status.json for the web page
# =============================================================================
#  Reads:  $LOG_DIR/checks-YYYY-MM.csv, $INCIDENTS_FILE, $STATE_DIR/*.state
#  Writes: $WEB_DIR/status.json   (atomically, via a .tmp + mv)
#
#  The HTML page is static and never rewritten here -- only this JSON changes.
# =============================================================================

_json_esc() {
    printf '%s' "$1" \
        | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' \
        | tr '\t\r\n' '   ' \
        | tr -d '\000-\010\013\014\016-\037'
}

# Resolve the output directory: WEB_DIR normally, WEB_DIR_ALT when running the
# smoke test from Windows (where /home/pi does not exist).
_resolve_web_dir() {
    # An explicit UPTIME_WEB_DIR always wins -- never silently redirect a test run.
    if [ -n "${UPTIME_WEB_DIR:-}" ]; then
        printf '%s' "$UPTIME_WEB_DIR"
        return 0
    fi
    # On the Pi the webroot (or at least its parent) exists, so use it even on the
    # very first run when the uptime/ subdirectory has not been created yet.
    if [ -d "$WEB_DIR" ] || [ -d "$(dirname "$WEB_DIR")" ]; then
        printf '%s' "$WEB_DIR"
        return 0
    fi
    if [ -n "${WEB_DIR_ALT:-}" ] && [ -d "$(dirname "$WEB_DIR_ALT")" ]; then
        printf '%s' "$WEB_DIR_ALT"
        return 0
    fi
    printf '%s' "$WEB_DIR"
}

generate_report() {
    local now web tmp entry name type spec interval fails_before
    local st_status st_consec st_since st_check st_alerted st_latency st_detail
    local agg first=1 i logfiles=()

    now=$(date +%s)
    web=$(_resolve_web_dir)
    mkdir -p "$web" 2>/dev/null || { echo "report: cannot create $web" >&2; return 1; }
    tmp="${web}/.status.json.tmp"

    # current + 2 previous months is comfortably more than the 30d window
    while IFS= read -r f; do
        [ -n "$f" ] && logfiles+=("$f")
    done < <(ls -1 "$LOG_DIR"/checks-*.csv 2>/dev/null | tail -n 3)

    {
        printf '{\n'
        printf '  "generated": "%s",\n'   "$(date -Iseconds)"
        printf '  "generated_epoch": %s,\n' "$now"
        printf '  "host": "%s",\n'        "$(_json_esc "$HOSTNAME_LABEL")"
        printf '  "targets": [\n'

        for entry in "${TARGETS[@]}"; do
            case "$entry" in ''|'#'*) continue ;; esac
            IFS='|' read -r name type spec interval fails_before <<< "$entry"
            [ -n "$name" ] || continue

            agg=""      # must reset per target: no logs must not inherit the last one's numbers
            read_state "$name"
            st_status="$STATE_STATUS"; st_consec="$STATE_CONSEC"; st_since="$STATE_SINCE"
            st_check="$STATE_CHECK";   st_alerted="$STATE_ALERTED"
            st_latency="$STATE_LATENCY"; st_detail="$STATE_DETAIL"

            if [ "${#logfiles[@]}" -gt 0 ]; then
                agg=$(awk -F, -v now="$now" -v t="$name" '
                    $3 == t {
                        e = $1 + 0; u = $4 + 0; age = now - e
                        if (age < 0) age = 0
                        if (age <= 86400)   { n24++; s24 += u
                                              b = int(age / 1800)
                                              if (b < 48) { bn[b]++; bs[b] += u } }
                        if (age <= 604800)  { n7++;  s7  += u }
                        if (age <= 2592000) { n30++; s30 += u }
                    }
                    END {
                        printf "%s %s %s",
                            (n24 ? sprintf("%.3f", s24 * 100 / n24) : "null"),
                            (n7  ? sprintf("%.3f", s7  * 100 / n7)  : "null"),
                            (n30 ? sprintf("%.3f", s30 * 100 / n30) : "null")
                        for (i = 47; i >= 0; i--)
                            printf " %s", (bn[i] ? sprintf("%.3f", bs[i] / bn[i]) : "-1")
                        printf "\n"
                    }' "${logfiles[@]}" 2>/dev/null)
            fi
            [ -n "$agg" ] || agg="null null null$(printf ' -1%.0s' $(seq 1 48))"

            # shellcheck disable=SC2206
            local parts=($agg)

            [ "$first" -eq 1 ] || printf ',\n'
            first=0

            printf '    {\n'
            printf '      "name": "%s",\n'   "$(_json_esc "$name")"
            printf '      "type": "%s",\n'   "$(_json_esc "$type")"
            printf '      "spec": "%s",\n'   "$(_json_esc "$spec")"
            printf '      "interval": %s,\n' "${interval:-0}"
            printf '      "status": "%s",\n' "${st_status:-unknown}"
            printf '      "since": %s,\n'    "${st_since:-0}"
            printf '      "last_check": %s,\n'    "${st_check:-0}"
            printf '      "last_latency_ms": %s,\n' "${st_latency:-0}"
            printf '      "last_detail": "%s",\n'  "$(_json_esc "${st_detail:-}")"
            printf '      "uptime_24h": %s,\n' "${parts[0]}"
            printf '      "uptime_7d": %s,\n'  "${parts[1]}"
            printf '      "uptime_30d": %s,\n' "${parts[2]}"
            printf '      "buckets_24h": ['
            for i in $(seq 3 50); do
                [ "$i" -eq 3 ] || printf ','
                printf '%s' "${parts[$i]:--1}"
            done
            printf ']\n'
            printf '    }'
        done

        printf '\n  ],\n'
        printf '  "incidents": [\n'

        first=1
        if [ -s "$INCIDENTS_FILE" ]; then
            while IFS=, read -r i_epoch i_iso i_target i_event i_dur i_detail; do
                [ -n "$i_epoch" ] || continue
                [ "$first" -eq 1 ] || printf ',\n'
                first=0
                printf '    {"epoch": %s, "time": "%s", "target": "%s", "event": "%s", "duration_s": %s, "detail": "%s"}' \
                    "$i_epoch" "$(_json_esc "$i_iso")" "$(_json_esc "$i_target")" \
                    "$(_json_esc "$i_event")" "${i_dur:-0}" "$(_json_esc "$i_detail")"
            done < <(tail -n 50 "$INCIDENTS_FILE" | awk '{ l[NR] = $0 } END { for (i = NR; i >= 1; i--) print l[i] }')
        fi

        printf '\n  ]\n'
        printf '}\n'
    } > "$tmp"

    mv -f "$tmp" "${web}/status.json"
}
