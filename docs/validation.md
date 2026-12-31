# Validation

## Version 2.2.2

Version 2.2.2 adds the LED control setting; the kernel modules are unchanged from 2.2.1. Apply saves `LED_CONTROL` in the settings file and runs the monitor command again. With LED control off, `start` stops the monitor, releases `led-ugreen`, which turns off every LED, and then sets Power on and the LAN and drive LEDs off once with the commands of direct LED access. Nothing uses the controller afterwards, and the shutdown hook and the removal leave the LEDs unchanged. If another driver owns address 0x3a, the LEDs are not changed.

The direct access regression covers the LED state, the exit status, shutdown, removal, Power brightness 0, another driver at the controller address and rejected commands. The installation regression covers updates with LED control off, also without a matching module, and the removal regression covers removal with LED control off. The settings regressions cover the setting, its place in Advanced Settings and the page with LED control off. They also save it without a packaged driver and with a controller that does not answer: the choice is kept, while with a packaged driver a failed change restores the previous settings. A local Chromium check with a simulated monitor covers disabling and enabling it with Apply, a change of the Power colour while it is off, a failed change and Restore tab defaults.

On December 31, 2026, disabling and enabling LED control passed on a DXP4800 Pro with Unraid 7.4.1 (`6.18.64-Unraid`) and in the LAB VM with the emulated LED controller on Unraid 7.4.2-rc.2 (`6.18.71-Unraid`). The test covered the released driver, the Power colour after Apply, a system restart with LED control off and the return to normal operation.

## Version 2.2.1

Version 2.2.1 supports Unraid 7.4.2-rc.2 and 7.3.7-rc.2, which both use `6.18.71-Unraid`, and retains support for the previously supported Unraid versions. The new module was built against the checksum-pinned `6.18.71-Unraid` archive, using the existing hardening patch. The kernel sources in the archive match upstream 6.18.71 except for the files changed by the Unraid patches, none of which concern I2C or LEDs. Compared with `6.18.68-Unraid`, the kernel configuration is unchanged, and the Intel I801 SMBus driver, I2C core, I2C SMBus and LED class sources and the I2C and LED headers are identical. The settings interface, installer, LED monitor, direct LED access and existing kernel modules are unchanged from 2.2.0.

## Version 2.2.0

Version 2.2.0 adds direct LED access as a fallback for kernels without a bundled LED module; the kernel modules and the LED commands written through them are unchanged from 2.1.2. The monitor sends the 12-byte legacy frames of `vendor/kmod/led-ugreen.c` with `i2cset`, reads the command status from register 0x80 with `i2cget`, and repeats a rejected command up to five times with the delays of the driver. Direct access is refused while another driver owns address 0x3a. While it is in use, the monitor requests the module checksum of the running kernel from the `main` branch every 6 hours, or after 15 minutes when the request fails, and notifies once per kernel and system start when it exists.

The new direct access regression uses an emulated controller that accepts only correct frames and checksums. It covers the selection of the fallback, every drive and LAN indication, synchronized standby breathing, the start and end of activity flashing, Identify, night mode, rejected commands, stop, shutdown, removal and the update notification. The installation regressions cover manual and startup installations without a matching module, with working and failing direct access. A local run of the complete monitor used the bundled `i2c-tools` 4.3 binaries with emulated I2C system calls.

On December 23, 2026, a test build without the `6.18.64-Unraid` module was installed on a DXP4800 Pro with Unraid 7.4.1, which released the loaded driver and started direct LED access. Colours on the Power, LAN and drive LEDs, synchronized standby breathing, drive activity flashing, Identify, colour changes with Apply and the shutdown indication worked. After a restart the LEDs returned, and the log contained no rejected commands. Installing 2.1.2 afterwards loaded the driver again without a restart. A second test build, installed in the same way, sent the update notification and showed the corrected Identify layout. The installer notification was missing, because Unraid names notification files by event and second and both were sent in the same second. The first update check now runs at least 30 seconds after the monitor starts.

The `start` command now runs the monitor under a supervisor process. After an unexpected stop, including a killed process, the supervisor restarts the monitor after 5, 30 and 120 seconds, at most three times within an hour, and then sends one notification. A start that never reaches LED control is not repeated, so the installer rollback and the settings recovery keep working. The supervisor regression uses a scripted monitor and covers errors, a killed process, the limit, a failed start, a normal stop and a stop during a pending restart. A local run of the complete monitor with emulated I2C system calls covers the restart after the monitor process and one of its worker processes were killed.

