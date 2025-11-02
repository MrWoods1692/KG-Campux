#!/bin/bash

# 启动稿件审核系统（优化守护进程版本）
cd /www/wwwroot/kg.campux.svip10.com.cn/投稿/

# 检查是否已存在进程
if [ -f "post_audit.pid" ]; then
    PID=$(cat post_audit.pid)
    if ps -p $PID > /dev/null 2>&1; then
        echo "✅ 稿件审核系统已经在运行中 (PID: $PID)"
        echo "📊 最近日志:"
        tail -5 audit.log 2>/dev/null || echo "暂无日志"
        exit 0
    else
        echo "🔄 发现旧的PID文件，但进程不存在，清理后重新启动..."
        rm -f post_audit.pid
    fi
fi

# 检查可执行文件是否存在
if [ ! -f "./post_audit" ]; then
    echo "❌ 错误：未找到可执行文件 post_audit"
    echo "💡 请确保程序已编译并位于当前目录"
    exit 1
fi

# 设置权限
chmod +x ./post_audit

# 备份旧日志
if [ -f "audit.log" ]; then
    echo "📁 备份旧日志..."
    cp audit.log "audit.log.$(date +%Y%m%d_%H%M%S).bak" 2>/dev/null || true
fi

# 启动程序
echo "🚀 正在启动稿件审核系统..."
echo "$(date): 启动稿件审核系统" >> audit.log

nohup ./post_audit >> audit.log 2>&1 &

# 获取进程PID
PID=$!
echo $PID > post_audit.pid

# 等待进程启动
echo "⏳ 等待系统启动..."
for i in {1..10}; do
    if ps -p $PID > /dev/null 2>&1; then
        # 检查程序是否正常启动（通过检查日志或端口）
        if tail -n 5 audit.log 2>/dev/null | grep -q "启动成功\|启动完成\|listening\|started"; then
            break
        fi
    fi
    sleep 1
    echo -n "."
done
echo ""

# 检查是否启动成功
if ps -p $PID > /dev/null 2>&1; then
    echo "✅ 稿件审核系统启动成功 (PID: $PID)"
    echo "📝 日志文件: $(pwd)/audit.log"
    echo "🔍 实时日志: tail -f audit.log"
    echo "📊 启动日志:"
    tail -10 audit.log 2>/dev/null | while read line; do echo "   $line"; done
    echo "🛑 停止命令: ./stop.sh"
else
    echo "❌ 系统启动失败"
    echo "📋 错误日志:"
    tail -20 audit.log 2>/dev/null | while read line; do echo "   $line"; done
    rm -f post_audit.pid
    exit 1
fi