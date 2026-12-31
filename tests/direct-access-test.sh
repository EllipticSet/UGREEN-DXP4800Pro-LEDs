#!/bin/bash
# Direct LED access without a kernel module: MCU framing, LED effects and fallback selection.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
sim=$(mktemp -d)
trap 'rm -rf "$sim"' EXIT
# Change paths in the test copy only. The delivered monitor has no hardware bypass.
sed "s@/sys/@$sim/sys/@g; s@/usr/local/lib/@$sim/lib/@g; s@/run/ugreen@$sim/run/ugreen@g" "$root/src/ugreen-pro-leds" > "$sim/monitor"
mkdir -p "$sim/mcu" "$sim/run" "$sim/lib" "$sim/sys/class/i2c-dev/i2c-0" "$sim/sys/bus/i2c/devices/i2c-0" "$sim/sys/class/block/sda" \
  "$sim/sys/class/net/br0/statistics"
source "$sim/monitor"
die() { echo "FAIL $*" >&2; exit 1; }

# Emulated MCU: accepts only the 12-byte legacy frame with a big-endian checksum
# and keeps "status brightness r g b t_on t_cycle" per LED ID.
for id in 0 1 2 3 4 5; do echo 'off 255 1 2 3 0 0' > "$sim/mcu/$id"; done
: > "$sim/mcu/commands"
i2cset() {
  local -a f=("${@:4}") led
  local sum=161 i
  [[ $1 == -y && $2 == 0 && $3 == 0x3a && $# == 17 && ${f[13]} == i && ${f[0]} == "${f[1]}" ]] || die "i2cset arguments: $*"
  echo 0x00 > "$sim/mcu/status"
  [[ ! -e $sim/mcu/broken ]] || return 0
  for i in 6 7 8 9 10; do sum=$((sum + f[i])); done
  [[ ${f[*]:2:4} == '0xa0 0x01 0 0' ]] && (( sum == f[11] * 256 + f[12] )) || die "MCU frame: $*"
  read -r -a led < "$sim/mcu/${f[0]}"
  case ${f[6]} in
    1) led[1]=${f[7]} ;;
    2) led[2]=${f[7]} led[3]=${f[8]} led[4]=${f[9]} ;;
    3) if (( f[7] )); then led[0]=on; else led[0]=off; fi ;;
    4|5) if (( f[6] == 4 )); then led[0]=blink; else led[0]=breath; fi
       led[5]=$((f[9] * 256 + f[10])) led[6]=$((f[7] * 256 + f[8])) ;;
    *) die "MCU command: $*" ;;
  esac
  echo "${led[*]}" > "$sim/mcu/${f[0]}"
  echo "${f[0]} ${f[6]}" >> "$sim/mcu/commands"
  echo 0x01 > "$sim/mcu/status"
}
i2cget() {
  if [[ $* == '-y 0 0x3a 0x80' ]]; then cat "$sim/mcu/status"
  elif [[ $* == '-y 0 0x3a 0x5a w' ]]; then echo 0xc5b2
  else die "i2cget arguments: $*"; fi
}
led() { [[ $(cat "$sim/mcu/$1") == $2 ]] || die "LED $1 is '$(cat "$sim/mcu/$1")', expected '$2' (line ${BASH_LINENO[0]})"; }
commands() { wc -l < "$sim/mcu/commands"; }

