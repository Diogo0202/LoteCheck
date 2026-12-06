@echo off
set "PATH=%LOCALAPPDATA%\Programs\LoteCheck\node-v24.23.0-win-x64;%LOCALAPPDATA%\Programs\DockerDesktop\resources\bin;%PATH%"
cd /d "%~dp0"
node --version
