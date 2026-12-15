#!/bin/bash
# Compiles the web server of BolProcessor.app from the sources of the Apache Software Foundation and of PCRE2.
#
#   ./build-apache.sh OUTPUT        writes the program OUTPUT (called by build-standalone.sh, which keeps it in downloads/)
#
# Why not the /usr/sbin/httpd of MacOS: it has the entitlement com.apple.private.responsibility.set-to-self.at-launch, so that
# the permissions given to BolProcessor.app don't apply to it. It could not read an external disk ("Operation not permitted").
# All modules are inside the program, which needs only libraries of MacOS.
# 2026-12-15 - by Claude
# Copyright (c) 2026 by Bernard Bel and contributors. Part of the Bol Processor, BSD licence (License.txt at the root).
set -euo pipefail

OUTPUT="${1:?Usage: build-apache.sh OUTPUT}"
MINIMUM="${MINIMUM:-12.0}"
# New versions: https://httpd.apache.org/download.cgi  https://apr.apache.org/download.cgi  https://github.com/PCRE2Project/pcre2/releases
HTTPD=2.4.72  APR=1.7.6  APR_UTIL=1.6.6
PCRE2=10.50   PCRE2_SHA256=6b82c13aec938cc8187e31d067277160ebd2262524c3ecd2dbf392511d623e4d

WORK="$(mktemp -d /tmp/bp-apache.XXXXXX)"
trap 'rm -rf "$WORK"' EXIT
cd "$WORK"

fetch() {       # URL SHA-256
    local file; file="$(basename "$1")"
    echo "Downloading $file"
    curl -fsSL --retry 2 -o "$file" "$1"
    [ "$(shasum -a 256 "$file" | cut -d' ' -f1)" = "$2" ] || { echo "Wrong checksum: $file"; exit 1; }
    tar xzf "$file"
}
apache() {      # PROJECT NAME: the checksum comes from the server of the ASF, the file from its server or its archive
    local sum site
    for site in https://downloads.apache.org https://archive.apache.org/dist; do
        sum="$(curl -fsSL "$site/$1/$2.tar.gz.sha256" 2>/dev/null | grep -oiE '[0-9a-f]{64}' | head -1)" || true
        if [ -n "$sum" ]; then fetch "$site/$1/$2.tar.gz" "$sum"; return; fi
    done
    echo "$2 was not found on the site of Apache"; exit 1
}
apache httpd "httpd-$HTTPD"; apache apr "apr-$APR"; apache apr "apr-util-$APR_UTIL"
fetch "https://github.com/PCRE2Project/pcre2/releases/download/pcre2-$PCRE2/pcre2-$PCRE2.tar.gz" "$PCRE2_SHA256"

export MACOSX_DEPLOYMENT_TARGET="$MINIMUM" CFLAGS="-O2 -mmacosx-version-min=$MINIMUM" LDFLAGS="-mmacosx-version-min=$MINIMUM"
export apr_cv_dup3=no ac_cv_func_dup3=no       # dup3() is missing in older versions of MacOS than that of the SDK
JOBS="$(sysctl -n hw.ncpu)"
step() { echo "$1"; shift; "$@" > "$WORK/log.txt" 2>&1 || { tail -30 "$WORK/log.txt"; exit 1; }; }

cd "$WORK/pcre2-$PCRE2"
step "PCRE2 $PCRE2" sh -c "./configure --prefix='$WORK/out' --disable-shared --enable-static --disable-pcre2grep-libz --disable-pcre2grep-libbz2 && make -j$JOBS && make install"
SDK="$(xcrun --show-sdk-path)"
mv "$WORK/apr-$APR" "$WORK/httpd-$HTTPD/srclib/apr"; mv "$WORK/apr-util-$APR_UTIL" "$WORK/httpd-$HTTPD/srclib/apr-util"
cd "$WORK/httpd-$HTTPD"
step "Apache $HTTPD: configuration" ./configure --prefix=/usr/local/bolprocessor --with-included-apr --with-expat="$SDK/usr" \
    --with-pcre="$WORK/out/bin/pcre2-config" --with-mpm=event --disable-shared --enable-static --enable-mods-static=none \
    --enable-authz-core=static --enable-authz-host=static --enable-autoindex=static --enable-dir=static --enable-env=static \
    --enable-headers=static --enable-log-config=static --enable-mime=static --enable-proxy=static --enable-proxy-fcgi=static \
    --enable-setenvif=static --enable-unixd=static --disable-ssl --disable-http2 --disable-lua \
    --disable-proxy-connect --disable-proxy-ftp --disable-proxy-http --disable-proxy-scgi --disable-proxy-uwsgi --disable-proxy-fdpass \
    --disable-proxy-wstunnel --disable-proxy-ajp --disable-proxy-balancer --disable-proxy-express --disable-proxy-hcheck \
    --disable-lbmethod-byrequests --disable-lbmethod-bytraffic --disable-lbmethod-bybusyness --disable-lbmethod-heartbeat
step "Apache $HTTPD: compilation" make -j"$JOBS"
left="$(otool -L httpd | tail -n +2 | grep -v '^\s*/usr/lib/\|^\s*/System/' || true)"
[ -z "$left" ] || { echo "httpd needs libraries that are not in MacOS: $left"; exit 1; }
weak="$(nm -m httpd | grep 'weak external' | grep 'from libSystem' || true)"
[ -z "$weak" ] || { echo "httpd would crash on older versions of MacOS, which don't have: $weak"; exit 1; }
! ./httpd -l | grep -q 'mod_proxy_balancer' || { echo "mod_proxy_balancer must be left out: it needs mod_slotmem_shm"; exit 1; }
strip -S -x httpd
mkdir -p "$(dirname "$OUTPUT")"
cp docs/conf/mime.types "$(dirname "$OUTPUT")/mime.types"
cp httpd "$OUTPUT"
"$OUTPUT" -v
