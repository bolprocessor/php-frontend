#!/bin/bash
# Builds the standalone application of the Bol Processor for Windows (BolProcessor.exe and its runtime),
# on MacOS (or Linux) with MinGW-w64 (MacOS: brew install mingw-w64), curl, unzip, zip and python3.
#
#   ./build-standalone.sh            builds dist/BolProcessor and dist/BolProcessor-windows.zip
#   PHP_BRANCH=8.4 ./build-standalone.sh   another PHP branch (thread-safe x64 builds of windows.php.net)
#
# Downloads (kept in downloads/, checked against the published SHA-256):
#   - PHP for Windows, thread-safe x64, latest release of PHP_BRANCH (https://windows.php.net), with its Apache module
#   - Apache httpd 2.4 for Windows x64 of Apache Lounge (https://www.apachelounge.com/download/)
#   - the CA certificates of curl (https://curl.se/ca/cacert.pem), for https in PHP
# The zip is a template, as BolProcessor.app.zip on MacOS: its www folder holds only index.php and favicon.ico;
# BolProcessorInstaller.exe fills it from GitHub, and replaces BolProcessor.exe and runtime\ at each update.
# 2026-12-14 - by Claude
# Copyright (c) 2026 by Bernard Bel and contributors. Part of the Bol Processor, BSD licence (License.txt at the root).
# Maintenance (new versions of Apache, PHP, Visual C++): see README.md in this folder.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(dirname "$HERE")"                       # the bolprocessor folder
DOWNLOADS="$HERE/downloads"
DIST="$HERE/dist"
APP="$DIST/BolProcessor"
PHP_BRANCH="${PHP_BRANCH:-8.5}"
CC=x86_64-w64-mingw32-gcc
WINDRES=x86_64-w64-mingw32-windres
UA="Mozilla/5.0 (BolProcessor build)"

for tool in $CC $WINDRES curl unzip zip python3; do
    command -v "$tool" >/dev/null || { echo "Missing: $tool"; exit 1; }
done
mkdir -p "$DOWNLOADS"

sha256() { shasum -a 256 "$1" 2>/dev/null | cut -d' ' -f1 || sha256sum "$1" | cut -d' ' -f1; }

# ---------- the launcher ----------
echo "== Icon"
ICONSET="$HERE/launcher/build/icon.iconset"
rm -rf "$HERE/launcher/build"; mkdir -p "$HERE/launcher/build"
ICNS="$ROOT/BolProcessor.app/Contents/Resources/icon.icns"
if command -v iconutil >/dev/null && [ -f "$ICNS" ]; then
    iconutil -c iconset -o "$ICONSET" "$ICNS"
    SOURCE_PNG="$(ls -S "$ICONSET"/*.png | head -1)"     # the largest image
else
    SOURCE_PNG="$ROOT/BolProcessor.app/Contents/Resources/www/app-icon.png"
fi
python3 "$HERE/launcher/make_ico.py" "$SOURCE_PNG" "$HERE/launcher/BolProcessor.ico"

echo "== BolProcessor.exe"
( cd "$HERE/launcher"
  $WINDRES BolProcessor.rc -O coff -o build/BolProcessor.res
  $CC -O2 -Wall -municode -mwindows -static -s -o build/BolProcessor.exe BolProcessor.c build/BolProcessor.res -lws2_32 )

# ---------- PHP ----------
echo "== PHP $PHP_BRANCH (thread-safe, x64)"
curl -fsSL -A "$UA" https://windows.php.net/downloads/releases/releases.json -o "$DOWNLOADS/releases.json"
read -r PHP_ZIP PHP_SHA PHP_VERSION < <(python3 - "$DOWNLOADS/releases.json" "$PHP_BRANCH" <<'EOF'
import json, sys
data = json.load(open(sys.argv[1]))[sys.argv[2]]
key = [k for k in data if k.startswith("ts-") and k.endswith("-x64")][0]
print(data[key]["zip"]["path"], data[key]["zip"]["sha256"], data["version"])
EOF
)
if [ ! -f "$DOWNLOADS/$PHP_ZIP" ]; then
    curl -fL -A "$UA" "https://windows.php.net/downloads/releases/$PHP_ZIP" -o "$DOWNLOADS/$PHP_ZIP"
fi
[ "$(sha256 "$DOWNLOADS/$PHP_ZIP")" = "$PHP_SHA" ] || { echo "Wrong SHA-256 for $PHP_ZIP"; rm -f "$DOWNLOADS/$PHP_ZIP"; exit 1; }