An IPv4 default route can use an IPv6 gateway, such as `default via inet6 fe80::1 dev br0`. Gateway ping read the address family `inet6` as the gateway, so the ping failed and the LAN LED reported Internet unavailable. The address after the family is now used and pinged with `ping -6`. The network regression covers this route.

Unraid styles `span.warn` as a full-width highlighted block, which moved the bay number to a second line during Identify. LED Settings now overrides this style.

## Version 2.1.2

Version 2.1.2 corrects the installer output, the ATA mapping migration and state details in LED Settings; the LED monitor and kernel modules are unchanged from 2.1.1. The Plugins window runs the installer with a terminal on standard input and without `TERM`, so `installpkg` and `upgradepkg` called `tput cols`, which failed, and the empty width then made `expr` fail. The installer now runs both package tools with standard input from `/dev/null` and a fixed width of 80 columns, supplied by an exported `tput` shell function. Redirecting standard input alone was not sufficient: a NAS test on Unraid 7.4.1 still showed the errors, because `installpkg` calls `tput cols` without checking for a terminal. The package banner and `PACKAGE DESCRIPTION` remain visible. The installation regression runs the installer with a terminal on standard input and without `TERM`, and fails if `upgradepkg` receives a terminal.

The installer replaced any mapping made only of the default ports and zeros with `1 2 3 4`, also at every system startup, so a bay disabled in LED Settings returned. The migration now applies only to settings files without `NIGHT_MODE`, last saved before 1.6.0. The installation regression covers disabled bays. The live state regression covers unchanged texts. A local Chromium check with simulated monitor responses covers the LAN state after the monitor stops, live regions without repeated updates, undoing Colour per bay and the return through the browser history.

## Version 2.1.1

Version 2.1.1 supports Unraid 7.4.2-rc.1 and retains support for Unraid 7.3.2, 7.3.3, 7.3.4, 7.4.0 and 7.4.1. The new module was built against the checksum-pinned `6.18.68-Unraid` archive, using the existing hardening patch. Unraid builds this kernel with GCC 16.2.0; the archive is built from the same configuration with GCC 14.2.0, and its exported kernel symbols match the Unraid `System.map`. Compared with `6.18.64-Unraid`, the I2C and LED kernel configuration is unchanged, and the Intel I801 SMBus driver, I2C core, I2C SMBus and LED class sources and the I2C and LED headers are identical. The settings interface, installer, LED monitor and existing kernel modules are unchanged from 2.1.0.

## Version 2.1.0

Version 2.1.0 adds Colour per bay; the LED monitor reads the four bay colours, while the installer and kernel modules are unchanged from 2.0.0. The settings regressions cover the defaults and validation of the new keys, settings files without them, and the shell output. The monitor regression covers the bay colour for activity, standby and Identify with the option enabled and disabled. The preview regression covers the bay colours in the LED model and the return to Live state after edits are undone.

## Version 2.0.0

Version 2.0.0 redesigns LED Settings; the LED monitor adds the `check-network` command and the time of the last connectivity check, while the installer and kernel modules are unchanged from 1.7.0. The preview regression covers the settings that show their indication while edited, and the LED model for every indication (activity, standby with and without breathing, SMART failure and Identify on the selected bay, shutdown, traffic, Internet unavailable), empty bays staying off, night levels with and without warnings at normal brightness, the Live state view of monitor modes, a stopped monitor and a missing driver, the caption text and the CSS timings matching the monitor (blink 500/500, identify 200/200, breath 1000/1000). Rendering checks cover the static figure on three tabs without JavaScript, the saved values and initial live state carried by the figure, addressable bay rows, one outline per illustrated tab, a single drive-group outline and content-based image/CSS/JavaScript cache keys.

The settings regressions also cover the structured live state (Unraid roles from `disks.ini` without serial numbers, link speed of bridges, bonds and VLANs from their lower interfaces, the last check time), saving several tabs with one Apply in page order, rejection of unknown tabs, the tabs named in a validation error, the saved values carried by fields after a rejected Apply, Check now through the native CSRF guard and the monitor's check request file.

