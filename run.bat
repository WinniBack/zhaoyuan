@echo off
chcp 65001 >nul
cd /d "%~dp0"

echo ============================================================
echo   兆远物流调度系统 启动
echo   主站          http://127.0.0.1:8501
echo   合作方联调    http://127.0.0.1:8502
echo ============================================================
echo.

if not exist "..\php81\php.exe" (
    echo [错误] 未找到便携 PHP：..\php81\php.exe
    pause
    exit /b 1
)

echo 正在启动主站 8501 ...
start "zylog-main-8501" /b "..\php81\php.exe" -S 127.0.0.1:8501 -t public

echo 正在启动合作方联调服务 8502 ...
start "zylog-bridge-8502" /b "..\php81\php.exe" -S 127.0.0.1:8502 -t "..\partner-zylog-bridge\public"

echo.
echo 两个服务已在后台运行。
echo   主站       http://127.0.0.1:8501/index.php
echo   合作方联调 http://127.0.0.1:8502/index.php
echo.
echo 关闭服务：在任务管理器中结束对应的 php.exe 进程，
echo           或在命令行执行 netstat -ano ^| findstr :8501 找到 PID 后 taskkill /PID ^<PID^> /F
echo.
pause
