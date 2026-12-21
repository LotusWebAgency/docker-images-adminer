#!/bin/sh
# Final-stage hardening, run as root. Run it last: a later apk add recreates applet links.
#
#   harden.sh
#
# Strips setuid/setgid bits, removes the busybox applets with no job in a runtime
# image (network, login, privilege, namespace and kernel ones) and the package
# cache, docs and /tmp contents. apk, adduser and su stay.
# HARDEN_KEEP_APPLETS="a b" exempts applets from removal.
set -eu

APPLETS="arping dnsdomainname microcom netstat ping ping6 traceroute traceroute6 tunctl vconfig
  wget nc telnet ftpget ftpput
  login getty passwd chpasswd cryptpw mkpasswd vlock add-shell remove-shell
  chroot pivot_root nsenter unshare setpriv mount umount mknod sysctl adjtimex beep setserial rdev"

find / -xdev -type f -perm /6000 -exec chmod a-s '{}' +

for applet in $APPLETS; do
  case " ${HARDEN_KEEP_APPLETS:-} " in *" $applet "*) continue ;; esac
  for dir in /bin /sbin /usr/bin /usr/sbin; do
    case "$(readlink "$dir/$applet" 2>/dev/null)" in *busybox) rm -f "$dir/$applet" ;; esac
  done
done

rm -rf /var/cache/apk/* /usr/share/man /usr/share/doc /usr/share/info
find /tmp -mindepth 1 -delete 2>/dev/null || true