# Without a module for the running kernel, setup selects direct access.
echo 'SMBus I801 adapter at efa0' > "$sim/sys/class/i2c-dev/i2c-0/name"
model_check() { :; }
uname() { echo 9.9.9-Unraid; }
for name in modprobe insmod udevadm smartctl curl ip timeout jq; do eval "$name() { :; }"; done
modinfo() { echo "${test_vermagic:-9.9.9-Unraid} SMP"; }
module_loaded() { [[ -e $sim/loaded ]]; }
rmmod() { rm "$sim/loaded"; }
setup_driver() { led_access=driver; }
setup_hardware > "$sim/log"
[[ $led_access == direct && $direct_bus == 0 && $(cat "$direct_file") == 0 ]] || die 'fallback without a module'
grep -q 'No packaged LED module for kernel 9.9.9-Unraid. LED MCU controlled on i2c-0 by direct access' "$sim/log"
mkdir -p "$sim/lib/ugreen-pro-leds/9.9.9-Unraid"
touch "$sim/lib/ugreen-pro-leds/9.9.9-Unraid/led-ugreen.ko"
setup_hardware > /dev/null
[[ $led_access == driver ]] || die 'a matching module must use the driver'
test_vermagic=1.1.1-Unraid
setup_hardware > /dev/null
[[ $led_access == direct ]] || die 'fallback with a wrong module'
# Setup releases a driver loaded by this plugin; a foreign client is refused.
touch "$sim/loaded"
echo i2c-0 > "$sim/run/ugreen-pro-leds.owned-bus"
setup_hardware > /dev/null
[[ $led_access == direct && ! -e $sim/loaded && ! -e $sim/run/ugreen-pro-leds.owned-bus ]] || die 'driver release'
mkdir "$sim/sys/bus/i2c/devices/0-003a"
echo led-ugreen > "$sim/sys/bus/i2c/devices/0-003a/name"
if (setup_hardware) > "$sim/log" 2>&1; then die 'foreign client accepted'; fi
grep -q 'LED address owned by another driver.' "$sim/log"
rm -r "$sim/sys/bus/i2c/devices/0-003a"
echo 'Direct access is selected only without a matching driver and never shares the LED address.'

# Drive states use the colours, levels and timings of the driver.
bay_device[1]=sda bay_device[2]=sdb
DISK_ACTIVITY_STYLE=dark DISK_PULSE_MS=80
set_bay_mode 1 active > /dev/null
led 0 'off *'; led 2 'off *'
set_bay_mode 1 standby > /dev/null
led 2 'breath 179 255 255 255 1000 2000'
set_bay_mode 1 failed > /dev/null
led 2 'blink 179 255 165 0 500 1000'
before=$(commands)
set_bay_mode 1 failed > /dev/null
[[ $(commands) == "$before" ]] || die 'unchanged state was sent again'
DISK_ACTIVITY_STYLE=solid
set_bay_mode 1 active > /dev/null
led 2 'on 179 255 255 255 *'
# Standby bays restart their breathing together.
set_bay_mode 1 standby > /dev/null
set_bay_mode 2 standby > /dev/null
: > "$sim/mcu/commands"
synchronize_standby_breathing
[[ $(paste -sd, "$sim/mcu/commands") == '2 3,3 3,2 5,3 5' ]] || die 'breathing is not restarted together'
echo 'Drive states and synchronized breathing passed.'

# Activity flashes until the drive has been idle for the hold time.
stat() { printf '1 0 %s 0 1 0 20 0 0 0 0\n' "$1" > "$sim/sys/class/block/sda/stat"; }
for style in dark solid; do
  DISK_ACTIVITY_STYLE=$style bay_signature=() bay_mode[1]=''
  set_bay_mode 1 active > /dev/null
  stat 10; poll_disk_activity
  [[ $style == dark ]] && idle='off *' flash='blink 179 255 255 255 100 500' || { idle='on *'; flash='blink 179 255 255 255 400 500'; }
  led 2 "$idle"
  stat 11; poll_disk_activity
  led 2 "$flash"
  before=$(commands)
  stat 12; poll_disk_activity
  [[ $(commands) == "$before" ]] || die 'continued activity sent commands'
  poll_disk_activity
  led 2 "$flash"
  bay_busy[1]=$((bay_busy[1] - ACTIVITY_HOLD_US))
  poll_disk_activity
  led 2 "$idle"
done
stat 13; poll_disk_activity
bay_led_off 1
led 2 'off *'
set_bay_mode 1 active > /dev/null
echo 'Drive activity starts and ends flashing in both styles.'

