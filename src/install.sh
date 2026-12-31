#!/bin/bash
set -Eeuo pipefail
root=$1
plugin=/boot/config/plugins/UGREEN-DXP4800Pro-LEDs
version=$(cat "$root/payload/usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs/version.txt")
[[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo 'Invalid bundled plugin version.' >&2; exit 1; }
package="ugreen-pro-leds-${version}-x86_64-1"
[[ -f $root/$package.txz ]] || { echo "Missing bundled package: $package" >&2; exit 1; }
marker='# UGREEN-DXP4800Pro-LEDs'
status=/run/ugreen-pro-leds.status
# Step 1 (package integrity) runs in the .plg before this script.
step() { current_step="$1/8 ($2)"; printf '[%s/8] %s\n' "$1" "$2"; }
detail() { printf '      %s\n' "$*"; }
old_version=$(cat /usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs/version.txt 2>/dev/null || true)
[[ $old_version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || old_version=''
if [[ -z $old_version ]]; then
  echo "Installing UGREEN DXP4800 Pro LEDs $version"
elif [[ $old_version == "$version" ]]; then
  echo "Reinstalling UGREEN DXP4800 Pro LEDs $version"
else
  echo "Updating UGREEN DXP4800 Pro LEDs from $old_version to $version"
fi
step 2 'Checking compatibility'
driver_missing=0
direct_failed=0
# Exit status 3: only the LED driver for the running kernel is missing. The
# monitor then uses direct LED access. If that fails too, a manual installation
# fails, but during system startup (before emhttpd starts) the plugin installs
# without LED control, so it can be updated from the Plugins page; Unraid would
# otherwise move it to plugins-error.
"$root/preflight.sh" "$root/payload/usr/local/lib/ugreen-pro-leds" || {
  preflight_status=$?
  (( preflight_status == 3 )) || exit "$preflight_status"
  driver_missing=1
  detail 'Installing with direct LED access until a plugin update provides this driver.'
}
kernel=$(uname -r)
(( driver_missing )) || [[ -f $root/payload/usr/local/lib/ugreen-pro-leds/$kernel/led-ugreen.ko && $(modinfo -F vermagic "$root/payload/usr/local/lib/ugreen-pro-leds/$kernel/led-ugreen.ko") == "$kernel "* ]] || { echo 'Missing or incompatible bundled LED module.' >&2; exit 1; }
step 3 'Saving the current state for rollback'
mkdir -p "$plugin"
transaction=$(mktemp -d /tmp/ugreen-pro-transaction.XXXXXX)
trap 'rm -rf -- "$transaction"' EXIT
config_existed=0
if [[ -f $plugin/settings.cfg ]]; then
  config_existed=1
  cp -p "$plugin/settings.cfg" "$transaction/settings.cfg"
fi
old_install=0
if [[ -x /usr/local/sbin/ugreen-pro-leds ]]; then
  old_install=1
  /usr/local/sbin/ugreen-pro-leds stop
  detail 'Running LED monitor stopped.'
else
  detail 'No running installation found.'
fi
# Snapshot only this plugin's runtime files and package bookkeeping.
paths=()
for path in usr/local/sbin/ugreen-pro-leds usr/local/sbin/ugreen-pro-leds-uninstall usr/local/lib/ugreen-pro-leds usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs usr/local/share/ugreen-pro-leds; do
  [[ ! -e /$path ]] || paths+=("$path")
done
for path in /var/log/packages/ugreen-pro-leds-* /var/log/scripts/ugreen-pro-leds-*; do
  [[ ! -f $path ]] || paths+=("${path#/}")
done
if (( old_install )); then tar -cf "$transaction/runtime.tar" -C / "${paths[@]}"; fi
stop_existed=0
if [[ -f /boot/config/stop ]]; then
  stop_existed=1
  cp -p /boot/config/stop "$transaction/stop"
fi
rollback() {
  local error=$?
  trap - ERR
  echo "Step $current_step failed; restoring the previous plugin state." >&2
  /usr/local/sbin/ugreen-pro-leds stop 2>/dev/null || true
  if (( config_existed )); then
    cp -p "$transaction/settings.cfg" "$plugin/settings.cfg"
  else
    rm -f "$plugin/settings.cfg"
  fi
  if (( old_install )); then
    removepkg "$package" >/dev/null 2>&1 || true
    tar -xf "$transaction/runtime.tar" -C /
    /usr/local/sbin/ugreen-pro-leds start || echo 'Previous monitor could not restart; inspect the log.' >&2
    echo "Previous installation${old_version:+ $old_version} restored." >&2
  else
    /usr/local/sbin/ugreen-pro-leds-uninstall 2>/dev/null || true
    echo 'Partial installation removed.' >&2
  fi
  if (( stop_existed )); then
    cp -p "$transaction/stop" /boot/config/stop
  elif [[ -f $plugin/stop-created ]]; then
    rm -f /boot/config/stop "$plugin/stop-created"
  fi
  echo 'Settings were left unchanged. Monitor log: /var/log/ugreen-pro-leds.log' >&2
  return "$error"
}
trap rollback ERR
step 4 'Installing files'
# Unload a loaded driver that differs from the bundled one, so the monitor
# started in step 7 loads the update now instead of after a reboot. The
# driver records its checksum when loaded; older versions are compared with
# the installed module file. A failed unload keeps the loaded driver.
release_led_driver() {
  local bus client
  read -r bus < /run/ugreen-pro-leds.owned-bus || return 1
  [[ $bus =~ ^i2c-[0-9]+$ ]] || return 1
  client=/sys/bus/i2c/devices/${bus#i2c-}-003a
  if [[ -e $client ]]; then printf '0x3a\n' > "/sys/bus/i2c/devices/$bus/delete_device" || return 1; fi
  rm -f /run/ugreen-pro-leds.owned-bus
  rmmod led_ugreen || return 1
  rm -f /run/ugreen-pro-leds.driver
}
new_module=$root/payload/usr/local/lib/ugreen-pro-leds/$kernel/led-ugreen.ko
if (( ! driver_missing )) && [[ -d /sys/module/led_ugreen && -r /run/ugreen-pro-leds.owned-bus ]]; then
  loaded_sum=''
  if [[ -r /run/ugreen-pro-leds.driver ]]; then read -r loaded_sum < /run/ugreen-pro-leds.driver || true
  elif [[ -r /usr/local/lib/ugreen-pro-leds/$kernel/led-ugreen.ko ]]; then read -r loaded_sum _ < <(sha256sum "/usr/local/lib/ugreen-pro-leds/$kernel/led-ugreen.ko") || true
  fi
  read -r new_sum _ < <(sha256sum "$new_module") || true
  if [[ $loaded_sum == "$new_sum" ]]; then
    detail 'LED driver: loaded driver is current.'
  elif release_led_driver; then
    detail 'LED driver: updated; the new driver loads when the LED monitor starts.'
  else
    detail 'LED driver: the updated driver takes effect after a reboot.'
  fi
fi
# The package tools read the terminal width with "tput cols", which prints errors
# in the Plugins window because TERM is not set there. upgradepkg skips tput when
# stdin is not a terminal, installpkg does not: give both a fixed width.
tput() { echo 80; }
export -f tput
# Reuse any existing i2c-tools instead of downgrading shared tools.
if i2cget=$(command -v i2cget) && command -v i2cset >/dev/null; then
  detail "i2c-tools: using existing $i2cget"
else
  detail 'i2c-tools: installing bundled i2c-tools 4.3'
  installpkg "$root/i2c-tools-4.3-x86_64-1.txz" </dev/null >/dev/null
fi
# Show the native package banner and PACKAGE DESCRIPTION from slack-desc.
upgradepkg --reinstall --install-new "$root/$package.txz" </dev/null
unset -f tput
step 5 'Verifying WebGUI files'
# Refuse success if package installation left an old page or missing icons.
web=usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs
for asset in LED-Settings.page NASFrontLEDsIcons.page icon-themes.css icons/icon-azure.png icons/icon-black.png icons/icon-gray.png icons/icon-white.png; do
  cmp -s "$root/payload/$web/$asset" "/$web/$asset" || {
    echo "Installed WebGUI file is missing or outdated: $asset" >&2
    false
  }
done
# Remove the former Settings route after the new assets have been verified.
rm -f "/$web/UGREEN-DXP4800Pro-LEDs.page"
step 6 'Preparing settings'
if [[ -f $plugin/settings.cfg ]]; then
  detail "Settings preserved: $plugin/settings.cfg"
else
  cp "$root/settings.example.cfg" "$plugin/settings.cfg"
  detail "Default settings created: $plugin/settings.cfg"
fi
# Upgrade previous occupancy-based defaults to monitor all four bays. Settings
# files written since 1.6.0 contain NIGHT_MODE; a zero there is a bay disabled
# by the user. This script also runs at every system startup.
if ! grep -q '^NIGHT_MODE=' "$plugin/settings.cfg" &&
   mapping=$(grep -Eo '^DISK_ATA_PORTS=\([01] [02] [03] [04]\)$' "$plugin/settings.cfg"); then
  sed 's/^DISK_ATA_PORTS=.*/DISK_ATA_PORTS=(1 2 3 4)/' "$plugin/settings.cfg" > "$plugin/settings.cfg.tmp"
  mv "$plugin/settings.cfg.tmp" "$plugin/settings.cfg"
  mapping=${mapping#*(}
  [[ ${mapping%)} == '1 2 3 4' ]] || detail "ATA mapping migrated from ${mapping%)} to 1 2 3 4."
fi
step 7 'Starting LED monitor'
# LED control turned off in LED Settings stays off after updates and restarts.
control_off=0
if grep -q '^LED_CONTROL=0$' "$plugin/settings.cfg"; then control_off=1; fi
if (( control_off )); then
  /usr/local/sbin/ugreen-pro-leds start | sed "s/^/      /" || detail 'The LEDs could not be set; the LED monitor stays off.'
elif (( driver_missing )) && ! pgrep -x emhttpd >/dev/null; then
  /usr/local/sbin/ugreen-pro-leds start | sed "s/^/      /" || direct_failed=1
else
  /usr/local/sbin/ugreen-pro-leds start | sed "s/^/      /"
fi
if (( driver_missing && ! control_off )); then
  level=normal
  text='The front-panel LEDs use direct access with simplified activity flashing. A notification follows when a plugin update provides the driver.'
  if (( direct_failed )); then
    level=alert
    text='Front-panel LED control is unavailable. Update UGREEN DXP4800 Pro LEDs on the Plugins page when a version supports this Unraid release.'
    detail "LED monitor not started: no LED driver for kernel $kernel and direct LED access failed."
  fi
  notify=/usr/local/emhttp/webGui/scripts/notify
  if [[ -x $notify ]]; then
    "$notify" -e 'UGREEN DXP4800 Pro LEDs' -s "LED driver missing for kernel $kernel" \
      -d "$text" \
      -i "$level" -l /Plugins >/dev/null 2>&1 || true
  fi
fi
# Summarize the hardware state reported by the monitor; the first connectivity check can take a few seconds.
if (( ! direct_failed )) && [[ -d $status ]]; then
  for _ in {1..12}; do [[ -f $status/network ]] && break; sleep 1; done
  [[ ! -f $status/controller ]] || detail "LED controller: $(cat "$status/controller")"
  if [[ -f $status/network ]]; then
    mode=$(sed -n 's/^mode=//p' "$status/network"); iface=$(sed -n 's/^interface=//p' "$status/network")
    case $mode in
      online) detail "LAN LED: Internet available on ${iface:-unknown interface}" ;;
      offline) detail "LAN LED: Internet unavailable on ${iface:-unknown interface}" ;;
      down) detail "LAN LED: no link on ${iface:-any interface}" ;;
      off) detail 'LAN LED: off (brightness 0)' ;;
    esac
  else
    detail 'LAN LED: connectivity check still running'
  fi
  if [[ -f $status/bays ]]; then
    bays=$(sed -E 's/^bay=([0-9]) port=[0-9]+ device=([^ ]*) mode=(.*)$/\1: \2 \3/; s/:  /: /' "$status/bays" | paste -sd';' - | sed 's/;/; /g')
    detail "Drive bays: $bays"
  fi
