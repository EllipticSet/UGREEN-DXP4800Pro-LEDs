# Unraid beta laboratory

This branch belongs exclusively to `beta-testing`. Do not merge it into `main`,
publish its package as a release, or add it to Community Applications.

The laboratory runs the **unchanged production plugin** in a disposable Unraid
test VM against an emulated LED MCU. The builder combines the committed production
`UGREEN-DXP4800Pro-LEDs.plg` with the `ugreen-mcu-sim` kernel module into a
separate VM-only package, `dist/lab-mcu/UGREEN-DXP4800Pro-LEDs.plg`. The normal
build and the committed public plugin remain unchanged.

## Branch contents

The root README is the official laboratory guide. `lab/README.md` redirects here.
`lab/mcu-sim/` contains the emulated MCU, its packaging and its tests.
`src/`, `build/`, `vendor/` and `tests/` retain the production baseline required
for compatibility checks. `docs/production-readme.md` preserves the stable package
input; public plugin documentation is maintained on [main](https://github.com/EllipticSet/UGREEN-DXP4800Pro-LEDs/tree/main).
The release-publishing workflow is excluded from this branch.

The **Beta laboratory** GitHub Actions workflow runs the laboratory tests, checks
the committed simulator modules against their source and builds the package on
every push to `beta-testing`. These CI builds use a fictional fixture UUID and
cannot be installed in the real laboratory VM.

## Emulated LED MCU

The kernel module `ugreen-mcu-sim` registers an SMBus adapter named like the NAS
controller (`SMBus I801 adapter (UGREEN MCU simulator)`) with an emulated LED MCU at `0x3a`. It answers the chip ID `0xc5b2`,
validates the 12-byte legacy frames and their checksums, reports the last command
status at `0x80` and each LED state at `0x81 + id`, and ACKs but does not execute
the SMBus block framing, like the DXP4800 Pro MCU. The production installer,
`led-ugreen.ko`, `/sys/class/leds` and the monitor therefore run exactly as on the
NAS. Only the MCU is emulated; the Intel I801 hardware and physical LED timing are
not validated.

The **Utilities → NAS Front (LAB)** page is the virtual front panel. It replays
the commands received by the MCU (on/off, brightness, colour, blink and breath)
with their real timing, so 80 ms activity pulses, synchronized standby breathing,
the identification flash and the shutdown blink appear as on the physical NAS.
The six LEDs and their halo are drawn on canvases behind and above the front
image, so Unraid themes, including the black theme, cannot recolour them. Beside
the image, a table shows the last MCU state of each LED and a log lists the most
recent MCU commands; LAN traffic blinks are hidden from the log unless
**Include LAN traffic blinks** is selected. The page also lists each bay and offers the inputs QEMU cannot produce: a forced
**Standby** (ends at the next read or write, like a drive spinning up), a forced
**SMART failed** state, and five seconds of read-only I/O. These inputs are served
by a `smartctl` shim that answers only the monitor's `-n standby,0 -H -A -j` query
for a forced drive; every other call reaches the real binary. The same inputs are
available from the VM terminal:

```bash
ugreen-mcu-lab smart sdc standby   # normal | standby | failed
ugreen-mcu-lab io sdb 5
ugreen-mcu-lab status
```

<a href="docs/screenshots/NAS-Front-LAB.jpg"><img src="docs/screenshots/NAS-Front-LAB.jpg" alt="NAS Front (LAB) page with the emulated LED MCU state, drive bays and command log" width="600"></a>

### VM configuration

Back up the current definition first, for example with
`virsh dumpxml Unraid-Beta-Lab > /boot/config/Unraid-Beta-Lab.xml` on the host.
Restoring that XML is the complete rollback. Edit in the **XML view** only: the
Unraid form editor regenerates the XML and drops the `sysinfo` block.

1. Use a Q35 machine and keep the default SATA controller.
2. Report the NAS model through SMBIOS. Add `<smbios mode='sysinfo'/>` inside
   `<os>` and this block after `</os>`:

   ```xml
   <sysinfo type='smbios'>
     <system>
       <entry name='product'>DXP4800 Pro</entry>
     </system>
   </sysinfo>
   ```

   Only the product name changes; the vendor stays `QEMU` and the CPU keeps the
   hypervisor flag, which the simulator requires.
3. Provide four SATA disks on controller 0, units 0–3, so ATA ports 1–4 match
   the default bay mapping `1 2 3 4`. Small raw images are sufficient. Never pass
   NAS disks or other NAS hardware through to this VM.

### Kernel and Unraid version

The combined plugin installs only on a kernel for which both modules exist:

| Module | Kernels in this branch | Location |
| --- | --- | --- |
| Emulated MCU `ugreen-mcu-sim.ko` | `6.18.38-Unraid`, `6.18.54-Unraid`, `6.18.58-Unraid`, `6.18.60-Unraid`, `6.18.64-Unraid`, `6.18.68-Unraid`, `6.18.71-Unraid` | `lab/mcu-sim/modules/` |
| Production LED driver `led-ugreen.ko` | `6.18.54-Unraid`, `6.18.58-Unraid`, `6.18.60-Unraid`, `6.18.64-Unraid`, `6.18.68-Unraid`, `6.18.71-Unraid` | `vendor/modules/` (inside the production `.plg`) |

From production 1.6.2, the compatibility check accepts Unraid prereleases
(`-alpha`, `-beta` and `-rc` suffixes, for example `7.4.0-rc.2`). A prerelease
counts as earlier than its release, so prereleases of 7.3.2 are rejected. The
running kernel must still match a bundled LED driver exactly. On a prerelease
with a new kernel, installation therefore stops with
`No packaged LED module for kernel KERNEL` until a production release candidate
that bundles `led-ugreen.ko` for that kernel is passed with `--plugin`.

At system startup after an Unraid upgrade to a kernel without a simulator
module, the LAB step skips the emulated MCU instead of failing, and the
production step then installs without LED control (production 1.6.5 or later).
The plugin therefore stays in the list of installed plugins, as on the NAS,
instead of moving to Plugin File Install Errors. A manual installation on such a
kernel still fails.

### Build and install

For a kernel without a committed simulator module, run the **Beta laboratory**
workflow manually with the `kernel` input set to the release that `uname -r`
prints in the VM, or build locally on Linux:

```bash
bash lab/mcu-sim/build-module.sh linux-KERNEL.tar.xz KERNEL
```

Place the module in `lab/mcu-sim/modules/KERNEL/`, then build the package with
the test VM UUID (the libvirt `<uuid>`), which is stored only as a SHA-256 value:

```bash
python3 lab/mcu-sim/test.py
python3 lab/mcu-sim/build.py --vm-uuid YOUR_TEST_VM_UUID
```

The result, `dist/lab-mcu/UGREEN-DXP4800Pro-LEDs.plg`, is a single LAB plugin
that contains the unchanged committed production plugin and the emulated MCU.
It keeps the production name and settings, reports the production version with
a `-lab` suffix and has no update URL, so it never replaces itself with the
production-only plugin. Its first installation step loads the simulator; the
production installation step follows unchanged, at installation and at every
boot. Removal runs the production removal first, then removes the simulator. To
test a release candidate before it reaches `main`, pass its `.plg` (with the
`.sha256` beside it) with `--plugin path/to/UGREEN-DXP4800Pro-LEDs.plg`.

In the VM, remove the regular plugin and any separate
`UGREEN-DXP4800Pro-LAB-MCU` plugin first (settings are retained), then
install the combined plugin. The package refuses to install without a hypervisor
or on a VM with another UUID, and the module refuses to load outside a virtual
machine. Removal also restores `smartctl`.

Installation output, including errors from the VM guard, the simulator module
and the production preflight, is shown on the Plugins page. Common messages:

| Message | Cause | Action |
| --- | --- | --- |
| `LAB ONLY: no hypervisor detected; refusing to run on physical hardware.` | Package started outside a VM | Install only in the test VM |
| `LAB ONLY: this package is restricted to the configured test VM.` | VM UUID differs from `--vm-uuid` | Rebuild with the libvirt `<uuid>` of this VM |
| `No simulator module for kernel KERNEL.` | No `ugreen-mcu-sim.ko` for the running kernel | Build the module and rebuild the package |
| `No simulator module for kernel KERNEL: the emulated MCU is not loaded.` | Startup on a kernel without `ugreen-mcu-sim.ko`; the plugin stays installed without LED control | Build the module and rebuild the package |
| `No packaged LED module for kernel KERNEL.` | The production plugin bundles no LED driver for the running kernel | Use a supported kernel or pass a release candidate with `--plugin` |
| `Cannot determine Unraid version.` | Production plugin earlier than 1.6.2 on a prerelease | Combine a production plugin 1.6.2 or later |
| `An I2C device already exists at 0x3a (...); reboot the VM first.` | Address already in use after a previous installation | Reboot the VM and install again |
| `Remove the separate UGREEN-DXP4800Pro-LAB-MCU plugin before installing this combined LAB plugin.` | Earlier separate MCU plugin still installed | Remove it through Plugins first |

Verified on the `6.18.58-Unraid` kernel in QEMU Q35: production preflight
checks, monitor start and MCU binding, activity pulses from real disk reads, LAN
blinking from real traffic, forced standby breathing and SMART failure,
identification, monitor stop, shutdown blink, uninstall, reinstall and refusal
without a hypervisor. That minimal test system had no udev, so `led-class` was
loaded by hand before the monitor's `insmod led-ugreen.ko`; on a real Unraid VM,
check `lsmod | grep led_class` before the first start and record the result.

## Validation record for each Unraid prerelease

Record the source commit, Unraid version, kernel, workflow run, and each result:

1. Install, MCU binding and monitor status; installation output on the Plugins
   page.
2. Apply all four tabs, invalid input, brightness zero and restore tab defaults.
3. Five-second LAN/SMART previews and Stop preview.
4. Activity from disk reads, forced standby with breathing on/off, forced SMART
   failure and identification, checked on the NAS Front (LAB) page.
5. LAN blinking from real traffic and the selected connectivity method.
6. Unraid array stop/start, VM reboot, saved settings, uninstall and reinstall.

Label results **simulated**. Success in the laboratory does not establish physical
LED compatibility. The Intel I801 controller, the physical MCU and physical LED
timing require separate validation on the NAS.
Never claim hardware support solely from this laboratory. Promote only reviewed
production fixes to `main`; exclude `lab/` and the laboratory workflow/artifacts.
