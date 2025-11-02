#!/bin/bash

# 检查稿件审核系统状态
cd /www/wwwroot/kg.campux.svip10.com.cn/投稿/

echo "📋 稿件审核系统状态检查"
echo "📍 工作目录: $(pwd)"
echo "⏰ 检查时间: $(date)"

if [ -f "post_audit.pid" ]; then
    PID=$(cat post_audit.pid)
    if ps -p $PID > /dev/null 2>&1; then
        echo "✅ 稿件审核系统正在运行 (PID: $PID)"
        echo "📊 运行时间: $(ps -o etime= -p $PID 2>/dev/null || echo "未知")"
        echo "🎯 内存使用: $(ps -o rss= -p $PID 2>/dev/null | awk '{printf "%.1f MB", $1/1024}' || echo "未知")"
        echo ""
        echo "📜 最近日志 (最后20行):"
        echo "────────────────────────────────────"
        tail -20 audit.log 2>/dev/null || echo "暂无日志文件"
        echo "────────────────────────────────────"
    else
        echo "❌ PID文件存在但进程未运行"
        echo "🔄 清理无效的PID文件..."
        rm -f post_audit.pid
    fi
else
    echo "❌ 稿件审核系统未运行"
    echo "💡 使用 ./start.sh 启动系统"
    
    # 检查是否有僵尸进程
    ZOMBIE_PID=$(pgrep -f "post_audit" 2>/dev/null || true)
    if [ -n "$ZOMBIE_PID" ]; then
        echo "⚠️  发现未清理的进程: $ZOMBIE_PID"
        echo "💡 使用 ./stop.sh 清理进程"
    fi
fi

# 检查日志文件大小
if [ -f "audit.log" ]; then
    LOG_SIZE=$(du -h audit.log | cut -f1)
    echo ""
    echo "📁 日志文件大小: $LOG_SIZE"
fi