fi
step 8 'Configuring shutdown hook'
if [[ ! -f /boot/config/stop ]]; then
  printf '#!/bin/bash\n' > /boot/config/stop
  touch "$plugin/stop-created"
fi
chmod +x /boot/config/stop
if ! grep -Fq "$marker" /boot/config/stop; then
  printf '\n/usr/local/sbin/ugreen-pro-leds shutdown %s\n' "$marker" >> /boot/config/stop
  detail 'Shutdown hook added to /boot/config/stop.'
else
  detail 'Shutdown hook already present in /boot/config/stop.'
fi
trap - ERR
previous=''
[[ -z $old_version || $old_version == "$version" ]] || previous=" (previous: $old_version)"
rule=------------------------------------------------------------
printf '\n%s\n' "$rule"
if (( control_off )); then
  printf ' %s\n' 'UGREEN DXP4800 Pro LEDs is installed.' "Version: $version$previous" 'LED control is off: enable it in LED Settings, under Advanced Settings'
elif (( driver_missing )); then
  summary='UGREEN DXP4800 Pro LEDs is installed with direct LED access.'
  (( ! direct_failed )) || summary='UGREEN DXP4800 Pro LEDs is installed without LED control.'
  printf ' %s\n' "$summary" "Version: $version$previous" \
    "LED driver missing for kernel $kernel: update the plugin on the Plugins page when a version supports it."
else
  printf ' %s\n' 'UGREEN DXP4800 Pro LEDs is installed.' "Version: $version$previous" 'Settings: LED Settings in the Settings menu'
fi
printf '%s\n\n' "$rule"