# LAN: connectivity colours, traffic flashing, no link and brightness zero.
pick_network_interface() { printf br0; }
reachable=1
internet_reachable() { [[ $reachable == 1 ]]; }
echo 1 > "$sim/sys/class/net/br0/carrier"
traffic() { echo "$1" > "$sim/sys/class/net/br0/statistics/rx_packets"; echo 5 > "$sim/sys/class/net/br0/statistics/tx_packets"; }
configure_network > /dev/null
traffic 1; poll_network_activity
led 1 'on 179 255 255 255 *'
traffic 2; poll_network_activity
led 1 'blink 179 255 255 255 400 500'
reachable=0 next_connectivity_check=0
configure_network > /dev/null
led 1 'on 179 255 165 0 *'
traffic 3; poll_network_activity
led 1 'blink 179 255 165 0 400 500'
network_busy=$((network_busy - ACTIVITY_HOLD_US))
poll_network_activity
led 1 'on 179 255 165 0 *'
echo 0 > "$sim/sys/class/net/br0/carrier"
configure_network > /dev/null
traffic 4; poll_network_activity
led 1 'on 179 255 165 0 *'
NETWORK_BRIGHTNESS=0
configure_network > /dev/null
led 1 'off *'
NETWORK_BRIGHTNESS=179
echo 'LAN connectivity and traffic indications passed.'

# Identify overrides the state of a bay and restores it.
echo "1 $((EPOCHSECONDS + 60))" > "$identify_file"
check_identify > /dev/null
led 2 'blink 255 255 255 255 200 400'
stat 14; poll_disk_activity
led 2 'blink 255 255 255 255 200 400'
rm "$identify_file"
check_identify > /dev/null
led 2 'on 179 255 255 255 *'

# Rejected commands do not stop the monitor, are logged once and are sent again.
pause() { :; }
touch "$sim/mcu/broken"
{ set_bay_mode 1 failed; set_bay_mode 1 failed; } > "$sim/log"
[[ $(grep -c 'WARNING: disk1: LED controller did not accept' "$sim/log") == 1 ]] || die 'failure must be logged once'
rm "$sim/mcu/broken"
set_bay_mode 1 failed > "$sim/log"
led 2 'blink 179 255 165 0 500 1000'
grep -q 'disk1: LED controller accepts commands again.' "$sim/log"
echo 'Identify and recovery from rejected commands passed.'

# One notification when the published plugin has a module for the running kernel.
notify_command=$sim/notify
printf '#!/bin/bash\nprintf "%%s|" "$@" >> "%s/notified"\n' "$sim" > "$notify_command"
chmod +x "$notify_command"
curl() { printf '%s\n' "${@: -1}" >> "$sim/requests"; printf '%s' "$http_code"; [[ $http_code != 000 ]]; }
http_code=200 next_driver_check=''
check_driver_update
[[ ! -e $sim/requests && $((next_driver_check - SECONDS)) -ge $((DRIVER_CHECK_DELAY - 1)) ]] || die 'first update check must be delayed'
http_code=000 next_driver_check=0
check_driver_update
(( next_driver_check - SECONDS <= DRIVER_CHECK_RETRY )) || die 'failed update check must repeat sooner'
http_code=404 next_driver_check=0
check_driver_update
check_driver_update
[[ $(wc -l < "$sim/requests") == 2 && ! -e $sim/notified ]] || die 'update check without a published module'
(( next_driver_check - SECONDS > DRIVER_CHECK_RETRY )) || die 'update check interval'
http_code=200 next_driver_check=0
led_access=driver
check_driver_update
[[ ! -e $sim/notified ]] || die 'the driver needs no update check'
led_access=direct
check_driver_update > /dev/null
grep -q 'Update available with the LED driver for kernel 9.9.9-Unraid|.*-l|/Plugins|' "$sim/notified"
[[ $(tail -n 1 "$sim/requests") == */main/vendor/modules/9.9.9-Unraid/led-ugreen.ko.sha256 ]] || die 'update check URL'
rm "$sim/notified"
next_driver_check=0
check_driver_update
[[ ! -e $sim/notified ]] || die 'update must be notified once'
echo 'An update with the matching driver is notified once.'

