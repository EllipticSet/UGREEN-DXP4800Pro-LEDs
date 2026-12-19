#!/bin/bash
set -euo pipefail
# Prepare a built Unraid kernel tree for compiling external modules.
# A full ich777 archive already contains the built tree. An archive that holds
# only the Unraid additions (configuration, patches and drivers/md sources) is
# applied to the upstream stable commit pinned in build/package_manifest.py,
# and the kernel is built to produce Module.symvers.
[[ $(uname -s) == Linux && $(uname -m) == x86_64 ]] || { echo 'Linux x86_64 required.' >&2; exit 1; }
root=$(cd "$(dirname "$0")/.." && pwd)
archive=${1:?Pass the linux-KERNEL-Unraid.tar.xz archive from ich777/unraid_kernel}
kernel=${2:?Pass the target kernel release, for example 6.18.68-Unraid}
tree=${3:?Pass an empty or missing directory for the kernel tree}
upstream_url=https://github.com/gregkh/linux
[[ ! -e $tree ]] || [[ -d $tree && -z $(ls -A "$tree") ]] || { echo "Kernel tree directory is not empty: $tree" >&2; exit 1; }
mkdir -p "$tree"
tar -xJf "$archive" -C "$tree"
if [[ ! -f $tree/Makefile ]]; then
  commit=$(python3 -I -c 'import sys; sys.path.insert(0, sys.argv[1]); from package_manifest import KERNEL_UPSTREAM_COMMIT as c; print(c.get(sys.argv[2], ""))' "$root/build" "$kernel")
  [[ -n $commit ]] || { echo "The $kernel archive contains no kernel source and no upstream commit is pinned." >&2; exit 1; }
  bundle=$(mktemp -d)
  trap 'rm -rf -- "$bundle"' EXIT
  mv "$tree"/* "$tree"/.config "$bundle/"
  git init -q "$bundle/upstream"
  git -C "$bundle/upstream" fetch -q --depth 1 "$upstream_url" "$commit"
  [[ $(git -C "$bundle/upstream" rev-parse 'FETCH_HEAD^{commit}') == "$commit" ]]
  git -C "$bundle/upstream" archive FETCH_HEAD | tar -x -C "$tree"
  for unraid_patch in "$bundle"/*.patch; do
    patch --batch -p1 -d "$tree" < "$unraid_patch"
  done
  cp -R "$bundle/drivers/." "$tree/drivers/"
  cp "$bundle/.config" "$tree/.config"
  make -s -C "$tree" olddefconfig
  # Only values detected from the build host may differ: compiler banner, Rust and pahole.
  host_detected='^(CONFIG_CC_VERSION_TEXT=|CONFIG_RUSTC_|CONFIG_RUST_IS_AVAILABLE=|CONFIG_PAHOLE_VERSION=|# CONFIG_RUST is not set$|# CONFIG_GCC_PLUGINS is not set$)'
  diff <(grep -Ev "$host_detected" "$bundle/.config") <(grep -Ev "$host_detected" "$tree/.config") || { echo "Kernel configuration differs from the $kernel archive." >&2; exit 1; }
  make -C "$tree" -j"${JOBS:-$(nproc)}"
  # The rebuilt kernel must export the same symbols as the Unraid build.
  exports() { awk '$3 ~ /^__ksymtab_/ {print $3}' "$1" | sort; }
  diff <(exports "$bundle/System.map") <(exports "$tree/System.map") > /dev/null || { echo "Rebuilt kernel exports differ from the $kernel System.map." >&2; exit 1; }
fi
[[ $(make -s -C "$tree" kernelrelease) == "$kernel" ]]
[[ -s $tree/Module.symvers ]]
echo "Kernel tree ready: $tree"
