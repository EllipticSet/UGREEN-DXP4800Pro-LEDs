#!/bin/bash
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
sim=$(mktemp -d)
trap 'rm -rf "$sim"' EXIT
# Change paths in the test copy only. The delivered monitor has no hardware bypass.
sed "s@/sys/@$sim/sys/@g" "$root/src/ugreen-pro-leds" > "$sim/monitor"
source "$sim/monitor"
state_dir=$sim/state
mkdir -p "$state_dir" "$sim/sys/class/leds/netdev" "$sim/sys/class/leds/disk1" "$sim/sys/class/net/br0" "$sim/sys/class/block/sda"
check() { [[ $(cat "$1") == "$2" ]] || { echo "FAIL $1" >&2; exit 1; }; }
pick_network_interface() { printf br0; }
connectivity_calls=0
reachable=1
internet_reachable() { connectivity_calls=$((connectivity_calls+1)); [[ $reachable == 1 ]]; }
printf '1\n' > "$sim/sys/class/net/br0/carrier"
configure_network
check "$sim/sys/class/leds/netdev/color" '255 255 255'
check "$sim/sys/class/leds/netdev/trigger" netdev
check "$sim/sys/class/leds/netdev/device_name" br0
[[ $connectivity_calls == 1 ]]
configure_network
[[ $connectivity_calls == 1 ]]
reachable=0
next_connectivity_check=0
configure_network
check "$sim/sys/class/leds/netdev/color" '255 165 0'
check "$sim/sys/class/leds/netdev/tx" 1
printf '0\n' > "$sim/sys/class/net/br0/carrier"
configure_network
check "$sim/sys/class/leds/netdev/trigger" none
# Reconnected link triggers a fresh check even if the prior interval hasn't expired.
reachable=1
printf '1\n' > "$sim/sys/class/net/br0/carrier"
configure_network
check "$sim/sys/class/leds/netdev/color" '255 255 255'
bay_device[1]=sda
bay_mode[1]=active bay_light[1]='active 179'
printf '1 0 10 0 1 0 20 0 0 0 0\n' > "$sim/sys/class/block/sda/stat"
poll_disk_activity
[[ ! -e $sim/sys/class/leds/disk1/shot ]]
printf '2 0 11 0 1 0 20 0 0 0 0\n' > "$sim/sys/class/block/sda/stat"
poll_disk_activity
check "$sim/sys/class/leds/disk1/shot" 1
# Counter activity overrides stale cached standby.
bay_mode[1]=standby
printf 'standby\n' > "$state_dir/sda"
printf '3 0 12 0 1 0 20 0 0 0 0\n' > "$sim/sys/class/block/sda/stat"
poll_disk_activity
[[ ${bay_mode[1]} == active && ! -f $state_dir/sda ]]
# Failed disks do not receive activity shots.
bay_mode[1]=failed bay_light[1]='failed 179'
rm "$sim/sys/class/leds/disk1/shot"
printf '4 0 13 0 1 0 20 0 0 0 0\n' > "$sim/sys/class/block/sda/stat"
poll_disk_activity
[[ ! -f $sim/sys/class/leds/disk1/shot ]]
# A standby result recorded before later I/O is discarded; an unchanged one applies.
DISK_ATA_PORTS=(1 0 0 0)
bay_mode[1]=active
printf '4 0 13 0 1 0 20 0 0 0 0\n' > "$sim/sys/class/block/sda/stat"
printf 'standby 13:20\n' > "$state_dir/sda"
refresh_bay_health
[[ ${bay_mode[1]} == standby ]]
bay_mode[1]=active
printf '5 0 14 0 1 0 20 0 0 0 0\n' > "$sim/sys/class/block/sda/stat"
refresh_bay_health
[[ ${bay_mode[1]} == active ]]
echo 'Network online/offline/down/reconnect and disk activity/standby/failure transitions passed.'

NETWORK_BRIGHTNESS=0
configure_network
check "$sim/sys/class/leds/netdev/trigger" none
check "$sim/sys/class/leds/netdev/blink_type" none
check "$sim/sys/class/leds/netdev/brightness" 0

