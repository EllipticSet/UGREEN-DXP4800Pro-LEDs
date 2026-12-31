###2.2.2
- Add LED control in Advanced Settings, under Monitoring, enabled by default. Disabling it stops the LED monitor and releases the LED driver: Power stays on in its colour, and the LAN and drive LEDs turn off. The choice is kept after updates and restarts, and the shutdown indication is not shown. Settings can still be changed; except for Power, they take effect when LED control is enabled again.

###2.2.1
- Add Unraid 7.4.2-rc.2 and 7.3.7-rc.2 support with a rebuilt driver for 6.18.71-Unraid.
- Retain support for the previously supported Unraid versions.

###2.2.0
- Control the LEDs without the LED driver when no bundled driver matches the running kernel, for example after an Unraid update. The LED monitor then sends the same commands directly to the LED controller. Colours, brightness, night mode, standby breathing, warnings, Identify and the shutdown indication work as with the driver; drive and LAN activity flashing is simplified. LED Settings and an Unraid notification report this state. The plugin checks every 6 hours whether an update provides the matching driver and sends one notification when it is available; updating to that version restores the driver without a reboot.
- Allow a manual installation on a kernel without a bundled LED driver when direct LED access works. Previously it failed.
- Restart the LED monitor automatically after an unexpected stop, up to three times per hour. The notification is sent only when these restarts do not restore it. Previously the LAN and drive LEDs stayed off until a manual restart.
- Fix Gateway ping when the IPv4 default route uses an IPv6 gateway. Previously the LAN LED reported Internet unavailable.
- Keep the bay number on one line while a drive is being identified, and show the Identifying and night mode Active states without the highlighted background added by Unraid.

###2.1.2
- Remove the tput and expr error lines that the Slackware package tools printed in the Plugins window during installation and update, because the window sets no terminal type. The package banner and PACKAGE DESCRIPTION are still shown.
- Keep a drive bay disabled with 0 in the ATA mapping after plugin updates and system restarts. Previously a mapping such as 1 2 3 0 returned to 1 2 3 4.
- Show the LAN state in the warning colour and hide its problem message when the LED monitor stops. Previously the text kept the colour of the last connected state.
- Clear the unsaved-changes mark when Colour per bay is enabled and disabled again without saving, and after returning to LED Settings from the browser history.
- Update the state texts only when they change, so screen readers no longer repeat them every 2 seconds.

###2.1.1
- Add Unraid 7.4.2-rc.1 support with a rebuilt driver for 6.18.68-Unraid.
- Retain support for Unraid 7.3.2, 7.3.3, 7.3.4, 7.4.0 and 7.4.1.

###2.1.0
- Add Colour per bay in Drives LEDs, disabled by default: when enabled, each drive bay has its own healthy colour for activity, standby and Identify, chosen in its card under Drive bays. The SMART failure colour stays shared.
- Mark settings added by an update as New, together with their tab, the first time LED Settings shows them.
- Return the preview to Live state when the edits that switched it to Settings preview are undone or discarded. Previously Settings preview remained selected after the Apply bar closed.
- Show the outline of the selected LED in the phone-sized LED strip immediately after selecting it on iOS. Previously the outline appeared only after another tap or a scroll.

###2.0.0
- Show one front-panel preview for the Power, LAN and Drives LED tabs. It highlights the LEDs of the active tab and dims the others and stays in view while scrolling on wide screens; Advanced Settings shows no image.
- Select the power button, the LAN LED or a drive bay in the preview to open its tab; selecting a bay also outlines it and marks it in the Drives LEDs tab.
- Add a Live state view to the preview: the LEDs follow the monitor state reported every 2 seconds, including standby breathing, warnings, Identify, night brightness and a stopped monitor. Drive bays show their Unraid role (Parity, Disk 1, pool device). Drive serial numbers are not shown. LED Settings opens with Live state; Live state by default in Advanced Settings selects Settings preview instead, and editing a setting switches to Settings preview.
- Replace the PREVIEW (5s) buttons with automatic previews: editing the Internet unavailable or SMART failure colour, standby breathing, the activity style or pulse, or a night mode setting shows that indication in the preview for 5 seconds. Animations use the monitor timings and pause when the system requests reduced motion.
- Show the preview brightness in proportion to the configured level.
- Redesign the tabs: colour swatches with a colour picker, brightness sliders, and buttons for options with two or three choices. Settings are grouped into sections on every tab.
- Show the current state above the settings: LED monitor, night mode and LED driver on Power LED; link speed, interface, Internet availability and last check on LAN LED.
- Add Check now to the LAN LED tab to run a connectivity check immediately.
- Show one card per drive bay in the Drives LEDs tab with the Unraid role, state, ATA port, drive and Identify button.
- Show a night mode summary with the next start or end and a 24-hour timeline. HTTPS endpoints and the check interval are shown only for the connectivity methods that use them.
- Save the changes of all tabs with one Apply. Tabs with unsaved changes are marked, an Apply bar offers Apply and Discard in place of the tab button and then shows the result, and leaving the page with unsaved changes asks for confirmation.
- Show a compact strip of the six LEDs instead of the front-panel image on phone-sized screens. It stays at the top while scrolling, follows the preview or live state and opens the tab of a selected LED. The Apply bar and the strip use the colours of the active Unraid theme, and the preview controls keep their look in the Azure and Gray themes.

