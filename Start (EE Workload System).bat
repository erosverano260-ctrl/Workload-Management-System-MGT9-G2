
@echo off
title PHP + BrowserSync Launcher
cd /d "%~dp0"

if not exist sessions mkdir sessions
set "SESS=%~dp0sessions"

set "PHP=php"
if exist C:\xampp\php\php.exe set "PHP=C:\xampp\php\php.exe"
if exist D:\xampp\php\php.exe set "PHP=D:\xampp\php\php.exe"
if exist E:\xampp\php\php.exe set "PHP=E:\xampp\php\php.exe"

where npx.cmd >nul 2>&1
if errorlevel 1 (
    set "BROWSERSYNC="
    echo npx.cmd was not found. Starting PHP only; install Node.js to enable BrowserSync.
) else (
    set "BROWSERSYNC=1"
)

echo Starting PHP Server...
start "PHP server" cmd /k ""%PHP%" -d session.save_path="%SESS%" -S localhost:8000"

timeout /t 2 /nobreak >nul

if defined BROWSERSYNC (
    echo Starting BrowserSync...
    start "BrowserSync" cmd /k npx.cmd browser-sync start --proxy localhost:8000 --no-ghost-mode --no-open --files "**/*.php, **/*.css, **/*.js"
)

echo Waiting for servers to initialize...
timeout /t 5 /nobreak >nul

echo Opening browser tabs...
if defined BROWSERSYNC (
    start "" "http://localhost:3000/admin/"
    start "" "http://127.0.0.1:3000/faculty/"
) else (
    start "" "http://localhost:8000/admin/"
    start "" "http://127.0.0.1:8000/faculty/"
)

echo.
if defined BROWSERSYNC (
    echo BrowserSync and PHP server are ready!
) else (
    echo PHP server is ready!
)
exit
