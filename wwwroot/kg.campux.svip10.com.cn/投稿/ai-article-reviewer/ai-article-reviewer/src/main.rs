use std::time::Duration;
use dotenvy::dotenv;
use lettre::transport::smtp::authentication::Credentials;
use lettre::{Message, SmtpTransport, Transport};
use mysql::prelude::*;
use mysql::*;
use reqwest::Client;
use serde::{Deserialize, Serialize};
use serde_json::Value;
use std::env;
use tokio::time::sleep;

#[derive(Debug, Serialize, Deserialize, Clone)]
struct Post {
    id: u32,
    title: String,
    content: String,
    author: String,
    category: String,
    anonymous: bool,
    time: String,
}

#[derive(Debug, Serialize, Deserialize)]
struct User {
    email: String,
    username: String,
    avatar: String,
}

#[derive(Debug)]
struct DatabaseConfig {
    host: String,
    port: u16,
    database: String,
    username: String,
    password: String,
}

#[derive(Debug)]
struct MailConfig {
    host: String,
    port: u16,
    username: String,
    password: String,
    encryption: String,
    from_address: String,
    from_name: String,
}

#[derive(Debug)]
struct ApiConfig {
    api_key: String,
    principal_model: String,
    spare_model: String,
}

struct PostAuditor {
    db_pool: Pool,
    mail_config: MailConfig,
    api_config: ApiConfig,
    http_client: Client,
}

impl PostAuditor {
    async fn new() -> Result<Self, Box<dyn std::error::Error>> {
        dotenv().ok();

        let db_config = DatabaseConfig {
            host: env::var("DB_HOST").unwrap_or_else(|_| "localhost".to_string()),
            port: env::var("DB_PORT")
                .unwrap_or_else(|_| "3306".to_string())
                .parse()
                .unwrap_or(3306),
            database: env::var("DB_DATABASE").expect("DB_DATABASE must be set"),
            username: env::var("DB_USERNAME").expect("DB_USERNAME must be set"),
            password: env::var("DB_PASSWORD").expect("DB_PASSWORD must be set"),
        };

        let mail_config = MailConfig {
            host: env::var("MAIL_HOST").expect("MAIL_HOST must be set"),
            port: env::var("MAIL_PORT")
                .unwrap_or_else(|_| "465".to_string())
                .parse()
                .unwrap_or(465),
            username: env::var("MAIL_USERNAME").expect("MAIL_USERNAME must be set"),
            password: env::var("MAIL_PASSWORD").expect("MAIL_PASSWORD must be set"),
            encryption: env::var("MAIL_ENCRYPTION").unwrap_or_else(|_| "ssl".to_string()),
            from_address: env::var("MAIL_FROM_ADDRESS").expect("MAIL_FROM_ADDRESS must be set"),
            from_name: env::var("MAIL_FROM_NAME").expect("MAIL_FROM_NAME must be set"),
        };

        let api_config = ApiConfig {
            api_key: env::var("API_KEY").expect("API_KEY must be set"),
            principal_model: env::var("PRINCIPAL_USE_MODEL")
                .unwrap_or_else(|_| "zai-org/GLM-4.5-Air".to_string()),
            spare_model: env::var("SPARE_MODEL")
                .unwrap_or_else(|_| "THUDM/GLM-4-9B-0414".to_string()),
        };

        let db_url = format!(
            "mysql://{}:{}@{}:{}/{}",
            db_config.username, db_config.password, db_config.host, db_config.port, db_config.database
        );

        let pool = mysql::Pool::new(db_url.as_str())?;

        let http_client = Client::builder()
            .timeout(Duration::from_secs(120))
            .build()?;

        Ok(PostAuditor {
            db_pool: pool,
            mail_config,
            api_config,
            http_client,
        })
    }

    async fn load_pending_posts(&self) -> Result<Vec<Post>, Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        
        // 使用简单的事务处理，避免预处理语句问题
        let mut tx = conn.start_transaction(TxOpts::default())?;
        