# ---------- Apache ----------
echo "== Apache (Apache Lounge, x64)"
APACHE_PATH="$(curl -fsSL -A "$UA" https://www.apachelounge.com/download/ | grep -o '/download/VS[0-9]*/binaries/httpd-2\.4\.[0-9]*-[0-9]*-Win64-VS[0-9]*\.zip' | head -1)"
[ -n "$APACHE_PATH" ] || { echo "No Apache found on https://www.apachelounge.com/download/"; exit 1; }
APACHE_ZIP="$(basename "$APACHE_PATH")"
if [ ! -f "$DOWNLOADS/$APACHE_ZIP" ]; then
    curl -fL -A "$UA" "https://www.apachelounge.com$APACHE_PATH" -o "$DOWNLOADS/$APACHE_ZIP"
fi
curl -fsSL -A "$UA" "https://www.apachelounge.com$APACHE_PATH.txt" -o "$DOWNLOADS/$APACHE_ZIP.txt"
APACHE_SHA="$(sha256 "$DOWNLOADS/$APACHE_ZIP")"
grep -qi "$APACHE_SHA" "$DOWNLOADS/$APACHE_ZIP.txt" || { echo "SHA-256 of $APACHE_ZIP not in its checksum file"; rm -f "$DOWNLOADS/$APACHE_ZIP"; exit 1; }

# ---------- CA certificates ----------
echo "== CA certificates"
curl -fsSL -A "$UA" https://curl.se/ca/cacert.pem -o "$DOWNLOADS/cacert.pem"
curl -fsSL -A "$UA" https://curl.se/ca/cacert.pem.sha256 -o "$DOWNLOADS/cacert.pem.sha256"
grep -q "$(sha256 "$DOWNLOADS/cacert.pem")" "$DOWNLOADS/cacert.pem.sha256" || { echo "Wrong SHA-256 for cacert.pem"; exit 1; }

# ---------- assembly ----------
echo "== Assembling $APP"
rm -rf "$DIST"; mkdir -p "$APP/runtime/conf" "$APP/www"
cp "$HERE/launcher/build/BolProcessor.exe" "$APP/"
cp "$HERE/conf/httpd.conf.in" "$HERE/conf/php.ini.in" "$APP/runtime/conf/"

TMP="$DIST/.unzip"; mkdir -p "$TMP"
unzip -q "$DOWNLOADS/$APACHE_ZIP" -d "$TMP/apache"
A="$TMP/apache/Apache24"
mkdir -p "$APP/runtime/apache/conf"
cp -R "$A/bin" "$A/modules" "$APP/runtime/apache/"
cp "$A/conf/mime.types" "$APP/runtime/apache/conf/"
for f in LICENSE.txt NOTICE.txt ABOUT_APACHE.txt; do [ -f "$A/$f" ] && cp "$A/$f" "$APP/runtime/apache/"; done
rm -f "$APP/runtime/apache/bin/"*.pdb

unzip -q "$DOWNLOADS/$PHP_ZIP" -d "$APP/runtime/php"
rm -rf "$APP/runtime/php/dev"
rm -f "$APP/runtime/php/"*.pdb "$APP/runtime/php/php.ini-development" "$APP/runtime/php/php.ini-production"
[ -f "$APP/runtime/php/php8apache2_4.dll" ] || { echo "php8apache2_4.dll is missing in $PHP_ZIP"; exit 1; }
mkdir -p "$APP/runtime/php/extras/ssl"
cp "$DOWNLOADS/cacert.pem" "$APP/runtime/php/extras/ssl/"
for ext in curl fileinfo gd mbstring openssl zip; do
    [ -f "$APP/runtime/php/ext/php_$ext.dll" ] || { echo "Extension $ext is missing in $PHP_ZIP"; exit 1; }
done

# 2026-12-14 Changes of the environment that need other changes (see README.md, "Maintenance"):
# - Apache Lounge's Visual Studio version sets the minimum Visual C++ runtime checked by installer.ps1
#   (Test-VCRuntime: 14.50 for VS18). A new VS version stops the build until both are updated.
APACHE_VS="$(echo "$APACHE_PATH" | sed -E 's|.*-Win64-(VS[0-9]+)\.zip|\1|')"
EXPECTED_VS="${EXPECTED_VS:-VS18}"
if [ "$APACHE_VS" != "$EXPECTED_VS" ]; then
    echo "Apache is now built with $APACHE_VS (expected $EXPECTED_VS): update the minimum Visual C++ runtime in"
    echo "Test-VCRuntime of ../windows-scripts/installer.ps1, then build again with EXPECTED_VS=$APACHE_VS"
    echo "and change EXPECTED_VS in this script. See README.md."
    exit 1