# Stopping the monitor turns the LAN LED off and leaves the Power LED untouched.
mkdir -p "$sim/sys/class/leds/power"
printf '179\n' > "$sim/sys/class/leds/netdev/brightness"
printf '179\n' > "$sim/sys/class/leds/power/brightness"
pid_file=$sim/pid ready_file=$sim/ready hardware_ready=1 network_pid='' health_pid=''
cleanup
check "$sim/sys/class/leds/netdev/brightness" 0
check "$sim/sys/class/leds/power/brightness" 179
check "$sim/sys/class/leds/disk1/brightness" 0
echo 'Monitor stop turns off LAN and drive LEDs and retains Power.'

# Missing interfaces are logged once and published with the LAN state.
status_dir=$sim/status identify_file=$sim/identify
mkdir -p "$status_dir"
NETWORK_BRIGHTNESS=179
pick_network_interface() { printf eth5; }
out=$(configure_network; configure_network)
[[ $(grep -c 'WARNING: Network interface eth5 not found' <<< "$out") == 1 ]]
configure_network >/dev/null
grep -qx 'mode=down' "$status_dir/network" && grep -qx 'interface=eth5' "$status_dir/network"
grep -q '^problem=Network interface eth5 not found' "$status_dir/network"
pick_network_interface() { printf ''; }
out=$(configure_network); grep -q 'WARNING: No default route found' <<< "$out"
pick_network_interface() { printf br0; }
configure_network >/dev/null
grep -qx 'problem=' "$status_dir/network"
echo 'Missing interface and default route warnings and LAN status passed.'

# Identify flashes one bay, defers its normal mode and restores it afterwards.
DISK_ATA_PORTS=(1 0 0 0)
bay_device[1]=sda bay_mode[1]=active
printf "1 $((EPOCHSECONDS + 60))\n" > "$identify_file"
check_identify >/dev/null
check "$sim/sys/class/leds/disk1/blink_type" 'blink 200 200'
check "$sim/sys/class/leds/disk1/brightness" 255
check "$sim/sys/class/leds/disk1/color" "$DISK_COLOR"
set_bay_mode 1 failed >/dev/null
check "$sim/sys/class/leds/disk1/blink_type" 'blink 200 200'
bays_status
grep -qx 'bay=1 port=1 device=sda mode=identify' "$status_dir/bays"
grep -qx 'bay=2 port=0 device= mode=disabled' "$status_dir/bays"
printf "1 $((EPOCHSECONDS - 1))\n" > "$identify_file"
check_identify >/dev/null
[[ ! -e $identify_file && -z $identify_bay ]]
check "$sim/sys/class/leds/disk1/blink_type" 'blink 500 500'
check "$sim/sys/class/leds/disk1/color" '255 165 0'
bays_status
grep -qx 'bay=1 port=1 device=sda mode=failed' "$status_dir/bays"
# Identify uses the bay colour while Colour per bay is enabled.
DISK_COLOR_PER_BAY=1 DISK_COLOR_BAY1='168 85 247'
printf "1 $((EPOCHSECONDS + 60))\n" > "$identify_file"
check_identify >/dev/null
check "$sim/sys/class/leds/disk1/color" '168 85 247'
printf "1 $((EPOCHSECONDS - 1))\n" > "$identify_file"
check_identify >/dev/null
DISK_COLOR_PER_BAY=0
# A bay without a drive returns to off.
bay_device[1]='' bay_mode[1]=''
printf "1 $((EPOCHSECONDS + 60))\n" > "$identify_file"
check_identify >/dev/null
rm "$identify_file"
check_identify >/dev/null
check "$sim/sys/class/leds/disk1/brightness" 0
check "$sim/sys/class/leds/disk1/trigger" none
echo 'Bay identification and restoration passed.'

