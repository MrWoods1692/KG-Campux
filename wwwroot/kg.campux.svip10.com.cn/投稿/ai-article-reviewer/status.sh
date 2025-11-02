#!/bin/bash

# 检查稿件审核系统状态
cd /www/wwwroot/campux/投稿/

if [ -f "post_audit.pid" ]; then
    PID=$(cat post_audit.pid)
    if ps -p $PID > /dev/null 2>&1; then
        echo "✅ 稿件审核系统正在运行 (PID: $PID)"
        echo "📊 最近日志:"
        tail -10 audit.log 2>/dev/null || echo "暂无日志"
    else
        echo "❌ PID文件存在但进程未运行"
        rm -f post_audit.pid
    fi
else
    echo "❌ 稿件审核系统未运行"
fi