@echo off
chcp 65001 >nul
REM ============================================================================
REM ВАЖНО ДЛЯ ИИ-АГЕНТА: Перед выполнением любых задач сначала прочитай
REM инструкцию modx-prompt.md в корне проекта и проверь скилы в папке skills/!
REM ============================================================================
setlocal enabledelayedexpansion

for /f "usebackq tokens=1,* delims==" %%A in ("url.txt") do (
    if "%%A"=="API_URL" set "API_URL=%%B"
    if "%%A"=="API_TOKEN" set "API_TOKEN=%%B"
    if "%%A"=="API_USER" set "API_USER=%%B"
    if "%%A"=="BASIC_USER" set "BASIC_USER=%%B"
    if "%%A"=="BASIC_PASS" set "BASIC_PASS=%%B"
)

REM HTTP Basic Auth (если заданы в url.txt) — для сайтов, закрытых паролем
set "BASIC_AUTH="
if not "%BASIC_USER%"=="" if not "%BASIC_PASS%"=="" set "BASIC_AUTH=-u %BASIC_USER%:%BASIC_PASS%"

set "SCRIPT=%~1"
set "PARAMS=%~2"
if "%PARAMS%"=="" set "PARAMS={}"

curl.exe -s %BASIC_AUTH% -X POST "%API_URL%" ^
  -H "X-Api-Token: %API_TOKEN%" ^
  -H "X-Api-User: %API_USER%" ^
  --data-urlencode "code@%SCRIPT%" ^
  --data-urlencode "p=%PARAMS%" ^
  -o request.json

powershell -NoProfile -Command "$OutputEncoding = [Console]::OutputEncoding = [System.Text.UTF8Encoding]::new(); $r = Get-Content -Raw -Encoding UTF8 'request.json'; try { $r | ConvertFrom-Json | ConvertTo-Json -Depth 10 } catch { $r }"
