#!/usr/bin/env bash
# Print the image architecture name (amd64 or arm64) for the machine running the build.
# uname is the authority, not a package manager. An unmapped machine fails loudly.
# KIT_ARCH (amd64|arm64) overrides it, for tests.
set -euo pipefail

if [ -n "${KIT_ARCH:-}" ]; then
  case "$KIT_ARCH" in
    amd64|arm64) echo "$KIT_ARCH"; exit 0 ;;
    *) echo "unsupported KIT_ARCH: $KIT_ARCH" >&2; exit 1 ;;
  esac
fi

case "$(uname -m)" in
  x86_64)  echo amd64 ;;
  aarch64) echo arm64 ;;
  *)
    echo "unsupported architecture: $(uname -m)" >&2
    exit 1
    ;;
esac
