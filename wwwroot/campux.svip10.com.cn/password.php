<?php
// 首先处理所有AJAX请求，在任何HTML输出之前
if ($_SERVER['REQUEST_METHOD'] === 'POST' && 
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' &&
    isset($_POST['action']) && $_POST['action'] === 'generate_hash') {
    
    // 启动输出缓冲
    ob_start();
    
    $response = ['success' => false, 'message' => ''];
    
    if (isset($_POST['inputText']) && !empty($_POST['inputText'])) {
        $input = $_POST['inputText'];
        $hash = password_hash($input, PASSWORD_DEFAULT);
        
        // 检测使用的算法
        if (strpos($hash, '$2y$') === 0 || strpos($hash, '$2a$') === 0) {
            $algorithm = 'bcrypt';
        } elseif (strpos($hash, '$argon2i$') === 0) {
            $algorithm = 'Argon2i';
        } elseif (strpos($hash, '$argon2id$') === 0) {
            $algorithm = 'Argon2id';
        } else {
            $algorithm = 'unknown';
        }
        
        $response = [
            'success' => true,
            'hash' => $hash,
            'algorithm' => $algorithm
        ];
    } else {
        $response['message'] = '请输入要哈希的文本';
    }
    
    // 清除缓冲区并设置JSON响应头
    ob_end_clean();
    header('Content-Type: application/json');
    // 输出JSON并立即终止脚本
    echo json_encode($response);
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="../js/tailwind.min.js"></script>
    <!-- 本地Tailwind CSS -->
    <link href="../css/tailwind.min.css" rel="stylesheet">
    <!-- 本地Font Awesome -->
    <link href="../css/font-awesome.min.css" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#4f46e5',
                        secondary: '#10b981',
                        neutral: '#1f2937',
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    <style type="text/tailwindcss">
        @layer utilities {
            .content-auto {
                content-visibility: auto;
            }
            .card-shadow {
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
            }
            .card-hover {
                transition: all 0.3s ease;
            }
            .card-hover:hover {
                transform: translateY(-5px);
                box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            }
            .input-focus {
                @apply focus:ring-2 focus:ring-primary/50 focus:border-primary focus:outline-none;
            }
            .btn-effect {
                @apply transition-all duration-300 transform hover:scale-[1.02] active:scale-[0.98];
            }
            .fade-in {
                animation: fadeIn 0.5s ease-in-out;
            }
            @keyframes fadeIn {
                from { opacity: 0; transform: translateY(10px); }
                to { opacity: 1; transform: translateY(0); }
            }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-gray-50 to-gray-100 min-h-screen font-sans">
    <!-- 返回按钮 -->
    <button 
        onclick="window.history.back()" 
        class="absolute top-6 left-6 bg-white/80 hover:bg-white text-neutral p-3 rounded-full shadow-md btn-effect z-10 backdrop-blur-sm"
        title="返回"
    >
        <i class="fa fa-arrow-left"></i>
    </button>

    <div class="container mx-auto px-4 py-16 max-w-3xl relative">
        <header class="text-center mb-10">
            <div class="inline-block p-3 bg-primary/10 rounded-full mb-4">
                <i class="fa fa-shield text-primary text-3xl"></i>
            </div>
            <h1 class="text-[clamp(1.8rem,5vw,2.8rem)] font-bold text-neutral mb-3">Password Hash生成器</h1>
            <p class="text-gray-600 text-lg max-w-xl mx-auto">输入文本，生成使用PHP password_hash()函数计算的哈希值</p>
        </header>

        <main>
            <div class="bg-white rounded-2xl p-6 md:p-8 card-shadow card-hover">
                <form id="hashForm" class="space-y-6">
                    <div>
                        <label for="inputText" class="block text-gray-700 font-medium mb-2">输入要哈希的文本：</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-500">
                                <i class="fa fa-key"></i>
                            </span>
                            <input 
                                type="text" 
                                id="inputText" 
                                name="inputText" 
                                required
                                class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg input-focus transition-all"
                                placeholder="请输入要计算哈希的文本"
                            >
                        </div>
                    </div>

                    <div>
                        <button 
                            type="submit" 
                            class="w-full bg-primary hover:bg-primary/90 text-white font-medium py-3 px-6 rounded-lg btn-effect flex items-center justify-center gap-2"
                        >
                            <i class="fa fa-calculator"></i>
                            <span>生成Hash值</span>
                        </button>
                    </div>
                </form>

                <!-- 结果显示区域 -->
                <div id="resultArea" class="mt-8 pt-6 border-t border-gray-200 hidden fade-in">
                    <h2 class="text-xl font-semibold text-neutral mb-4 flex items-center gap-2">
                        <i class="fa fa-shield text-secondary"></i>
                        生成的Hash值
                    </h2>
                    <div class="relative">
                        <textarea 
                            id="hashResult"
                            readonly 
                            class="w-full p-4 bg-gray-50 border border-gray-200 rounded-lg font-mono text-sm h-32 resize-none"
                        ></textarea>
                        <button 
                            onclick="copyToClipboard(this)" 
                            class="absolute top-3 right-3 bg-secondary/10 hover:bg-secondary/20 text-secondary p-2 rounded btn-effect"
                            title="复制到剪贴板"
                        >
                            <i class="fa fa-copy"></i>
                        </button>
                    </div>
                    <p id="algorithmInfo" class="text-gray-500 text-sm mt-2">
                        <i class="fa fa-info-circle"></i> 
                        使用算法: 
                    </p>
                </div>

                <!-- 加载指示器 -->
                <div id="loadingIndicator" class="mt-8 hidden text-center">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-t-2 border-b-2 border-primary"></div>
                    <p class="mt-2 text-gray-600">正在生成哈希值...</p>
                </div>

                <!-- 错误消息区域 -->
                <div id="errorMessage" class="mt-8 hidden p-4 bg-red-50 border border-red-100 rounded-lg text-red-600 text-sm">
                    <i class="fa fa-exclamation-circle mr-2"></i>
                    <span id="errorText"></span>
                </div>
            </div>

            <div class="mt-8 bg-blue-50 border border-blue-100 rounded-xl p-5 card-shadow">
                <h3 class="font-medium text-blue-800 mb-2 flex items-center gap-2">
                    <i class="fa fa-info-circle"></i>
                    关于password_hash()
                </h3>
                <p class="text-blue-700 text-sm">
                    password_hash() 是PHP的内置函数，用于创建密码的哈希值。它使用强哈希算法，
                    目前默认使用bcrypt。该函数会自动生成随机盐值，使每个哈希值都是唯一的，
                    即使输入的原始文本相同。
                </p>
            </div>
        </main>

        <footer class="mt-12 text-center text-gray-500 text-sm">
            <p>KG-Campux &copy; <?php echo date('Y'); ?></p>
        </footer>
    </div>

    <script>
        // 复制到剪贴板功能
        function copyToClipboard(button) {
            const textarea = button.previousElementSibling;
            textarea.select();
            document.execCommand('copy');
            
            // 显示复制成功的反馈
            const originalIcon = button.innerHTML;
            button.innerHTML = '<i class="fa fa-check"></i>';
            button.classList.remove('bg-secondary/10', 'hover:bg-secondary/20', 'text-secondary');
            button.classList.add('bg-green-100', 'text-green-600');
            
            setTimeout(() => {
                button.innerHTML = originalIcon;
                button.classList.remove('bg-green-100', 'text-green-600');
                button.classList.add('bg-secondary/10', 'hover:bg-secondary/20', 'text-secondary');
            }, 2000);
        }

        // 表单提交处理（无刷新）
        document.getElementById('hashForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const inputText = document.getElementById('inputText').value.trim();
            if (!inputText) return;
            
            // 显示加载指示器，隐藏结果和错误消息
            document.getElementById('loadingIndicator').classList.remove('hidden');
            document.getElementById('resultArea').classList.add('hidden');
            document.getElementById('errorMessage').classList.add('hidden');
            
            // 创建FormData对象
            const formData = new FormData();
            formData.append('inputText', inputText);
            formData.append('action', 'generate_hash'); // 明确的动作标识
            
            // 发送AJAX请求
            fetch('', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP错误状态: ${response.status}`);
                }
                // 尝试解析JSON
                return response.json().catch(error => {
                    // 如果解析失败，获取原始文本查看问题
                    return response.text().then(text => {
                        console.error('无效的JSON响应:', text);
                        throw new Error('服务器返回了无效的响应格式');
                    });
                });
            })
            .then(data => {
                // 隐藏加载指示器
                document.getElementById('loadingIndicator').classList.add('hidden');
                
                if (data.success) {
                    // 显示结果
                    document.getElementById('hashResult').value = data.hash;
                    document.getElementById('algorithmInfo').innerHTML = 
                        `<i class="fa fa-info-circle"></i> 使用算法: ${data.algorithm}`;
                    document.getElementById('resultArea').classList.remove('hidden');
                } else {
                    // 显示错误消息
                    document.getElementById('errorText').textContent = data.message || '生成哈希值失败';
                    document.getElementById('errorMessage').classList.remove('hidden');
                }
            })
            .catch(error => {
                console.error('请求错误:', error);
                document.getElementById('loadingIndicator').classList.add('hidden');
                document.getElementById('errorText').textContent = '生成哈希值时出错: ' + error.message;
                document.getElementById('errorMessage').classList.remove('hidden');
            });
        });

        // 页面加载时聚焦到输入框
        document.addEventListener('DOMContentLoaded', () => {
            document.getElementById('inputText').focus();
        });
    </script>
</body>
</html>
    