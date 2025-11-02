<?php
session_start();
// 检查是否已登录
if (isset($_COOKIE['user'])) {
    header('Location: ../main');
    exit;
}

// 获取错误信息
$registerErrors = $_SESSION['register_errors'] ?? [];
$loginErrors = $_SESSION['login_errors'] ?? [];

// 清除错误信息
unset($_SESSION['register_errors']);
unset($_SESSION['login_errors']);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
var _hmt = _hmt || [];
(function() {
  var hm = document.createElement("script");
  hm.src = "https://hm.baidu.com/hm.js?9e0e2be8880d936bdd3a2a198ba7fe8e";
  var s = document.getElementsByTagName("script")[0]; 
  s.parentNode.insertBefore(hm, s);
})();
</script>

<script src="./js/tailwind.min.js"></script>
<!-- 本地Tailwind CSS -->
<link href="./css/tailwind.min.css" rel="stylesheet">
<!-- 本地Font Awesome -->
<link href="./css/font-awesome.min.css" rel="stylesheet">
    <script>
        // 配置Tailwind自定义颜色
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#4F46E5', // 主色调：靛蓝色
                        secondary: '#EC4899', // 辅助色：粉色
                        neutral: '#64748B', // 中性色：石板灰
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
                box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.02);
            }
            .text-shadow {
                text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            }
            .transition-custom {
                transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .input-focus {
                @apply focus:ring-2 focus:ring-primary/50 focus:border-primary outline-none;
            }
            .btn-primary {
                @apply bg-primary text-white font-medium py-3 px-4 rounded-lg hover:bg-primary/90 transition-custom;
            }
            .toggle-checkbox:checked {
                @apply right-0 border-green-400;
                right: 0;
                border-color: #68D391;
            }
            .toggle-checkbox:checked + .toggle-label {
                @apply bg-green-400;
            }
        }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-50 to-purple-50 min-h-screen font-sans flex items-center justify-center p-4">
    <!-- 主内容区 -->
    <main class="w-full max-w-md">
        <!-- 页面标题 -->
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-primary/10 mb-4">
                <i class="fa fa-university text-primary text-3xl"></i>
            </div>
            <h2 class="text-[clamp(1.5rem,3vw,2rem)] font-bold text-gray-800 mb-2">校园墙</h2>
            <p class="text-gray-500">连接校园，分享生活</p>
        </div>

        <!-- 登录注册卡片 -->
        <div class="bg-white rounded-2xl card-shadow overflow-hidden">
            <!-- 选项卡导航 -->
            <div class="flex border-b">
                <button id="login-tab" class="flex-1 py-4 px-6 text-center font-medium text-primary border-b-2 border-primary">
                    <i class="fa fa-sign-in mr-2"></i>登录
                </button>
                <button id="register-tab" class="flex-1 py-4 px-6 text-center font-medium text-gray-500 hover:text-gray-700 transition-custom">
                    <i class="fa fa-user-plus mr-2"></i>注册
                </button>
            </div>

            <!-- 登录表单 -->
            <div id="login-form" class="p-6 md:p-8">
                <?php if (!empty($loginErrors)): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-6 animate-fade-in">
                        <ul class="list-disc list-inside">
                            <?php foreach ($loginErrors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="POST">
                    <input type="hidden" name="login_method" id="login-method" value="password">
                    
                    <div class="mb-5">
                        <label for="login-email" class="block text-gray-700 mb-2 font-medium">邮箱</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fa fa-envelope text-gray-400"></i>
                            </div>
                            <input type="email" id="login-email" name="email" 
                                class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                placeholder="请输入邮箱" required>
                        </div>
                    </div>

                    <!-- 密码登录方式 -->
                    <div id="password-login-fields">
                        <div class="mb-5">
                            <label for="login-password" class="block text-gray-700 mb-2 font-medium">密码</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa fa-lock text-gray-400"></i>
                                </div>
                                <input type="password" id="login-password" name="password" 
                                    class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                    placeholder="请输入密码" required>
                            </div>
                        </div>
                    </div>

                    <!-- 验证码登录方式 -->
                    <div id="code-login-fields" class="hidden">
                        <div class="mb-5">
                            <label for="login-verification-code" class="block text-gray-700 mb-2 font-medium">验证码</label>
                            <div class="flex space-x-3">
                                <div class="relative flex-1">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <i class="fa fa-key text-gray-400"></i>
                                    </div>
                                    <input type="text" id="login-verification-code" name="verification_code" 
                                        class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                        placeholder="验证码" required>
                                </div>
                                <button type="button" id="send-login-code" 
                                    class="whitespace-nowrap px-4 py-3 btn-primary">
                                    获取验证码
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- 登录方式切换 -->
                    <div class="mb-6 flex items-center justify-between">
                        <label class="inline-flex items-center cursor-pointer">
                            <div class="relative">
                                <input type="checkbox" id="toggle-login-method" class="sr-only toggle-checkbox">
                                <div class="w-11 h-6 bg-gray-200 rounded-full peer peer-checked:bg-primary peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all"></div>
                            </div>
                            <span class="ml-3 text-gray-700">切换登录方式</span>
                        </label>
                        <a href="./forget.html" class="text-primary hover:text-primary/80 text-sm transition-custom">忘记密码?</a>
                    </div>

                    <button type="submit" 
                        class="w-full btn-primary flex justify-center items-center">
                        <i class="fa fa-sign-in mr-2"></i>登录
                    </button>
                </form>
            </div>

            <!-- 注册表单 -->
            <div id="register-form" class="p-6 md:p-8 hidden">
                <?php if (!empty($registerErrors)): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-6 animate-fade-in">
                        <ul class="list-disc list-inside">
                            <?php foreach ($registerErrors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form action="register.php" method="POST">
                    <div class="mb-5">
                        <label for="register-email" class="block text-gray-700 mb-2 font-medium">邮箱</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fa fa-envelope text-gray-400"></i>
                            </div>
                            <input type="email" id="register-email" name="email" 
                                class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                placeholder="请输入邮箱" required>
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="register-verification-code" class="block text-gray-700 mb-2 font-medium">验证码</label>
                        <div class="flex space-x-3">
                            <div class="relative flex-1">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa fa-key text-gray-400"></i>
                                </div>
                                <input type="text" id="register-verification-code" name="verification_code" 
                                    class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                    placeholder="验证码" required>
                            </div>
                            <button type="button" id="send-register-code" 
                                class="whitespace-nowrap px-4 py-3 btn-primary">
                                获取验证码
                            </button>
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="register-username" class="block text-gray-700 mb-2 font-medium">用户名</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fa fa-user text-gray-400"></i>
                            </div>
                            <input type="text" id="register-username" name="username" 
                                class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                placeholder="请输入用户名" minlength="2" maxlength="20" required>
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 text-sm">
                                <span id="username-length">0/20</span>
                            </div>
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="register-password" class="block text-gray-700 mb-2 font-medium">密码</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fa fa-lock text-gray-400"></i>
                            </div>
                            <input type="password" id="register-password" name="password" 
                                class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                placeholder="请输入密码（至少6位）" minlength="6" required>
                        </div>
                    </div>

                    <div class="mb-5">
                        <label for="register-confirm-password" class="block text-gray-700 mb-2 font-medium">重复密码</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fa fa-lock text-gray-400"></i>
                            </div>
                            <input type="password" id="register-confirm-password" name="confirm_password" 
                                class="block w-full pl-10 pr-3 py-3 border border-gray-300 rounded-lg input-focus transition-custom"
                                placeholder="请再次输入密码" required>
                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center" id="password-match-indicator">
                                <!-- 密码匹配指示器将在这里显示 -->
                            </div>
                        </div>
                    </div>

                    <div class="mb-6">
                        <label class="block text-gray-700 mb-2 font-medium">上传头像</label>
                        <div class="flex items-center justify-center w-full">
                            <label for="avatar-upload" class="flex flex-col items-center justify-center w-full h-40 border-2 border-dashed border-gray-300 rounded-lg cursor-pointer bg-gray-50 hover:bg-gray-100 transition-custom">
                                <div class="flex flex-col items-center justify-center pt-5 pb-6">
                                    <i class="fa fa-cloud-upload text-3xl text-gray-400 mb-2"></i>
                                    <p class="mb-2 text-sm text-gray-500"><span class="font-semibold">点击上传</span> 或拖放文件</p>
                                    <p class="text-xs text-gray-500">支持JPG、PNG、GIF（最大5MB）</p>
                                </div>
                                <input id="avatar-upload" type="file" class="hidden" accept="image/*" />
                            </label>
                        </div>
                        <div id="avatar-preview-container" class="mt-4 hidden">
                            <p class="text-sm text-gray-700 mb-2">预览：</p>
                            <div class="relative w-32 h-32 rounded-full overflow-hidden border-2 border-gray-200">
                                <img id="avatar-preview" src="" alt="头像预览" class="w-full h-full object-cover">
                                <button type="button" id="remove-avatar" class="absolute top-1 right-1 bg-white/80 rounded-full p-1 hover:bg-white transition-custom">
                                    <i class="fa fa-times text-gray-600"></i>
                                </button>
                            </div>
                        </div>
                        <div id="avatar-upload-status" class="mt-2 text-sm hidden"></div>
                    </div>

                    <button type="submit" 
                        class="w-full btn-primary flex justify-center items-center">
                        <i class="fa fa-user-plus mr-2"></i>注册
                    </button>
                </form>
            </div>
        </div>

        <!-- 切换链接 -->
        <div class="mt-6 text-center">
            <p class="text-gray-600">
                <span id="toggle-text">还没有账号？</span>
                <button id="toggle-auth" class="text-primary font-medium hover:underline ml-1">立即注册</button>
            </p>
        </div>
    </main>

    <!-- JavaScript -->
    <script>
        // 获取DOM元素
        const loginTab = document.getElementById('login-tab');
        const registerTab = document.getElementById('register-tab');
        const loginForm = document.getElementById('login-form');
        const registerForm = document.getElementById('register-form');
        const toggleAuth = document.getElementById('toggle-auth');
        const toggleText = document.getElementById('toggle-text');
        const toggleLoginMethod = document.getElementById('toggle-login-method');
        const passwordLoginFields = document.getElementById('password-login-fields');
        const codeLoginFields = document.getElementById('code-login-fields');
        const loginMethodInput = document.getElementById('login-method');
        const loginVerificationCode = document.getElementById('login-verification-code');
        const loginPassword = document.getElementById('login-password');

        // 选项卡切换
        loginTab.addEventListener('click', function() {
            loginForm.classList.remove('hidden');
            registerForm.classList.add('hidden');
            loginTab.classList.add('text-primary', 'border-primary', 'border-b-2');
            loginTab.classList.remove('text-gray-500');
            registerTab.classList.remove('text-primary', 'border-primary', 'border-b-2');
            registerTab.classList.add('text-gray-500');
            updateToggleText();
        });

        registerTab.addEventListener('click', function() {
            registerForm.classList.remove('hidden');
            loginForm.classList.add('hidden');
            registerTab.classList.add('text-primary', 'border-primary', 'border-b-2');
            registerTab.classList.remove('text-gray-500');
            loginTab.classList.remove('text-primary', 'border-primary', 'border-b-2');
            loginTab.classList.add('text-gray-500');
            updateToggleText();
        });

        // 底部切换链接
        toggleAuth.addEventListener('click', function() {
            if (loginForm.classList.contains('hidden')) {
                loginTab.click();
            } else {
                registerTab.click();
            }
        });

        // 更新切换文本
        function updateToggleText() {
            if (loginForm.classList.contains('hidden')) {
                toggleText.textContent = '已有账号？';
                toggleAuth.textContent = '立即登录';
            } else {
                toggleText.textContent = '还没有账号？';
                toggleAuth.textContent = '立即注册';
            }
        }

        // 登录方式切换（密码/验证码）- 修复核心问题
        toggleLoginMethod.addEventListener('change', function() {
            if (this.checked) {
                // 切换到验证码登录
                passwordLoginFields.classList.add('hidden');
                codeLoginFields.classList.remove('hidden');
                loginMethodInput.value = 'code';
                
                // 为验证码字段添加required属性
                loginVerificationCode.required = true;
                // 移除密码字段的required属性
                loginPassword.required = false;
            } else {
                // 切换到密码登录
                passwordLoginFields.classList.remove('hidden');
                codeLoginFields.classList.add('hidden');
                loginMethodInput.value = 'password';
                
                // 移除验证码字段的required属性
                loginVerificationCode.required = false;
                // 为密码字段添加required属性
                loginPassword.required = true;
            }
        });

        // 用户名长度计数
        const usernameInput = document.getElementById('register-username');
        const usernameLengthIndicator = document.getElementById('username-length');

        if (usernameInput && usernameLengthIndicator) {
            usernameInput.addEventListener('input', function() {
                usernameLengthIndicator.textContent = `${this.value.length}/20`;
            });
        }

        // 密码匹配验证
        const passwordInput = document.getElementById('register-password');
        const confirmPasswordInput = document.getElementById('register-confirm-password');
        const passwordMatchIndicator = document.getElementById('password-match-indicator');

        function checkPasswordMatch() {
            if (!passwordInput || !confirmPasswordInput || !passwordMatchIndicator) return;

            if (passwordInput.value && confirmPasswordInput.value) {
                if (passwordInput.value === confirmPasswordInput.value) {
                    passwordMatchIndicator.innerHTML = '<i class="fa fa-check text-green-500"></i>';
                } else {
                    passwordMatchIndicator.innerHTML = '<i class="fa fa-times text-red-500"></i>';
                }
            } else {
                passwordMatchIndicator.innerHTML = '';
            }
        }

        if (passwordInput) passwordInput.addEventListener('input', checkPasswordMatch);
        if (confirmPasswordInput) confirmPasswordInput.addEventListener('input', checkPasswordMatch);

        // 验证码发送功能
        function setupCodeSender(buttonId, emailInputId) {
            const sendButton = document.getElementById(buttonId);
            const emailInput = document.getElementById(emailInputId);
            
            if (!sendButton || !emailInput) return;

            sendButton.addEventListener('click', function() {
                const email = emailInput.value.trim();
                
                if (!email) {
                    showToast('请输入邮箱地址', 'error');
                    return;
                }
                
                if (!isValidEmail(email)) {
                    showToast('请输入有效的邮箱地址', 'error');
                    return;
                }
                
                // 显示倒计时
                let countdown = 60;
                sendButton.disabled = true;
                sendButton.textContent = `重新发送(${countdown}s)`;
                sendButton.classList.add('opacity-70', 'cursor-not-allowed');
                
                const countdownInterval = setInterval(() => {
                    countdown--;
                    sendButton.textContent = `重新发送(${countdown}s)`;
                    
                    if (countdown <= 0) {
                        clearInterval(countdownInterval);
                        sendButton.disabled = false;
                        sendButton.textContent = '获取验证码';
                        sendButton.classList.remove('opacity-70', 'cursor-not-allowed');
                    }
                }, 1000);
                
                // 发送验证码请求
                fetch('captcha.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=send_code&email=${encodeURIComponent(email)}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'error') {
                        // 如果出错，重置按钮
                        clearInterval(countdownInterval);
                        sendButton.disabled = false;
                        sendButton.textContent = '获取验证码';
                        sendButton.classList.remove('opacity-70', 'cursor-not-allowed');
                        showToast(data.message, 'error');
                    } else {
                        showToast(data.message, 'success');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    clearInterval(countdownInterval);
                    sendButton.disabled = false;
                    sendButton.textContent = '获取验证码';
                    sendButton.classList.remove('opacity-70', 'cursor-not-allowed');
                    showToast('发送验证码失败，请稍后再试', 'error');
                });
            });
        }

        // 初始化验证码发送功能
        setupCodeSender('send-login-code', 'login-email');
        setupCodeSender('send-register-code', 'register-email');

        // 头像上传功能
        const avatarUpload = document.getElementById('avatar-upload');
        const avatarPreviewContainer = document.getElementById('avatar-preview-container');
        const avatarPreview = document.getElementById('avatar-preview');
        const avatarUploadStatus = document.getElementById('avatar-upload-status');
        const removeAvatar = document.getElementById('remove-avatar');

        if (avatarUpload) {
            avatarUpload.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (!file) return;
                
                // 检查文件类型
                const allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                if (!allowedTypes.includes(file.type)) {
                    showUploadStatus('只允许上传JPG、PNG或GIF格式的图片', 'error');
                    return;
                }
                
                // 检查文件大小（5MB）
                const maxSize = 5 * 1024 * 1024; // 5MB
                if (file.size > maxSize) {
                    showUploadStatus('文件大小不能超过5MB', 'error');
                    return;
                }
                
                // 显示上传中状态
                showUploadStatus('正在上传...', 'info');
                
                // 创建FormData对象
                const formData = new FormData();
                formData.append('avatar', file);
                
                // 上传文件到服务器
                fetch('upload_avatar.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        // 显示预览
                        avatarPreview.src = data.url;
                        avatarPreviewContainer.classList.remove('hidden');
                        showUploadStatus(data.message, 'success');
                    } else {
                        showUploadStatus(data.message, 'error');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showUploadStatus('上传失败，请稍后再试', 'error');
                });
            });
        }

        // 移除头像
        if (removeAvatar) {
            removeAvatar.addEventListener('click', function() {
                avatarPreview.src = '';
                avatarPreviewContainer.classList.add('hidden');
                avatarUploadStatus.classList.add('hidden');
                avatarUpload.value = '';
                
                // 清除会话中的临时头像
                fetch('upload_avatar.php?action=clear', {
                    method: 'GET'
                });
            });
        }

        // 显示上传状态
        function showUploadStatus(message, type) {
            if (!avatarUploadStatus) return;
            
            avatarUploadStatus.textContent = message;
            avatarUploadStatus.classList.remove('hidden', 'text-green-600', 'text-red-600', 'text-blue-600');
            
            if (type === 'success') {
                avatarUploadStatus.classList.add('text-green-600');
            } else if (type === 'error') {
                avatarUploadStatus.classList.add('text-red-600');
            } else {
                avatarUploadStatus.classList.add('text-blue-600');
            }
        }

        // 显示轻提示
        function showToast(message, type = 'info') {
            // 创建toast元素
            const toast = document.createElement('div');
            toast.className = `fixed bottom-4 left-1/2 transform -translate-x-1/2 px-4 py-3 rounded-lg text-white z-50 transition-all duration-300 opacity-0 translate-y-4`;
            
            // 设置不同类型的样式
            if (type === 'success') {
                toast.classList.add('bg-green-500');
                toast.innerHTML = `<i class="fa fa-check mr-2"></i>${message}`;
            } else if (type === 'error') {
                toast.classList.add('bg-red-500');
                toast.innerHTML = `<i class="fa fa-times mr-2"></i>${message}`;
            } else {
                toast.classList.add('bg-blue-500');
                toast.innerHTML = `<i class="fa fa-info mr-2"></i>${message}`;
            }
            
            // 添加到页面
            document.body.appendChild(toast);
            
            // 显示动画
            setTimeout(() => {
                toast.classList.remove('opacity-0', 'translate-y-4');
            }, 10);
            
            // 3秒后隐藏
            setTimeout(() => {
                toast.classList.add('opacity-0', 'translate-y-4');
                setTimeout(() => {
                    document.body.removeChild(toast);
                }, 300);
            }, 3000);
        }

        // 邮箱验证函数
        function isValidEmail(email) {
            const re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
            return re.test(email);
        }

        // 初始化页面
        document.addEventListener('DOMContentLoaded', function() {
            // 根据URL哈希自动切换选项卡
            if (window.location.hash === '#register') {
                registerTab.click();
            }
            
            // 初始化验证码字段的required属性
            loginVerificationCode.required = false;
        });
    </script>
</body>
</html>