# Stopping during identification of a disabled bay turns its LED off.
mkdir -p "$sim/sys/class/leds/disk2"
DISK_ATA_PORTS=(1 0 0 0)
printf "2 $((EPOCHSECONDS + 60))\n" > "$identify_file"
check_identify >/dev/null
check "$sim/sys/class/leds/disk2/blink_type" 'blink 200 200'
hardware_ready=1 network_pid='' health_pid=''
cleanup
check "$sim/sys/class/leds/disk2/trigger" none
check "$sim/sys/class/leds/disk2/brightness" 0
[[ ! -e $identify_file ]]
echo 'Stopping during identification of a disabled bay turns its LED off.'

# Night mode dims the LAN LED; Internet unavailable keeps its brightness by default.
night_active() { return 0; }
mkdir -p "$status_dir"
NIGHT_BRIGHTNESS=51 NIGHT_KEEP_WARNINGS=1 NETWORK_BRIGHTNESS=179
pick_network_interface() { printf br0; }
printf '1\n' > "$sim/sys/class/net/br0/carrier"
reachable=1 next_connectivity_check=0
configure_network >/dev/null
check "$sim/sys/class/leds/netdev/brightness" 51
check "$sim/sys/class/leds/netdev/trigger" netdev
reachable=0 next_connectivity_check=0
configure_network >/dev/null
check "$sim/sys/class/leds/netdev/brightness" 179
check "$sim/sys/class/leds/netdev/color" '255 165 0'
NIGHT_KEEP_WARNINGS=0 NIGHT_BRIGHTNESS=0
configure_network >/dev/null
check "$sim/sys/class/leds/netdev/brightness" 0
check "$sim/sys/class/leds/netdev/trigger" none
grep -qx 'mode=offline' "$status_dir/network"
# The status file records when the last connectivity check ran.
before=$EPOCHSECONDS
network_checked='' next_connectivity_check=0
configure_network >/dev/null
checked=$(sed -n 's/^checked=//p' "$status_dir/network")
[[ $checked =~ ^[0-9]+$ ]] && (( checked >= before && checked <= EPOCHSECONDS ))
# Check now: a request file forces a check before the interval expires.
check_file=$sim/check
calls_before=$connectivity_calls
next_connectivity_check=$((SECONDS + 3600))
configure_network >/dev/null
[[ $connectivity_calls == "$calls_before" ]]
: > "$check_file"
configure_network >/dev/null
[[ $connectivity_calls == $((calls_before + 1)) && ! -e $check_file ]]
# Check now is refused while no check can run: LAN LED off or no link.
printf 'mode=off\n' > "$status_dir/network"
set +e; out=$(request_network_check); rc=$?; set -e
[[ $rc == 3 && $out == *'brightness 0'* && ! -e $check_file ]]
printf 'mode=down\n' > "$status_dir/network"
set +e; out=$(request_network_check); rc=$?; set -e
[[ $rc == 4 && $out == *'No network link'* && ! -e $check_file ]]
rm -f -- "$status_dir/network"
set +e; out=$(request_network_check); rc=$?; set -e
[[ $rc == 5 && $out == *'starting'* && ! -e $check_file ]]
printf 'mode=online\n' > "$status_dir/network"
# The request ID comes back in the status only with the check that answered it.
id=$(request_network_check | sed -n 's/^request=//p')
[[ $id =~ ^[0-9]+$ && $(cat "$check_file") == "$id" ]]
last_network_status='' next_connectivity_check=$((SECONDS + 3600))
calls_before=$connectivity_calls
configure_network >/dev/null
[[ $connectivity_calls == $((calls_before + 1)) && ! -e $check_file ]]
grep -qx "request=$id" "$status_dir/network"
next_connectivity_check=0
configure_network >/dev/null
grep -qx "request=$id" "$status_dir/network"
last_network_status=''
night_active() { return 1; }
reachable=1 next_connectivity_check=0
configure_network >/dev/null
check "$sim/sys/class/leds/netdev/brightness" 179
check "$sim/sys/class/leds/netdev/trigger" netdev
echo 'Night mode dims or turns off the LAN LED and restores it in the day.'

