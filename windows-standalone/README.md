# Standalone application of the Bol Processor for Windows

`BolProcessor.exe` runs the Bol Processor on Windows without MAMP or XAMPP. It is the Windows counterpart of `BolProcessor.app` on MacOS.

Users' documentation: https://bolprocessor.org/quick-install-windows/

Copyright (c) 2026 by Bernard Bel and contributors. Distributed under the BSD licence of the Bol Processor (`License.txt` at the root). Apache httpd (Apache License 2.0) and PHP (PHP License 3.01) are downloaded by the build script and keep their own licences in `runtime\apache` and `runtime\php`.

## How it works

- **Web server:** Apache httpd 2.4 for Windows x64 of [Apache Lounge](https://www.apachelounge.com/download/), with the thread-safe PHP of [windows.php.net](https://windows.php.net/download/) as an Apache module. It runs as the user, like XAMPP, and listens only on `127.0.0.1`, from port 50000.
- **Window:** an ordinary window of Microsoft Edge with a profile of its own (`profile\`). Google Chrome is used if Edge is missing; otherwise the default browser, with a message box to stop.
- **End:** when the last window of that profile is closed, the launcher stops Apache and the programs it started that hold ports or audio devices.

The header of `launcher/BolProcessor.c` describes each step.

## Files

- `launcher/BolProcessor.c`: the launcher (C, MinGW-w64, no dependency).
- `launcher/open_tabs.h`: the tabs to open again at the start (standard C, can be tested on any system).
- `launcher/BolProcessor.rc`, `BolProcessor.manifest`: icon, version information, DPI awareness, UTF-8.
- `launcher/make_ico.py`: makes `BolProcessor.ico` from the logo `php/pict/BP3-logo.png`.
- `conf/httpd.conf.in`, `conf/php.ini.in`: templates written by the launcher at each start (`@ROOT@`, `@PORT@`, `@TIMEZONE@`).
- `ReadMe-windows-standalone.txt`: copied to the package as `ReadMe.txt`, for users.
- `build-standalone.sh`: builds the package.

Not submitted (lines of the top-level `.gitignore` of the `php-frontend` repository): `downloads/` (PHP, Apache, CA certificates), `dist/` (the package), `launcher/build/`.

## Build

On MacOS (`brew install mingw-w64`) or Linux (`mingw-w64` package), with `curl`, `unzip`, `zip` and `python3`:

```sh
./build-standalone.sh
```

The script downloads the latest PHP of the branch `PHP_BRANCH` (8.5 by default) and the latest Apache, checks their SHA-256, and makes `dist/BolProcessor-windows.zip`.

Upload that zip to https://bolprocessor.org/misc/. `BolProcessorInstaller.exe` (`../windows-scripts/installer.ps1`) downloads it, installs it in `%USERPROFILE%\BolProcessor`, and fills its `www\` folder from GitHub, as it fills `htdocs\bolprocessor` for MAMP.

## Maintenance

Build again from time to time, to get the security updates of Apache, PHP and the CA certificates. The script stops or warns when something changed that needs other changes.

#### New Visual Studio version of Apache Lounge

Apache Lounge builds Apache with a version of Visual Studio (`VS18` in `httpd-2.4.72-261209-Win64-VS18.zip`). Each version needs a minimum version of the Microsoft Visual C++ runtime: 14.50 for VS18.

The script stops if the version is not `EXPECTED_VS`. Then:

1. Find the minimum runtime of the new version: Apache Lounge's download page names the Visual C++ Redistributable it needs, and `objdump -p` on the new `httpd.exe` doesn't show it (the DLL keeps the name `vcruntime140.dll`).
2. Change the test `Minor -ge 50` of `Test-VCRuntime` in `../windows-scripts/installer.ps1`.
3. Change `EXPECTED_VS` in `build-standalone.sh`.
4. Rebuild `BolProcessorInstaller.exe` (`../windows-scripts/create-installer.txt`).

#### Other Microsoft runtime DLLs

The launcher checks that Windows can load `vcruntime140.dll` before starting Apache, since Apache and PHP import it.

The script lists the Microsoft runtime DLLs imported by the files actually loaded (Apache, its modules, PHP and its extensions). It warns if one other than `vcruntime140.dll` appears, e.g. `msvcp140.dll` because a new extension is used. Then add it to the check of `BolProcessor.c` (search `vcruntime140.dll`). The Visual C++ Redistributable installed by `installer.ps1` contains all of them.

#### New PHP version

- **New branch (e.g. 8.6):** change `PHP_BRANCH`. Check the deprecation warnings: `_basic_tasks.php` sets `error_reporting(E_ALL)`, so they are shown on top of the pages (e.g. `curl_close()` in PHP 8.5).
- **PHP 9:** the Apache module will no longer be `php8apache2_4.dll`. The script stops if it is missing; change its name in the script and in `conf/httpd.conf.in`.
- **Extensions:** the script stops if one of the extensions of `conf/php.ini.in` is missing. To add one, add a line `extension = NAME` there.

#### New Apache modules

To load another module, add its `LoadModule` line to `conf/httpd.conf.in`. The runtime check above follows it.

#### Microsoft Edge or Google Chrome

The launcher gives the browser these options: `--user-data-dir`, `--new-window`, `--no-first-run`, `--no-default-browser-check`, `--disable-sync`, `--hide-crash-restore-bubble`, and `--window-size`, `--window-position` for a new profile. If a new version of Edge shows a welcome page or a sign-in prompt in the application's windows, look for a new option.

The launcher finds Edge and Chrome in the `App Paths` of the registry, then in their usual folders.

#### Interface

`php/popup_size.js` gives the windows opened by the interface the size they ask for. Edge opened them maximized. It is loaded only in this application (`BOLPROCESSOR_STANDALONE`, set by `conf/httpd.conf.in`).

#### Tabs opened again

`php/open_tabs.js` tells `php/open_tabs.php` when a page opens or closes in a tab. The list is in `tmp\open_tabs.txt`, and the launcher reads it at the next start, then gives the addresses to the browser.

Edge's own session restore is not used: it would open the performance windows again, and play again.

To restore a new page of the interface, add it to `PAGES` in `php/open_tabs.js`. Its address must be enough to display it.

## Testing without Windows

The whole cycle can be run under Wine 9 (x86_64 Linux in Docker, Rosetta turned off: it crashes Wine) with Microsoft's `vcruntime140.dll` copied to `system32` (Wine's own is refused by PHP) and a stand-in `msedge.exe` fetching pages.

Under Wine, Apache's worker process never gets its listening socket from the main process. For that test, build the launcher with `-DHTTPD_EXTRA_ARGS=L" -X"` (a single process) and a longer wait, `-DSERVER_WAIT_MS=420000`, since emulation is slow.
