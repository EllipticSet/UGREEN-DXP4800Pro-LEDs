<div align="center">

<img src="docs/images/icon-themes.gif" alt="UGREEN DXP4800 Pro LEDs logo" width="150">

<h1>UGREEN DXP4800 Pro LEDs</h1>

<p><strong>Front-panel LED control for the UGREEN DXP4800 Pro running <a href="https://unraid.net/">Unraid</a>.</strong></p>

<p>
  <a href="https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/actions/workflows/validate.yml"><img src="https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/actions/workflows/validate.yml/badge.svg?branch=main" alt="Validate plugin"></a>
  <a href="https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/releases/latest"><img src="https://img.shields.io/github/v/release/EllipticSet/UGREEN-DXP4800Pro-LEDs?label=release&amp;color=blue" alt="Latest GitHub release"></a>
  <img src="https://img.shields.io/badge/Unraid-7.3.2%2B-e8543f" alt="Unraid requirement: 7.3.2+; exact kernel required">
  <a href="LICENSE"><img src="https://img.shields.io/github/license/EllipticSet/UGREEN-DXP4800Pro-LEDs?color=green" alt="License: MIT"></a>
</p>

</div>

This plugin controls the Power, LAN and four drive-bay LEDs on the UGREEN DXP4800 Pro running Unraid. Colours, brightness, disk activity pulses and standby breathing can be configured directly in the Unraid WebGUI.

> This is an independent project, not an official release from UGREEN, ich777 or flybrys.

## Versioning

Releases follow `MAJOR.MINOR.PATCH`: patch versions contain fixes, minor versions add backward-compatible features, and major versions introduce breaking changes.

## Settings preview

<a href="docs/screenshots/NAS-Front-LEDs-power.jpg"><img src="docs/screenshots/NAS-Front-LEDs-power.jpg" alt="Power LED settings with the front-panel preview" width="600"></a>

<details>
<summary>Drives LEDs — Live state and drive-bay cards</summary>

<a href="docs/screenshots/NAS-Front-LEDs-drives.jpg"><img src="docs/screenshots/NAS-Front-LEDs-drives.jpg" alt="Drives LEDs settings with Live state, Unraid roles and drive-bay cards" width="600"></a>

</details>

<details>
<summary>Mobile preview — Power LED</summary>

<a href="docs/screenshots/NAS-Front-LEDs-mobile.jpg"><img src="docs/screenshots/NAS-Front-LEDs-mobile.jpg" alt="Power LED settings on a phone screen with the LED strip" width="300"></a>

</details>

### LED control

**Advanced Settings → Monitoring → LED control** is enabled by default. When it is disabled and **Apply** is selected:

- The LED monitor is stopped and the LED driver is unloaded. The Power LED stays on in its configured colour and brightness; the LAN and drive LEDs are off. Night mode, warnings, Identify, **Check now** and the shutdown indication are not available. The other tabs show that LED control is off.
- The choice is kept after plugin updates and system restarts. At each system startup, the plugin sets this LED state once and then no longer uses the LED controller. If another LED driver is loaded, the LEDs are not changed.
- Settings can still be changed and saved. The Power LED follows its colour and brightness after **Apply**; all other settings take effect when LED control is enabled. **Restore tab defaults** in Advanced Settings enables LED control.

Some LED tools refuse to start while this plugin is installed, even with LED control disabled. Remove the plugin to use them.

### Front-panel preview

One image of the front panel serves the **Power LED**, **LAN LED** and **Drives LEDs** tabs. It highlights the LEDs of the active tab with an orange outline and dims the others; Drives LEDs uses one rounded rectangle around all four drive LEDs. On wide screens the image stays in view while the settings scroll. Selecting the power button, the LAN LED or a drive bay in the image opens its tab; a selected bay is also outlined and marked in the **Drives LEDs** tab. **Advanced Settings** shows no image.

