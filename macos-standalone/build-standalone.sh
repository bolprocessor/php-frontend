#!/bin/bash
# Builds the standalone application of the Bol Processor for MacOS (BolProcessor.app).
# Needs the Command Line Tools of Xcode (xcode-select --install), Internet to compile Apache the first time (build-apache.sh) and a php-fpm, by default that of Homebrew (brew install php).
#
#   ./build-standalone.sh                          builds dist/BolProcessor and dist/BolProcessor-macos.zip
#   PHP_FPM=/path/to/php-fpm ./build-standalone.sh       with another PHP-FPM
#   SIGN_IDENTITY="Developer ID Application" ./build-standalone.sh    signed with a certificate, ready to be notarized
#   SIGN_IDENTITY="Developer ID Application" NOTARY_PROFILE=bolprocessor ./build-standalone.sh    signed, notarized and stapled (see README.md)
#   TEST=1 DIST=/some/folder ./build-standalone.sh       with the commands of TestHook.swift, for tests only
#
# The zip is a template: its www folder holds only index.php and favicon.ico. BolProcessorInstaller.pkg
# (../macos-scripts/install_bolprocessor.sh) fills it from GitHub, and replaces BolProcessor.app at each update.
# 2026-12-15 - by Claude
# Copyright (c) 2026 by Bernard Bel and contributors. Part of the Bol Processor, BSD licence (License.txt at the root).
# Maintenance: see README.md in this folder.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
DIST="${DIST:-$HERE/dist}"
VERSION="${VERSION:-1.0}"
MINIMUM="${MINIMUM:-12.0}"                      # oldest MacOS accepted by the launcher
SIGN_IDENTITY="${SIGN_IDENTITY:--}"             # "-": no certificate (the installer removes the quarantine)
NOTARY_PROFILE="${NOTARY_PROFILE:-}"            # credentials saved by "xcrun notarytool store-credentials"; empty: not notarized
if [ -n "$NOTARY_PROFILE" ] && { [ "$SIGN_IDENTITY" = "-" ] || [ -n "${TEST:-}" ]; }; then
    echo "NOTARY_PROFILE needs SIGN_IDENTITY, and no TEST"; exit 1
fi
FOLDER="$DIST/BolProcessor"
APP="$FOLDER/BolProcessor.app"
RUNTIME="$APP/Contents/Resources/runtime"
ARCH="$(uname -m)"

for tool in swiftc codesign install_name_tool otool zip python3; do
    command -v "$tool" >/dev/null || { echo "Missing: $tool"; exit 1; }
done
if [ -z "${PHP_FPM:-}" ]; then
    command -v brew >/dev/null || { echo "Homebrew is missing: give the path of a php-fpm in PHP_FPM"; exit 1; }
    PHP_FPM="$(brew --prefix php)/sbin/php-fpm"
fi
[ -x "$PHP_FPM" ] || { echo "php-fpm not found: $PHP_FPM (brew install php)"; exit 1; }
EXTENSIONS="$(PHP_INI_SCAN_DIR= "$PHP_FPM" -n -m)"
for extension in curl fileinfo gd mbstring openssl zip posix session; do
    grep -qix "$extension" <<< "$EXTENSIONS" || { echo "Extension $extension is missing in $PHP_FPM"; exit 1; }
done
# Apache is compiled once (delete downloads/httpd to do it again)
[ -x "$HERE/downloads/httpd" ] || MINIMUM="$MINIMUM" "$HERE/build-apache.sh" "$HERE/downloads/httpd"

rm -rf "$FOLDER" "$DIST/BolProcessor-macos.zip" "$DIST/BolProcessor-macos.zip.sha256"
mkdir -p "$APP/Contents/MacOS" "$RUNTIME/php" "$RUNTIME/httpd" "$RUNTIME/conf" "$FOLDER/www"

