@echo off
setlocal
cd /d "%~dp0.." || exit /b 1
set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" set "PHP=php"
set "FROM=98d40fd921203a4e65606e54a6613922e235599b"
git cat-file -e "%FROM%^{commit}" 2>nul || set "FROM=8f67220f55f913123eea13552bc9727e939ee287"
set "TO="
for /f %%i in ('git rev-parse --verify HEAD') do set "TO=%%i"
if not defined TO goto fail
git show "%TO%:core/bootstrap.php" | findstr /L /C:"const CMS_VERSION = '3.5.24';" >nul || goto fail
set "OUT=%USERPROFILE%\Downloads\Arzamas-3.5.23-to-3.5.24.zip"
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
echo Build failed. Use the Arzamas 3.5.24 Git checkout, Git for Windows and PHP with ZIP.
pause
exit /b 1