fi
# - The Microsoft runtime DLLs imported by Apache, its modules, PHP and the extensions used: only
#   vcruntime140.dll is installed by the launcher's check and the installer's (VC++ Redistributable).
#   Another one (msvcp140.dll, vcruntime140_1.dll...) is reported, since the Redistributable has it too
#   but the launcher's check (LoadLibraryW of vcruntime140.dll) would no longer be enough.
OBJDUMP=x86_64-w64-mingw32-objdump
if command -v $OBJDUMP >/dev/null; then
    # Files loaded: httpd.exe, the modules of httpd.conf.in, PHP's module and the extensions of php.ini.in,
    # and the DLLs of runtime\apache\bin and runtime\php they import, again and again
    RUNTIMES="$(python3 - "$APP/runtime" "$HERE/conf/httpd.conf.in" "$HERE/conf/php.ini.in" $OBJDUMP <<'PYEOF'
import os, re, subprocess, sys
runtime, httpd_conf, php_ini, objdump = sys.argv[1:5]
local = {}
for d in ("apache/bin", "php"):
    for f in os.listdir(os.path.join(runtime, d)):
        if f.lower().endswith(".dll"): local.setdefault(f.lower(), os.path.join(runtime, d, f))
todo = [os.path.join(runtime, "apache/bin/httpd.exe"), os.path.join(runtime, "php/php8apache2_4.dll")]
todo += [os.path.join(runtime, "apache/modules", m) for m in re.findall(r"^LoadModule \w+ modules/(\S+)", open(httpd_conf).read(), re.M)]
todo += [os.path.join(runtime, "php/ext", "php_%s.dll" % e) for e in re.findall(r"^extension = (\w+)", open(php_ini).read(), re.M)]
seen, ms = set(), set()
while todo:
    f = todo.pop()
    if f in seen or not os.path.isfile(f): continue
    seen.add(f)
    out = subprocess.run([objdump, "-p", f], capture_output=True, text=True).stdout
    for name in re.findall(r"DLL Name: (\S+)", out):
        n = name.lower()
        if re.match(r"(vcruntime|msvcp|concrt|vccorlib)", n): ms.add(n)
        elif n in local: todo.append(local[n])
print(" ".join(sorted(ms)))
PYEOF
)"
    echo "Microsoft runtime DLLs imported by the files loaded: $RUNTIMES"
    for dll in $RUNTIMES; do
        case "$dll" in
            vcruntime140.dll) ;;
            *) echo "Warning: $dll is now imported: check the Visual C++ runtime test of BolProcessor.c (see README.md)" ;;
        esac
    done
else
    echo "Warning: $OBJDUMP not found, the DLLs imported by Apache and PHP were not checked"
fi

cat > "$APP/www/index.php" <<'EOF'
<?php
// Redirect to php/index.php with a 301 status code
header("Location: php/index.php", true, 301);
exit();
?>
EOF
cp "$HERE/launcher/BolProcessor.ico" "$APP/www/favicon.ico"
cp "$HERE/ReadMe-windows-standalone.txt" "$APP/ReadMe.txt"

APACHE_VERSION="$(echo "$APACHE_ZIP" | sed -E 's/httpd-([0-9.]+)-.*/\1/')"
cat > "$APP/runtime/VERSIONS.txt" <<EOF
Bol Processor standalone application for Windows, built $(date -u +%Y-%m-%d)
Apache $APACHE_VERSION ($APACHE_ZIP, Apache Lounge) sha256 $APACHE_SHA
PHP $PHP_VERSION ($PHP_ZIP) sha256 $PHP_SHA
EOF
rm -rf "$TMP"

echo "== Zip"
( cd "$DIST" && zip -qry BolProcessor-windows.zip BolProcessor -x "*.DS_Store" )
ZIP_SHA="$(sha256 "$DIST/BolProcessor-windows.zip")"
echo "$ZIP_SHA  BolProcessor-windows.zip" > "$DIST/BolProcessor-windows.zip.sha256"
cat "$APP/runtime/VERSIONS.txt"
du -sh "$APP" "$DIST/BolProcessor-windows.zip"
echo "SHA-256 $ZIP_SHA"
echo "Upload dist/BolProcessor-windows.zip to https://bolprocessor.org/misc/ (read by BolProcessorInstaller.exe)"