## Version 1.7.0

Drive warnings covered only an explicit overall SMART failure and the disappearance of a detected drive. A drive that Unraid disabled after write errors, or one with pending or offline-uncorrectable sectors while the overall SMART result still passed, kept the healthy colour. The health check now reads `/var/local/emhttp/disks.ini` and shows the SMART failure colour for a drive whose status is `DISK_DSBL`, `DISK_DSBL_NEW` or `DISK_WRONG` or whose status colour is red; emulated (`DISK_INVALID`) drives keep their normal indication. The SMART query adds attributes (`-A`) to the existing `-n standby,0 -H` request, so sleeping drives are still not woken, and a nonzero raw value of attribute 197 or 198 shows the warning while the new Sector warnings setting is enabled (default).

After a failed connectivity check, the next check waited for the full check interval, 60 seconds by default. While the Internet is unavailable, the check now repeats after at most 15 seconds.

The Auto network interface and the gateway for Gateway ping were read from fixed word positions of the first IPv4 default route. A route without a gateway, such as `default dev wg0 scope link`, or with a nexthop ID, such as `default nhid 12 via 10.0.0.1 dev bond0`, shifts these positions, and IPv6-only networks have no IPv4 default route. The monitor and LED Settings now read the word after `dev`, Gateway ping the word after `via`, and both use the IPv6 default route when no IPv4 default route exists; an IPv6 gateway is pinged with `ping -6` on the selected interface.

When the LED monitor exited with an error after the LED controller was bound, the LAN and drive LEDs turned off and only the monitor log recorded the cause. The monitor now sends an Unraid notification with a link to LED Settings. A stop request, a system shutdown and a startup failure, which the installer or LED Settings already report, send no notification.

A plugin update stopped the monitor but kept the loaded LED driver, so a changed driver took effect only after a reboot. The monitor now records the checksum of the driver it loads. During an update, the installer compares it, or the checksum of the installed module when no record exists, with the bundled module; when they differ, it releases the I2C client and unloads the driver, and the monitor started in step 7 loads the new one. If unloading fails, the loaded driver remains and the output states that the update takes effect after a reboot.

The driver treats `blink_type none` as a command to light the LED solidly. Turning a LED off wrote `none` before brightness 0, so a LED that was already off could light briefly, for example an empty bay at startup or the LAN LED at night brightness 0. Turning a LED off now writes only the trigger and brightness 0.

The monitor log in `/var/log` is held in RAM and had no size limit. At startup and every hour, the monitor now keeps the last 2,000 lines once the log exceeds 1 MiB. The main loop and the workers waited with `sleep` and computed LED paths, I/O counters and standby sets in command substitutions, about 16 processes per second with four drives. They now wait with `read -t` on a private FIFO and use namerefs, so the steady-state loop starts no processes, and a stop request interrupts the wait immediately.

The kernel modules are unchanged from 1.6.6.

Local checks on December 4, 2026 passed the full automated suite, including new regressions for Unraid disk states, sector warnings and their setting, the offline recheck interval, IPv6-only routes and gateways, default routes without a gateway or with a nexthop ID, the unexpected-stop notification, the driver replacement during an update and its fallback, off transitions that leave `blink_type` untouched, log trimming and the process-free wait, and the package, metadata and reproducibility checks for the generated 1.7.0 installer and checksum.

## Version 1.6.6

Version 1.6.6 supports Unraid 7.4.1 and retains support for Unraid 7.3.2, 7.3.3, 7.3.4 and 7.4.0. The new module was built against the checksum-pinned `6.18.64-Unraid` archive, using the existing hardening patch. Compared with `6.18.60-Unraid`, the I2C and LED kernel configuration is unchanged, and the Intel I801 SMBus driver, I2C core, I2C SMBus and LED class sources and the I2C and LED headers are identical. The settings interface, installer, LED monitor and existing kernel modules are unchanged from 1.6.5.

Local checks on November 20, 2026 passed the full automated suite, including the preflight and update regressions for `6.18.64-Unraid`, a rejected module built for another kernel, and the package, metadata and reproducibility checks for the generated 1.6.6 installer and checksum.

## Version 1.6.5