###1.7.0
- Show the SMART failure colour for a drive that Unraid disables or reports as wrong (red status indicator).
- Add Sector warnings in Drives LEDs, enabled by default: pending or offline-uncorrectable sectors (SMART attributes 197 and 198) show the SMART failure colour. The check uses the existing non-waking SMART query.
- Repeat the connectivity check every 15 seconds at most while the Internet is unavailable, so the LAN LED returns to its normal colour sooner after the connection recovers.
- Support IPv6-only networks: Auto uses the IPv6 default route when no IPv4 default route exists, and Gateway ping uses the IPv6 gateway.
- Detect the default-route interface and gateway from the dev and via fields of the route. Previously a default route without a gateway or with a nexthop ID could select a wrong word as the interface or gateway.
- Send an Unraid notification when the LED monitor stops unexpectedly after startup, with a link to LED Settings. Previously the LAN and drive LEDs turned off without notice.
- Load an updated LED driver during a plugin update instead of after the next reboot.
- Turn LEDs off without first switching them to solid on, which could show a brief flash.
- Keep the monitor log in RAM below 1 MiB by retaining its last 2,000 lines.
- Wait between monitor cycles without starting processes, reducing background CPU wake-ups, and stop the monitor faster.

###1.6.6
- Add Unraid 7.4.1 support with a rebuilt driver for 6.18.64-Unraid.
- Retain support for Unraid 7.3.2, 7.3.3, 7.3.4 and 7.4.0.

###1.6.5
- Keep the plugin installed when the NAS starts with a kernel that has no bundled LED driver, for example after an Unraid update. LED control stays off, an Unraid notification links to the Plugins page and LED Settings shows a warning on every tab; the plugin can then be updated from the Plugins page and LED control resumes without a reboot. Settings can still be saved, while Identify and Restart monitor are unavailable. Previously the installation failed at startup and Unraid moved the plugin to Plugin File Install Errors, so the update was not offered.
- A manual installation on a kernel without a bundled LED driver still fails, with the error shown on the Plugins page.

###1.6.4
- Wait for the I2C device nodes after loading the SMBus drivers, retry the LED controller detection up to five times before installation fails, and report the reply of each Intel SMBus adapter in the error. Previously a single failed SMBus read stopped the installation with LED MCU not found on Intel SMBus I801.

###1.6.3
- Add Unraid 7.4.0 support with a rebuilt driver for 6.18.60-Unraid.
- Retain support for Unraid 7.3.2, 7.3.3 and 7.3.4.

###1.6.2
- Accept Unraid prereleases (alpha, beta and release candidates) in the compatibility check. A prerelease counts as earlier than its release, so prereleases of 7.3.2 remain unsupported, and the running kernel must still match a bundled LED driver. Previously installation failed with Cannot determine Unraid version.
- Show installation errors on the Plugins page instead of only the generic failure message.

###1.6.1
- Apply the drive LED brightness to activity pulses in the Dark when idle style, including the night mode brightness. Previously these pulses used full brightness.

###1.6.0
- Add night mode in Advanced Settings: between a start and an end time, the LEDs use a lower brightness or turn off. Internet unavailable and drive warnings keep their normal brightness by default.
- Add a Troubleshooting section to Advanced Settings, closed by default, with Restart monitor and Download diagnostics. The diagnostics report is also available with the diagnostics command.
- Show the drive-bay mapping as an optional section for advanced users, closed by default.
- Report the detected Unraid version, kernel and model and the result of each compatibility check during installation, and whether i2c-tools is already present or installed.
- Report each removal step.

###1.5.2
- Show the standard package banner and description during installation and updates, followed by a short summary with the installed version and the location of LED Settings.
- Show a short summary after removal.

###1.5.1
- Point the Support link in Plugins and Apps to the Unraid forum support topic.

###1.5.0
- Select the LAN LED network interface from a menu: Auto, which shows the interface currently selected through the default route, followed by the detected bridges, bonds, VLANs and physical ports with their link state.
- Show the current state of the LED monitor, LAN LED and each drive bay, including its mapped ATA port, in the corresponding tab, refreshed every five seconds.
- Add an Identify button for each drive bay that flashes its LED for 30 seconds to locate the drive.
- Remove the redundant introduction from Advanced Settings; its category headings describe the content.
- Send an Unraid notification when no bundled LED driver matches the running kernel.
- Log a warning when the selected network interface or the default route is missing.
- Report each installation and update step, the previous and new versions, the selected driver, the settings action and a hardware summary; name the failed step during rollback.