        let posts: Vec<Post> = tx.exec_map(
            "SELECT id, title, content, author_email, category, anonymous, post_time 
             FROM post_queue 
             WHERE status = 'pending' 
             ORDER BY id ASC 
             LIMIT 20",
            (),
            |(id, title, content, author_email, category, anonymous, post_time)| Post {
                id,
                title,
                content,
                author: author_email,
                category,
                anonymous,
                time: post_time,
            },
        )?;
        
        // 标记为处理中
        if !posts.is_empty() {
            let ids: Vec<String> = posts.iter().map(|p| p.id.to_string()).collect();
            let id_list = ids.join(",");
            
            tx.exec_drop(
                format!("UPDATE post_queue SET status = 'processing' WHERE id IN ({})", id_list),
                (),
            )?;
        }
        
        tx.commit()?;
        
        Ok(posts)
    }
    
    async fn mark_post_completed(&self, post_id: u32) -> Result<(), Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        conn.exec_drop(
            "UPDATE post_queue SET status = 'completed', processed_at = NOW() WHERE id = ?",
            (post_id,),
        )?;
        Ok(())
    }
    
    async fn mark_post_failed(&self, post_id: u32, error_msg: &str) -> Result<(), Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        conn.exec_drop(
            "UPDATE post_queue SET status = 'failed', processed_at = NOW(), error_message = ?, retry_count = retry_count + 1 WHERE id = ?",
            (error_msg, post_id),
        )?;
        Ok(())
    }
    
    async fn reset_stuck_posts(&self) -> Result<(), Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        // 重置处理时间超过10分钟的稿件为pending状态
        conn.exec_drop(
            "UPDATE post_queue SET status = 'pending' WHERE status = 'processing' AND created_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)",
            (),
        )?;
        Ok(())
    }
    
    async fn cleanup_old_posts(&self) -> Result<(), Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        // 删除3天前的已处理记录
        conn.exec_drop(
            "DELETE FROM post_queue WHERE status IN ('completed', 'failed') AND processed_at < DATE_SUB(NOW(), INTERVAL 3 DAY)",
            (),
        )?;
        Ok(())
    }

    fn build_prompt(&self, post: &Post) -> String {
        let post_json = serde_json::to_string_pretty(post).unwrap_or_default();
        
        format!(
            r#"请作为稿件内容审核员，判断以下Markdown稿件是否符合发布标准(稿件已转义)。
author是投稿者的邮箱，category是稿件分类，title是稿件标题，content是稿件内容，anonymous是是否匿名，time是投稿时间。
审核标准：
1.内容不包含违法违规信息。
定义：指违反国家法律法规、平台服务协议或社会公序良俗的内容。
具体包括：
    政治敏感：涉及国家领导人、政治制度、民族宗教等敏感话题的不当言论。
    违法犯罪教唆：如传授犯罪方法、组织非法活动、煽动暴力抵抗等。
    允许广告、营销信息、二维码、外链等。

2.不包含色情、暴力、血腥等不良内容
定义：指对用户，可能造成不良心理影响或不适感的内容。
具体包括：
    色情低俗：包含露骨的性描写、性暗示、性挑逗等，同时禁止低俗广告。
    暴力血腥：包含真实的或写实的暴力行为、血腥场景、自残/自杀方法、虐待等描述。
    恐怖惊悚：包含可能引发用户强烈不适或恐惧的恐怖文字或故事情节。
    赌博：涉及任何形式的赌博活动或引导用户参与赌博。

3.隐私信息保护
    内容：允许公开他人的个人敏感信息，如真实姓名、手机号码、家庭住址（不允许公开至门牌号，仅允许精确到某条路或某家店）、微信号、QQ号、工作单位等，但是禁止公开身份证号。

4.直接通过内容
    积极向上：分享正能量、励志故事、知识科普、生活感悟等。
    有益交流：真诚的求助、有深度的讨论、有价值的经验分享。
    创意原创：有创意的写作、摄影、绘画等原创作品。
    遵守社区规范：内容格式清晰，语言文明，与所选分类相符。
    学校资讯、新闻、社团广告等。
    
5.八卦
    只要不违反上述1、2、3点规定，可以通过。

请仅回复'Y'（通过）或'N'（不通过），不要添加任何其他内容，回复单个字符。

稿件信息：
{}"#,
            post_json
        )
    }

    async fn call_ai_api(&self, prompt: &str, use_spare: bool) -> Result<String, Box<dyn std::error::Error>> {
        let model = if use_spare {
            &self.api_config.spare_model
        } else {
            &self.api_config.principal_model
        };

        let request_body = serde_json::json!({
            "model": model,
            "messages": [
                {
                    "role": "user",
                    "content": prompt
                }
            ],
            "temperature": 0.1,
            "max_tokens": 10
        });

        let response = self
            .http_client
            .post("https://api.siliconflow.cn/v1/chat/completions")
            .header("Authorization", format!("Bearer {}", self.api_config.api_key))
            .header("Content-Type", "application/json")
            .json(&request_body)
            .send()
            .await?;

        // 检查余额不足的情况
        if response.status() == 402 {
            self.send_balance_alert_email().await?;
            return Err("API余额不足，请及时充值".into());
        }

        if response.status().is_success() {
            let response_json: Value = response.json().await?;
            
            if let Some(content) = response_json["choices"][0]["message"]["content"].as_str() {
                let cleaned_content = content.trim().to_uppercase();
                if cleaned_content == "Y" || cleaned_content == "N" {
                    return Ok(cleaned_content);
                }
            }
        }

        Err("AI API调用失败或返回格式不正确".into())
    }

    async fn audit_post(&self, post: &Post) -> Result<String, Box<dyn std::error::Error>> {
        let prompt = self.build_prompt(post);
        
        // 首先尝试主用模型
        match self.call_ai_api(&prompt, false).await {
            Ok(result) => Ok(result),
            Err(e) => {
                if e.to_string().contains("余额不足") {
                    return Err(e);
                }
                println!("主用模型失败，尝试备用模型...");
                self.call_ai_api(&prompt, true).await
            }
        }
    }

    async fn get_user_info(&self, email: &str) -> Result<User, Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        
        let user: Option<(String, String, String)> = conn
            .exec_first(
                "SELECT email, username, avatar FROM user WHERE email = ?",
                (email,),
            )?
            .map(|(email, username, avatar)| (email, username, avatar));
        
        if let Some((email, username, avatar)) = user {
            Ok(User {
                email,
                username,
                avatar,
            })
        } else {
            // 如果用户不存在，创建默认用户
            let default_user = User {
                email: email.to_string(),
                username: email.split('@').next().unwrap_or("user").to_string(),
                avatar: "".to_string(),
            };
            Ok(default_user)
        }
    }

    async fn insert_post_to_db(&self, post: &Post) -> Result<(), Box<dyn std::error::Error>> {
        let mut conn = self.db_pool.get_conn()?;
        
        let (username, avatar) = if post.anonymous {
            ("匿名".to_string(), "https://img20.360buyimg.com/openfeedback/jfs/t1/343810/4/9777/6858/68df5316F3b2e6603/61fe3631b7d14fd6.jpg".to_string())
        } else {
            let user = self.get_user_info(&post.author).await?;
            (user.username, user.avatar)
        };

        conn.exec_drop(
            r"INSERT INTO posts (title, content, author_email, category, anonymous, post_time, username, avatar) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            (
                &post.title,
                &post.content,
                &post.author,
                &post.category,
                post.anonymous,
                &post.time,
                username,
                avatar,
            ),
        )?;

        println!("稿件 ID:{} 已存入正式表", post.id);
        Ok(())
    }

    async fn send_balance_alert_email(&self) -> Result<(), Box<dyn std::error::Error>> {
        let email_body = r#"
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
                    .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                    .header { background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%); color: white; padding: 20px; border-radius: 10px 10px 0 0; text-align: center; }
                    .content { padding: 20px; }
                    .alert { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 5px; margin: 15px 0; }
                    .footer { text-align: center; margin-top: 20px; color: #666; font-size: 12px; }
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="header">
                        <h1>⚠️ 硅基流动API余额不足</h1>
                    </div>
                    <div class="content">
                        <p>尊敬的管理员，您好！</p>
                        
                        <div class="alert">
                            <h3>紧急通知</h3>
                            <p>稿件审核系统的硅基流动API余额不足，请及时充值，以免影响稿件审核功能。</p>
                        </div>
                        
                        <p><strong>影响：</strong>稿件审核功能将无法正常工作</p>
                        <p><strong>解决方案：</strong>请登录硅基流动平台进行充值</p>
                        <p><strong>充值地址：</strong>https://cloud.siliconflow.cn/</p>
                        
                        <p>请尽快处理，确保系统正常运行。</p>
                    </div>
                    <div class="footer">
                        <p>此邮件由系统自动发送，请勿回复</p>
                        <p>© 2025 校园墙. All rights reserved.</p>
                    </div>
                </div>
            </body>
            </html>
        "#;

        let email = Message::builder()
            .from(
                format!(
                    "{} <{}>",
                    self.mail_config.from_name, self.mail_config.from_address
                )
                .parse()?,
            )
            .to("你的邮箱".parse()?)
            .subject("【紧急】硅基流动API余额不足提醒")
            .header(lettre::message::header::ContentType::TEXT_HTML)
            .body(email_body.to_string())?;

        let creds = Credentials::new(
            self.mail_config.username.clone(),
            self.mail_config.password.clone(),
        );

        let mailer = if self.mail_config.encryption == "ssl" {
            SmtpTransport::relay(&self.mail_config.host)?
                .port(self.mail_config.port)
                .credentials(creds)
                .build()
        } else {
            SmtpTransport::starttls_relay(&self.mail_config.host)?
                .port(self.mail_config.port)
                .credentials(creds)
                .build()
        };

        match mailer.send(&email) {
            Ok(_) => {
                println!("余额不足提醒邮件已发送至: 你的邮箱");
                Ok(())
            }
            Err(e) => {
                eprintln!("发送余额不足提醒邮件失败: {}", e);
                Err(Box::new(e))
            }
        }
    }

    fn send_approval_email(&self, post: &Post) -> Result<(), Box<dyn std::error::Error>> {
        let email_body = format!(
            r#"
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <style>
                    body {{ font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; }}
                    .container {{ max-width: 600px; margin: 0 auto; background: white; padding: 0; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); overflow: hidden; }}
                    .header {{ background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white; padding: 30px 20px; text-align: center; }}
                    .content {{ padding: 30px; }}
                    .success-icon {{ font-size: 48px; margin-bottom: 20px; }}
                    .post-info {{ background: #f8f9fa; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #4facfe; }}
                    .info-item {{ margin: 10px 0; display: flex; }}
                    .info-label {{ font-weight: bold; min-width: 100px; color: #555; }}
                    .info-value {{ color: #333; }}
                    .footer {{ background: #f1f3f4; padding: 20px; text-align: center; color: #666; font-size: 12px; }}
                    .btn {{ display: inline-block; background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white; padding: 12px 25px; text-decoration: none; border-radius: 25px; margin-top: 15px; font-weight: bold; }}
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="header">
                        <div class="success-icon">🎉</div>
                        <h1>稿件审核通过</h1>
                        <p>您的精彩内容已成功发布</p>
                    </div>
                    <div class="content">
                        <p>亲爱的投稿者，您好！</p>
                        <p>感谢您的投稿，您的稿件已经通过我们的内容审核，现已正式发布在平台上，与大家分享您的精彩内容。</p>
                        
                        <div class="post-info">
                            <h3 style="margin-top: 0; color: #2c3e50;">📝 稿件信息</h3>
                            <div class="info-item">
                                <span class="info-label">标题：</span>
                                <span class="info-value">{}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">分类：</span>
                                <span class="info-value">{}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">投稿时间：</span>
                                <span class="info-value">{}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">发布状态：</span>
                                <span class="info-value">{}</span>
                            </div>
                        </div>
                        
                        <p style="color: #27ae60; font-weight: bold;">✨ 您的分享让我们的社区更加丰富多彩！</p>
                        <p>期待您继续分享更多优质内容。</p>
                        
                    </div>
                    <div class="footer">
                        <p>此邮件由系统自动发送，请勿回复</p>
                        <p>如有疑问，请联系平台管理员</p>
                        <p>© 2025 校园墙. All rights reserved.</p>
                    </div>
                </div>
            </body>
            </html>
            "#,
            post.title, 
            post.category, 
            post.time, 
            if post.anonymous { "匿名发布" } else { "实名发布" }
        );

        let email = Message::builder()
            .from(
                format!(
                    "{} <{}>",
                    self.mail_config.from_name, self.mail_config.from_address
                )
                .parse()?,
            )
            .to(post.author.parse()?)
            .subject("🎉 恭喜！您的稿件已通过审核")
            .header(lettre::message::header::ContentType::TEXT_HTML)
            .body(email_body)?;

        let creds = Credentials::new(
            self.mail_config.username.clone(),
            self.mail_config.password.clone(),
        );

        let mailer = if self.mail_config.encryption == "ssl" {
            SmtpTransport::relay(&self.mail_config.host)?
                .port(self.mail_config.port)
                .credentials(creds)
                .build()
        } else {
            SmtpTransport::starttls_relay(&self.mail_config.host)?
                .port(self.mail_config.port)
                .credentials(creds)
                .build()
        };

        match mailer.send(&email) {
            Ok(_) => {
                println!("审核通过邮件已发送至: {}", post.author);
                Ok(())
            }
            Err(e) => {
                eprintln!("邮件发送失败: {}", e);
                Err(Box::new(e))
            }
        }
    }

    fn send_rejection_email(&self, post: &Post) -> Result<(), Box<dyn std::error::Error>> {
        let audit_standards = r#"
1. 内容不包含违法违规信息
   - 政治敏感：涉及国家领导人、政治制度、民族宗教等敏感话题的不当言论
   - 违法犯罪教唆：如传授犯罪方法、组织非法活动、煽动暴力抵抗等
   - 允许广告、营销信息、二维码、外链等

2. 不包含色情、暴力、血腥等不良内容
   - 色情低俗：包含露骨的性描写、性暗示、性挑逗等
   - 暴力血腥：包含真实的或写实的暴力行为、血腥场景等
   - 恐怖惊悚：可能引发用户强烈不适或恐惧的内容
   - 赌博：涉及任何形式的赌博活动

3. 隐私信息保护
   - 允许公开：真实姓名、手机号码、微信号、QQ号、工作单位等
   - 禁止公开：身份证号、详细家庭住址（门牌号）

4. 直接通过内容
   - 积极向上：正能量、励志故事、知识科普等
   - 有益交流：真诚求助、深度讨论、经验分享
   - 创意原创：有创意的写作、摄影、绘画等
   - 学校资讯、新闻、社团广告等

5. 八卦内容
   - 只要不违反上述1、2、3点规定，可以通过
        "#;

        let email_body = format!(
            r#"
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="utf-8">
                <style>
                    body {{ font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 20px; background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%); min-height: 100vh; }}
                    .container {{ max-width: 600px; margin: 0 auto; background: white; padding: 0; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); overflow: hidden; }}
                    .header {{ background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%); color: white; padding: 30px 20px; text-align: center; }}
                    .content {{ padding: 30px; }}
                    .rejection-icon {{ font-size: 48px; margin-bottom: 20px; }}
                    .post-info {{ background: #fff3cd; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #ffc107; }}
                    .standards {{ background: #e9ecef; padding: 20px; border-radius: 10px; margin: 20px 0; }}
                    .info-item {{ margin: 10px 0; display: flex; }}
                    .info-label {{ font-weight: bold; min-width: 100px; color: #555; }}
                    .info-value {{ color: #333; }}
                    .footer {{ background: #f1f3f4; padding: 20px; text-align: center; color: #666; font-size: 12px; }}
                    .btn {{ display: inline-block; background: linear-gradient(135deg, #ff6b6b 0%, #ee5a24 100%); color: white; padding: 12px 25px; text-decoration: none; border-radius: 25px; margin-top: 15px; font-weight: bold; }}
                    .standard-item {{ margin: 8px 0; padding-left: 15px; }}
                    .standard-main {{ font-weight: bold; color: #d35400; }}
                    .standard-sub {{ color: #7f8c8d; margin-left: 10px; }}
                </style>
            </head>
            <body>
                <div class="container">
                    <div class="header">
                        <div class="rejection-icon">❌</div>
                        <h1>稿件未通过审核</h1>
                        <p>我们很抱歉地通知您</p>
                    </div>
                    <div class="content">
                        <p>亲爱的投稿者，您好！</p>
                        <p>感谢您的投稿，但很抱歉，您的稿件未能通过我们的内容审核。</p>
                        
                        <div class="post-info">
                            <h3 style="margin-top: 0; color: #d35400;">📋 投稿内容</h3>
                            <div class="info-item">
                                <span class="info-label">标题：</span>
                                <span class="info-value">{}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">分类：</span>
                                <span class="info-value">{}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">内容预览：</span>
                                <span class="info-value">{}</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">投稿时间：</span>
                                <span class="info-value">{}</span>
                            </div>
                        </div>

                        <div class="standards">
                            <h3 style="margin-top: 0; color: #2c3e50;">📖 审核标准</h3>
                            <div style="white-space: pre-line; line-height: 1.6; color: #555;">{}</div>
                        </div>
                        
                        <p style="color: #e74c3c; font-weight: bold;">💡 温馨提示：请根据审核标准修改内容后重新投稿</p>
                        <p>如果您对审核结果有疑问，请联系平台管理员。</p>
                        
                    </div>
                    <div class="footer">
                        <p>此邮件由系统自动发送，请勿回复</p>
                        <p>© 2025 校园墙. All rights reserved.</p>
                    </div>
                </div>
            </body>
            </html>
            "#,
            post.title,
            post.category,
            if post.content.len() > 100 {
                format!("{}...", &post.content[..100])
            } else {
                post.content.clone()
            },
            post.time,
            audit_standards
        );

        let email = Message::builder()
            .from(
                format!(
                    "{} <{}>",
                    self.mail_config.from_name, self.mail_config.from_address
                )
                .parse()?,
            )
            .to(post.author.parse()?)
            .subject("❌ 您的稿件未通过审核")
            .header(lettre::message::header::ContentType::TEXT_HTML)
            .body(email_body)?;

        let creds = Credentials::new(
            self.mail_config.username.clone(),
            self.mail_config.password.clone(),
        );

        let mailer = if self.mail_config.encryption == "ssl" {
            SmtpTransport::relay(&self.mail_config.host)?
                .port(self.mail_config.port)
                .credentials(creds)
                .build()
        } else {
            SmtpTransport::starttls_relay(&self.mail_config.host)?
                .port(self.mail_config.port)
                .credentials(creds)
                .build()
        };

        match mailer.send(&email) {
            Ok(_) => {
                println!("审核不通过邮件已发送至: {}", post.author);
                Ok(())
            }
            Err(e) => {
                eprintln!("邮件发送失败: {}", e);
                Err(Box::new(e))
            }
        }
    }

    async fn process_posts(&self) -> Result<(), Box<dyn std::error::Error>> {
        // 重置卡住的稿件
        self.reset_stuck_posts().await?;
        
        let posts = self.load_pending_posts().await?;
        
        if posts.is_empty() {
            // 定期清理旧记录
            self.cleanup_old_posts().await?;
            return Ok(());
        }

        println!("开始处理 {} 个待审核稿件", posts.len());

        let mut processed_count = 0;
        let mut balance_insufficient = false;

        for post in posts {
            if balance_insufficient {
                // 余额不足，标记为失败以便稍后重试
                if let Err(e) = self.mark_post_failed(post.id, "API余额不足").await {
                    eprintln!("标记稿件失败状态出错: {}", e);
                }
                continue;
            }

            println!("正在审核稿件: {} (ID: {})", post.title, post.id);
            
            match self.audit_post(&post).await {
                Ok(result) => {
                    if result == "Y" {
                        println!("稿件 '{}' 审核通过", post.title);
                        
                        // 存入正式稿件表
                        if let Err(e) = self.insert_post_to_db(&post).await {
                            eprintln!("存入数据库失败: {}", e);
                            if let Err(e) = self.mark_post_failed(post.id, &format!("数据库插入失败: {}", e)).await {
                                eprintln!("标记稿件失败状态出错: {}", e);
                            }
                            continue;
                        }
                        
                        // 发送通过邮件
                        if let Err(e) = self.send_approval_email(&post) {
                            eprintln!("发送通过邮件失败: {}", e);
                        }
                        
                        // 标记为完成
                        if let Err(e) = self.mark_post_completed(post.id).await {
                            eprintln!("标记稿件完成状态出错: {}", e);
                        }
                        
                        processed_count += 1;
                    } else {
                        println!("稿件 '{}' 审核不通过", post.title);
                        
                        // 发送不通过邮件
                        if let Err(e) = self.send_rejection_email(&post) {
                            eprintln!("发送不通过邮件失败: {}", e);
                        }
                        
                        // 标记为完成
                        if let Err(e) = self.mark_post_completed(post.id).await {
                            eprintln!("标记稿件完成状态出错: {}", e);
                        }
                        
                        processed_count += 1;
                    }
                }
                Err(e) => {
                    if e.to_string().contains("余额不足") {
                        eprintln!("API余额不足，停止处理稿件");
                        balance_insufficient = true;
                        // 标记为失败以便稍后重试
                        if let Err(e) = self.mark_post_failed(post.id, "API余额不足").await {
                            eprintln!("标记稿件失败状态出错: {}", e);
                        }
                    } else {
                        eprintln!("审核稿件 '{}' 时出错: {}", post.title, e);
                        // 标记为失败以便稍后重试
                        if let Err(e) = self.mark_post_failed(post.id, &e.to_string()).await {
                            eprintln!("标记稿件失败状态出错: {}", e);
                        }
                    }
                }
            }
            
            // 处理完一个稿件后等待1秒，避免API限制
            sleep(Duration::from_secs(1)).await;
        }

        println!("已处理 {} 个稿件", processed_count);
        Ok(())
    }

    async fn run(&self) -> Result<(), Box<dyn std::error::Error>> {
        println!("稿件审核系统启动...");
        println!("PID: {}", std::process::id());
        
        // 创建PID文件
        if let Ok(pid) = std::fs::File::create("post_audit.pid") {
            use std::io::Write;
            let mut pid_file = std::fs::File::create("post_audit.pid")?;
            write!(pid_file, "{}", std::process::id())?;
        }
        
        loop {
            match self.process_posts().await {
                Ok(_) => {
                    // 如果没有稿件，等待30秒后再次检查
                    println!("等待120秒后再次检查新稿件...");
                    sleep(Duration::from_secs(120)).await;
                }
                Err(e) => {
                    if e.to_string().contains("余额不足") {
                        // 余额不足时等待更长时间再重试
                        eprintln!("API余额不足，等待1小时后重试...");
                        sleep(Duration::from_secs(3600)).await;
                    } else {
                        eprintln!("处理稿件时发生错误: {}", e);
                        // 发生错误时等待30秒后重试
                        sleep(Duration::from_secs(30)).await;
                    }
                }
            }
        }
    }
}

#[tokio::main]
async fn main() -> Result<(), Box<dyn std::error::Error>> {
    env_logger::init();
    
    // 添加启动日志
    println!("正在初始化稿件审核系统...");
    
    let auditor = match PostAuditor::new().await {
        Ok(auditor) => {
            println!("系统初始化成功！");
            auditor
        }
        Err(e) => {
            eprintln!("系统初始化失败: {}", e);
            return Err(e);
        }
    };
    
    auditor.run().await
}