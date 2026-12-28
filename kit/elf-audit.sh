#!/usr/bin/env bash
# Hardening audit of every ELF file under the given paths of an image.
#
#   elf-audit.sh IMAGE [PATH...]
#
# PATH defaults to /usr/bin /usr/sbin /usr/lib /usr/libexec /usr/local. Each
# executable and shared object must be PIE/DYN, full RELRO + BIND_NOW,
# non-executable stack, carry CET (IBT, SHSTK) on x86_64, and have no RPATH
# outside $ORIGIN. On aarch64 the branch protection is audited in the code
# (-mbranch-protection=standard is not enforced at link time): more than half of
# a non-Wolfi file's exported functions must start with bti or paciasp/pacibsp.
# An executable that exports none needs at least one bti or paciasp/pacibsp; a
# shared object without exports, or a file without code, passes.
# ELF_AUDIT_PAC_ONLY="<glob> ..." lists image paths where PAC landing pads alone
# pass on arm64: such a file needs at least one paciasp/pacibsp and is exempt
# from the half-of-exports rule. The .note.gnu.property BTI/PAC bit is not
# asserted: the linker sets it only when every input object carries it, so it
# follows the distro's crt objects, not our flags. Stack-protector and fortify
# imports are counted, not required: a small object can legitimately have no
# buffer to protect.
# Files owned by a Wolfi package are reported, not failed: their flags are Wolfi's.
# Exits 0 only when at least one ELF file was audited, no other file fails and
# nothing has setuid/setgid. An explicit PATH that cannot be copied is an error;
# a missing default path is not.
set -uo pipefail
IMAGE="${1:?usage: $0 IMAGE [PATH...]}"
shift
explicit="$#"
[ "$#" -gt 0 ] || set -- /usr/bin /usr/sbin /usr/lib /usr/libexec /usr/local
D="$(mktemp -d)"; trap 'rm -rf "$D" "$D.apk" "$D.exp" "$D.err"' EXIT
c="$(docker create --label claude.adhoc=1 "$IMAGE")" && [ -n "$c" ] || { echo "elf-audit: docker create failed for $IMAGE" >&2; exit 1; }
for p in "$@"; do
    mkdir -p "$D$(dirname "$p")"
    if ! docker cp -q "$c:$p" "$D$(dirname "$p")/" 2>"$D.err" && [ "$explicit" -gt 0 ]; then
        echo "elf-audit: cannot copy $p from $IMAGE: $(cat "$D.err")" >&2
        docker rm -v "$c" >/dev/null
        exit 1
    fi
done
docker rm -v "$c" >/dev/null
docker run --rm --init --label claude.adhoc=1 --network none --entrypoint sh "$IMAGE" \
    -c 'apk info -q -L $(apk info -q) 2>/dev/null' | grep -v ' contains:' | sed 's|^|/|' | sort -u > "$D.apk"
