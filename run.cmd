@echo off
rem PowerShell ve cmd icin: run.sh betigini Git Bash ile calistirir.  Kullanim: .\run dev  (liste: .\run help)
setlocal
chcp 65001 >nul

set "BASH_EXE="
rem Git for Windows: ...\Git\cmd\git.exe yanindaki ...\Git\bin\bash.exe (WSL bash.exe degil)
for /f "delims=" %%G in ('where git 2^>nul') do if not defined BASH_EXE if exist "%%~dpG..\bin\bash.exe" set "BASH_EXE=%%~dpG..\bin\bash.exe"
if not defined BASH_EXE if exist "%ProgramFiles%\Git\bin\bash.exe" set "BASH_EXE=%ProgramFiles%\Git\bin\bash.exe"
if not defined BASH_EXE if exist "%LocalAppData%\Programs\Git\bin\bash.exe" set "BASH_EXE=%LocalAppData%\Programs\Git\bin\bash.exe"
if not defined BASH_EXE (
    echo Git Bash not found. Install Git for Windows: https://git-scm.com/download/win
    exit /b 1
)

"%BASH_EXE%" "%~dp0run.sh" %*
exit /b %ERRORLEVEL%
