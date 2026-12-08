#!/usr/bin/env bash
# 兆远物流调度系统 - 启动脚本
# 同时启动主站（8501）与合作方轨迹联调网关（8502），仅绑定回环地址

set -e

cd "$(dirname "$0")"

php_bin="../php81/php.exe"

echo "============================================================"
echo "  兆远物流调度系统 启动"
echo "  主站          http://127.0.0.1:8501"
echo "  合作方联调    http://127.0.0.1:8502"
echo "============================================================"
echo

if [ ! -f "$php_bin" ]; then
    echo "[错误] 未找到便携 PHP：$php_bin"
    exit 1
fi

"$php_bin" -S 127.0.0.1:8501 -t public &
MAIN_PID=$!
echo "主站已启动，PID ${MAIN_PID}"

"$php_bin" -S 127.0.0.1:8502 -t "../partner-zylog-bridge/public" &
BRIDGE_PID=$!
echo "合作方联调服务已启动，PID ${BRIDGE_PID}"

echo
echo "按 Ctrl+C 停止全部服务。"

trap 'kill ${MAIN_PID} ${BRIDGE_PID} 2>/dev/null; exit 0' INT TERM

wait