echo "== Launcher ($ARCH, MacOS $MINIMUM or later)"
swiftc -swift-version 5 -O ${TEST:+-D BPTEST} -target "$ARCH-apple-macosx$MINIMUM" -o "$APP/Contents/MacOS/BolProcessor" "$HERE"/launcher/*.swift
sed -e "s/@VERSION@/$VERSION/" -e "s/@BUILD@/$(date +%Y%m%d)/" -e "s/@MINIMUM@/$MINIMUM/" "$HERE/launcher/Info.plist.in" > "$APP/Contents/Info.plist"
plutil -lint -s "$APP/Contents/Info.plist"
cp "$HERE/launcher/BolProcessor.icns" "$APP/Contents/Resources/"

echo "== PHP"
python3 "$HERE/bundle_php.py" "$PHP_FPM" "$RUNTIME/php"
cp "$HERE/downloads/httpd" "$HERE/downloads/mime.types" "$RUNTIME/httpd/"
cp "$HERE"/conf/*.in "$RUNTIME/conf/"
PHP_VERSION="$(env -i PHP_INI_SCAN_DIR= "$RUNTIME/php/php-fpm" -n -v | head -1)"

cat > "$FOLDER/www/index.php" <<'PHPEOF'
<?php
// Redirect to php/index.php with a 301 status code
header("Location: php/index.php", true, 301);
exit();
?>
PHPEOF
cp "$HERE/../php/pict/bp3_logo.ico" "$FOLDER/www/favicon.ico"
cp "$HERE/ReadMe-macos-standalone.txt" "$FOLDER/ReadMe.txt"
# The oldest MacOS for which each part was compiled
{
    echo "Bol Processor standalone application for MacOS, version $VERSION, built $(date -u +%Y-%m-%d) ($ARCH)"
    "$RUNTIME/httpd/httpd" -v | head -1
    echo "$PHP_VERSION"
    echo "Compiled for MacOS: launcher $MINIMUM, PHP $(otool -l "$RUNTIME/php/php-fpm" | awk '/minos/ {print $2; exit}')"
} > "$RUNTIME/VERSIONS.txt"

echo "== Signature ($SIGN_IDENTITY)"
xattr -cr "$APP"
OPTIONS=()
[ "$SIGN_IDENTITY" = "-" ] || OPTIONS=(--options runtime --timestamp)
sign() {  # shows the messages of codesign only if it fails
    local messages
    messages="$(codesign --force ${OPTIONS[@]+"${OPTIONS[@]}"} --sign "$SIGN_IDENTITY" "$@" 2>&1)" || { echo "$messages"; echo "Signature failed"; exit 1; }
}
# The entitlements of the launcher matter with a certificate: the hardened runtime refuses the audio input and AppleScript without them
sign "$RUNTIME"/php/lib/*.dylib "$RUNTIME/httpd/httpd"
sign --entitlements "$HERE/launcher/php.entitlements" "$RUNTIME/php/php-fpm"
sign --entitlements "$HERE/launcher/launcher.entitlements" "$APP"
codesign --verify --deep --strict "$APP"

make_zip() {
    ( cd "$DIST" && rm -f BolProcessor-macos.zip && zip -qry BolProcessor-macos.zip BolProcessor -x "*.DS_Store" && shasum -a 256 BolProcessor-macos.zip > BolProcessor-macos.zip.sha256 )
}

if [ -z "${TEST:-}" ]; then
    echo "== Zip"
    make_zip
    if [ -n "$NOTARY_PROFILE" ]; then
        echo "== Notarization (a few minutes)"
        # The status is read in the output, since notarytool may end without error when Apple refuses the file
        RESULT="$(xcrun notarytool submit "$DIST/BolProcessor-macos.zip" --keychain-profile "$NOTARY_PROFILE" --wait 2>&1)" || true
        echo "$RESULT"
        if ! grep -q "status: Accepted" <<< "$RESULT"; then
            rm -f "$DIST/BolProcessor-macos.zip" "$DIST/BolProcessor-macos.zip.sha256"
            echo "Not notarized, zip deleted. Reasons: xcrun notarytool log <id shown above> --keychain-profile $NOTARY_PROFILE"
            exit 1
        fi
        # The ticket is attached to the application, not to the zip, which is therefore made again
        xcrun stapler staple "$APP"
        spctl -a -vv "$APP"
        make_zip
    fi
    cat "$DIST/BolProcessor-macos.zip.sha256"
    echo "Upload dist/BolProcessor-macos.zip to https://bolprocessor.org/misc/ (read by BolProcessorInstaller.pkg)"
fi
cat "$RUNTIME/VERSIONS.txt"
du -sh "$APP"