Two views are available above the image. LED Settings opens with **Live state** unless **Advanced Settings → Preview → Live state by default** is disabled; editing a setting switches to **Settings preview**, because Live state shows only saved values. Live state returns when the edits are undone or discarded. Saving only this setting does not restart the LED monitor.

- **Live state** shows the saved settings with the state reported by the running monitor, refreshed every 2 seconds: LAN connectivity, standby breathing, warnings, identification and night brightness. Each occupied bay shows its Unraid role (Parity, Disk 1 or the pool device name). Individual activity pulses are not shown in this view. When the monitor is stopped, all LEDs are shown off.
- **Settings preview** shows the values in the form, including unsaved edits, with the normal indication of the active tab: Power LED on, Internet available, and drive activity pulses in the Drives LEDs tab. Editing a setting that belongs to another indication shows that indication for 5 seconds: **Internet unavailable colour** shows Internet unavailable, **SMART failure colour** flashes the selected bay, **Standby breathing** shows standby, **Activity style** and **Activity pulse** show activity, and the night mode settings show night brightness. Editing a bay colour selects that bay. Empty and disabled bays stay off.

Animations use the monitor timings: shutdown and warnings flash 500 ms on and 500 ms off, Identify flashes 200 ms on and 200 ms off, and standby breathing fades in and out over 1 second each. When the operating system requests reduced motion, animations stop and the text below the image describes the state.

Only opaque RGB colours are supported; black and transparency are rejected. Use brightness 0 to turn a LED off. Unsupported saved black values display the default colour when settings are loaded. The image shows the grey off base at brightness zero and a light proportional to the configured level otherwise; the lowest levels remain visible. The unlit apertures retain an opaque grey base, darker than the surrounding front panel, in light and dark themes.

The preview affects only the image and does not save settings or operate the physical LEDs. **Apply** saves the settings and restarts the LED monitor. Help is available by clicking each setting name.

### Current state

The **Power LED**, **LAN LED** and **Drives LEDs** tabs show a **Current state** summary reported by the running monitor and refreshed every 2 seconds while the page is visible:

- **Power LED**, above the settings: whether the LED monitor is running and which SMBus controller it uses, whether night mode is active, and the loaded LED driver and kernel.
- **LAN LED**, above the settings: link state and speed, the interface in use, Internet availability and the time of the last connectivity check with its method, including a missing interface or default route. **Check now** runs a connectivity check immediately and reports the result; no check is started when the monitor is stopped or still starting, the LAN LED brightness is 0 or there is no network link, and the reason is shown. **Check now** is not offered when **Connectivity check** is set to **Always online when linked**.
- **Drives LEDs**, above the settings: one card per drive bay, from left to right, with the Unraid role (Parity, Disk 1 or the pool device name), the state (Active, Standby, Warning, Empty, Disabled or Identifying), the mapped ATA port and drive, the bay colour when **Colour per bay** is enabled, and an **Identify** button. Selecting a card marks the bay in the preview.

When the monitor is stopped, the summaries report it; **Apply** restarts the monitor, unless **LED control** is disabled.

### Colour per bay

**Drives LEDs → Colours → Colour per bay** is disabled by default, and all four bays use **Healthy drive colour**. When it is enabled, **Healthy drive colour** is hidden and each bay card under **Drive bays** shows a colour picker for its bay, for example to tell parity and data drives apart. Each bay uses its own colour for activity, standby and identification; **SMART failure colour** stays shared, so warnings look the same on every bay. When the option is first enabled and the bay colours are still white, they start from the current **Healthy drive colour**.

### New settings

A setting added by an update is marked **New**, together with its tab, the first time LED Settings shows it. The mark disappears on the next visit or when the setting is changed. The browser stores which settings were shown, so another browser or device shows the mark once more.

### Drive-bay identification

Each bay card in the **Drives LEDs** tab has an **Identify** button. The selected bay LED flashes quickly at full brightness in the bay's healthy colour for 30 seconds, so the drive can be located before it is replaced. Normal indication, including any warning that occurred meanwhile, resumes afterwards. Selecting another bay ends the current identification.

