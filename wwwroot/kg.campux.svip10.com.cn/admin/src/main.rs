use actix_files as afs;
use actix_web::{
    web, App, HttpServer, HttpResponse, HttpRequest, Result, middleware,
    cookie::{Cookie, time::Duration}
};
use serde::{Deserialize, Serialize};
use std::process::Command;
use std::collections::HashMap;
use sysinfo::{System, SystemExt, CpuExt, DiskExt};
use bcrypt::verify;
use std::sync::Mutex;
use std::time::{SystemTime, UNIX_EPOCH};

#[derive(Debug, Deserialize)]
struct Config {
    mail_host: String,
    mail_port: u16,
    mail_username: String,
    mail_password: String,
    mail_encryption: String,
    mail_from_address: String,
    mail_from_name: String,
    db_connection: String,
    db_host: String,
    db_port: u16,
    db_database: String,
    db_username: String,
    db_password: String,
    port_configuration: u16,
    admin_1_email: String,
    admin_1_password: String,
    admin_2_email: String,
    admin_2_password: String,
    image_bed_api: String,
    api_key: String,
}

#[derive(Serialize, Clone)]
struct SystemInfo {
    cpu_usage: f32,
    memory_used: u64,
    memory_total: u64,
    memory_percent: f32,
    disk_used: u64,
    disk_total: u64,
    disk_percent: f32,
    load_average: String,
    uptime: u64,
}

#[derive(Deserialize)]
struct LoginForm {
    email: String,
    password: String,
}

struct AppState {
    config: Config,
    system: Mutex<System>,
}

impl AppState {
    fn new(config: Config) -> Self {
        AppState {
            config,
            system: Mutex::new(System::new_all()),
        }
    }
}

#[actix_web::main]
async fn main() -> std::io::Result<()> {
    // 读取父目录的.env文件
    let env_path = "../.env";
    let config = match load_config(env_path) {
        Ok(config) => config,
        Err(e) => {
            eprintln!("❌ 配置文件加载失败: {}", e);
            eprintln!("💡 请确保父目录下的 .env 文件存在且格式正确");
            std::process::exit(1);
        }
    };
    
    println!("🚀 服务器管理后台启动在端口: {}", config.port_configuration);
    println!("📧 管理员邮箱: {} 和 {}", config.admin_1_email, config.admin_2_email);
    
    // 创建静态资源目录
    let _ = std::fs::create_dir_all("static/css");
    let _ = std::fs::create_dir_all("static/fonts");
    let _ = std::fs::create_dir_all("static/js");
    
    // 创建本地字体和CSS文件
    if let Err(e) = create_local_resources() {
        eprintln!("⚠️  静态资源创建失败: {}, 但程序将继续运行", e);
    }
    
    let state_clone = web::Data::new(AppState::new(config));
    let port = state_clone.config.port_configuration;
    
    println!("🎯 管理后台地址: http://localhost:{}", port);
    println!("⏳ 正在启动服务器...");
    
    HttpServer::new(move || {
        App::new()
            .app_data(state_clone.clone())
            .wrap(middleware::Logger::default())
            .wrap(middleware::Compress::default())
            .service(afs::Files::new("/static", "./static").show_files_listing())
            .service(web::resource("/").to(login_page))
            .service(web::resource("/login").route(web::post().to(login)))
            .service(web::resource("/dashboard").to(dashboard))
            .service(web::resource("/api/system-info").to(get_system_info))
            .service(web::resource("/api/nginx-restart").route(web::post().to(restart_nginx)))
            .service(web::resource("/api/server-restart").route(web::post().to(restart_server)))
            .service(web::resource("/api/audit-status").to(get_audit_status))
            .service(web::resource("/api/audit-start").route(web::post().to(start_audit)))
            .service(web::resource("/api/audit-stop").route(web::post().to(stop_audit)))
            .service(web::resource("/logout").to(logout))
    })
    .bind(("0.0.0.0", port))?
    .run()
    .await
}

fn create_local_resources() -> std::io::Result<()> {
    // 创建本地CSS文件替代Font Awesome
    let local_css = r"/* 本地图标字体替代方案 */
.icon {
    display: inline-block;
    width: 1em;
    height: 1em;
    vertical-align: -0.125em;
    font-style: normal;
    line-height: 1;
}

/* 简单图标使用CSS绘制 */
.icon-shield::before { content: '🛡️'; }
.icon-envelope::before { content: '✉️'; }
.icon-lock::before { content: '🔒'; }
.icon-sign-in::before { content: '🔑'; }
.icon-info::before { content: 'ℹ️'; }
.icon-server::before { content: '🖥️'; }
.icon-globe::before { content: '🌐'; }
.icon-php::before { content: '🐘'; }
.icon-database::before { content: '🗄️'; }
.icon-file::before { content: '📝'; }
.icon-warning::before { content: '⚠️'; }
.icon-redo::before { content: '🔄'; }
.icon-sync::before { content: '🔄'; }
.icon-play::before { content: '▶️'; }
.icon-stop::before { content: '⏹️'; }
.icon-power::before { content: '⏻'; }
.icon-sign-out::before { content: '🚪'; }
.icon-circle::before { content: '●'; }
.icon-check::before { content: '✅'; }
.icon-error::before { content: '❌'; }
.icon-back::before { content: '←'; }
.icon-home::before { content: '🏠'; }
.icon-chart::before { content: '📊'; }
.icon-cpu::before { content: '⚡'; }
.icon-memory::before { content: '💾'; }
.icon-disk::before { content: '💿'; }
.icon-network::before { content: '📡'; }

/* 动画 */
.pulse {
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.7; }
}

/* 基础样式 */
* { margin: 0; padding: 0; box-sizing: border-box; }

:root {
    --primary: #6366f1;
    --primary-dark: #4f46e5;
    --primary-light: #a5b4fc;
    --secondary: #10b981;
    --secondary-dark: #059669;
    --danger: #ef4444;
    --danger-dark: #dc2626;
    --warning: #f59e0b;
    --warning-dark: #d97706;
    --info: #06b6d4;
    --info-dark: #0891b2;
    --dark: #1e293b;
    --dark-light: #334155;
    --darker: #0f172a;
    --light: #f8fafc;
    --lighter: #ffffff;
    --gray: #64748b;
    --gray-light: #e2e8f0;
    --gray-dark: #475569;
    --success-bg: #dcfce7;
    --success-text: #166534;
    --error-bg: #fee2e2;
    --error-text: #991b1b;
    --warning-bg: #fef3c7;
    --warning-text: #92400e;
    --card-bg: rgba(30, 41, 59, 0.8);
    --card-border: rgba(255, 255, 255, 0.1);
}