# Night mode covers the power LED; stopping turns off LAN and drives, not Power.
write_status() { :; }
night=0 NIGHT_MODE=1 NIGHT_BRIGHTNESS=51
night_active() { return 0; }
update_night > /dev/null
led 0 'on 51 255 255 255 *'
DISK_ATA_PORTS=(1 2 3 4) hardware_ready=1 network_pid='' health_pid='' state_dir=''
cleanup
for id in 1 2 3 4 5; do led "$id" 'off *'; done
led 0 'on 51 *'
[[ -e $direct_file ]] || die 'bus must stay recorded for shutdown'

# Shutdown and removal run without the monitor.
export -f i2cset i2cget die
export sim
chmod +x "$sim/monitor"
bash "$sim/monitor" shutdown
led 0 'blink 179 255 255 255 500 1000'
bash "$sim/monitor" release
led 0 'off *'
[[ ! -e $direct_file ]] || die 'release must forget the bus'
echo 'Night mode, stop, shutdown and removal passed.'

# LED control off: Power on in its colour, LAN and drives off, driver released, no monitor.
export UGREEN_PRO_CONFIG=$sim/settings.cfg UGREEN_PRO_LOG_FILE=$sim/control.log
touch "$UGREEN_PRO_CONFIG"
mkdir -p "$sim/sys/class/dmi/id"
echo 'DXP4800 Pro' > "$sim/sys/class/dmi/id/product_name"
php() { printf "LED_CONTROL=%s\nPOWER_COLOR='10 20 30'\nPOWER_BRIGHTNESS=%s\n" "$control" "$power"; }
modprobe() { :; }
udevadm() { :; }
export -f php modprobe udevadm
export control=0 power=179
control_status() { local status=0; bash "$sim/monitor" status > "$sim/log" || status=$?; echo "$status"; }
for id in 0 1 2 3 4 5; do echo 'breath 255 1 2 3 1000 2000' > "$sim/mcu/$id"; done
echo 0 > "$sim/run/ugreen-pro-leds.direct"
bash "$sim/monitor" start > "$sim/log" || die 'control off'
led 0 'on 179 10 20 30 *'
for id in 1 2 3 4 5; do led "$id" 'off *'; done
[[ ! -e $sim/run/ugreen-pro-leds.direct && ! -e $sim/run/ugreen-pro-leds.supervisor ]] || die 'control off must end LED access'
[[ $(control_status) == 3 ]] || die 'status with control off'
grep -q 'LED control is off' "$sim/log" && grep -q 'LED control is off' "$UGREEN_PRO_LOG_FILE" || die 'control off report'
# Shutdown and removal leave the LEDs unchanged.
before=$(commands)
bash "$sim/monitor" shutdown
bash "$sim/monitor" release
[[ $(commands) == "$before" ]] || die 'control off must leave the LEDs unchanged'
power=0 bash "$sim/monitor" start > /dev/null
led 0 'off *'
# A client created by this plugin is released; one of another driver is left alone.
client=$sim/sys/bus/i2c/devices/0-003a
mkdir "$client"; echo other > "$client/name"
before=$(commands)
bash "$sim/monitor" start > "$sim/log" || die 'control off beside another driver'
grep -q 'Another driver uses the LED controller' "$sim/log" && [[ $(commands) == "$before" && $(control_status) == 3 ]] || die 'foreign driver'
rm -r "$client"
# A rejected command is an error, and control does not count as off.
touch "$sim/mcu/broken"
if bash "$sim/monitor" start > "$sim/log" 2>&1; then die 'rejected commands must fail'; fi
[[ $(control_status) == 1 ]] || die 'status after a failure'
rm "$sim/mcu/broken"
echo 'LED control off keeps Power on, turns the other LEDs off and ends LED access.'