## Compatibility

| Requirement | Supported configuration |
| --- | --- |
| NAS | UGREEN DXP4800 Pro |
| Unraid | 7.3.2+ |
| Kernel | `6.18.38-Unraid` (Unraid 7.3.2), `6.18.54-Unraid` (Unraid 7.3.3), `6.18.58-Unraid` (Unraid 7.3.4), `6.18.60-Unraid` (Unraid 7.3.5 and 7.4.0), `6.18.64-Unraid` (Unraid 7.3.6 and 7.4.1), `6.18.68-Unraid` (Unraid 7.3.7-rc.1 and 7.4.2-rc.1) or `6.18.71-Unraid` (Unraid 7.3.7-rc.2 and 7.4.2-rc.2) |

The installer checks the NAS model through DMI and selects the bundled LED module that exactly matches the running kernel. Unraid 7.3.2 or later is required, and the LED module is available only for the kernels listed above. Prereleases (alpha, beta and release candidates) pass the version check; a prerelease counts as earlier than its release, so prereleases of 7.3.2 are not supported. All modules are included; the installer selects the correct one automatically, including after an Unraid upgrade or rollback.

On a kernel without a bundled module, for example after an Unraid update, the LED monitor uses **direct LED access** as a fallback: it sends the same commands to the LED controller through the `i2c-dev` driver included in Unraid and `i2c-tools`. Unraid shows a notification and LED Settings shows a warning on every tab. Colours, brightness, night mode, standby breathing, warnings, Identify and the shutdown indication work as with the module. Activity flashing is simplified: the controller repeats a pulse every 500 ms while a drive is active, with a minimum pulse of 100 ms, and the LAN LED turns off briefly every 500 ms during traffic. While direct LED access is in use, the plugin checks this GitHub repository every 6 hours for a published module for the running kernel and sends one Unraid notification when an update provides it. The request contains only the kernel release. Installing the update restores the module without a reboot.

If direct LED access fails too, a manual installation fails with the error shown on the Plugins page. During system startup the plugin installs without LED control instead, so it remains in the list of installed plugins and can be updated from the Plugins page.

> [!WARNING]
> **Other models are not supported by this build.** On other kernels, only direct LED access is available.

The plugin uses Intel SMBus I801 and the `led-ugreen` module with `write_protocol=legacy`; direct LED access uses the same protocol. No GT DesignWare modules are installed.

## Features

- Four native Unraid tabs: **Power LED**, **LAN LED**, **Drives LEDs**, and **Advanced Settings**. One **Apply** saves the changes made in all tabs, and an Apply bar lists the tabs with unsaved changes. Each tab has its own restore-defaults control, with help available by clicking a setting name.
- Optional **LED control** setting in **Advanced Settings** that stops controlling the LEDs, with Power on and the LAN and drive LEDs off, and keeps that choice after updates and restarts.
- One front-panel image for the Power LED, LAN LED and Drives LEDs tabs, with a clickable power button, LAN LED and drive bays, a Settings preview that shows the indication of the setting being edited and a Live state view of the running monitor, including the Unraid role of each bay.
- Adjustable colours with preset swatches, optionally a different healthy colour for each drive bay, and brightness sliders shown as percentages in 10% steps or as raw controller values. The default brightness is 70%.
- Optional night mode that lowers or turns off the LEDs during a daily period, with warnings kept at normal brightness by default and a timeline of the night period.
- Power indication and blinking during shutdown; LAN activity with configurable connectivity checks; drive activity pulses, standby breathing and warning indications.
- Adjustable drive-bay mapping and monitoring intervals. SMART checks run separately from activity sampling and do not wake sleeping drives.
- Persistent settings, input validation and atomic saves. Updates preserve settings, except for migration of older default bay mappings, and attempt rollback if the new monitor fails to start.
- Current state of the LED monitor, LAN link and each drive bay in the corresponding tab, an on-demand connectivity check (**Check now**), drive-bay cards with the Unraid role and a 30-second identification flash.
- Direct LED access as a fallback when no bundled LED driver matches the running kernel, for example after an Unraid update that requires a newer plugin version, with an Unraid notification when an update provides the driver.
- Automatic restart of the LED monitor after an unexpected stop, up to three times per hour, after 5, 30 and 120 seconds. If it stops again, it stays stopped and Unraid shows a notification.
- Updates that change the LED driver load the new driver immediately; the LEDs turn off briefly while the driver is replaced. If the loaded driver cannot be unloaded, the new driver takes effect after a reboot.
- Step-by-step installation, update and removal output with the detected system, each compatibility check, the selected driver, the settings action and a summary of the detected hardware.
- Restart monitor and Download diagnostics controls in **Advanced Settings**, for troubleshooting and support requests.
- Bundled dependencies and checksums, so installation needs no separate dependency downloads.

