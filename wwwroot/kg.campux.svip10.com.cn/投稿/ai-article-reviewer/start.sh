#!/bin/bash

# 启动稿件审核系统（守护进程版本）
cd /www/wwwroot/campux/投稿/
./post_audit

# 检查是否已存在进程
if [ -f "post_audit.pid" ]; then
    PID=$(cat post_audit.pid)
    if ps -p $PID > /dev/null 2>&1; then
        echo "稿件审核系统已经在运行中 (PID: $PID)"
        exit 1
    else
        echo "发现旧的PID文件，但进程不存在，清理后重新启动..."
        rm -f post_audit.pid
    fi
fi

# 启动程序
echo "正在启动稿件审核系统..."
nohup ./target/debug/post_audit > audit.log 2>&1 &

# 等待进程启动
sleep 2

# 检查是否启动成功
if [ -f "post_audit.pid" ]; then
    PID=$(cat post_audit.pid)
    if ps -p $PID > /dev/null 2>&1; then
        echo "✅ 稿件审核系统已启动 (PID: $PID)"
        echo "📝 日志文件: audit.log"
        echo "🔍 查看日志: tail -f audit.log"
        echo "🛑 停止系统: ./stop_daemon.sh"
    else
        echo "❌ 系统启动失败，请检查日志"
        exit 1
    fi
else
    echo "❌ 系统启动失败，未找到PID文件"
    exit 1
fi