# pads <file>: prints "<exports> <exports starting with a landing pad> <bti> <pac>".
# Non-zero when no disassembler read the file (a broken measurement, not a missing
# feature); GNU objdump on an amd64 host is usually built for x86 alone, hence
# the llvm-objdump fallback. The disassembly is streamed: mysqld's is huge.
pads() {
    local f="$1" od n
    readelf -sW --dyn-syms "$f" 2>/dev/null | awk '$4 ~ /^(FUNC|IFUNC)$/ && $5 ~ /^(GLOBAL|WEAK)$/ && $7 != "UND" && $8 !~ /^_(init|fini)(@|$)/ { a = tolower($2); sub(/^0+/, "", a); print a }' | sort -u > "$D.exp"
    for od in ${DISASSEMBLER:-objdump llvm-objdump}; do
        command -v "$od" >/dev/null || continue
        n="$("$od" -d "$f" 2>/dev/null | awk -v expf="$D.exp" '
            BEGIN { while ((getline a < expf) > 0) ex[a] = 1; close(expf) }
            /^[0-9a-f]+ <[^>]+>:$/ { addr = tolower($1); sub(/^0+/, "", addr); want = (addr in ex); next }
            /^[[:space:]]*[0-9a-f]+:/ {
                ins++
                if ($0 ~ /[[:space:]]bti([[:space:]]|$)/) bti++
                if ($0 ~ /[[:space:]]paci[ab]sp([[:space:]]|$)/) pac++
                if (want) { want = 0; if ($0 ~ /[[:space:]](bti|paciasp|pacibsp)([[:space:]]|$)/) pad++ }
            }
            END { if (ins > 0) print pad + 0, bti + 0, pac + 0 }')"
        [ -n "$n" ] || continue
        echo "$(grep -c . "$D.exp" || true) $n"
        return 0
    done
    return 1
}
pac_only() {
    local g
    for g in ${ELF_AUDIT_PAC_ONLY:-}; do
        # shellcheck disable=SC2254
        case "$1" in $g) return 0 ;; esac
    done
    return 1
}
total=0; bad=0; base=0; canary=0; fortify=0; arm=0; bti=0; pac=0
while IFS= read -r f; do
    [[ "$(file -b "$f")" == ELF* ]] || continue
    total=$((total + 1)); why=""
    h="$(readelf -hW "$f")"; l="$(readelf -lW "$f")"; d="$(readelf -dW "$f")"
    grep -q 'Type:.*DYN' <<<"$h" || why+=" not-PIE"
    grep -q GNU_RELRO <<<"$l" || why+=" no-RELRO"
    grep -qE 'BIND_NOW|FLAGS.*NOW' <<<"$d" || why+=" no-NOW"
    [[ "$(grep -E 'GNU_STACK' <<<"$l")" == *RWE* ]] && why+=" exec-stack"
    if grep -q 'X86-64' <<<"$h"; then [[ "$(readelf -nW "$f")" == *"IBT, SHSTK"* ]] || why+=" no-CET"; fi
    if grep -q AArch64 <<<"$h"; then
        arm=$((arm + 1))
        if grep -qxF "${f#"$D"}" "$D.apk"; then :
        # Data only (no code in any executable section): there is nothing to branch to.
        elif [ -z "$(readelf -SW "$f" | awk '/^ *\[ *[0-9]+\]/ && $(NF-3) ~ /X/ && $(NF-5) !~ /^0+$/')" ]; then :
        elif r="$(pads "$f")"; then
            read -r nexp npad nbti npac <<<"$r"
            bti=$((bti + nbti)); pac=$((pac + npac))
            if pac_only "${f#"$D"}"; then
                [ "$npac" -gt 0 ] || why+=" no-PAC"
            elif [ "$nexp" -gt 0 ]; then
                [ $((npad * 2)) -gt "$nexp" ] || why+=" no-BTI/PAC($npad/$nexp exports)"
            # Stripped, nothing exported: no sample, so demand a pad anywhere in an
            # executable (it has an interpreter or an entry point; a library has neither).
            elif [ $((nbti + npac)) -eq 0 ] && { grep -q INTERP <<<"$l" || ! grep -qE 'Entry point address: +0x0$' <<<"$h"; }; then
                why+=" no-BTI/PAC(no exports, no landing pads)"
            fi
        else why+=" no-aarch64-disassembler"; fi
    fi
    rp="$(grep -oE '(RUN)?PATH.*\[.*\]' <<<"$d" | sed 's/.*\[//; s/\]//')"
    # shellcheck disable=SC2016
    for x in ${rp//:/ }; do case "$x" in '$ORIGIN'*) ;; *) why+=" rpath=$x" ;; esac; done
    s="$(readelf -sW --dyn-syms "$f" 2>/dev/null)"
    grep -q __stack_chk_fail <<<"$s" && canary=$((canary + 1))
    grep -q '_chk@' <<<"$s" && fortify=$((fortify + 1))
    [ -z "$why" ] && continue
    if grep -qxF "${f#"$D"}" "$D.apk"; then base=$((base + 1)); echo "  - ${f#"$D"} (Wolfi package):$why"
    else bad=$((bad + 1)); echo "  ✗ ${f#"$D"}:$why"; fi
done < <(find "$D" -type f)
suid="$(docker run --rm --init --label claude.adhoc=1 --network none --entrypoint sh "$IMAGE" -c 'find / -xdev -type f -perm /6000 2>/dev/null | wc -l')"
echo "$IMAGE: $total ELF files, $bad failing, $base Wolfi-packaged with findings; stack protector in $canary, fortify in $fortify; aarch64 files $arm ($bti bti, $pac paciasp); setuid/setgid files: $suid"
if [ "$total" -eq 0 ]; then echo "elf-audit: no ELF files found in $*" >&2; exit 1; fi
[ "$bad" -eq 0 ] && [ "$suid" -eq 0 ]