## Installation

1. Uninstall other LED-control plugins and stop any LED-control services. Then reboot.
2. Open **Apps** in Unraid and search for **UGREEN DXP4800 Pro LEDs**.
3. Select **Install**.
4. Open **Settings → LED Settings** to configure the plugin.

### Direct installation

Alternatively, open **Plugins → Install Plugin** and paste:

   ```text
   https://raw.githubusercontent.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/main/UGREEN-DXP4800Pro-LEDs.plg
   ```

After installation, open **Settings → LED Settings**.

The plugin saves settings on the Unraid boot device at:

```text
/boot/config/plugins/UGREEN-DXP4800Pro-LEDs/settings.cfg
```

The plugin appears as **UGREEN DXP4800 Pro LEDs** in Plugins and as **LED Settings** in Settings. The existing repository URL, `.plg` filename and internal directories are retained so earlier installations can update directly.

The plugin is available in **Community Applications** as of October 7, 2026. See [Community Applications maintenance](docs/community-apps.md) for catalogue and metadata details.

<details>
<summary>Manual installation from the terminal</summary>

Copy `UGREEN-DXP4800Pro-LEDs.plg` to `/tmp` on the NAS, then run:

```bash
plugin install /tmp/UGREEN-DXP4800Pro-LEDs.plg
```

Use an absolute path: Unraid's PHP startup can change the working directory.

</details>

## Configuration

Open **Settings → LED Settings**, or visit `/Settings/LED-Settings`, and select a tab. Use the Power, LAN and Drives tabs to set colours, brightness, the network interface and drive activity style. Click a setting name to read its help text.

The **Power LED**, **LAN LED** and **Drives LEDs** tabs share the front-panel preview described above. On screens up to about 1100 pixels wide, the image sits above the controls. On phone-sized screens, a strip of the six LEDs (Power, LAN and drive bays 1–4) replaces the image and stays at the top while the settings scroll; selecting a LED in the strip opens its tab. Colours are selected from preset swatches (white, blue, green, orange, red and purple) or with the colour picker, and brightness with a slider that shows the selected value. Options with two or three choices are shown as buttons. **Advanced Settings** has no front-panel image; it groups the preview default view, the brightness display mode and night mode, connectivity checks, the optional drive-bay mapping and monitoring intervals, followed by **Troubleshooting**. The **Optional drive-bay mapping (advanced users)** and **Troubleshooting** sections start closed each time you visit this tab; the mapping section opens automatically when the mapping needs correction. Use **Show / Hide** to open or close them.

