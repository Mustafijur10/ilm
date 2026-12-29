@echo off
rem Starts the API (port 8000), the message sender, the daily tasks and the website (port 3000). Start MySQL in XAMPP first.
set "PATH=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe;%PATH%"
rem Allows document uploads up to 25 MB.
set "PHP_INI_SCAN_DIR=%~dp0backend\php"
start "ILM API" /d "%~dp0backend" cmd /k php artisan serve --port=8000
start "ILM messages" /min /d "%~dp0backend" cmd /k php artisan queue:work
start "ILM tasks" /min /d "%~dp0backend" cmd /k php artisan schedule:work
start "ILM website" /d "%~dp0frontend" cmd /k npm run dev
echo Open http://localhost:3000 in your browser.
