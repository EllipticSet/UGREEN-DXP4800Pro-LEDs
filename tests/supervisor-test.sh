#!/bin/bash
# Automatic restart after an unexpected monitor stop, with a scripted monitor.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
sim=$(mktemp -d)
trap '[[ -z ${pid:-} ]] || kill "$pid" 2>/dev/null || true; rm -rf "$sim"' EXIT
export UGREEN_PRO_SUPERVISOR_FILE=$sim/supervisor UGREEN_PRO_STARTED_FILE=$sim/started
export UGREEN_PRO_PID_FILE=$sim/pid UGREEN_PRO_LOCK_FILE=$sim/lock UGREEN_PRO_LOG_FILE=$sim/log
sed "s@/run/ugreen@$sim/ugreen@g" "$root/src/ugreen-pro-leds" > "$sim/source"
# Each run takes the next line of the plan: ready or failed, then its end.
cat > "$sim/monitor" <<SCRIPT
#!/bin/bash
source "$sim/source"
RESTART_DELAYS=(0.1 0.1 \${TEST_LAST_DELAY:-0.1})
notify_admin() { echo "\$1" >> "$sim/notified"; }
case \$1 in
  supervise) supervise ;;
  run)
    echo run >> "$sim/runs"
    read -r ready end < <(sed -n "\$(wc -l < "$sim/runs")p" "$sim/plan") || true
    [[ \$ready != ready ]] || : > "\$started_file"
    trap 'echo cleaned >> "$sim/cleaned"; exit 0' TERM
    case \$end in
      kill) kill -9 \$\$ ;;
      wait) while :; do sleep 0.05; done ;;
      *) exit "\$end" ;;
    esac ;;
esac
SCRIPT
chmod +x "$sim/monitor"
begin() { rm -f "$sim"/{runs,notified,cleaned,log,started}; printf '%s\n' "$@" > "$sim/plan"; }
die() { echo "FAIL $*" >&2; cat "$sim/log" >&2 || true; exit 1; }
runs() { wc -l < "$sim/runs"; }
until_true() { local i; for ((i = 0; i < 100; ++i)); do ! "$@" || return 0; sleep 0.05; done; die "timeout: $*"; }

# A failed start and a normal stop are final.
begin 'failed 1'
if "$sim/monitor" supervise > "$sim/log" 2>&1; then die 'failed start must report an error'; fi
[[ $(runs) == 1 && ! -e $sim/notified && ! -e $sim/supervisor ]] || die 'failed start'
begin 'ready 0'
"$sim/monitor" supervise > "$sim/log" 2>&1 || die 'normal stop'
[[ $(runs) == 1 && ! -e $sim/notified ]] || die 'normal stop must not restart'
echo 'A failed start and a normal stop do not restart the monitor.'

# Errors and kills restart it up to the limit; then one notification is sent.
begin 'ready 1' 'ready kill' 'failed 1' 'ready 1'
if "$sim/monitor" supervise > "$sim/log" 2>&1; then die 'the limit must report an error'; fi
[[ $(runs) == 4 ]] || die "expected 4 runs, got $(runs)"
[[ $(cat "$sim/notified") == 'LED monitor stopped unexpectedly' ]] || die 'one notification at the limit'
grep -q '(status 137); restart 2 of 3' "$sim/log" || die 'killed monitor'
begin 'ready 1' 'ready 0'
"$sim/monitor" supervise > "$sim/log" 2>&1 || die 'recovery'
[[ $(runs) == 2 && ! -e $sim/notified ]] || die 'a successful restart sends no notification'
echo 'Unexpected stops restart the monitor up to three times.'

# Stopping reaches a running monitor, waits for its cleanup and ends a pending restart.
begin 'ready wait'
"$sim/monitor" supervise > "$sim/log" 2>&1 & pid=$!
until_true test -e "$sim/started"
sleep 0.1
kill "$pid"
wait "$pid" || die 'stop status'
[[ $(cat "$sim/cleaned") == cleaned && $(runs) == 1 ]] || die 'monitor cleanup on stop'
begin 'ready 1' 'ready 1' 'ready 1' 'ready 0'
TEST_LAST_DELAY=60 "$sim/monitor" supervise > "$sim/log" 2>&1 & pid=$!
until_true grep -q 'restart 3 of 3 in 60 seconds' "$sim/log"
kill "$pid"
wait "$pid" || die 'stop during a pending restart'
[[ $(runs) == 3 && ! -e $sim/supervisor ]] || die 'pending restart must be cancelled'
pid=''
echo 'Stop ends the monitor and cancels a pending restart.'