Changes are not saved until **Apply** is selected. Tabs with unsaved changes show an orange dot, and a bar at the bottom of the page lists them with **Apply** and **Discard**. **Apply** saves the changes of all tabs together and restarts the LED monitor once; while the bar is shown, its **Apply** replaces the button of the tab. Without unsaved changes, the **Apply** button of a tab saves the current settings again and restarts the monitor. The result appears in the same bar and closes after a few seconds. If a value is invalid, nothing is saved and the tab that contains it shows a red dot. **Discard** restores the saved values in all tabs. Leaving the page with unsaved changes asks for confirmation. **Restore tab defaults** resets only the selected tab and discards unsaved changes in the other tabs. Without JavaScript, **Apply** saves only the selected tab. The installed version appears on the right of the tab bar and links to its GitHub release notes.

Each LED group defaults to 70% brightness. Percentage mode ranges from 0% (off) to 100% in 10% steps; raw mode accepts values from 0 to 255. Both modes save controller values.

Percentage mode rounds existing values to the nearest ten percent, rounding halfway values upward: for example, a raw value of 180 becomes 70%. Raw mode preserves the exact value. Restoring tab defaults returns brightness to 70%.

### Night mode

**Night mode** in **Advanced Settings → Brightness** is disabled by default. When enabled, LED brightness is limited to **Night brightness** (default 20%) from **Night start** to **Night end** (default 23:00–07:00), in the time zone configured in Unraid. The period may cross midnight. LEDs with a lower configured brightness keep it, and a night brightness of 0% turns the LEDs off.

**Warnings at night** controls the Internet unavailable and drive warning indications. **Normal brightness** (default) keeps their configured brightness, so a warning remains visible at night. **Night brightness** applies the night limit to them as well. The shutdown blink and drive-bay identification are not affected. The other night mode settings are shown only while night mode is enabled, together with a summary that states whether night mode is active and when it next starts or ends, and a 24-hour timeline of the night period in Unraid time. The current state on the Power tab indicates when night mode is active.

### Drive-bay mapping

The default mapping is `1 2 3 4`: ATA ports 1–4 in physical bay order. It stays the same whether one drive or all four are installed. Initially empty bays remain off, and the monitor checks the mapped ports every 15 seconds by default to detect added drives. No manual detection is needed during installation.

Updates replace older automatically generated mappings such as `1 2 0 0` with `1 2 3 4`, so drives added later can be detected. This applies only to settings files last saved before 1.6.0. Manually reordered ATA ports and bays disabled with `0` in LED Settings are preserved. If your setup needs a different mapping, change it in **Advanced Settings**.

The **Optional drive-bay mapping (advanced users)** section in **Advanced Settings** is closed by default, because the standard mapping needs no changes. When opened, it explains how to use `/usr/local/sbin/ugreen-pro-leds detect` to list ATA ports and devices and contains the mapping field. To verify a custom mapping, read existing data from one drive at a time and check which LED responds.

### Network connectivity

The **Network interface** menu in the LAN LED tab lists **Auto** first, followed by the detected bridges, bonds, VLANs and physical ports with their link state. Auto follows the interface of the first IPv4 default route, or of the IPv6 default route on networks without IPv4, and shows it in the menu, for example **Auto (br0)**. With the Unraid default network settings (bridging enabled) this is `br0`; with bridging disabled it is `bond0` or `eth0`. Docker, VM and other virtual interfaces are not listed. A previously saved interface that is no longer present remains selectable and is marked as not detected.

| Mode | What is checked |
| --- | --- |
| HTTPS (default) | Link status and reachability of configured HTTPS endpoints |
| Gateway | Link status and a ping to the IPv4 default gateway, or to the IPv6 gateway when no IPv4 gateway exists |
| None | Link status only |

Checks run at the configured **Check interval** (60 seconds by default). While the Internet is unavailable, they repeat every 15 seconds at most, so the LAN LED returns to its normal colour soon after the connection recovers.

HTTPS checks provide an indication of Internet availability. If a configured endpoint is unavailable, or DNS filtering or a firewall blocks the request, the LAN LED can turn orange even while other sites remain accessible.

LAN blinking follows traffic on the selected interface. Background and local traffic also trigger it, including when the connectivity check fails.

## LED behaviour

