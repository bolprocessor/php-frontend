Bol Processor - standalone application for Linux
================================================

Start the Bol Processor from the menu of your desktop, or with the program "BolProcessor" of this folder. XAMPP is not needed.
Close its last window to stop it.

The tabs open when you quit are opened again the next time.

Folders:
  www      the Bol Processor: interface, console (bp3), sources, resources, your projects (www/ctests...)
  logs     to read if something goes wrong: launcher.txt, apache_error.log, php_errors.log
  tmp      temporary files
  profile  settings of the browser windows
  runtime  configuration of the web server

Installation and updates: run install_standalone.sh again (https://bolprocessor.org/quick-install-linux/).
An update replaces the files of the distribution. It keeps your projects and settings.

If you move this folder, run install_standalone.sh with: --folder NEW_FOLDER

In a terminal:
  ./BolProcessor --check   shows the programs used
  ./BolProcessor --stop    stops the Bol Processor
