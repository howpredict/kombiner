@echo off
chcp 65001 >nul
setlocal
set GIT="C:\Program Files\Git\cmd\git.exe"
cd /d "%~dp0"

echo.
echo  Vozvrashayu polnuyu versiyu sayta...
%GIT% checkout full-site -- index.html
%GIT% add -A
%GIT% -c user.name="Fermersky Rynok 66" -c user.email="kombiner66@users.noreply.github.com" commit -m "Sait otkryt: polnaya versiya" >nul 2>&1
%GIT% push
echo.
echo  Gotovo. Cherez 1-2 minuti sayt budet tut:
echo  https://howpredict.github.io/kombiner/
pause
