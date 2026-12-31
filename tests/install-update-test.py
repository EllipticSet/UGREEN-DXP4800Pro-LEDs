from pathlib import Path
import tempfile,subprocess,os,pty
project=Path(__file__).resolve().parent.parent
import sys
sys.path.insert(0, str(project/'build'))
from package_manifest import VERSION, PKG
bash=os.environ.get('BASH_TEST','bash')
with tempfile.TemporaryDirectory() as t:
 base=Path(t); machine=base/'machine'; bundle=base/'bundle';bundle.mkdir()
 for p in ['tmp','boot/config/plugins/UGREEN-DXP4800Pro-LEDs','usr/local/sbin','usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs','var/log/packages','usr/local/lib/ugreen-pro-leds','usr/local/share/ugreen-pro-leds']:(machine/p).mkdir(parents=True,exist_ok=True)
 (bundle/'preflight.sh').write_text('#!/bin/bash\nexit 0\n');(bundle/'preflight.sh').chmod(0o755)
 for kernel in ['6.18.38-Unraid', '6.18.54-Unraid', '6.18.58-Unraid', '6.18.60-Unraid', '6.18.64-Unraid', '6.18.68-Unraid', '6.18.71-Unraid']:
  payload=bundle/'payload/usr/local/lib/ugreen-pro-leds'/kernel;payload.mkdir(parents=True);(payload/'led-ugreen.ko').touch()
 (bundle/f'{PKG}.txz').touch()
 version_file=bundle/'payload/usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs/version.txt'
 version_file.parent.mkdir(parents=True,exist_ok=True)
 version_file.write_text(VERSION+'\n')
 web='usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs'
 for asset in ['LED-Settings.page','NASFrontLEDsIcons.page','icon-themes.css','icons/icon-azure.png','icons/icon-black.png','icons/icon-gray.png','icons/icon-white.png']:
  source=bundle/'payload'/web/asset;source.parent.mkdir(parents=True,exist_ok=True);source.write_text('new icon page fixture')
 (bundle/'settings.example.cfg').write_text('DISK_ATA_PORTS=(1 2 3 4)\n')
 monitor=machine/'usr/local/sbin/ugreen-pro-leds';config=machine/'boot/config/plugins/UGREEN-DXP4800Pro-LEDs/settings.cfg'
 config.write_text('CUSTOM=preserved\n')
 stop=machine/'boot/config/stop';stop.write_text('#!/bin/bash\necho unrelated-hook\n')
 script=(project/'src/install.sh').read_text()
 # Replace path literals in the test copy only.
 for path in ['/usr/local/','/boot/','/var/log/','/tmp/ugreen-pro-transaction.','/sys/','/run/']:script=script.replace(path,str(machine)+path)
 script=script.replace('$root/payload'+str(machine)+'/usr/local/', '$root/payload/usr/local/')
 script=script.replace('[[ ! -e /$path ]]', f'[[ ! -e "{machine}/$path" ]]')
 script=script.replace('-C / ',f'-C "{machine}" ').replace('-C /\n',f'-C "{machine}"\n')
 script=script.replace('"/$web/$asset"', '"'+str(machine)+'/$web/$asset"')
 installer=base/'install';installer.write_text(script)
 old='#!/bin/bash\nexit 0\n'
 notify=machine/'usr/local/emhttp/webGui/scripts/notify';notify.parent.mkdir(parents=True)
 notify.write_text(f'#!/bin/bash\nprintf "%s|" "$@" >> "{base}/notified"\n');notify.chmod(0o755)
 def run(fail=False, stale=False, occupied="1 2", kernel="6.18.38-Unraid", module_kernel=None, preflight=0, emhttpd=True):
  monitor.write_text(old);monitor.chmod(0o755)
  (bundle/'preflight.sh').write_text(f'#!/bin/bash\nexit {preflight}\n')
  update_web='' if stale else f"cp -R '{bundle}/payload/{web}/.' '{machine}/{web}/';"
  mocks=f'''uname() {{ echo '{kernel}'; }}
modinfo() {{ [[ $3 == '{bundle}/payload/usr/local/lib/ugreen-pro-leds/{kernel}/led-ugreen.ko' ]] || return 1; echo '{module_kernel or kernel} SMP'; }}
i2cget() {{ return 0; }}
i2cset() {{ return 0; }}
php() {{ if [[ $(cat "$2") == CUSTOM* ]]; then echo 'DISK_ATA_PORTS=(4 3 2 1)'; else cat "$2"; fi; }}
upgradepkg() {{ [[ $3 == '{bundle}/{PKG}.txz' && -f $3 ]] || return 4; [[ ! -t 0 ]] || return 6; bash -c 'width=$(tput cols) && expr "$width" - 8' >/dev/null || return 7; {update_web} printf '%s\\n' '#!/bin/bash' 'device_on_ata_port() {{ [[ " {occupied} " == *" $1 "* ]] || return 1; printf "sd%s\\n" "$1"; }}' '[[ ${{BASH_SOURCE[0]}} != $0 ]] || {{ [[ $1 != start ]] || exit {1 if fail else 0}; }}' > '{monitor}'; chmod +x '{monitor}'; }}
removepkg() {{ return 0; }}
rmmod() {{ [[ $1 == led_ugreen && ! -e '{base}/rmmod-fails' ]] || return 1; rm -rf '{machine}/sys/module/led_ugreen'; }}
pgrep() {{ [[ $* == '-x emhttpd' ]] && return {0 if emhttpd else 1}; return 1; }}
export -f uname modinfo i2cget i2cset php upgradepkg removepkg rmmod pgrep
'''
  # The Plugins window runs the installer with a terminal on stdin and no TERM.
  # The upgradepkg mock reads the width in a child process, as installpkg does.
  primary,terminal=pty.openpty()
  try:return subprocess.run([bash,'-c',mocks+f'"{bash}" "{installer}" "{bundle}"'],stdin=terminal,capture_output=True,text=True,env={k:v for k,v in os.environ.items() if k!='TERM'})
  finally:os.close(primary);os.close(terminal)
 r=run();assert r.returncode==0,r.stderr+r.stdout
 assert config.read_text()=='CUSTOM=preserved\n'
 assert f'Installing UGREEN DXP4800 Pro LEDs {VERSION}' in r.stdout, r.stdout
 for text in ['[2/8] Checking compatibility','i2c-tools: using existing i2cget','[6/8] Preparing settings','Settings preserved: ','[8/8] Configuring shutdown hook','Shutdown hook added']:
  assert text in r.stdout,(text,r.stdout)
 assert ' UGREEN DXP4800 Pro LEDs is installed.' in r.stdout and ' Settings: LED Settings in the Settings menu' in r.stdout and '>' not in r.stdout and f' Version: {VERSION}\n' in r.stdout,r.stdout
 (machine/'usr/local/emhttp/plugins/UGREEN-DXP4800Pro-LEDs/version.txt').write_text('1.4.3\n')
 r=run();assert r.returncode==0 and f'Updating UGREEN DXP4800 Pro LEDs from 1.4.3 to {VERSION}' in r.stdout,r.stdout
 assert f' Version: {VERSION} (previous: 1.4.3)' in r.stdout,r.stdout
 assert 'Shutdown hook already present' in r.stdout
 assert stop.read_text().count('# UGREEN-DXP4800Pro-LEDs')==1, repr(stop.read_text())+r.stdout+r.stderr
 prior_stop=stop.read_text()
 for kernel in ['6.18.54-Unraid','6.18.58-Unraid','6.18.60-Unraid','6.18.64-Unraid','6.18.68-Unraid','6.18.71-Unraid']:
  r=run(kernel=kernel);assert r.returncode==0,r.stderr+r.stdout
 assert config.read_text()=='CUSTOM=preserved\n' and stop.read_text()==prior_stop
 for kernel,module_kernel in [('6.18.55-Unraid',None),('6.18.59-Unraid',None),('6.18.61-Unraid',None),('6.18.65-Unraid',None),('6.18.67-Unraid',None),('6.18.69-Unraid',None),('6.18.70-Unraid',None),('6.18.72-Unraid',None),('6.18.71-Unraid','6.18.68-Unraid'),('6.18.68-Unraid','6.18.64-Unraid'),('6.18.64-Unraid','6.18.60-Unraid'),('6.18.60-Unraid','6.18.58-Unraid'),('6.18.58-Unraid','6.18.54-Unraid'),('6.18.54-Unraid','6.18.38-Unraid')]:
  r=run(kernel=kernel,module_kernel=module_kernel);assert r.returncode!=0
  assert monitor.read_text()==old
  assert config.read_text()=='CUSTOM=preserved\n' and stop.read_text()==prior_stop
 r=run(fail=True);assert r.returncode!=0,r.stdout+r.stderr
 assert monitor.read_text()==old
 assert 'Step 7/8 (Starting LED monitor) failed' in r.stderr and 'Previous installation' in r.stderr and 'Monitor log:' in r.stderr, r.stderr
 assert config.read_text()=='CUSTOM=preserved\n' and stop.read_text()==prior_stop
 page=machine/web/'LED-Settings.page';page.write_text('old lightbulb page')
 r=run(stale=True);assert r.returncode!=0,r.stdout+r.stderr
 assert 'Installed WebGUI file is missing or outdated' in r.stderr
 assert 'is installed.' not in r.stdout
 assert page.read_text()=='old lightbulb page' and config.read_text()=='CUSTOM=preserved\n'
 for occupied in ['1 2','1 2 3 4','2 4','']:
  config.unlink()
  r=run(occupied=occupied);assert r.returncode==0,r.stderr+r.stdout
  assert config.read_text()=='DISK_ATA_PORTS=(1 2 3 4)\n',config.read_text()
  assert 'Default settings created: ' in r.stdout
  assert 'DRIVE-BAY MAPPING:' not in r.stdout
 config.write_text('DISK_ATA_PORTS=(1 2 0 0)\n')
 r=run(fail=True);assert r.returncode!=0
 assert config.read_text()=='DISK_ATA_PORTS=(1 2 0 0)\n'
 for before,after in [('1 2 0 0','1 2 3 4'),('4 3 2 1','4 3 2 1')]:
  config.write_text(f'DISK_ATA_PORTS=({before})\n')
  r=run();assert r.returncode==0,r.stderr+r.stdout
  assert config.read_text()==f'DISK_ATA_PORTS=({after})\n'
  assert ('ATA mapping migrated from 1 2 0 0 to 1 2 3 4.' in r.stdout)==(before=='1 2 0 0'),r.stdout
 # A bay disabled in LED Settings stays disabled after updates and restarts.
 for disabled in ['1 2 3 0','0 0 0 0']:
  config.write_text(f'NIGHT_MODE=0\nDISK_ATA_PORTS=({disabled})\n')
  r=run();assert r.returncode==0,r.stderr+r.stdout
  assert config.read_text()==f'NIGHT_MODE=0\nDISK_ATA_PORTS=({disabled})\n',config.read_text()
  assert 'ATA mapping migrated' not in r.stdout,r.stdout
 # No driver for the running kernel: the monitor starts with direct LED access and
 # the administrator is notified. A manual installation fails when that fails too.
 config.write_text('CUSTOM=preserved\n');prior_stop=stop.read_text()
 r=run(fail=True,kernel='6.18.61-Unraid',preflight=3);assert r.returncode!=0,r.stdout+r.stderr
 assert monitor.read_text()==old and 'Step 7/8 (Starting LED monitor) failed' in r.stderr and not (base/'notified').exists(),r.stderr
 for emhttpd in [True,False]:
  r=run(kernel='6.18.61-Unraid',preflight=3,emhttpd=emhttpd);assert r.returncode==0,r.stdout+r.stderr
  for text in ['Installing with direct LED access until a plugin update provides this driver.',' UGREEN DXP4800 Pro LEDs is installed with direct LED access.',
               'LED driver missing for kernel 6.18.61-Unraid: update the plugin on the Plugins page when a version supports it.']:
   assert text in r.stdout,(text,r.stdout)
  assert 'LED monitor not started' not in r.stdout and 'without LED control' not in r.stdout,r.stdout
  notified=(base/'notified').read_text();(base/'notified').unlink()
  assert '-s|LED driver missing for kernel 6.18.61-Unraid|' in notified and 'use direct access' in notified and '-i|normal|-l|/Plugins|' in notified,notified
 # Other compatibility failures stop the installation, also during system startup.
 r=run(kernel='6.18.61-Unraid',preflight=1,emhttpd=False);assert r.returncode==1 and monitor.read_text()==old
 # During system startup the plugin installs without LED control and notifies
 # when direct LED access fails.
 monitor.write_text(old)
 r=run(fail=True,kernel='6.18.61-Unraid',preflight=3,emhttpd=False);assert r.returncode==0,r.stdout+r.stderr
 for text in ['[4/8] Installing files','LED monitor not started: no LED driver for kernel 6.18.61-Unraid and direct LED access failed.',
              ' UGREEN DXP4800 Pro LEDs is installed without LED control.','LED driver missing for kernel 6.18.61-Unraid: update the plugin on the Plugins page when a version supports it.']:
  assert text in r.stdout,(text,r.stdout)
 assert 'LED controller:' not in r.stdout and ' UGREEN DXP4800 Pro LEDs is installed.' not in r.stdout
 notified=(base/'notified').read_text()
 assert '-s|LED driver missing for kernel 6.18.61-Unraid|' in notified and '-i|alert|-l|/Plugins|' in notified,notified
 assert monitor.read_text()!=old and config.read_text()=='CUSTOM=preserved\n' and stop.read_text()==prior_stop
 # LED control turned off stays off; a failure to set the LEDs does not undo the update.
 (base/'notified').unlink();config.write_text('NIGHT_MODE=0\nLED_CONTROL=0\n')
 for fail in [False,True]:
  r=run(fail=fail,kernel='6.18.61-Unraid',preflight=3);assert r.returncode==0,r.stdout+r.stderr
  assert 'LED control is off: enable it in LED Settings' in r.stdout and 'with direct LED access.' not in r.stdout,r.stdout
  assert ('The LEDs could not be set' in r.stdout)==fail and not (base/'notified').exists()
  assert config.read_text()=='NIGHT_MODE=0\nLED_CONTROL=0\n'
 config.write_text('CUSTOM=preserved\n')
 # A loaded driver that differs from the bundled one is unloaded so the new one starts now.
 module=machine/'sys/module/led_ugreen'; owned=machine/'run/ugreen-pro-leds.owned-bus'; recorded=machine/'run/ugreen-pro-leds.driver'
 client=machine/'sys/bus/i2c/devices/0-003a'; delete=machine/'sys/bus/i2c/devices/i2c-0/delete_device'
 delete.parent.mkdir(parents=True)
 import hashlib
 bundled=hashlib.sha256((bundle/'payload/usr/local/lib/ugreen-pro-leds/6.18.64-Unraid/led-ugreen.ko').read_bytes()).hexdigest()
 def loaded(sum_):
  module.mkdir(parents=True,exist_ok=True);client.mkdir(parents=True,exist_ok=True);owned.parent.mkdir(exist_ok=True);owned.write_text('i2c-0\n');delete.write_text('')
  if sum_ is None: recorded.unlink(missing_ok=True)
  else: recorded.write_text(sum_+'\n')
 loaded('0'*64)
 r=run(kernel='6.18.64-Unraid');assert r.returncode==0,r.stdout+r.stderr
 assert 'LED driver: updated; the new driver loads when the LED monitor starts.' in r.stdout,r.stdout
 assert not module.exists() and not owned.exists() and not recorded.exists() and delete.read_text()=='0x3a\n'
 loaded(bundled)
 r=run(kernel='6.18.64-Unraid');assert r.returncode==0 and 'LED driver: loaded driver is current.' in r.stdout,r.stdout
 assert module.exists() and owned.exists() and delete.read_text()==''
 # Without a recorded checksum, the installed module file stands for the loaded driver.
 installed=machine/'usr/local/lib/ugreen-pro-leds/6.18.64-Unraid/led-ugreen.ko';installed.parent.mkdir(parents=True,exist_ok=True);installed.write_bytes(b'')
 loaded(None)
 r=run(kernel='6.18.64-Unraid');assert r.returncode==0 and 'LED driver: loaded driver is current.' in r.stdout,r.stdout
 installed.write_bytes(b'older driver')
 (base/'rmmod-fails').touch()
 r=run(kernel='6.18.64-Unraid');assert r.returncode==0 and 'LED driver: the updated driver takes effect after a reboot.' in r.stdout,r.stdout
 assert module.exists()
 (base/'rmmod-fails').unlink();module.rmdir();owned.unlink(missing_ok=True)
 print('Four-bay defaults, migration, custom mapping preservation, rollback, installation without a kernel driver and step-by-step output passed.')