At system startup Unraid reinstalls every plugin in `/boot/config/plugins` and moves a plugin whose installation fails to `/boot/config/plugins-error`. After an Unraid update to a kernel without a bundled LED module, the compatibility check failed, so the plugin left the list of installed plugins and the Plugins page could not offer the version that supports the new kernel; the Unraid notification sent by the check asked for an update that was no longer possible. The compatibility check now reports a missing or mismatched module with a dedicated exit status after all other checks pass. During system startup, detected by the absence of `emhttpd`, the installer then installs the plugin without loading the driver or starting the monitor and sends the notification with a link to the Plugins page. LED Settings shows a warning on every tab, saves settings without restarting the monitor and disables Identify and Restart monitor; the monitor status and diagnostics report name the missing driver. A manual installation on such a kernel still fails. The LED monitor behaviour with a matching driver and the kernel modules are unchanged from 1.6.4.

Local checks on November 14, 2026 passed the full automated suite, including new regressions for the dedicated exit status of the compatibility check, the failed manual installation, the startup installation without LED control and its notification, and the live state with a missing driver, and the package, metadata and reproducibility checks for the generated 1.6.5 installer and checksum.

## Version 1.6.4

On one DXP4800 Pro (board revision `DXP4800Pro V1.5 251030`, Unraid 7.4.0, two DDR5 modules), installation of 1.6.3 failed twice with LED MCU not found on Intel SMBus I801, although manual reads of register 0x5a at address 0x3a returned `0xc5b2`, with and without the LED driver loaded. The detection read the signature once per Intel SMBus I801 adapter and discarded the `i2cget` error output. The monitor now waits for udev after loading the SMBus drivers, retries the signature read up to five times, 0.2 seconds apart, and reports the reply or error of each I801 adapter when detection fails. The settings interface, installer steps and kernel modules are unchanged from 1.6.3.

Local checks on November 11, 2026 passed the full automated suite, including new monitor regressions for a signature read that succeeds on the third attempt, a wrong signature and the reported `i2cget` error text, and the package, metadata and reproducibility checks for the generated 1.6.4 installer and checksum. On November 12, 2026 the affected system installed the 1.6.4 test build from the Plugins page: the LED controller was bound on `i2c-0` and the power, LAN and drive LEDs started normally.

## Version 1.6.3

Version 1.6.3 supports Unraid 7.4.0 and retains support for Unraid 7.3.2, 7.3.3 and 7.3.4. The new module was built against the checksum-pinned `6.18.60-Unraid` archive, using the existing hardening patch. Compared with `6.18.58-Unraid`, the I2C and LED kernel configuration is unchanged, and the Intel I801 SMBus driver, I2C core and LED class sources are identical. The settings interface, installer, LED monitor and existing kernel modules are unchanged from 1.6.2.

Local checks on November 10, 2026 passed the full automated suite, including the preflight and update regressions for `6.18.60-Unraid`, a rejected module built for another kernel, and the package, metadata and reproducibility checks for the generated 1.6.3 installer and checksum.

## Version 1.6.2

The compatibility step accepted only release version strings such as `7.4.0`, so an Unraid prerelease such as `7.4.0-rc.2` stopped the installation with Cannot determine Unraid version. The error was written to standard error, which the Plugins page does not show, so only the generic failure message was visible. The version check now accepts alpha, beta and release candidate suffixes and treats a prerelease as earlier than its release, so prereleases of 7.3.2 remain unsupported. The exact match between the running kernel and a bundled LED module is unchanged. The installer script in the plugin manifest sends standard error to standard output, so every installer error is shown on the Plugins page. The settings interface, LED monitor and kernel modules are unchanged from 1.6.1.

Local checks on October 29, 2026 passed the full automated suite, including new regressions for accepted and rejected prerelease versions, the error message for each rejection, and the error redirection in the generated 1.6.2 installer.

## Version 1.6.1

With the Dark when idle activity style, the LED core starts each activity pulse at the brightness the LED had when its software blink began, or at the maximum when the LED was dark. The monitor wrote brightness 0 before enabling the pulses, so they ran at full brightness and ignored both the drive brightness and the night mode limit. When it applies the Dark when idle style, the monitor now lights the LED at the effective brightness and sends one pulse, which ends dark; later pulses use that level. The settings interface, installer and kernel modules are unchanged from 1.6.0.