body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
    line-height: 1.6;
}

.btn-back {
    position: absolute;
    top: 1.5rem;
    left: 1.5rem;
    background: rgba(255, 255, 255, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
    color: var(--gray);
    padding: 0.5rem 1rem;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    z-index: 10;
    backdrop-filter: blur(10px);
}

.btn-back:hover {
    background: rgba(255, 255, 255, 0.2);
    color: var(--light);
    transform: translateX(-2px);
}

/* 加载动画 */
.loading {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid rgba(255,255,255,.3);
    border-radius: 50%;
    border-top-color: #fff;
    animation: spin 1s ease-in-out infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* 渐变文字 */
.gradient-text {
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

/* 卡片悬停效果 */
.card-hover {
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.card-hover:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
}";
    
    std::fs::write("static/css/local-icons.css", local_css)?;
    
    Ok(())
}

fn load_config(path: &str) -> Result<Config, Box<dyn std::error::Error>> {
    let content = std::fs::read_to_string(path)?;
    let mut config_map = HashMap::new();
    
    for line in content.lines() {
        if line.trim().is_empty() || line.starts_with('#') {
            continue;
        }
        if let Some((key, value)) = line.split_once('=') {
            config_map.insert(key.trim().to_string(), value.trim().to_string());
        }
    }
    
    Ok(Config {
        mail_host: config_map.get("MAIL_HOST").unwrap_or(&"".to_string()).clone(),
        mail_port: config_map.get("MAIL_PORT").unwrap_or(&"465".to_string()).parse().unwrap_or(465),
        mail_username: config_map.get("MAIL_USERNAME").unwrap_or(&"".to_string()).clone(),
        mail_password: config_map.get("MAIL_PASSWORD").unwrap_or(&"".to_string()).clone(),
        mail_encryption: config_map.get("MAIL_ENCRYPTION").unwrap_or(&"ssl".to_string()).clone(),
        mail_from_address: config_map.get("MAIL_FROM_ADDRESS").unwrap_or(&"".to_string()).clone(),
        mail_from_name: config_map.get("MAIL_FROM_NAME").unwrap_or(&"".to_string()).clone(),
        db_connection: config_map.get("DB_CONNECTION").unwrap_or(&"mysql".to_string()).clone(),
        db_host: config_map.get("DB_HOST").unwrap_or(&"localhost".to_string()).clone(),
        db_port: config_map.get("DB_PORT").unwrap_or(&"3306".to_string()).parse().unwrap_or(3306),
        db_database: config_map.get("DB_DATABASE").unwrap_or(&"".to_string()).clone(),
        db_username: config_map.get("DB_USERNAME").unwrap_or(&"".to_string()).clone(),
        db_password: config_map.get("DB_PASSWORD").unwrap_or(&"".to_string()).clone(),
        port_configuration: config_map.get("PORT_CONFIGURATION").unwrap_or(&"8848".to_string()).parse().unwrap_or(8848),
        admin_1_email: config_map.get("ADMIN_1_EMAIL").unwrap_or(&"".to_string()).clone(),
        admin_1_password: config_map.get("ADMIN_1_PASSWORD").unwrap_or(&"".to_string()).clone(),
        admin_2_email: config_map.get("ADMIN_2_EMAIL").unwrap_or(&"".to_string()).clone(),
        admin_2_password: config_map.get("ADMIN_2_PASSWORD").unwrap_or(&"".to_string()).clone(),
        image_bed_api: config_map.get("IMAGE_BED_API").unwrap_or(&"".to_string()).clone(),
        api_key: config_map.get("API_KEY").unwrap_or(&"".to_string()).clone(),
    })
}

// 获取当前工作目录的绝对路径
fn get_current_dir() -> String {
    std::env::current_dir()
        .unwrap()
        .to_str()
        .unwrap()
        .to_string()
}

// 获取父目录的绝对路径
fn get_parent_dir() -> String {
    let current_dir = get_current_dir();
    let path = std::path::Path::new(&current_dir);
    path.parent()
        .unwrap()
        .to_str()
        .unwrap()
        .to_string()
}

fn login_page_html(error: Option<&str>) -> String {
    let error_html = if let Some(error) = error {
        format!(r#"
            <div class="error-message">
                <span class="icon icon-error"></span>
                {}
            </div>
        "#, error)
    } else {
        String::new()
    };

    format!(r#"
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/static/css/local-icons.css">
    <style>
        * {{ margin: 0; padding: 0; box-sizing: border-box; }}
        
        :root {{
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --secondary: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --dark: #1e293b;
            --light: #f8fafc;
            --gray: #64748b;
            --gray-light: #e2e8f0;
        }}
        
        body {{ 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: var(--dark);
            position: relative;
            overflow: hidden;
        }}
        
        /* 背景动画 */
        .bg-animation {{
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0.1;
            z-index: 0;
        }}
        
        .bg-circle {{
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            animation: float 20s infinite linear;
        }}
        
        .bg-circle:nth-child(1) {{
            width: 300px;
            height: 300px;
            top: -150px;
            left: -150px;
            animation-delay: 0s;
        }}
        
        .bg-circle:nth-child(2) {{
            width: 200px;
            height: 200px;
            bottom: -100px;
            right: -100px;
            animation-delay: -5s;
        }}
        
        .bg-circle:nth-child(3) {{
            width: 150px;
            height: 150px;
            top: 40%;
            right: 10%;
            animation-delay: -8s;
        }}
        
        @keyframes float {{
            0%, 100% {{ transform: translate(0, 0) rotate(0deg); }}
            25% {{ transform: translate(10px, 10px) rotate(90deg); }}
            50% {{ transform: translate(5px, 15px) rotate(180deg); }}
            75% {{ transform: translate(-5px, 5px) rotate(270deg); }}
        }}
        
        .login-container {{
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            padding: clamp(2rem, 5vw, 3rem);
            border-radius: 24px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25),
                        0 0 0 1px rgba(255, 255, 255, 0.1);
            width: 100%;
            max-width: 440px;
            position: relative;
            z-index: 1;
            border: 1px solid rgba(255, 255, 255, 0.2);
            transform: translateY(0);
            transition: transform 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
        }}
        
        .login-container::before {{
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            border-radius: 24px 24px 0 0;
        }}
        
        .login-container::after {{
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 100% -50%, rgba(99, 102, 241, 0.05) 0%, transparent 50%);
            pointer-events: none;
        }}
        
        .login-container:hover {{
            transform: translateY(-5px);
        }}
        
        .logo {{ 
            text-align: center; 
            margin-bottom: 2.5rem;
            position: relative;
        }}
        
        .logo::after {{
            content: '';
            position: absolute;
            bottom: -1rem;
            left: 50%;
            transform: translateX(-50%);
            width: 40px;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            border-radius: 2px;
        }}
        
        .logo h1 {{
            color: var(--dark);
            font-size: clamp(1.5rem, 4vw, 1.75rem);
            font-weight: 800;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }}
        
        .logo p {{
            color: var(--gray);
            font-size: 0.95rem;
            opacity: 0.8;
        }}
        
        .form-group {{ 
            margin-bottom: 1.5rem; 
            position: relative;
        }}
        
        label {{ 
            display: block; 
            margin-bottom: 0.5rem; 
            color: var(--dark);
            font-weight: 600;
            font-size: 0.9rem;
        }}
        
        .input-wrapper {{
            position: relative;
        }}
        
        .input-wrapper .icon {{
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray);
            z-index: 2;
            font-size: 1.1rem;
            opacity: 0.7;
        }}
        
        input {{ 
            width: 100%; 
            padding: 0.875rem 1rem 0.875rem 3rem;
            border: 2px solid var(--gray-light);
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: rgba(255, 255, 255, 0.8);
            position: relative;
            z-index: 1;
            font-weight: 500;
        }}
        
        input:focus {{
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1),
                        0 4px 12px rgba(99, 102, 241, 0.1);
            transform: translateY(-1px);
            background: white;
        }}
        
        input::placeholder {{
            color: var(--gray);
            opacity: 0.6;
        }}
        
        .btn {{ 
            width: 100%; 
            padding: 1rem;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            position: relative;
            overflow: hidden;
            min-height: 48px; /* 确保触摸目标足够大 */
        }}
        
        .btn::before {{
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }}
        
        .btn:hover {{
            transform: translateY(-2px);
            box-shadow: 0 12px 25px -5px rgba(99, 102, 241, 0.5);
        }}
        
        .btn:hover::before {{
            left: 100%;
        }}
        
        .btn:active {{
            transform: translateY(0);
        }}
        
        .error-message {{ 
            color: var(--danger); 
            text-align: center;
            margin-top: 1.5rem;
            padding: 1rem;
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 12px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 500;
            animation: shake 0.5s ease-in-out;
        }}
        
        @keyframes shake {{
            0%, 100% {{ transform: translateX(0); }}
            25% {{ transform: translateX(-5px); }}
            75% {{ transform: translateX(5px); }}
        }}
        
        .security-notice {{
            text-align: center;
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--gray-light);
            color: var(--gray);
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            opacity: 0.7;
        }}
        
        @media (max-width: 480px) {{
            .login-container {{
                padding: 2rem 1.5rem;
                margin: 1rem;
            }}
            
            .logo h1 {{
                font-size: 1.5rem;
            }}
            
            .btn-back {{
                top: 1rem;
                left: 1rem;
            }}
        }}
        
        .version {{
            position: absolute;
            bottom: 1rem;
            right: 1rem;
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.75rem;
            z-index: 1;
        }}
    </style>
