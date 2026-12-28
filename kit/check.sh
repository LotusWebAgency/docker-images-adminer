#!/usr/bin/env bash
set -euo pipefail
repo="${1:?usage: check.sh REPO_DIR KIT_SRC_DIR}"
src="${2:?usage: check.sh REPO_DIR KIT_SRC_DIR}"
repo="${repo%/}"

if [ ! -e "$repo/kit" ] && [ ! -L "$repo/kit" ]; then
  echo "kit: not vendored, skipping"
  exit 0
fi
if [ ! -f "$repo/kit/KIT_REF" ]; then
  echo "::error file=kit::kit: kit/ exists without kit/KIT_REF, so it cannot be checked"
  exit 1
fi

ref="$(tr -d '[:space:]' <"$repo/kit/KIT_REF")"
if ! [[ "$ref" =~ ^[0-9a-f]{40}$ ]]; then
  echo "::error file=kit/KIT_REF::kit: KIT_REF must be a full 40-hex commit, got '$ref'"
  exit 1
fi
if ! git -C "$src" cat-file -e "$ref^{commit}" 2>/dev/null; then
  echo "::error file=kit/KIT_REF::kit: $ref not found in $src"
  exit 1
fi
main=main
git -C "$src" rev-parse -q --verify 'origin/main^{commit}' >/dev/null && main=origin/main
if ! git -C "$src" merge-base --is-ancestor "$ref" "$main" 2>/dev/null; then
  echo "::error file=kit/KIT_REF::kit: $ref is not on the kit repo's main"
  exit 1
fi

fail=0
err() {
  echo "::error file=$1::kit: $2"
  fail=1
}

want="$(git -C "$src" ls-tree -r --name-only "$ref" -- kit/ | grep -v '^kit/tests/' || true)"
have="$(cd "$repo" && find kit ! -type d ! -path kit/KIT_REF | sort)"

while IFS= read -r f; do
  [ -n "$f" ] || continue
  if [ -L "$repo/$f" ]; then
    err "$f" "is a symlink"
  elif [ ! -f "$repo/$f" ]; then
    err "$f" "missing from vendored copy"
  elif ! git -C "$src" show "$ref:$f" | cmp -s - "$repo/$f"; then
    err "$f" "differs from kit at $ref"
  fi
done <<<"$want"

while IFS= read -r f; do
  [ -n "$f" ] || continue
  grep -qxF "$f" <<<"$want" || err "$f" "not part of kit at $ref"
done <<<"$have"

family="$(sed -n 's/.*@\(sha256:[0-9a-f]\{64\}\).*/\1/p' "$repo/kit/wolfi-base.digest" 2>/dev/null | head -n1 || true)"
while IFS=: read -r file line text; do
  case "$file" in "$repo"/kit/*) continue ;; esac
  found="$(grep -oE 'wolfi-base[^[:space:]"'"'"']*@sha256:[0-9a-f]{64}' <<<"$text" | sed 's/.*@//')"
  while IFS= read -r d; do
    [ "$d" = "$family" ] || err "${file#"$repo"/}" "line $line pins wolfi-base $d, family is $family"
  done <<<"$found"
done < <(grep -rInE 'wolfi-base[^[:space:]"'"'"']*@sha256:[0-9a-f]{64}' "$repo" --exclude-dir=.git --exclude='*.md' || true)

# A Dockerfile may not use wolfi-base without a digest. Comments and stage names are not
# references, and a bare word (`apk add wolfi-base`) is one only where an image is expected.
unpinned() {
  awk -v q="'" '
    /^[[:space:]]*#/ { next }
    {
      if (!continued) instruction = toupper($1)
      continued = /\\[[:space:]]*$/
      n = split($0, t, "[][[:space:]\"=,{}();<>|&\\\\" q "]+")
      prev = ""
      for (i = 1; i <= n; i++) {
        ref = t[i]
        if (ref == "") continue
        low = tolower(ref)
        if (instruction == "FROM" && tolower(prev) == "as") { stage[low] = 1 }
        else if (ref ~ /(^|\/)wolfi-base([:@][^\/]*)?$/ && ref !~ /@sha256:[0-9a-f]+$/) {
          image_position = instruction ~ /^(FROM|ARG|ENV)$/ || prev ~ /^(--)?from$/
          if (ref ~ /[\/:@]/ || (image_position && !(low in stage))) print FNR ": " ref
        }
        prev = ref
      }
    }
  ' "$1"
}
while IFS= read -r -d '' file; do
  while IFS= read -r hit; do
    [ -z "$hit" ] || err "${file#"$repo"/}" "line ${hit%%: *} uses ${hit#*: } without the family digest $family"
  done <<<"$(unpinned "$file")"
done < <(find "$repo" \( -path "$repo/.git" -o -path "$repo/kit" \) -prune -o -type f \
  \( -iname 'Dockerfile' -o -iname 'Dockerfile.*' -o -iname '*.Dockerfile' -o -iname 'Containerfile' \) \
  ! -name '*.md' ! -name '*.dockerignore' -print0)

[ "$fail" = 0 ] || exit 1

if git -C "$src" rev-parse -q --verify 'v1^{commit}' >/dev/null; then
  if ! git -C "$src" diff --quiet "$ref" v1 -- kit/ ':!kit/tests'; then
    if git -C "$src" merge-base --is-ancestor "$ref" v1; then
      echo "::warning::kit is behind v1"
    else
      echo "::warning::kit differs from v1"
    fi
  fi
else
  echo "::warning::kit: v1 not found in $src"
fi
echo "kit: ok"