Local checks on October 26, 2026 passed the full automated suite, including new regressions for the pulse brightness in the Dark when idle style and its update when night mode starts and ends.

## Version 1.6.0

Version 1.6.0 changes the settings interface, the LED monitor and the installer and removal output; the kernel modules are unchanged from 1.5.2. **Advanced Settings → Brightness** adds night mode: between a start and an end time, which may cross midnight, the monitor caps the brightness of every LED at the night brightness, with Internet unavailable and drive warnings kept at their configured brightness by default. The monitor stores the drive state separately from the applied lighting, so a zero or night brightness no longer replaces the drive state and no activity pulse is sent to an LED that is off. The drive-bay mapping is a closed **Optional drive-bay mapping (advanced users)** section that opens on request or when the mapping needs correction. A **Troubleshooting** section, also closed by default, adds **Restart monitor** and **Download diagnostics**; the report is produced by the new `diagnostics` command. The compatibility step of the installer reports the detected system and each check, the file step reports the `i2c-tools` source, and removal lists five steps before its summary.

Local checks on October 26, 2026 passed the full automated suite, including new regressions for the night period across midnight, the brightness cap and warning exception, day/night switching of the Power, LAN and drive LEDs, night mode validation and labels, the closed mapping and Troubleshooting sections, the night field visibility, the diagnostics report and its CSRF protection, the preflight lines and the removal steps, and the package, metadata and reproducibility checks for the generated 1.6.0 installer and checksum. On October 26, 2026, version 1.6.0 was installed as an update from 1.5.2 on Unraid 7.3.4 / `6.18.58-Unraid`. Tests confirmed the detailed installer output, night mode at 10% and 0% with the drive state retained, the return to normal brightness, the closed mapping section, Restart monitor and the diagnostics download.

## Version 1.5.2

Version 1.5.2 changes only the installer and removal output. The package installation step no longer discards the output of `upgradepkg`, so the Plugins page shows the standard package banner and the `PACKAGE DESCRIPTION` read from `install/slack-desc`, which now uses the eleven-line Slackware layout with a homepage line. Installation and update end with a short summary of the installed version, the previous version after an update, and the location of LED Settings; removal ends with a short summary that names the retained settings folder. The settings interface, LED monitor and kernel modules are unchanged from 1.5.1.

Local checks on October 25, 2026 passed the full automated suite, including the package, metadata and reproducibility checks for the generated 1.5.2 installer and checksum. On October 25, 2026, version 1.5.2 was installed as an update from 1.5.1 on Unraid 7.3.4 / `6.18.58-Unraid`. The Plugins page showed the eight installer steps, the package banner, the package description and the summary with the new and previous versions; the hardware summary reported the controller on `i2c-0`, LAN online on `br0` and the four drive bays. The Plugins page escapes the `>` character, so the summary names LED Settings without it.

## Version 1.5.1

Version 1.5.1 changes only the plugin support link: the `support` attribute of the plugin manifest and the `<Support>` element of the Community Applications listing point to the Unraid forum support topic. The settings interface, LED monitor, installer and kernel modules are unchanged from 1.5.0.

Local checks on October 24, 2026 passed the full automated suite, including the package, metadata and reproducibility checks for the generated 1.5.1 installer and checksum.

## Version 1.5.0

Version 1.5.0 changes the settings interface, the installer output and the LED monitor; the kernel modules are unchanged from 1.4.3. The **Network interface** setting is a menu with Auto, which shows the interface of the first default route, followed by the detected bridges, bonds, VLANs and physical ports with their link state. The Power and LAN tabs show the current state reported by the monitor, and the Drives tab lists each bay with its mapped ATA port, drive and state, with an **Identify** button that flashes the bay LED for 30 seconds. The monitor publishes this state in `/run/ugreen-pro-leds.status`, logs a missing interface or default route once, and sends an Unraid notification when no bundled driver matches the running kernel. Installation and update output lists each step and ends with a hardware summary.