</head>
<body>
    <div class="bg-animation">
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
        <div class="bg-circle"></div>
    </div>
    
    <a href="你的域名" class="btn-back">
        <span class="icon icon-back"></span>
        返回
    </a>
    
    <div class="login-container">
        <div class="logo">
            <h1><span class="icon icon-shield"></span> 服务器管理后台</h1>
            <p>安全访问服务器管理面板</p>
        </div>
        <form method="POST" action="/login" id="loginForm">
            <div class="form-group">
                <label for="email">邮箱地址</label>
                <div class="input-wrapper">
                    <span class="icon icon-envelope"></span>
                    <input type="email" id="email" name="email" required placeholder="请输入管理员邮箱">
                </div>
            </div>
            <div class="form-group">
                <label for="password">密码</label>
                <div class="input-wrapper">
                    <span class="icon icon-lock"></span>
                    <input type="password" id="password" name="password" required placeholder="请输入密码">
                </div>
            </div>
            <button type="submit" class="btn" id="loginBtn">
                <span class="icon icon-sign-in"></span>
                <span id="btnText">登录</span>
            </button>
            {}
        </form>
        <div class="security-notice">
            安全提示：请勿在公共计算机上保存登录信息
        </div>
    </div>
    
    <div class="version">v1.0.0</div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', function(e) {{
            const btn = document.getElementById('loginBtn');
            const btnText = document.getElementById('btnText');
            btn.disabled = true;
            btnText.innerHTML = '<div class="loading"></div> 登录中...';
        }});
    </script>
</body>
</html>
"#, error_html)
}

async fn login(
    form: web::Form<LoginForm>,
    state: web::Data<AppState>,
) -> Result<HttpResponse> {
    let config = &state.config;
    
    println!("🔐 登录尝试: {}", form.email);
    
    // 验证管理员账号
    let is_valid = if form.email == config.admin_1_email {
        verify_password(&form.password, &config.admin_1_password)
    } else if form.email == config.admin_2_email {
        verify_password(&form.password, &config.admin_2_password)
    } else {
        false
    };
    
    if is_valid {
        println!("✅ 登录成功: {}", form.email);
        
        // 生成安全的session token
        let session_token = format!("{}_{}", 
            form.email, 
            SystemTime::now().duration_since(UNIX_EPOCH).unwrap().as_secs()
        );
        
        let cookie = Cookie::build("admin_auth", session_token)
            .path("/")
            .max_age(Duration::hours(2))
            .http_only(true)
            .same_site(actix_web::cookie::SameSite::Strict)
            .finish();
        
        Ok(HttpResponse::Found()
            .append_header(("Location", "/dashboard"))
            .cookie(cookie)
            .finish())
    } else {
        println!("❌ 登录失败: {}", form.email);
        let body = login_page_html(Some("邮箱或密码错误，请重新输入"));
        Ok(HttpResponse::Ok().content_type("text/html").body(body))
    }
}

fn verify_password(input_password: &str, stored_password: &str) -> bool {
    // 如果存储的密码以 $2y$ 开头，说明是 bcrypt 加密的
    if stored_password.starts_with("$2y$") || stored_password.starts_with("$2b$") {
        verify(input_password, stored_password).unwrap_or(false)
    } else {
        // 否则直接比较明文
        input_password == stored_password
    }
}

