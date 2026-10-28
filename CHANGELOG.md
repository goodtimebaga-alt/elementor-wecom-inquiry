# 更新日志

## 1.1.0 — 2026-10-28

- 增加可选的 Contact Form 7 支持。挂钩 `wpcf7_before_send_mail`，不挂钩 `wpcf7_mail_sent`、`wp_mail`、PHPMailer、WP Mail SMTP 或 FluentSMTP，也不解析已渲染邮件。Elementor Pro 与 Contact Form 7 都不是硬依赖。
- 通知元数据标签为 Date、Time、Page URL、User Agent、Remote IP。Contact Form 7 来源行为 `Powered by: Contact Form 7`；Elementor 仍为 `Powered by: Elementor`。
- Contact Form 7 的时间取提交元数据 `timestamp`，再用 `wp_date` 格式化为 `Y-m-d` 与 `H:i:s`，不使用 `[_date]`、`[_time]`。页面地址优先取提交瞬间写入的隐藏字段，以便保留安全的 `#fragment`。IP 只校验 `remote_ip`（本质上仍是 `REMOTE_ADDR`），不读取 `X-Forwarded-For` 或 `CF-Connecting-IP`；CDN 或代理后可能是代理地址。
- Elementor 仍排除全部 hidden 字段。Contact Form 7 保留普通 hidden，但排除 submit、quiz、captcha、下划线开头字段和敏感字段名。上传只提示“客户提交了附件”，不包含路径、URL 或哈希。`do_not_store` 不入队，也不把询盘正文写入日志。
- 隔离测试扩展到 66 项断言。尚未完成真实 Contact Form 7 提交和企业微信端到端验证。
- 增加 AGENTS.md，记录钩子、隐私、测试和发布约束，方便后续开发。

## 1.0.0 — 2026-10-28

- 首次发布 Elementor Pro 经典表单到企业微信群消息推送的插件。
- 增加管理员配置、动态字段、隐私字段排除、附件提示和附加信息选项。
- 增加数据库队列、分段发送、有限重试、状态展示和数据保留清理。
- 添加安装文档及隔离模拟测试；尚未完成真实 Elementor／企业微信端到端验证。
