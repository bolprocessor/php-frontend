Bol Processor - standalone application for Windows
==================================================

Start the Bol Processor with BolProcessor.exe (or its shortcut on the desktop or in the Start menu).
No MAMP or XAMPP is needed: the application contains its own web server (Apache) and PHP.

The interface opens in a window of Microsoft Edge (or Google Chrome if Edge is missing) with a profile
of its own. Close all the windows of the Bol Processor to stop it. Starting BolProcessor.exe again while
it runs opens one more window.
The tabs open when you quit are opened again the next time.

Folders:
  www\       the Bol Processor: interface, console (bp.exe), your projects (www\ctests...)
  runtime\   Apache and PHP, replaced by each update
  logs\      apache_error.log, php_errors.log and launcher.txt, to read if something goes wrong
  profile\   the browser profile of the application's windows
  tmp\       temporary files of PHP

Installation and updates: BolProcessorInstaller.exe (https://bolprocessor.org/check-bp3/).
It needs the Microsoft Visual C++ Redistributable (x64), which the installer adds if it is missing.
