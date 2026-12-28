@echo off
rem Starts the API (port 8000) and the website (port 3000). Start MySQL in XAMPP first.
set "PATH=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe;%PATH%"
start "ILM API" /d "%~dp0backend" cmd /k php artisan serve --port=8000
start "ILM website" /d "%~dp0frontend" cmd /k npm run dev
echo Open http://localhost:3000 in your browser.