On October 23, 2026, version 1.5.0 was installed as an update from 1.4.3 on Unraid 7.3.4 / `6.18.58-Unraid`. The installer reported each step, the `6.18.58-Unraid` driver, preserved settings, the controller on `i2c-0`, LAN online on `br0` and the four drive bays. Tests confirmed the interface menu with Auto (br0), bond0, br0, eth0 and eth1 and their link states, the current state in the Power, LAN and Drives tabs, and the Identify buttons: the selected bay LED flashed for 30 seconds and then returned to its normal indication.

## Version 1.4.3

Version 1.4.3 supports Unraid 7.3.4 and retains support for Unraid 7.3.2 and 7.3.3. The new module was built against the checksum-pinned `6.18.58-Unraid` archive, using the existing hardening patch. Compared with `6.18.54-Unraid`, the I2C and LED kernel configuration is unchanged, and the Intel I801 SMBus driver and LED class sources are identical. The settings interface and LED monitor are unchanged.

On October 22, 2026, version 1.4.3 was installed with Unraid 7.3.4 / `6.18.58-Unraid`. Tests confirmed monitor startup, Power and LAN operation, activity and standby on all four drives, and Apply. The log records the controller on `i2c-0`, ATA ports 1–4 and LAN online on `br0`.

## Version 1.4.2

Version 1.4.2 records the disk I/O counters at the start of each SMART round and discards a standby result when I/O occurred after that point, so a drive woken during the check no longer breathes as if asleep. Stopping the monitor now turns off the LAN LED as well as the drive LEDs; the Power LED is unchanged. The detect command reads the configured network interface. The installer extracts the bundled package once instead of carrying a second uncompressed copy, which reduces the plugin download from about 1.3 MB to about 1.0 MB. Theme icons use content-based cache keys.

Local checks on October 19, 2026 passed the full automated suite, including new regressions for stale standby results, unchanged standby results, LAN and drive LEDs turned off on stop with Power retained, theme-icon cache keys and the single embedded payload. The changelog check rejects headings that are not semantic versions, and the metadata check confirms that every supported kernel is listed in the published descriptions.

## Version 1.4.1

Version 1.4.1 renames the five-second warning-colour controls to Preview / Stop preview and adds Standby breathing to Drives LEDs. It defaults to enabled, including when older settings omit the new key. Disabled breathing follows Activity style: dark or solid when idle, with I/O pulses; zero brightness remains off. SMART checks, activity and failure indications retain their existing behavior.

Local checks on October 10, 2026 passed settings validation, persistence, legacy defaults and field ordering; per-tab updates, recovery and CSRF; preview regressions; simulated breathing enabled/disabled, both standby activity styles, activity, failure and zero-brightness transitions; shell/PHP syntax, driver source, preflight, installation/update/removal, package, metadata and reproducibility.

## Version 1.4.0

Version 1.4.0 adds front-panel colour previews (grey off base at brightness zero, full colour at every nonzero value), group outlines, explicit error-colour Test / Stop test controls and concise settings help. Help labels accept pointer clicks only on their text, while events still reach the native Unraid help handler. The driver and monitor are unchanged. The SMART preview follows the monitor timing of 500 ms on and 500 ms off.

The preview regression covers initial colours, normal live edits, error edits that remain hidden until Test, Test / Stop transitions, automatic restoration after five seconds and cancellation of test timers, retesting after colour edits, all four illustrated drive LEDs, brightness including zero, and repeated script initialization. Rendering checks cover the two test buttons, one outline per illustrated tab, a single drive-group outline and content-based image/CSS/JavaScript cache keys.

Local checks on October 10, 2026 passed PHP and shell syntax, settings validation/rendering and per-tab updates, settings recovery, native CSRF handling, preview and mapping-guide regressions, simulated monitor/network/disk transitions, preflight, install/update rollback, removal and the patched-module source regression. The package, metadata and reproducibility checks cover the generated 1.4.0 installer and checksum.

On October 10, 2026, installation and WebGUI checks of 1.4.0 were confirmed on the NAS running Unraid 7.3.3. The front-panel preview, grouped highlights, shortened help and label-only click areas, rejection of black and transparent colours, five-second tests with early stop, zero/nonzero preview brightness and lowercase seconds suffix were confirmed working before publication. One installation after removal failed to detect the LED MCU; a retry without reboot succeeded. The cause of that transient failure was not established. Hardware results below refer to earlier versions.

## Version 1.3.1

