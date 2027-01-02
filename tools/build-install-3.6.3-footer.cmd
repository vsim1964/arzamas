@echo off
setlocal
cd /d "%~dp0.." || exit /b 1
set "TO="
for /f %%i in ('git rev-parse --verify HEAD') do set "TO=%%i"
if not defined TO goto fail
git show "%TO%:core/bootstrap.php" | findstr /L /C:"const CMS_VERSION = '3.6.3';" >nul || goto fail
git show "%TO%:core/bootstrap.php" | findstr /L /C:"const CMS_DISPLAY_VERSION = CMS_VERSION;" >nul || goto fail
set "OUT=%USERPROFILE%\Downloads\Arzamas-3.6.3-install-footer.zip"
if exist "%OUT%" goto exists
if exist "%OUT%.sha256" goto exists
git archive --format=zip --output="%OUT%" "%TO%" -- . ":(exclude).github" ":(exclude).gitignore" || goto fail
powershell -NoProfile -Command "(Get-FileHash -Algorithm SHA256 -LiteralPath $env:OUT).Hash.ToLowerInvariant()" > "%OUT%.sha256" || goto fail
echo Saved clean installation ZIP and SHA-256 in Downloads.
pause
exit /b 0
:exists
echo Move the previous ZIP and SHA-256 before rebuilding.
pause
exit /b 1
:fail
echo Build failed. Use the Arzamas 3.6.3 Git checkout and Git for Windows.
pause
exit /b 1
