# Standalone application of the Bol Processor for MacOS

`BolProcessor.app` runs the Bol Processor on MacOS without MAMP or XAMPP. It is the counterpart of `BolProcessor.exe` on Windows (`../windows-standalone/`). It replaces the former `BolProcessor.app` based on PHP Desktop, which contained the `www` folder.

Users' documentation: https://bolprocessor.org/quick-install-macos/

Copyright (c) 2026 by Bernard Bel and contributors. Distributed under the BSD licence of the Bol Processor (`License.txt` at the root). PHP (PHP License 3.01) and the libraries copied with it keep their own licences.

## How it works

- **Folder:** `BolProcessor`, in the place chosen during the installation (home folder, `/Applications`, an external disk...), holding `BolProcessor.app`, `www/`, `logs/` and `tmp/`. The application looks for `www` next to itself, then in the last folder used, `~/BolProcessor` and `/Applications/BolProcessor`. It may therefore be moved alone.
- **`www` on another disk:** *File > Move ‘www’ to Another Place…* stops the server, moves the files, replaces `www` by a symbolic link, and starts the application again. `logs/` and `tmp/` stay. A link made by hand works the same way, and the installer follows it.
- **Disk not connected:** the application and the installer ask to connect it. They never use or make another installation in its place.
- **Web server:** the Apache and the PHP-FPM of the application, run as the user. It listens only on `127.0.0.1`, from port 50000. PHP is reached through a socket in the temporary folder of the user.
- **Windows:** the web engine of MacOS (`WKWebView`) with the tabs of MacOS. No web browser is needed. `window.open()` with a size opens a window without tabs, other links open a tab, and other websites open in the user's browser.
- **End:** closing the last window quits. The application stops Apache, PHP and the programs of `Server.ended` (`bp`, `csound`, `scsynth`, `sclang`) started from its folder, recognised by the variable `BOLPROCESSOR_FOLDER` of their environment.
- **After a crash:** Apache or PHP is started again (3 times at most). Programs left by a crash of the application are ended at the next start.

Nothing is written in `BolProcessor.app`: its signature stays valid, and an update replaces it entirely.

## Files

- `launcher/main.swift`: start, menus.
- `launcher/Location.swift`: finding the folder, moving `www`.
- `launcher/Server.swift`: Apache and PHP.
- `launcher/Browser.swift`: windows, tabs, dialogs, downloads.
- `launcher/OpenTabs.swift`: the tabs opened again at the next start.
- `launcher/TestHook.swift`: commands for tests, only compiled with `TEST=1`.
- `launcher/Info.plist.in`, `BolProcessor.icns`, `php.entitlements`. `BolProcessor.icns` is made by `make_icns.swift` from the logo `php/pict/BP3-logo.png`, only when the logo changes.
- `conf/*.in`: templates of the configuration, written in `tmp/` at each start.
- `build-apache.sh`: compiles Apache.
- `bundle_php.py`: copies PHP-FPM and the libraries it needs.
- `ReadMe-macos-standalone.txt`: copied to the package as `ReadMe.txt`, for users.
- `build-standalone.sh`: builds the package.

Not submitted (add to the top-level `.gitignore`): `dist/`, `downloads/`.

## Build

On MacOS, with the Command Line Tools of Xcode and `brew install php`:

```sh
./build-standalone.sh
```

It makes `dist/BolProcessor-macos.zip`, to be uploaded to https://bolprocessor.org/misc/. `BolProcessorInstaller.pkg` (`../macos-scripts/install_bolprocessor.sh`) downloads it and fills `www` from GitHub.

#### Signature

By default the application has no certificate ("ad hoc" signature). This is enough with the installer, whose downloads are not in quarantine.

With a certificate, the application can also be distributed directly, and MacOS recognises it from one version to the next when it applies the permissions given by the user.

Save the credentials of the notarization in the keychain, once (the command asks for the Apple ID, an app-specific password and the team ID):

```sh
xcrun notarytool store-credentials bolprocessor
```

Then build, sign, notarize and staple the application:

```sh
SIGN_IDENTITY="Developer ID Application" NOTARY_PROFILE=bolprocessor ./build-standalone.sh
```

The zip is made again after stapling. If Apple refuses it, the zip is deleted and the script stops. Without `NOTARY_PROFILE`, the application is only signed.

A certificate turns on the *hardened runtime*, which blocks some actions unless they are declared as entitlements: `launcher/launcher.entitlements` (audio input, AppleScript) and `launcher/php.entitlements` (code compiled in memory). After a change, test real-time MIDI, Csound, SuperCollider, a robot, the AI agent's terminal and `www` on an external disk with the signed application.

## Maintenance

#### Processor and version of MacOS

The package runs on the type of processor of the Mac that built it. `runtime/VERSIONS.txt` gives the MacOS for which each part was compiled.

The PHP of Homebrew is compiled for recent versions of MacOS only. To support older ones, or Intel processors, give another PHP-FPM:

```sh
PHP_FPM=/path/to/php-fpm ./build-standalone.sh
```

It needs the extensions curl, fileinfo, gd, mbstring, openssl, posix, session and zip, built in. For Intel processors, the launcher, Apache and the `bp` console must also be compiled for them.

This is not planned: older versions of MacOS and Intel Macs use the Bol Processor with MAMP. On Intel Macs, users compile the console after the installation and after each update, because the installer supplies it for Apple silicon.

#### White pages

A white page means that PHP crashed: see `logs/php-fpm.log` and `~/Library/Logs/DiagnosticReports/php-fpm*.ips`. The launcher sets `OBJC_DISABLE_INITIALIZE_FORK_SAFETY=YES`, without which MacOS ends a PHP process that uses the Internet. After any change, test a page that uses the Internet (`curl`, `file_get_contents`) several times.

#### New PHP version

`brew upgrade php`, then build again. Do it from time to time for security updates. Check the deprecation warnings, which are shown on top of the pages.

#### Apache

`build-apache.sh` compiles it from its sources, once: the result is kept in `downloads/`. For a new version, change the numbers on top of this script, delete `downloads/httpd` and build again. Do it from time to time for security updates.

The Apache of MacOS (`/usr/sbin/httpd`) can't be used: the permissions given to `BolProcessor.app` don't apply to it, so it can't read an external disk. Disk images don't show this problem: test on a real disk.

#### Tabs opened again

To restore a new page of the interface, add it to `pages` in `launcher/OpenTabs.swift`, and to `PAGES` in `php/open_tabs.js` for Windows. Its address must be enough to display it.

## Tests

```sh
TEST=1 DIST=/some/folder ./build-standalone.sh
```

Then fill `/some/folder/BolProcessor/www` with a copy of the interface and start the application. `launcher/TestHook.swift` lists the commands, written to `tmp/test_in.txt`.

To test another disk, use disk images with a space or an accent in their names (`hdiutil create -size 700m -fs ExFAT -volname "BP exFAT" ex.dmg`), detached to simulate a disk that is not connected.

 Never distribute this build.
