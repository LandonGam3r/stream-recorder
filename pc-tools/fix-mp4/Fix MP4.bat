@echo off
rem Stream Recorder - Fix MP4: drag a recording folder (or your whole recordings folder, or one video.mp4) onto this file.
setlocal
cd /d "%~dp0"
set PY=python
where py >nul 2>nul && set PY=py -3
if "%~1"=="" (
  echo.
  echo  Drag a recording folder, your whole recordings folder, or one video.mp4 onto "Fix MP4.bat".
  echo  Fragmented MP4s get a normal index, so MPC-HC, VLC and the Windows player open them quickly
  echo  and show the right length. The video itself is not changed; "py fix_mp4.py --undo FILE" puts a file back.
  echo.
  pause
  exit /b
)
%PY% fix_mp4.py %*
echo.
pause
