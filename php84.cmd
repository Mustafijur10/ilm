@echo off
rem Opens a terminal that uses PHP 8.4 instead of XAMPP's PHP 8.2.
set "PATH=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe;%PATH%"
cd /d "%~dp0backend"
php -v
cmd /k
