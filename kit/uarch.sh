#!/usr/bin/env bash
# x86-64-v3 gate check for one binary of an image.
#
#   uarch.sh IMAGE baseline|v3 BINARY [ARGS...]
#
# Runs BINARY ARGS under qemu-user with a Nehalem CPU (x86-64-v2, no AVX2): a v3
# binary must refuse with exit 127 and the gate message, a baseline binary must
# run. Then runs it natively, which must exit 0. QEMU overrides the qemu path;
# else qemu-x86_64-static, else a statically linked qemu-x86_64.
set -uo pipefail
IMAGE="${1:?usage: $0 IMAGE baseline|v3 BINARY [ARGS...]}"
UARCH="${2:?usage: $0 IMAGE baseline|v3 BINARY [ARGS...]}"
BINARY="${3:?usage: $0 IMAGE baseline|v3 BINARY [ARGS...]}"
shift 3
case "$UARCH" in baseline|v3) ;; *) echo "uarch must be baseline or v3, got $UARCH" >&2; exit 2 ;; esac
if [ -z "${QEMU:-}" ]; then
    QEMU="$(command -v qemu-x86_64-static || true)"
    if [ -z "$QEMU" ]; then
        # Ubuntu 25.10+ ships the static build as plain qemu-x86_64 (package qemu-user).
        QEMU="$(command -v qemu-x86_64 || true)"
        [ -z "$QEMU" ] || grep -Eq 'statically linked|static-pie' <<<"$(file -L "$QEMU")" || QEMU=""
    fi
fi
[ -x "$QEMU" ] || { echo "no static qemu-x86_64 on this host" >&2; exit 2; }
PASS=0; FAIL=0
ok() { PASS=$((PASS + 1)); echo "  ✓ $1"; }
ko() { FAIL=$((FAIL + 1)); echo "  ✗ $1"; }
TMPF="$(mktemp)"; trap 'rm -f "$TMPF"' EXIT
echo "$IMAGE ($UARCH) on an emulated Nehalem CPU"
docker run --rm --init --label claude.adhoc=1 --network none -v "$QEMU:/qemu:ro" --entrypoint /qemu "$IMAGE" \
    -cpu Nehalem "$BINARY" "$@" >/dev/null 2>"$TMPF"
rc=$?
r="$rc|$(head -1 "$TMPF")"
if [ "$UARCH" = v3 ]; then
    if [ "$rc" = 127 ] && grep -q 'requires an x86-64-v3 CPU' <<<"$r"; then ok "$BINARY refused: ${r#*|}"; else ko "$BINARY not refused ($r)"; fi
else
    if [ "$rc" = 0 ]; then ok "$BINARY runs"; else ko "$BINARY failed ($r)"; fi
fi
out="$(docker run --rm --init --label claude.adhoc=1 --network none --entrypoint "$BINARY" "$IMAGE" "$@" 2>&1)"
rc=$?
if [ "$rc" = 0 ]; then ok "$BINARY runs natively: $(head -1 <<<"$out")"; else ko "$BINARY fails natively ($rc)"; fi
echo "$PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
