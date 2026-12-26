#!/usr/bin/env bash
# Build a zip that contains only the addon folders of this repository, ready to
# be unpacked into Interface/AddOns of a WoW 3.3.5a client.
#
# Usage:
#   tools/package.sh [--only "DBM-Core DBM-Icecrown DBM-Journal"] [--exclude GLOB]... [--out FILE]
#
# --exclude leaves out tracked files whose path matches GLOB (shell-style, may
# be given several times). Releases leave out DBM-Core's four retail music
# tracks, 12 MB of optional boss and dungeon music that is off by default:
#   tools/package.sh --exclude 'DBM-Core/sounds/RetailSupport/MUS_*.mp3'
#
# Default output: dist/DBM-TheraWoW-<git describe>.zip
#
# An addon folder is a top-level directory with a TOC of the same name. Only
# files tracked by git are packed, with their content from the working tree, so
# editor backups and local notes never end up in the zip. tools/, data/,
# reports/ and docs/ are not addon folders and are left out.
#
# Needs python3 (zipfile from the standard library); there is no dependency on
# a zip binary.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

die() { echo "package: $*" >&2; exit 1; }

only=""
out=""
excludes=()
while [[ $# -gt 0 ]]; do
	case "$1" in
		--only=*) only="${1#*=}" ;;
		--only) shift; only="${1:-}" ;;
		--exclude=*) excludes+=("${1#*=}") ;;
		--exclude) shift; excludes+=("${1:-}") ;;
		--out=*) out="${1#*=}" ;;
		--out) shift; out="${1:-}" ;;
		-h|--help) sed -n '2,22p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'; exit 0 ;;
		*) die "unknown option '$1'" ;;
	esac
	shift
done

command -v python3 >/dev/null 2>&1 || die "python3 is needed"
git -C "$ROOT" rev-parse --git-dir >/dev/null 2>&1 || die "not a git repository: $ROOT"

addons=()
for d in "$ROOT"/*/; do
	name="$(basename "$d")"
	[[ -f "$d$name.toc" ]] && addons+=("$name")
done
if [[ -n "$only" ]]; then
	selected=()
	for name in $only; do
		[[ -f "$ROOT/$name/$name.toc" ]] || die "'$name' is not an addon folder of this repository"
		selected+=("$name")
	done
	addons=("${selected[@]}")
fi
[[ ${#addons[@]} -gt 0 ]] || die "no addon folders found"

version="$(git -C "$ROOT" describe --tags --always --dirty 2>/dev/null || date +%Y%m%d)"
[[ -n "$out" ]] || out="$ROOT/dist/DBM-TheraWoW-$version.zip"
mkdir -p "$(dirname "$out")"

if [[ -n "$(git -C "$ROOT" status --porcelain -- "${addons[@]}")" ]]; then
	echo "package: warning: uncommitted changes in the addon folders are packed as they are on disk" >&2
fi

git -C "$ROOT" ls-files -z -- "${addons[@]}" | python3 -c '
import fnmatch, os, sys, zipfile

root, out, excludes = sys.argv[1], sys.argv[2], sys.argv[3:]
paths = sorted(p for p in sys.stdin.buffer.read().decode("utf-8").split("\0") if p)
left_out = [p for p in paths if any(fnmatch.fnmatchcase(p, g) for g in excludes)]
paths = [p for p in paths if p not in set(left_out)]
for g in excludes:
    if not any(fnmatch.fnmatchcase(p, g) for p in left_out):
        sys.exit("package: --exclude %r matches no tracked file" % g)
if left_out:
    print("package: left out %d files (--exclude)" % len(left_out))
tmp = out + ".tmp"
count = 0
with zipfile.ZipFile(tmp, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    for path in paths:
        full = os.path.join(root, path)
        if os.path.isfile(full):  # tracked but deleted in the working tree: skip
            archive.write(full, path)
            count += 1
os.replace(tmp, out)
folders = sorted({p.split("/", 1)[0] for p in paths})
print("package: %d files in %d addon folders -> %s (%.1f MB)" % (count, len(folders), out, os.path.getsize(out) / 1e6))
' "$ROOT" "$out" ${excludes[@]+"${excludes[@]}"}