# The supervisor, not the monitor cleanup, reports an unexpected exit.
notify_admin() { printf '%s\n' "$1" >> "$sim/notified"; }
mkdir -p "$status_dir"
hardware_ready=1 network_pid='' health_pid=''
false || cleanup
[[ ! -e $sim/notified ]]
echo 'The monitor cleanup sends no notification.'

# While the Internet is unavailable, the check repeats after at most 15 seconds.
CONNECTIVITY_INTERVAL=60 NETWORK_BRIGHTNESS=179
night_active() { return 1; }
pick_network_interface() { printf br0; }
printf '1\n' > "$sim/sys/class/net/br0/carrier"
reachable=0 next_connectivity_check=0
configure_network >/dev/null
(( next_connectivity_check - SECONDS <= 15 && next_connectivity_check - SECONDS >= 14 ))
reachable=1 next_connectivity_check=0
configure_network >/dev/null
(( next_connectivity_check - SECONDS >= 59 ))
CONNECTIVITY_INTERVAL=10 reachable=0 next_connectivity_check=0
configure_network >/dev/null
(( next_connectivity_check - SECONDS <= 10 ))
CONNECTIVITY_INTERVAL=60
echo 'Unavailable Internet is checked again after at most 15 seconds.'

# Turning the LAN LED off, by brightness or night level 0, never writes blink_type.
printf sentinel > "$sim/sys/class/leds/netdev/blink_type"
night_active() { return 0; }
NIGHT_KEEP_WARNINGS=0 NIGHT_BRIGHTNESS=0
configure_network >/dev/null
check "$sim/sys/class/leds/netdev/blink_type" sentinel
check "$sim/sys/class/leds/netdev/brightness" 0
night_active() { return 1; }
NETWORK_BRIGHTNESS=0 current_network_mode=''
configure_network >/dev/null
check "$sim/sys/class/leds/netdev/blink_type" sentinel
check "$sim/sys/class/leds/netdev/brightness" 0
NETWORK_BRIGHTNESS=179
echo 'Turning the LAN LED off writes only trigger and brightness.'

# Auto selects an IPv6 default route when no IPv4 default route exists;
# Gateway ping uses the IPv6 gateway with ping -6.
source <(sed -n '/^pick_network_interface()/,/^}/p; /^internet_reachable()/,/^}/p' "$sim/monitor")
ip() {
  case "$*" in
    '-o route show default') [[ -z ${route4:-} ]] || printf '%s\n' "$route4" ;;
    '-6 -o route show default') printf '%s\n' 'default via fe80::1 dev br0 proto ra metric 1024 pref medium' ;;
    '-4 route show default dev br0') [[ -z ${route4:-} ]] || printf '%s\n' "$route4" ;;
    '-6 route show default dev br0') printf '%s\n' 'default via fe80::1 proto ra metric 1024 pref medium' ;;
  esac
}
ping() { printf '%s ' "$@" > "$sim/ping"; }
NETWORK_INTERFACE=auto route4=''
[[ $(pick_network_interface) == br0 ]]
CONNECTIVITY_METHOD=gateway
internet_reachable br0
[[ $(cat "$sim/ping") == '-6 -n -c 1 -W 2 -I br0 fe80::1 ' ]]
# An IPv4 default route without a gateway still falls back to the IPv6 gateway.
route4='default dev br0 scope link'
internet_reachable br0
[[ $(cat "$sim/ping") == '-6 -n -c 1 -W 2 -I br0 fe80::1 ' ]]
# An IPv4 default route through an IPv6 gateway names the address family first.
route4='default via inet6 fe80::2 dev br0 proto static'
[[ $(pick_network_interface) == br0 ]]
internet_reachable br0
[[ $(cat "$sim/ping") == '-6 -n -c 1 -W 2 -I br0 fe80::2 ' ]]
route4='default via 192.168.1.1 dev eth0'
[[ $(pick_network_interface) == eth0 ]]
internet_reachable br0
[[ $(cat "$sim/ping") == '-n -c 1 -W 2 -I br0 192.168.1.1 ' ]]
unset -f ip ping
echo 'IPv6-only default routes select the interface and gateway.'