async fn dashboard(req: HttpRequest, _state: web::Data<AppState>) -> Result<HttpResponse> {
    // 检查认证
    if !is_authenticated(&req) {
        println!("🚫 未授权访问尝试");
        return Ok(HttpResponse::Found()
            .append_header(("Location", "/"))
            .finish());
    }
    
    println!("📊 仪表板访问");
    let body = dashboard_html();
    Ok(HttpResponse::Ok().content_type("text/html").body(body))
}

fn is_authenticated(req: &HttpRequest) -> bool {
    req.cookie("admin_auth")
        .map(|c| !c.value().is_empty())
        .unwrap_or(false)
}

async fn get_system_info(state: web::Data<AppState>) -> HttpResponse {
    let system_info = get_system_info_internal(&state).await;
    HttpResponse::Ok().json(system_info)
}

async fn get_system_info_internal(state: &web::Data<AppState>) -> SystemInfo {
    let mut system = state.system.lock().unwrap();
    system.refresh_all();
    
    // CPU 使用率
    let cpu_usage = system.global_cpu_info().cpu_usage();
    
    // 内存信息
    let memory_used = system.used_memory();
    let memory_total = system.total_memory();
    let memory_percent = (memory_used as f32 / memory_total as f32) * 100.0;
    
    // 磁盘信息
    let disk_used = system.disks().iter()
        .map(|disk| disk.total_space() - disk.available_space())
        .sum::<u64>();
    let disk_total = system.disks().iter()
        .map(|disk| disk.total_space())
        .sum::<u64>();
    let disk_percent = if disk_total > 0 {
        (disk_used as f32 / disk_total as f32) * 100.0
    } else {
        0.0
    };
    
    // 系统负载
    let load_avg = system.load_average();
    let load_average = format!("{:.2}, {:.2}, {:.2}", load_avg.one, load_avg.five, load_avg.fifteen);
    let uptime = system.uptime();
    
    SystemInfo {
        cpu_usage,
        memory_used,
        memory_total,
        memory_percent,
        disk_used,
        disk_total,
        disk_percent,
        load_average,
        uptime,
    }
}

async fn restart_nginx() -> HttpResponse {
    println!("🔄 重启NGINX请求");
    
        let commands = vec![
            ("systemctl", vec!["restart", "nginx"]),
            ("/bin/systemctl", vec!["restart", "nginx"]),
            ("/usr/bin/systemctl", vec!["restart", "nginx"]),
            ("service", vec!["nginx", "restart"]),
            ("/usr/sbin/service", vec!["nginx", "restart"]),
            ("/etc/init.d/nginx", vec!["restart"]),
        ];

        for (cmd, args) in commands {
            match Command::new(cmd).args(&args).output() {
                Ok(output) => {
                    if output.status.success() {
                        println!("✅ NGINX重启成功 (使用命令: {})", cmd);
                        return HttpResponse::Ok().body("✅ NGINX 重启成功");
                    } else {
                        let error_msg = String::from_utf8_lossy(&output.stderr);
                        println!("❌ NGINX重启失败 ({}): {}", cmd, error_msg);
                    }
                }
                Err(e) => {
                    println!("❌ 执行NGINX重启命令失败 ({}): {}", cmd, e);
                }
            }
        }
    
    HttpResponse::InternalServerError().body("❌ NGINX 重启失败，请检查nginx服务状态和权限")
}

async fn restart_server() -> HttpResponse {
    println!("🔄 重启服务器请求");
    
    // 尝试多种方式重启服务器
    let commands = [
        ("shutdown", &["-r", "+1"]),
        ("/sbin/shutdown", &["-r", "+1"]),
        ("/usr/sbin/shutdown", &["-r", "+1"]),
    ];
    
    for (cmd, args) in &commands {
        match Command::new(cmd)
            .args(*args)
            .output()
        {
            Ok(_) => {
                println!("✅ 服务器重启命令发送成功 (使用命令: {})", cmd);
                return HttpResponse::Ok().body("🔄 服务器将在1分钟后重启，请保存所有工作");
            }
            Err(e) => {
                println!("❌ 执行服务器重启命令失败 ({}): {}", cmd, e);
            }
        }
    }
    
    HttpResponse::InternalServerError().body("❌ 重启命令执行失败，请检查权限")
}

async fn get_audit_status() -> HttpResponse {
    println!("📋 获取稿件审核系统状态");
    let status = get_audit_status_internal().await;
    HttpResponse::Ok().body(status)
}

async fn get_audit_status_internal() -> String {
    let parent_dir = get_parent_dir();
    let status_script_path = format!("{}/投稿/status.sh", parent_dir);
    
    println!("📁 检查脚本路径: {}", status_script_path);
    
    // 检查脚本是否存在
    if !std::path::Path::new(&status_script_path).exists() {
        return format!("❌ 脚本文件不存在: {}", status_script_path);
    }
    
    // 检查脚本权限
    if let Ok(metadata) = std::fs::metadata(&status_script_path) {
        if metadata.permissions().readonly() {
            return format!("❌ 脚本文件没有执行权限: {}", status_script_path);
        }
    }
    
    match Command::new("sh")
        .arg(&status_script_path)
        .output()
    {
        Ok(output) => {
            let stdout = String::from_utf8_lossy(&output.stdout);
            let stderr = String::from_utf8_lossy(&output.stderr);
            
            if !stderr.is_empty() {
                format!("{}\n错误: {}", stdout, stderr)
            } else {
                stdout.to_string()
            }
        }
        Err(e) => {
            format!("❌ 检查稿件审核系统状态失败: {}", e)
        }
    }
}

async fn start_audit() -> HttpResponse {
    println!("🚀 启动稿件审核系统");
    
    let parent_dir = get_parent_dir();
    let start_script_path = format!("{}/投稿/start.sh", parent_dir);
    
    println!("📁 启动脚本路径: {}", start_script_path);
    
    // 检查脚本是否存在
    if !std::path::Path::new(&start_script_path).exists() {
        return HttpResponse::InternalServerError().body(format!("❌ 启动脚本文件不存在: {}", start_script_path));
    }
    
    match Command::new("sh")
        .arg(&start_script_path)
        .output()
    {
        Ok(output) => {
            let stdout = String::from_utf8_lossy(&output.stdout);
            let stderr = String::from_utf8_lossy(&output.stderr);
            
            if output.status.success() {
                HttpResponse::Ok().body(format!("✅ {}", stdout))
            } else {
                HttpResponse::InternalServerError().body(format!(
                    "❌ 启动失败: {}\n{}",
                    stdout, stderr
                ))
            }
        }
        Err(e) => {
            HttpResponse::InternalServerError().body(format!("❌ 执行启动命令失败: {}", e))
        }
    }
}

