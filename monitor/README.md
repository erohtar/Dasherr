# monitor — uptime checks for Dasherr (bash + cron)

Checks a list of targets, sends alerts on state changes only, logs every check to
CSV, and regenerates `status.json`. About 560 lines of bash, no daemon, no
database, no dependencies beyond what a Linux box already has.

**This is optional.** Dasherr runs perfectly well without it — delete this
directory and nothing on the dashboard breaks. Equally, nothing here depends on
Dasherr: the monitor just writes a JSON file, and Dasherr reads it if you point
it there.

It also deliberately runs *outside* the webserver. A monitor hosted by the thing
it is monitoring cannot tell you when that thing has died.

## Install

Keep this directory **outside your webserver's document root** — `uptime.conf`
holds notification tokens, and a webserver will serve it as plain text.

```sh
cp uptime.conf.sample uptime.conf
chmod 600 uptime.conf                  # it holds notification tokens
bash uptime.sh --test-notify           # confirm notifications work
bash uptime.sh --force                 # one manual pass
```

Then add to crontab. The script handles per-target intervals itself, so it wants
to run every minute:

```
* * * * * bash /path/to/Dasherr/monitor/uptime.sh >> /path/to/data/cron.log 2>&1
```

No execute bit is needed anywhere — everything is invoked as `bash uptime.sh`, so
the files survive being edited over an SMB mount from Windows where `chmod` does
not stick.

## Wiring it into Dasherr

`WEB_DIR` in `uptime.conf` decides where `status.json` is written; it must be
somewhere the webserver serves. It defaults to Dasherr's own `www/uptime/`, which
is right when the whole repo sits in the webroot and wrong when it does not.

In `settings.json`:

- `page.uptimeStatus` — URL of `status.json`, relative to the dashboard.
  Defaults to `uptime/status.json`.
- a tile's `monitor` key — the target `name` from `uptime.conf`. The tile's
  indicator then reflects real monitoring rather than a page-load probe.
- an `uptime` widget — a running up/down count with a stale-monitor warning.

`www/uptime.php` renders the full page: per-target 24h strip, uptime
percentages, and recent incidents.

## Usage

| Command | What it does |
|---|---|
| `bash uptime.sh` | one pass: check due targets, alert, log, rebuild status.json |
| `bash uptime.sh --force` | same, but ignore per-target intervals |
| `bash uptime.sh --report-only` | rebuild status.json only, run no checks |
| `bash uptime.sh --test-notify` | send a test message on every channel |
| `bash uptime.sh --status` | print current state as a table |

`UPTIME_DEBUG=1` prints the raw notification API response.
`UPTIME_DATA_DIR` / `UPTIME_WEB_DIR` redirect the data and web output — useful for
testing, and `UPTIME_DATA_DIR` is worth setting permanently if you deploy by
replacing the checkout, so an update cannot wipe your history.

## Adding things

**A target** — one line in `uptime.conf`:

```
"name|type|spec|interval_seconds|fails_before_alert"
```

`type` is `http`, `tcp` or `ping`. `fails_before_alert` is how many consecutive
failures are needed before the DOWN message fires (Uptime-Kuma called this
retries). `name` is what a Dasherr tile's `monitor` key must match.

**A check type** — add `check_foo()` to `lib/checks.sh` printing
`<up|down> <latency_ms> <detail>`, then add a case for it in `run_check()`.

**A notification channel** — add `notify_foo()` to `lib/notify.sh` returning 0 on
success, then add `foo` to `NOTIFY_CHANNELS` in `uptime.conf`. Anything that
fails to send is queued in `data/pending_notifications.txt` and retried on the
next run, so an alert raised while the internet is down still arrives afterwards.

## Layout

```
uptime.sh                orchestrator: interval gate, state machine, alerts, pruning
uptime.conf              targets, channels, paths, thresholds  (the only file you normally edit)
uptime.conf.sample       template - copy it to uptime.conf; the real one is gitignored
lib/checks.sh            check_http / check_tcp / check_ping + run_check dispatcher
lib/notify.sh            notify_telegram + notify_all dispatcher + retry queue
lib/report.sh            CSV logs -> status.json
data/log/checks-YYYY-MM.csv    epoch,iso,target,up,latency_ms,detail   (pruned to RETENTION_MONTHS)
data/state/<name>.state        status, consec_fails, since, last_check, alerted, latency, detail
data/incidents.csv             one row per DOWN/UP transition
```

`data/` is gitignored. It holds the entire history: losing `data/log/` does not
error, it just silently makes every uptime percentage read as no-data, so back it
up or move it with `UPTIME_DATA_DIR` if you deploy by replacing the checkout.

## Notes

- Alerts are state-change only: one DOWN message once the failure threshold is
  reached, one UP message with the outage duration. No repeats during an outage.
- `flock` keeps a slow run from overlapping the next cron tick.
- Telegram is called with a JSON body on stdin rather than `--data-urlencode`
  arguments, because Windows builds of curl mangle non-ASCII arguments.
- Do not run the script against a Windows network mount: appends on SMB truncate
  the file and drop a byte. Editing the files there is fine — only the script's
  own data writes are affected.
