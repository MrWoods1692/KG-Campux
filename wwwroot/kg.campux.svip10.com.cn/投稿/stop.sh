#stop.sh
#!/bin/bash

# 停止稿件审核系统
cd /www/wwwroot/kg.campux.svip10.com.cn/投稿/

if [ ! -f "post_audit.pid" ]; then
    echo "❌ 未找到PID文件，系统可能未运行"
    exit 1
fi

PID=$(cat post_audit.pid)

if ps -p $PID > /dev/null 2>&1; then
    echo "正在停止稿件审核系统 (PID: $PID)..."
    kill $PID
    
    # 等待进程停止
    for i in {1..10}; do
        if ! ps -p $PID > /dev/null 2>&1; then
            break
        fi
        sleep 1
    done
    
    if ps -p $PID > /dev/null 2>&1; then
        echo "强制停止进程..."
        kill -9 $PID
    fi
    
    rm -f post_audit.pid
    echo "✅ 稿件审核系统已停止"
else
    echo "❌ 进程 $PID 不存在，清理PID文件"
    rm -f post_audit.pid
fi