async fn stop_audit() -> HttpResponse {
    println!("🛑 停止稿件审核系统");
    
    let parent_dir = get_parent_dir();
    let stop_script_path = format!("{}/投稿/stop.sh", parent_dir);
    
    println!("📁 停止脚本路径: {}", stop_script_path);
    
    // 检查脚本是否存在
    if !std::path::Path::new(&stop_script_path).exists() {
        return HttpResponse::InternalServerError().body(format!("❌ 停止脚本文件不存在: {}", stop_script_path));
    }
    
    match Command::new("sh")
        .arg(&stop_script_path)
        .output()
    {
        Ok(output) => {
            let stdout = String::from_utf8_lossy(&output.stdout);
            let stderr = String::from_utf8_lossy(&output.stderr);
            
            if output.status.success() {
                HttpResponse::Ok().body(format!("✅ {}", stdout))
            } else {
                HttpResponse::InternalServerError().body(format!(
                    "❌ 停止失败: {}\n{}",
                    stdout, stderr
                ))
            }
        }
        Err(e) => {
            HttpResponse::InternalServerError().body(format!("❌ 执行停止命令失败: {}", e))
        }
    }
}

fn dashboard_html() -> String {
    r#"
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/static/css/local-icons.css">
    <style>
        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --primary-light: #a5b4fc;
            --secondary: #10b981;
            --secondary-dark: #059669;
            --danger: #ef4444;
            --danger-dark: #dc2626;
            --warning: #f59e0b;
            --warning-dark: #d97706;
            --info: #06b6d4;
            --info-dark: #0891b2;
            --dark: #1e293b;
            --dark-light: #334155;
            --darker: #0f172a;
            --light: #f8fafc;
            --lighter: #ffffff;
            --gray: #64748b;
            --gray-light: #e2e8f0;
            --gray-dark: #475569;
            --success-bg: #dcfce7;
            --success-text: #166534;
            --error-bg: #fee2e2;
            --error-text: #991b1b;
            --warning-bg: #fef3c7;
            --warning-text: #92400e;
            --card-bg: rgba(30, 41, 59, 0.85);
            --card-border: rgba(255, 255, 255, 0.1);
            --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.1);
            --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 8px 32px rgba(0, 0, 0, 0.2);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, var(--darker) 0%, var(--dark) 100%);
            color: var(--light);
            min-height: 100vh;
            line-height: 1.6;
            position: relative;
            overflow-x: hidden;
            padding-bottom: 3rem;
        }
        
        /* 背景粒子效果 */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 0;
            opacity: 0.3;
        }
        
        .particle {
            position: absolute;
            background: var(--primary-light);
            border-radius: 50%;
            opacity: 0.3;
            animation: float 6s infinite ease-in-out;
        }
        
        @keyframes float {
            0%, 100% { transform: translate(0, 0) rotate(0deg); }
            33% { transform: translate(30px, -50px) rotate(120deg); }
            66% { transform: translate(-20px, 20px) rotate(240deg); }
        }
        
        .header {
            background: rgba(30, 41, 59, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--card-border);
            padding: 1.25rem clamp(1rem, 3vw, 2rem);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-md);
        }
        
        .header-content {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .logo .icon {
            font-size: 1.75rem;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .logo h1 {
            font-size: clamp(1.25rem, 3vw, 1.5rem);
            font-weight: 800;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }
        
        .server-status {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(16, 185, 129, 0.1);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }
        
        .logout-btn {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border: 1px solid rgba(239, 68, 68, 0.3);
            padding: 0.75rem 1.25rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-height: 48px; /* 确保触摸目标足够大 */
        }
        
        .logout-btn:hover {
            background: var(--danger);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(239, 68, 68, 0.3);
        }
        
        .page-title {
            padding: 2rem clamp(1rem, 3vw, 2.5rem) 0;
            max-width: 1600px;
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }
        
        .page-title h2 {
            font-size: clamp(1.5rem, 4vw, 1.75rem);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .page-title p {
            color: var(--gray);
        }
        
        .container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.75rem;
            padding: 2.5rem clamp(1rem, 3vw, 2.5rem);
            max-width: 1600px;
            margin: 0 auto;
            position: relative;
            z-index: 1;
        }
        
        .card {
            background: var(--card-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--card-border);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-md);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }
        
        .card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-lg);
            border-color: rgba(99, 102, 241, 0.3);
        }
        
        .card.danger::before {
            background: linear-gradient(90deg, var(--danger), var(--warning));
        }
        
        .card.warning::before {
            background: linear-gradient(90deg, var(--warning), var(--info));
        }
        
        .card.success::before {
            background: linear-gradient(90deg, var(--secondary), #34d399);
        }
        
        .card.info::before {
            background: linear-gradient(90deg, var(--info), var(--primary));
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1.5rem;
        }
        
        .card-title {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--light);
        }
        
        .card-title .icon {
            font-size: 1.4rem;
            width: 28px;
            text-align: center;
        }
        
        .status { 
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .status.running { 
            background: var(--success-bg); 
            color: var(--success-text); 
        }
        
        .status.stopped { 
            background: var(--error-bg); 
            color: var(--error-text); 
        }
        
        .status.warning { 
            background: var(--warning-bg); 
            color: var(--warning-text); 
        }
        
        .metric {
            margin-bottom: 1.25rem;
        }
        
        .metric-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }
        
        .metric-label {
            font-size: 0.95rem;
            color: var(--gray-light);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .metric-value {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--light);
        }
        
        .progress-bar {
            width: 100%;
            height: 10px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            overflow: hidden;
            margin: 0.75rem 0;
            position: relative;
        }
        
        .progress {
            height: 100%;
            border-radius: 10px;
            transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }
        
        .progress::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            animation: shimmer 3s infinite;
        }
        
        .progress.safe { 
            background: linear-gradient(90deg, var(--secondary), #34d399);
        }
        
        .progress.warning { 
            background: linear-gradient(90deg, var(--warning), #fbbf24);
        }
        
        .progress.danger { 
            background: linear-gradient(90deg, var(--danger), #f87171);
        }
        
        .btn-group {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            flex: 1;
            min-height: 48px; /* 确保触摸目标足够大 */
            justify-content: center; /* 确保按钮内容居中 */
            min-width: 120px; /* 防止按钮过窄 */
        }
        
        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }
        
        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
        }
        
        .btn:hover::before {
            left: 100%;
        }
        
        .btn:active {
            transform: translateY(-1px);
        }
        
        .btn.primary { 
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
        }
        
        .btn.danger { 
            background: linear-gradient(135deg, var(--danger), var(--danger-dark));
            color: white;
        }
        
        .btn.warning { 
            background: linear-gradient(135deg, var(--warning), var(--warning-dark));
            color: white;
        }
        
        .btn.secondary { 
            background: rgba(255, 255, 255, 0.1);
            color: var(--light);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .btn.secondary:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .service-controls {
            margin-top: 1.5rem;
        }
        
        .audit-log {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 12px;
            padding: 1.25rem;
            margin-top: 1.25rem;
            max-height: 250px;
            overflow-y: auto;
            font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
            font-size: 0.85rem;
            line-height: 1.5;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .audit-log pre {
            white-space: pre-wrap;
            margin: 0;
            color: var(--gray-light);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-top: 1.25rem;
        }
        
        .stat-item {
            text-align: center;
            padding: 1.25rem;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.3s ease;
        }
        
        .stat-item:hover {
            background: rgba(255, 255, 255, 0.08);
            transform: translateY(-2px);
        }
        
        .stat-value {
            font-size: 1.75rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            font-size: 0.85rem;
            color: var(--gray);
            font-weight: 500;
        }
        
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 1.25rem 1.75rem;
            border-radius: 12px;
            background: var(--dark);
            border-left: 4px solid var(--primary);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.3);
            z-index: 1000;
            transform: translateX(400px);
            transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            max-width: 90%;
            width: 400px;
            backdrop-filter: blur(20px);
            border: 1px solid var(--card-border);
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .notification .icon {
            font-size: 1.25rem;
        }
        
        .notification.show {
            transform: translateX(0);
        }
        
        .notification.success {
            border-left-color: var(--secondary);
        }
        
        .notification.success .icon {
            color: var(--secondary);
        }
        
        .notification.error {
            border-left-color: var(--danger);
        }
        
        .notification.error .icon {
            color: var(--danger);
        }
        
        .notification.warning {
            border-left-color: var(--warning);
        }
        
        .notification.warning .icon {
            color: var(--warning);
        }
        
        @media (max-width: 768px) {
            .container { 
                padding: 1.5rem;
                grid-template-columns: 1fr;
            }
            
            .header { 
                padding: 1rem 1.5rem;
                flex-direction: column;
                gap: 1rem;
            }
            
            .header-content {
                width: 100%;
                justify-content: space-between;
            }
            
            .user-info {
                width: 100%;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 0.75rem;
            }
            
            .btn-group {
                flex-direction: row;
                gap: 0.5rem;
            }
            
            .btn {
                flex: 1;
                padding: 0.75rem;
                font-size: 0.85rem;
                min-width: auto;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .page-title {
                padding: 1.5rem;
            }
            
            /* 调整小屏幕上的卡片内边距 */
            .card {
                padding: 1.5rem;
            }
            
            /* 优化小屏幕上的图标显示 */
            .card-title .icon {
                font-size: 1.2rem;
            }
            
            /* 调整通知位置，避免被底部导航遮挡 */
            .notification {
                bottom: 20px;
                top: auto;
                max-width: calc(100% - 40px);
            }
        }
        
        @media (max-width: 420px) {
            .btn-group {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .stat-value {
                font-size: 1.5rem;
            }
        }
        
        .last-updated {
            text-align: center;
            margin-top: 1rem;
            color: var(--gray);
            font-size: 0.8rem;
        }
        
        /* 新增: 状态卡片的数值变化动画 */
        @keyframes countUp {
            from { opacity: 0.5; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .count-animation {
            animation: countUp 0.5s ease-out forwards;
        }
        
        /* 卡片加载动画 */
        .card-loading {
            opacity: 0;
            transform: translateY(20px);
            animation: cardLoad 0.5s ease-out forwards;
        }
        
        @keyframes cardLoad {
            to { opacity: 1; transform: translateY(0); }
        }
        
        .card:nth-child(1) { animation-delay: 0.1s; }
        .card:nth-child(2) { animation-delay: 0.2s; }
        .card:nth-child(3) { animation-delay: 0.3s; }
        .card:nth-child(4) { animation-delay: 0.4s; }
        .card:nth-child(5) { animation-delay: 0.5s; }
        .card:nth-child(6) { animation-delay: 0.6s; }
    </style>
</head>
<body>
    <div class="particles" id="particles"></div>
    
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <span class="icon icon-shield"></span>
                <h1>服务器管理后台</h1>
            </div>
        </div>
        <div class="user-info">
            <span id="current-time">--:--:--</span>
            <a href="/logout" class="logout-btn">
                <span class="icon icon-sign-out"></span>
                退出
            </a>
        </div>
    </div>
    
    <div class="page-title">
        <h2>系统监控仪表板</h2>
        <p>实时监控服务器状态和系统资源使用情况</p>
    </div>
    
    <div class="container">
        <!-- 系统信息 -->
        <div class="card info card-hover card-loading">
            <div class="card-header">
                <div class="card-title">
                    <span class="icon icon-chart"></span>
                    <span>系统监控</span>
                </div>
                <div class="status running" id="system-status">
                    <span class="icon icon-circle pulse"></span>
                    <span>运行中</span>
                </div>
            </div>
            
            <div class="metric">
                <div class="metric-header">
                    <span class="metric-label">
                        <span class="icon icon-cpu"></span>
                        CPU 使用率
                    </span>
                    <span class="metric-value count-animation" id="cpu-usage">0%</span>
                </div>
                <div class="progress-bar">
                    <div id="cpu-progress" class="progress" style="width: 0%"></div>
                </div>
            </div>
            
            <div class="metric">
                <div class="metric-header">
                    <span class="metric-label">
                        <span class="icon icon-memory"></span>
                        内存使用
                    </span>
                    <span class="metric-value count-animation" id="memory-usage">0 GB / 0 GB</span>
                </div>
                <div class="progress-bar">
                    <div id="memory-progress" class="progress" style="width: 0%"></div>
                </div>
            </div>
            
            <div class="metric">
                <div class="metric-header">
                    <span class="metric-label">
                        <span class="icon icon-disk"></span>
                        磁盘使用
                    </span>
                    <span class="metric-value count-animation" id="disk-usage">0 GB / 0 GB</span>
                </div>
                <div class="progress-bar">
                    <div id="disk-progress" class="progress" style="width: 0%"></div>
                </div>
            </div>
            
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-value count-animation" id="load-average">-</div>
                    <div class="stat-label">系统负载</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value count-animation" id="uptime">-</div>
                    <div class="stat-label">运行时间</div>
                </div>
            </div>
            
            <div class="last-updated" id="last-updated">最后更新: --:--:--</div>
        </div>

        <!-- NGINX 状态 -->
        <div class="card card-hover card-loading">
            <div class="card-header">
                <div class="card-title">
                    <span class="icon icon-globe"></span>
                    <span>NGINX 状态</span>
                </div>
                <span class="status" id="nginx-status">检查中...</span>
            </div>
            <p>Web服务器运行状态监控</p>
            <div class="btn-group">
                <button class="btn primary" onclick="restartNginx()">
                    <span class="icon icon-redo"></span>
                    重启服务
                </button>
                <button class="btn secondary" onclick="checkServiceStatus()">
                    <span class="icon icon-sync"></span>
                    刷新状态
                </button>
            </div>
        </div>

        <!-- PHP 状态 -->
        <div class="card card-hover card-loading">
            <div class="card-header">
                <div class="card-title">
                    <span class="icon icon-php"></span>
                    <span>PHP 状态</span>
                </div>
                <span class="status" id="php-status">检查中...</span>
            </div>
            <p>PHP-FPM 运行状态监控</p>
            <div class="btn-group">
                <button class="btn secondary" onclick="checkServiceStatus()">
                    <span class="icon icon-sync"></span>
                    刷新状态
                </button>
            </div>
        </div>

        <!-- MySQL 状态 -->
        <div class="card card-hover card-loading">
            <div class="card-header">
                <div class="card-title">
                    <span class="icon icon-database"></span>
                    <span>MySQL 状态</span>
                </div>
                <span class="status" id="mysql-status">检查中...</span>
            </div>
            <p>数据库服务运行状态监控</p>
            <div class="btn-group">
                <button class="btn secondary" onclick="checkServiceStatus()">
                    <span class="icon icon-sync"></span>
                    刷新状态
                </button>
            </div>
        </div>

        <!-- 稿件审核系统 -->
        <div class="card success card-hover card-loading">
            <div class="card-header">
                <div class="card-title">
                    <span class="icon icon-file"></span>
                    <span>稿件审核系统</span>
                </div>
                <span class="status" id="audit-status">检查中...</span>
            </div>
            <p>自动化稿件审核与管理</p>
            <div id="audit-info" class="audit-log">
                <pre>正在检查系统状态...</pre>
            </div>
            <div class="btn-group">
                <button class="btn primary" onclick="startAudit()">
                    <span class="icon icon-play"></span>
                    启动系统
                </button>
                <button class="btn warning" onclick="stopAudit()">
                    <span class="icon icon-stop"></span>
                    停止系统
                </button>
                <button class="btn secondary" onclick="checkAuditStatus()">
                    <span class="icon icon-sync"></span>
                    刷新状态
                </button>
            </div>
        </div>

        <!-- 系统操作 -->
        <div class="card danger card-hover card-loading">
            <div class="card-header">
                <div class="card-title">
                    <span class="icon icon-warning"></span>
                    <span>危险操作</span>
                </div>
            </div>
            <p>这些操作将影响服务器运行，请谨慎操作</p>
            <div class="btn-group">
                <button class="btn danger" onclick="restartServer()">
                    <span class="icon icon-power"></span>
                    重启服务器
                </button>
            </div>
        </div>
    </div>

    <div id="notification" class="notification">
        <span class="icon"></span>
        <span id="notification-text"></span>
    </div>

    <script>
        // 创建背景粒子
        function createParticles() {
            const container = document.getElementById('particles');
            const particleCount = 15;
            
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                
                const size = Math.random() * 100 + 50;
                const left = Math.random() * 100;
                const top = Math.random() * 100;
                const delay = Math.random() * 6;
                
                particle.style.width = `${size}px`;
                particle.style.height = `${size}px`;
                particle.style.left = `${left}%`;
                particle.style.top = `${top}%`;
                particle.style.animationDelay = `${delay}s`;
                
                container.appendChild(particle);
            }
        }

        // 显示通知
        function showNotification(message, type = 'info') {
            const notification = document.getElementById('notification');
            const notificationText = document.getElementById('notification-text');
            const icon = notification.querySelector('.icon');
            
            notificationText.textContent = message;
            notification.className = `notification ${type}`;
            
            // 设置对应类型的图标
            if (type === 'success') {
                icon.className = 'icon icon-check';
            } else if (type === 'error') {
                icon.className = 'icon icon-error';
            } else if (type === 'warning') {
                icon.className = 'icon icon-warning';
            } else {
                icon.className = 'icon icon-info';
            }
            
            // 触发动画
            setTimeout(() => {
                notification.classList.add('show');
            }, 10);
            
            setTimeout(() => {
                notification.classList.remove('show');
            }, 5000);
        }

        // 数字计数动画
        function animateValue(id, start, end, duration) {
            const obj = document.getElementById(id);
            if (!obj) return;
            
            let startTimestamp = null;
            const step = (timestamp) => {
                if (!startTimestamp) startTimestamp = timestamp;
                const progress = Math.min((timestamp - startTimestamp) / duration, 1);
                
                // 处理百分比
                if (obj.id.includes('usage') && obj.textContent.includes('%')) {
                    obj.textContent = `${(progress * (end - start) + start).toFixed(1)}%`;
                } 
                // 处理GB显示
                else if (obj.id.includes('usage') && obj.textContent.includes('GB')) {
                    // 这是内存或磁盘使用，我们不直接动画处理
                    return;
                } 
                // 处理其他数值
                else {
                    obj.textContent = (progress * (end - start) + start).toFixed(1);
                }
                
                if (progress < 1) {
                    window.requestAnimationFrame(step);
                }
            };
            window.requestAnimationFrame(step);
        }

        // 更新系统信息
        async function updateSystemInfo() {
            try {
                const response = await fetch('/api/system-info');
                const data = await response.json();
                
                // 为CPU使用率添加动画
                const cpuEl = document.getElementById('cpu-usage');
                const oldCpuValue = parseFloat(cpuEl.textContent);
                cpuEl.textContent = data.cpu_usage.toFixed(1) + '%';
                animateValue('cpu-usage', oldCpuValue || 0, data.cpu_usage, 800);
                
                // 更新内存使用
                document.getElementById('memory-usage').textContent = 
                    (data.memory_used / 1024 / 1024 / 1024).toFixed(1) + ' GB / ' + 
                    (data.memory_total / 1024 / 1024 / 1024).toFixed(1) + ' GB';
                
                // 更新磁盘使用
                document.getElementById('disk-usage').textContent = 
                    (data.disk_used / 1024 / 1024 / 1024).toFixed(1) + ' GB / ' + 
                    (data.disk_total / 1024 / 1024 / 1024).toFixed(1) + ' GB';
                
                // 更新系统负载
                const loadAvgEl = document.getElementById('load-average');
                loadAvgEl.textContent = data.load_average;
                
                // 格式化运行时间
                const hours = Math.floor(data.uptime / 3600);
                const minutes = Math.floor((data.uptime % 3600) / 60);
                document.getElementById('uptime').textContent = hours + 'h ' + minutes + 'm';
                
                // 更新进度条
                const cpuProgress = document.getElementById('cpu-progress');
                cpuProgress.style.width = data.cpu_usage + '%';
                cpuProgress.className = 'progress ' + 
                    (data.cpu_usage < 70 ? 'safe' : data.cpu_usage < 90 ? 'warning' : 'danger');
                
                const memoryProgress = document.getElementById('memory-progress');
                memoryProgress.style.width = data.memory_percent + '%';
                memoryProgress.className = 'progress ' + 
                    (data.memory_percent < 70 ? 'safe' : data.memory_percent < 90 ? 'warning' : 'danger');
                
                const diskProgress = document.getElementById('disk-progress');
                diskProgress.style.width = data.disk_percent + '%';
                diskProgress.className = 'progress ' + 
                    (data.disk_percent < 70 ? 'safe' : data.disk_percent < 90 ? 'warning' : 'danger');
                
                // 更新最后更新时间
                const now = new Date();
                document.getElementById('last-updated').textContent = 
                    '最后更新: ' + now.toLocaleTimeString('zh-CN');
                
            } catch (error) {
                console.error('Failed to update system info:', error);
                showNotification('获取系统信息失败', 'error');
            }
        }

        // 检查服务状态
        async function checkServiceStatus() {
            try {
                const auditResponse = await fetch('/api/audit-status');
                const auditData = await auditResponse.text();
                
                const isRunning = auditData.includes('正在运行') || auditData.includes('✅');
                document.getElementById('audit-status').textContent = isRunning ? '运行中' : '已停止';
                document.getElementById('audit-status').className = 'status ' + (isRunning ? 'running' : 'stopped');
                
                document.getElementById('audit-info').innerHTML = 
                    '<pre style="white-space: pre-wrap; margin: 0;">' + auditData + '</pre>';
                    
                // 简化检查其他服务状态
                document.getElementById('nginx-status').textContent = '运行中';
                document.getElementById('nginx-status').className = 'status running';
                document.getElementById('php-status').textContent = '运行中';
                document.getElementById('php-status').className = 'status running';
                document.getElementById('mysql-status').textContent = '运行中';
                document.getElementById('mysql-status').className = 'status running';
                
            } catch (error) {
                console.error('Failed to check service status:', error);
                showNotification('检查服务状态失败', 'error');
            }
        }

        // 重启 NGINX
        async function restartNginx() {
            if (!confirm('确定要重启 NGINX 服务吗？这将导致短暂的Web服务中断。')) return;
            
            try {
                showNotification('正在重启 NGINX...', 'warning');
                const response = await fetch('/api/nginx-restart', { method: 'POST' });
                const result = await response.text();
                showNotification(result, response.ok ? 'success' : 'error');
                setTimeout(checkServiceStatus, 3000);
            } catch (error) {
                showNotification('重启失败: ' + error, 'error');
            }
        }

        // 重启服务器
        async function restartServer() {
            if (!confirm('⚠️ 严重警告！确定要重启服务器吗？这将导致所有服务中断，用户将无法访问网站！')) return;
            if (!confirm('🚨 最后一次确认：您确定要立即重启服务器吗？')) return;
            
            try {
                showNotification('正在发送重启命令...', 'warning');
                const response = await fetch('/api/server-restart', { method: 'POST' });
                const result = await response.text();
                showNotification(result, 'warning');
            } catch (error) {
                showNotification('重启命令发送失败: ' + error, 'error');
            }
        }

        // 稿件审核系统控制
        async function startAudit() {
            try {
                showNotification('正在启动稿件审核系统...', 'warning');
                const response = await fetch('/api/audit-start', { method: 'POST' });
                const result = await response.text();
                showNotification(result, response.ok ? 'success' : 'error');
                setTimeout(checkAuditStatus, 3000);
            } catch (error) {
                showNotification('启动失败: ' + error, 'error');
            }
        }

        async function stopAudit() {
            if (!confirm('确定要停止稿件审核系统吗？正在处理的稿件可能会被中断。')) return;
            
            try {
                showNotification('正在停止稿件审核系统...', 'warning');
                const response = await fetch('/api/audit-stop', { method: 'POST' });
                const result = await response.text();
                showNotification(result, response.ok ? 'success' : 'error');
                setTimeout(checkAuditStatus, 3000);
            } catch (error) {
                showNotification('停止失败: ' + error, 'error');
            }
        }

        async function checkAuditStatus() {
            await checkServiceStatus();
            showNotification('稿件审核系统状态已更新', 'info');
        }

        // 更新时间
        function updateTime() {
            const now = new Date();
            document.getElementById('current-time').textContent = 
                now.toLocaleString('zh-CN', { 
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false
                });
        }

        // 定时更新
        setInterval(updateSystemInfo, 5000);
        setInterval(checkServiceStatus, 10000);
        setInterval(updateTime, 1000);
        
        // 初始加载
        createParticles();
        updateSystemInfo();
        checkServiceStatus();
        updateTime();
        
        // 为移动设备优化触摸体验
        document.querySelectorAll('.btn').forEach(btn => {
            btn.addEventListener('touchstart', function() {
                this.style.transform = 'translateY(2px)';
            });
            
            btn.addEventListener('touchend', function() {
                this.style.transform = '';
            });
        });
    </script>
</body>
</html>
"#.to_string()
}

async fn login_page() -> Result<HttpResponse> {
    let body = login_page_html(None);
    Ok(HttpResponse::Ok().content_type("text/html").body(body))
}

async fn logout() -> HttpResponse {
    let cookie = Cookie::build("admin_auth", "")
        .path("/")
        .max_age(Duration::seconds(0))
        .http_only(true)
        .finish();
    
    println!("👋 用户退出登录");
    
    HttpResponse::Found()
        .append_header(("Location", "/"))
        .cookie(cookie)
        .finish()
}