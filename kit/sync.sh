#!/usr/bin/env bash
set -euo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
dest="${1:?usage: sync.sh REPO_DIR}"
dest="$(cd "$dest" && pwd)"

if [ -n "$(git -C "$here" status --porcelain -- kit/)" ]; then
  echo "kit: uncommitted changes under kit/, commit first" >&2
  exit 1
fi

ref="$(git -C "$here" rev-parse HEAD)"
main=main
git -C "$here" rev-parse -q --verify 'origin/main^{commit}' >/dev/null && main=origin/main
if ! git -C "$here" merge-base --is-ancestor "$ref" "$main" 2>/dev/null; then
  echo "kit: HEAD is not on $main, merge it first" >&2
  exit 1
fi
files="$(git -C "$here" ls-tree -r --name-only HEAD -- kit/ | grep -v '^kit/tests/')"

mkdir -p "$dest/kit"
while IFS= read -r f; do
  mkdir -p "$dest/$(dirname "$f")"
  cp -p "$here/$f" "$dest/$f"
done <<<"$files"

while IFS= read -r f; do
  f="${f#"$dest"/}"
  [ "$f" = kit/KIT_REF ] && continue
  grep -qxF "$f" <<<"$files" || rm -f "$dest/$f"
done < <(find "$dest/kit" -type f)
find "$dest/kit" -mindepth 1 -type d -empty -delete

echo "$ref" >"$dest/kit/KIT_REF"
echo "kit: vendored $ref"
