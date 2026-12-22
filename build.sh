#!/usr/bin/env bash
# Builds piraeus_bank.fcmod.zip and its .sha256 from package/
# Usage: ./build.sh [folder]   (default: the repository's dist/)
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
out=${1:-$here/dist}
if [[ $# -eq 0 && -d "$here/../../upload" ]]; then
  out=$here/../../dist
fi
mkdir -p "$out"
out=$(cd "$out" && pwd)

# The file name is the extension's code: never put the version in it
rm -f "$out/piraeus_bank.fcmod.zip"
(cd "$here/package" && zip -qrX "$out/piraeus_bank.fcmod.zip" . -x '*.DS_Store')
(cd "$out" && sha256sum piraeus_bank.fcmod.zip > piraeus_bank.fcmod.zip.sha256)
echo "$out/piraeus_bank.fcmod.zip"