###1.4.3
- Add Unraid 7.3.4 support with a rebuilt driver for 6.18.58-Unraid.
- Retain support for Unraid 7.3.2 and 7.3.3.

###1.4.2
- Prevent a woken drive from briefly showing standby breathing after a SMART check.
- Turn off the LAN LED when the LED monitor stops or the plugin is removed.
- Use the configured network interface in the detect command.
- Reduce the plugin download size.
- Load theme icons with content-based cache keys to prevent stale icons after updates.
- Explain in the settings help that Apply clears a drive-removal warning.

###1.4.1
- Rename TEST (5s) / STOP TEST to PREVIEW (5s) / STOP PREVIEW.
- Add an option to enable or disable standby breathing (enabled by default). When disabled, the LEDs of spun-down drives follow the Activity style setting.

###1.4.0
- Add LED colour previews to the NAS front-panel image.
- Add five-second Test / Stop test buttons for internet-unavailable and SMART-failure colour previews.
- Rework settings tooltips with concise contextual help and limit clicks to label text.
- Reject black and transparent colour values.
- Refresh the front-panel image using a content-based cache key.

###1.3.1
- Add Unraid 7.3.3 support with a rebuilt driver for 6.18.54-Unraid.
- Select the matching bundled module automatically while retaining 6.18.38-Unraid support.
- Reject missing or incompatible modules before changing the installation.
- Fix LED registration in the rebuilt driver.

###1.3.0
- Select the matching LED driver automatically for Unraid kernels 6.18.38 and 6.18.54.
- Retain Unraid 7.3.2 support while adding Unraid 7.3.3 support.
- Reject missing or incompatible modules before changing the installation.

###1.2.4
- Fix updates failing because the installer selected an outdated package filename.
- Select the installed package version automatically during removal.

###1.2.3
- Keep the optional drive-bay mapping guide collapsed on every visit to Advanced Settings.
- Link the tab-bar version to its GitHub release notes.

###1.2.2
- Fix the Advanced Settings link to the drive-bay mapping guide.

###1.2.1
- Load CSS and JavaScript using content-based cache keys to prevent stale styles and scripts after updates.
- Restore native help colours, label hover behaviour and centred action buttons when older assets are cached.

###1.2.0
- Put tab descriptions below the NAS image and add click-to-open help to every setting.
- Replace save/error notices with dismissible, theme-aware feedback.
- Add percentage brightness in 10% steps, defaulting to 70%, with a raw-value display option and 0% off.
- Group Advanced Settings by category and centre controls and action buttons.
- Move connectivity checks and their interval to Advanced Settings.
- Animate the mapping guide with a fixed Show guide / Hide guide button.
- Restart standby breathing together when the set of sleeping drives changes.
- Remove the correct installed package during uninstallation.

###1.1.5
- Use /LED-Settings with the name LED Settings and show the installed version inside the tab bar.
- Enable the standard ATA mapping 1 2 3 4; empty bays remain off and added drives are detected automatically.
- Migrate previous occupancy-based defaults while retaining manually reordered ports.
- Move ATA mapping and the optional diagnostic guide to Advanced Settings and remove its NAS image.
- Remove mandatory first-time detection and installation mapping verbosity.

###1.1.0
- Replace the Settings and Plugins icons with LED indicators and adjustment sliders, with coordinated variants for all four Unraid themes.
- Rename the Unraid Settings entry to "LED Settings"; keep the plugin name "UGREEN DXP4800 Pro LEDs".

###1.0.3
- Remove unused upstream packaging and tools; retain dependency sources, licences and provenance.
- Check settings recovery and monitor restart failures explicitly.

###1.0.2
- Follow the active Unraid theme for plugin and Settings icons, including live Theme Switch changes.

###1.0.1
- Fix the plugin manager icon path and replace the remaining lightbulb page tag.
- Reinstall packaged files and reject stale WebGUI assets before reporting success.

###1.0.0
- Initial release: control the Power, LAN and four drive-bay LEDs of the UGREEN DXP4800 Pro through the Intel SMBus I801 controller.
- Configure colours, brightness, disk activity, standby, SMART failure and connectivity indications in native Power, LAN, Drives and Advanced Settings tabs under Settings > LED Settings.
- Blink the Power LED during shutdown.
- Preserve settings during updates and roll back failed installations.
- Provide plugin and Settings icons for all four Unraid themes.
- Highlight Settings > LED Settings after installation.
