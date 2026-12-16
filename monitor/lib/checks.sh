# =============================================================================
#  lib/checks.sh  --  one function per check type
# =============================================================================
#  Contract: every check function prints ONE line to stdout:
#
#      <up|down> <latency_ms> <detail text>
#
#  and returns 0 when up, 1 when down. To add a new check type "foo", add
#  check_foo() here and dispatch it from run_check() below.
# =============================================================================

check_http() {
    local url="$1"
    local errfile out rc code secs ms detail
    errfile=$(mktemp 2>/dev/null || echo "${TMPDIR:-/tmp}/uptime.$$.err")

    out=$(curl -s -o /dev/null -L --max-time "$HTTP_TIMEOUT" \
              -w '%{http_code} %{time_total}' "$url" 2>"$errfile")
    rc=$?

    code="${out%% *}"
    secs="${out##* }"
    ms=$(awk -v s="$secs" 'BEGIN { printf "%d", s * 1000 }' 2>/dev/null)
    [ -n "$ms" ] || ms=0

    if [ "$rc" -ne 0 ]; then
        detail=$(head -n1 "$errfile" 2>/dev/null | tr -d '\r')
        [ -n "$detail" ] || detail="curl exit $rc"
        rm -f "$errfile"
        printf 'down %s %s\n' "$ms" "$detail"
        return 1
    fi
    rm -f "$errfile"

    case "$code" in
        2??|3??) printf 'up %s HTTP %s\n'   "$ms" "$code"; return 0 ;;
        *)       printf 'down %s HTTP %s\n' "$ms" "$code"; return 1 ;;
    esac
}

check_tcp() {
    local host="$1" port="$2"
    local start end ms

    start=${EPOCHREALTIME/./}
    if timeout "$HTTP_TIMEOUT" bash -c "exec 3<>/dev/tcp/${host}/${port}" 2>/dev/null; then
        end=${EPOCHREALTIME/./}
        ms=$(( (end - start) / 1000 ))
        printf 'up %s connected\n' "$ms"
        return 0
    fi
    end=${EPOCHREALTIME/./}
    ms=$(( (end - start) / 1000 ))
    printf 'down %s connect failed %s:%s\n' "$ms" "$host" "$port"
    return 1
    # Note: if a future host blocks /dev/tcp, swap in:  nc -z -w "$HTTP_TIMEOUT" "$host" "$port"
}

check_ping() {
    local host="$1"
    local out ms

    if out=$(ping -n -c1 -W3 "$host" 2>/dev/null); then
        ms=$(printf '%s' "$out" | awk -F'time=' '/time=/ { split($2, a, " "); printf "%d", a[1]; exit }')
        [ -n "$ms" ] || ms=0
        printf 'up %s reply received\n' "$ms"
        return 0
    fi
    printf 'down 0 no ping reply\n'
    return 1
}

# --- dispatcher: maps a target's type+spec onto the functions above ----------
run_check() {
    local type="$1" spec="$2"
    local host port

    case "$type" in
        http|https)
            check_http "$spec"
            ;;
        tcp|port)
            host="${spec%:*}"
            port="${spec##*:}"
            check_tcp "$host" "$port"
            ;;
        ping)
            check_ping "$spec"
            ;;
        *)
            printf 'down 0 unknown check type: %s\n' "$type"
            return 1
            ;;
    esac
}