Version 1.3.1 supports Unraid 7.3.3 and retains support for Unraid 7.3.2. The plugin selects the module for the running kernel and checks its vermagic before installation or startup. The new module was built against the checksum-pinned `6.18.54-Unraid` archive, using the existing hardening patch.

Initial tests of 1.3.0 with Unraid 7.3.2 confirmed that it worked as before. After upgrading to Unraid 7.3.3, the rebuilt driver detected all six LEDs but could not register them. The hardening patch checked the registration flag at the wrong point during probe. Installation rolled back and preserved the saved settings.

In 1.3.1, probe checks the valid state, and the registration flag is used only for cleanup. A regression test applies the patch and checks this distinction before compilation.

On October 9, 2026, version 1.3.1 was installed with Unraid 7.3.3 / `6.18.54-Unraid`. Tests confirmed monitor startup, Power and LAN operation, activity and standby on all four drives, and Apply. The log records the controller on `i2c-0`, ATA ports 1–4 and LAN online on `br0`.

The reboot and shutdown results below were recorded on 7.3.2 development builds.

## Version 1.2.2

Version 1.2.2 corrects the mapping-guide link and clarifies automatic mapping migration in the README.

The 1.2.1 fix uses content-based CSS and JavaScript cache keys. The stale-cache regression was reproduced in Safari after installing 1.2.0; a normal reload after the fix restored native help colours, label hover behaviour and centred actions. The settings rendering regression verifies that both resource URLs match their installed content.

## Version 1.2.0

Version 1.2.0 adds tab captions, help opened by clicking setting names, dismissible save/error messages, percentage and raw brightness modes with a 70% default, advanced connectivity controls and coordinated restarts of standby breathing. In percentage mode, existing brightness values are rounded to the nearest ten percent (halfway values upward); raw mode retains exact values; 0 disables activity and breathing as well as steady illumination.

Package structure, checksums and metadata were checked locally. GitHub Actions runs the full PHP, monitor, installer and reproducibility suite.

## Automated coverage

Automated checks cover shell/PHP syntax, settings validation and per-tab updates, native Unraid CSRF handling, simulated disk/network states, installer preflight, update rollback and removal. Settings recovery tests also cover failed restoration, a stopped monitor after successful restoration, and failed stop commands.

The package tests verify the committed `.plg` and its checksum before rebuilding. They inspect its embedded bundle, compare the installed files and installer inputs against the repository sources, and verify module provenance, dependency hashes, archive paths and permissions. A separate check rebuilds with restrictive directory permissions to test reproducibility in the same environment.

The commands are listed in [the validation workflow](../.github/workflows/validate.yml). Check the [GitHub Actions results](https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/actions/workflows/validate.yml) for the commit you are reviewing; results from an earlier commit do not cover later changes.

The 1.2.0 settings interface was tested on the NAS. Safari checks included repeated help opening and closing, centred action buttons, percentage brightness, and the mapping guide toggle. The Power LED screenshot was captured from the actual WebGUI; the Drives LEDs mobile preview was captured in Safari responsive mode. These automated and simulated checks cover software behaviour. At the time of the 1.2.0 tests, the bundled module was inspected without being rebuilt locally; the 1.3.1 module build is described above.

The four icon variants and README animation were checked locally for dimensions, colours and transparency. Theme-switching tests use the same stylesheet and icon paths as Settings and Plugins.

## Historical hardware results

Tests of earlier development builds running Unraid 7.3.2 with kernel `6.18.38-Unraid` confirmed the following:

- Installation and monitor startup; Power and LAN activity on `br0`.
- Apply saved settings and restarted the monitor.
- Four-bay mapping, disk read pulses and standby breathing.
- Settings preserved during an update.
- Automatic startup after reboot and full shutdown/power-on.
- Power blinking during shutdown and returning to white after startup.
- Removal stopped the monitor, removed its I2C client and shutdown hook, and preserved settings. An earlier removal left the module loaded; manual `rmmod` succeeded and the uninstaller was subsequently corrected.

These results refer to the builds tested at the time. See the [historical validation notes](validation-history.md) for the dated records.

The current interface highlights the Power, LAN or drive LEDs for the selected tab. Advanced Settings has no NAS image; the interface notes in the historical record refer to an earlier layout.
