# Standalone application of the Bol Processor for Linux

The launcher `BolProcessor` runs the Bol Processor on Linux without XAMPP. It is the counterpart of `BolProcessor.exe` on Windows (`../windows-standalone/`) and `BolProcessor.app` on MacOS (`../macos-standalone/`).

Users' documentation: https://bolprocessor.org/quick-install-linux/

How it works, for programmers: https://bolprocessor.org/tech-linux-standalone/

Copyright (c) 2026 by Bernard Bel and contributors. Distributed under the BSD licence of the Bol Processor (`License.txt` at the root).

## No package to build

Distributions differ too much for a ready-made application. `../linux-scripts/install_standalone.sh` compiles the launcher and the `bp3` console on the user's computer, and installs Apache and PHP with the package manager of the distribution.

This folder must therefore be in the `php-frontend` repository, with `../windows-standalone/launcher/open_tabs.h`: the installer takes both from there. Nothing is uploaded to bolprocessor.org except `linux-scripts.zip`.

## How it works

- **Folder:** `~/BolProcessor` or another one chosen by the user, holding the launcher, `runtime/`, `www/`, `logs/`, `tmp/`, `profile/`. `www` may be a link to another disk. The installer remembers the folder in `~/.config/bolprocessor/folder`.
- **Web server:** the Apache and `php-cgi` of the distribution, run as the user with the configuration of `tmp/`, only while the application is used. It listens only on `127.0.0.1`, from port 50000. The configuration in `/etc` is not read or changed.
- **Window:** the user's browser (Chrome, Chromium, Edge, Brave, Vivaldi or Firefox, the default one first), with a profile of its own. Browsers installed by snap or flatpak can only write in their own folder, so their profile is there.
- **End:** when the last window of this profile is closed, the launcher ends Apache, PHP and the programs of `Ended[]` (`bp3`, `csound`, `scsynth`, `sclang`), recognised by the variable `BOLPROCESSOR_FOLDER` of their environment.
- **After a crash:** Apache or PHP is started again (3 times at most). Programs left by a crash of the launcher are ended at once by the system, or at the next start.

The header of `launcher/BolProcessor.c` describes each step.

## Choices

- **`php-cgi` rather than PHP-FPM:** on Debian and Ubuntu, the package of PHP-FPM starts a service of the system. `php-cgi` exists everywhere and starts nothing.
- **`apache2-bin` rather than `apache2`** on Debian and Ubuntu: the same program without its service, which would take the port 80 of XAMPP.
- **Not the web server of `php -S`:** its processes may accept a request while they are busy with a performance, and it can't send parts of sound files.

- **SuperCollider with PipeWire:** `scsynth` gets PipeWire's JACK library (`scrt_linux_environment()` in `php/_scrt.php`), otherwise it starts a JACK server that takes the sound card from all programs. The installer offers to install this library.
- **No `--window-size`:** Chromium also applies it to the windows of `window.open()`. The first size is written in the new profile.

## Files

- `launcher/BolProcessor.c`: the launcher (C, no library other than libc).
- `conf/httpd.conf.in`, `conf/php.ini.in`: templates written to `tmp/` at each start. `LoadModule` lines whose file doesn't exist are left out, and PHP extensions that are installed but not enabled (Arch Linux) are added.
- `ReadMe-linux-standalone.txt`: copied to the folder of the application as `ReadMe.txt`, for users.

## Maintenance

- **New distribution:** packages are in `install_programs()` of the installer, folders of Apache in `list_missing()` and in `FindServer()` of the launcher. `BolProcessor --check` shows what is found.
- **New PHP extension used by the interface:** add it to `Extensions[]`, `list_missing()` and `install_programs()`.
- **Tabs opened again:** the list of pages is `PAGES` in `php/open_tabs.js`, shared with Windows.

## Tests

Without publishing anything, put three zip files named as those of GitHub (`bolprocessor-graphics-for-BP3.zip`, `php-frontend-master.zip`, `bp3-ctests-main.zip`, each holding the folder of the same name) in a folder, then:

```sh
bash install_standalone.sh --yes --from /folder/of/the/zips --no-start
```

Containers of Docker are enough for everything but sound and MIDI, which need a real computer. With Xvfb and a window manager (openbox), windows can be closed with `wmctrl`. Run the browser tests in one `dbus-run-session`: Firefox finds its other windows through D-Bus.
