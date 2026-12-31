@echo off
setlocal
cd /d "%~dp0.." || exit /b 1
set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" set "PHP=php"
set "FROM=d4ce6ac50cbd4705f17f9cdeb3005b6b6efd9a8a"
set "TO="
for /f %%i in ('git rev-parse --verify HEAD') do set "TO=%%i"
if not defined TO goto fail
git show "%TO%:core/bootstrap.php" | findstr /L /C:"const CMS_VERSION = '3.5.16';" >nul || goto fail
set "OUT=%USERPROFILE%\Downloads\Arzamas-3.5.15-to-3.5.16.zip"
if exist "%OUT%" goto exists
if exist "%OUT%.sha256" goto exists
"%PHP%" tools\build-update.php "%FROM%" "%TO%" "%OUT%" || goto fail
"%PHP%" -r "echo hash_file('sha256',$argv[1]),PHP_EOL;" "%OUT%" > "%OUT%.sha256" || goto fail
echo Saved ZIP and SHA-256 in Downloads.
pause
exit /b 0
:exists
echo Move the previous ZIP and SHA-256 out of Downloads before rebuilding.
pause
exit /b 1
:fail
echo Build failed. Use the Arzamas 3.5.16 Git checkout, Git for Windows and PHP with ZIP.
pause
exit /b 1