The table below describes the default white and orange indications. You can change colours and brightness in Settings. The visible brightness depends on the controller; some controllers may treat any nonzero value as full brightness.

| LED | Indication | Meaning |
| --- | --- | --- |
| Power | Solid white | Power colour set when the monitor starts; may remain on after monitoring stops |
| Power | White blink, 500 ms on / 500 ms off | Unraid shutdown hook running |
| LAN | White, blinking with traffic | Link present and connectivity check passing |
| LAN | Orange, blinking with traffic | Link present but the selected connectivity check is failing |
| LAN | Solid orange | Interface or link unavailable |
| Drive | Off when idle, white pulses during I/O | Active drive |
| Drive | White breathing (default), or Activity style with Standby breathing disabled | SMART reports standby |
| Drive | Slow orange blink | Explicit SMART failure, a drive disabled by Unraid, pending or offline-uncorrectable sectors (with **Sector warnings** enabled) or disappearance of a previously present drive |
| Drive | Off | Initially empty mapped bay |
| Drive | Off | Bay mapping set to `0` (disabled) |
| Drive | Fast blink, 200 ms on / 200 ms off, full brightness | Bay identification running (30 seconds) |

The default drive activity style is **Dark when idle**, with brief white pulses during I/O. **Solid when idle**, with brief off pulses during I/O, is also available.

When the set of sleeping drives changes, the monitor restarts their breathing cycles together. The controller receives consecutive start commands.

The monitor samples disk activity every **0.5 seconds** by default. LED pulses represent the activity collected during that interval. SMART checks use `-n standby,0` to avoid waking sleeping drives, and a failed query alone does not trigger a confirmed disk-failure indication. Each SMART check also reads attributes 197 (pending sectors) and 198 (offline-uncorrectable sectors); a nonzero raw value shows the warning unless **Sector warnings** is disabled in the Drives LEDs tab. A drive that Unraid disables or reports as wrong, with a red status indicator on the Main page, also shows the warning. Emulated and rebuilding drives do not. Removing a drive intentionally can produce the same warning as an unexpected disappearance; select **Apply** in LED Settings to clear it.

With night mode enabled, the indications above use the night brightness during the configured period.

The LEDs report the states described above; they do not detect general system faults or whole-system sleep. Stopping the Unraid array does not mean the NAS is asleep. Use Unraid diagnostics and notifications to investigate problems.

## Diagnostics

Check the monitor and recent log entries:

```bash
/usr/local/sbin/ugreen-pro-leds status
tail -n 60 /var/log/ugreen-pro-leds.log
```

The log is kept in RAM. Once it exceeds 1 MiB, the monitor keeps its last 2,000 lines; the check runs at startup and every hour.

Flash a drive-bay LED for identification (bay 1–4, optional duration of 1–300 seconds), or stop it:

```bash
/usr/local/sbin/ugreen-pro-leds identify 2
/usr/local/sbin/ugreen-pro-leds identify off
```

If the selected network interface does not exist or no default route is available, the log records a warning once and the LAN LED shows Internet unavailable.

Installation and update output lists each step, from the package checksum to the shutdown hook. The compatibility step reports the Unraid version, kernel and model, then each check: model, Unraid version, LED driver, required commands, competing LED plugins, kernel components and the LED controller address. The file step reports whether an existing `i2c-tools` installation is used or the bundled version is installed. After the monitor starts, it reports the LED controller, the LAN LED state and each drive bay. Without a matching LED driver, the output reports direct LED access or, if that fails during system startup, that the monitor was not started. If a step fails, the output names the step, the previous installation is restored and the monitor log path is shown.

**Advanced Settings → Troubleshooting**, closed by default, provides two controls. **Restart monitor** stops and starts the LED monitor with the saved settings. **Download diagnostics** saves a text report with the plugin, Unraid and kernel versions, drive detection, LED driver state, current state, settings and the last 200 log lines. The same report is available from the terminal:

```bash
/usr/local/sbin/ugreen-pro-leds diagnostics
```

The report contains no drive serial numbers or MAC addresses. Review it before posting.

Stop LED monitoring:

```bash
/usr/local/sbin/ugreen-pro-leds stop
```

The stop command releases the LED triggers and turns off the configured drive LEDs. The Power LED remains on, so use `status` to confirm whether the monitor is running. The monitor starts again after a system restart, a plugin update or **Apply**; to keep it off, disable **LED control** in Advanced Settings. The command stops monitoring without shutting down the NAS. Logs are kept in RAM; settings remain on the boot device.

For questions, use the [Unraid forum support topic](https://forums.unraid.net/topic/201027-plugin-ugreen-dxp4800-pro-leds/). To report a problem or suggest a change, open a [GitHub issue](https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/issues). Describe what happened and attach the diagnostics report, or include the Unraid, kernel and plugin versions with the relevant status and log output. Remove private information before posting.

## Removal

Remove the plugin from **Plugins** in Unraid. Saved settings and shared `i2c-tools` are retained. The removal output lists each step: stopping the LED monitor, removing the shutdown hook, releasing the LED controller, unloading the LED driver and removing the package files.

Removal turns off all front-panel LEDs, including Power. The monitor stops first, then the LED controller is unregistered and the kernel turns off every LED it releases; after direct LED access, the plugin turns off the Power LED itself. This is expected behavior. When **LED control** is disabled, removal leaves the LEDs unchanged.

During installation, the plugin adds its own shutdown-hook line to `/boot/config/stop`. Removal deletes that line and leaves other commands intact. If removal is incomplete or the old LED module remains loaded, reboot before installing another LED controller.

## License and acknowledgements

The monitor, WebGUI and packaging adaptations are licensed under the [MIT License](LICENSE). Bundled third-party components retain their own licences, including GPL-2.0-only for the LED kernel module and component-specific GPL/LGPL terms for `i2c-tools`. See [THIRD_PARTY.md](THIRD_PARTY.md) for details.

This project builds on the following work:

- [flybrys/UGREEN-DXP4800GT-LED-Driver](https://github.com/flybrys/UGREEN-DXP4800GT-LED-Driver), commit `32c06cfd4a4d0fa27f5610f678391ed2c57edfd0`: adapted monitor and settings, and the prebuilt LED module.
- [ich777/unraid-ugreenleds-driver](https://github.com/ich777/unraid-ugreenleds-driver), commit `3497eb5367dfdd8ab494eb481e16111216ba9f48`: Intel I801 setup, ATA mapping and packaging references.
- [miskcoo/ugreen_leds_controller](https://github.com/miskcoo/ugreen_leds_controller/tree/c830a2293cf5c67c58e5a98ca339b089b2b13fc3), commit `c830a2293cf5c67c58e5a98ca339b089b2b13fc3`: corresponding GPL-2.0-only module source, included with its hardening patch.
- [UGREEN's LED indicator guide](https://ai.ugreen.com/blogs/knowledge/ugreen-nas-led-indicators-meaning): reference for activity, standby, shutdown and white/orange indications.

The original driver's [DXP4800 Pro report](https://github.com/miskcoo/ugreen_leds_controller/issues/121) concerns Proxmox and is not a test of this Unraid plugin.

<details>
<summary>Build and bundled dependency provenance</summary>

[`vendor/`](vendor/) contains the dependency sources, original licence notices, module patch and `BUILD_INFO` records.

`i2c-tools` 4.3 is redistributed from ich777 with SHA-256 `9730e890d81743f4827715ae38019715fe8252c9bc6d95af4b5f64339238106c`. Its official source archive is included; see the archive's COPYING and LICENSE files for component-specific terms.

[`build/package.py`](build/package.py) regenerates the offline package without changing the host. Rebuilding the kernel module requires Linux x86_64, the exact Unraid kernel source and the tools described in [`build/build-module.sh`](build/build-module.sh).

</details>
