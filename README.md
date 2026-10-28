# Elementor 企业微信询盘通知

把 Elementor Pro 经典表单或 Contact Form 7 的询盘写入持久化队列，再通过企业微信群的消息推送 Webhook 发送通知。支持表单字段自动识别、多语言及长消息拆分。不挂钩 wp_mail、PHPMailer、WP Mail SMTP 或 FluentSMTP，也不解析已经渲染的邮件。Elementor 与 Contact Form 7 都不是硬依赖。

> **上线状态：** 1.1.0 已进行隔离模拟测试，但尚未完成真实 Elementor 表单、Contact Form 7 提交、企业微信消息、数据库并发与 WP-Cron 的端到端测试。建议先在测试站验证，备份后再安装到生产站。

## 快速安装

1. 打开本私有仓库的 **Releases**，下载版本附件 `elementor-wecom-inquiry.zip`。不要使用 GitHub 自动生成的 Source code ZIP，它的目录结构不保证符合 WordPress 插件安装要求。
2. 登录 WordPress 管理后台，选择 **插件 → 安装插件 → 上传插件**，选择下载的 ZIP，点击安装并启用。
3. 确认 Elementor Pro 经典表单或 Contact Form 7 至少有一个可用。在 **设置 → 企业微信询盘通知** 中配置企业微信群消息推送 Webhook，启用通知并保存。
4. 点击 **发送测试消息**，确认管理页面显示成功且企业微信群收到测试消息。
5. 用自己的测试资料提交 Elementor 或 Contact Form 7 表单，核对群消息、原有邮件和后台发送记录。详细步骤、失败排查及 Cron 配置见 [中文安装和使用说明](elementor-wecom-inquiry/使用说明.md)。

## 功能概览

- 全部表单或按名称允许／排除；自定义排除字段。
- 动态读取表单字段，保留留言换行。Elementor 仍排除全部隐藏字段。Contact Form 7 保留普通 hidden，但排除 submit、quiz、captcha 和下划线开头字段。上传字段仅提示有附件，不包含路径或哈希。
- 可选择附加日期、时间、页面、User Agent 和 IP。通知标签为 Date、Time、Page URL、User Agent、Remote IP。来源行分别为 `Powered by: Elementor` 与 `Powered by: Contact Form 7`。
- 管理员配置 Webhook，默认脱敏显示；后台显示任务状态和失败重试。持久化任务有可配置的清理期限。
- 文本按 UTF-8 字节安全拆分。超时等不确定情况可能导致重复，数据库故障、保留期限或服务故障可能导致丢失，不保证绝对一次或绝不丢失。

## 要求与兼容性

插件声明最低 WordPress 6.0、PHP 7.4。Elementor Pro 经典表单和 Contact Form 7 都是可选集成，缺一或两者都没有时插件不会致命错误。仅对既有目标站的 WordPress 7.1.3、Elementor 4.3.5、Elementor Pro 4.3.1 以及本机 Contact Form 7 6.1.5 的钩子行为进行了源码检查，并加载其 WordPress 做了隔离模拟；不代表这些版本组合已完成真实环境兼容性认证。测试范围与未覆盖项详见[说明](elementor-wecom-inquiry/使用说明.md)。

## 安全与隐私

Webhook 以明文保存在 WordPress 数据库中，数据库管理员、具高权限的插件和备份访问者可能读取；请保护数据库和备份，不要把真实 Webhook、服务器密钥、客户询盘或数据库导出提交到仓库。插件默认不信任访客可伪造的代理头。Elementor 只校验 `REMOTE_ADDR`；Contact Form 7 只校验提交元数据 `remote_ip`（本质上仍是 `REMOTE_ADDR`），并保留合法 IPv6。不读取 `X-Forwarded-For` 或 `CF-Connecting-IP`。CDN 或代理后可能是代理 IP。

## 开发与版本管理

- `elementor-wecom-inquiry/`：可安装插件源码及完整中文说明。
- `tests/isolated.php`：隔离测试脚本，**只应对授权测试站运行**；需设置 `EWCI_WP_LOAD` 为测试站 `wp-load.php` 的绝对路径，再用 PHP CLI 执行。脚本拦截 HTTP，使用数据库替身，不是端到端测试。加载 WordPress 也会初始化其他已启用插件，请使用隔离测试站，且在测试站中停用已安装的本插件；脚本会自行加载待测源码。
- [CHANGELOG.md](CHANGELOG.md)：版本变更记录。
- [AGENTS.md](AGENTS.md)：后续开发约束。改钩子、队列、通知正文或发布前先读。
- 版本发布使用 Git 标签及私有 GitHub Release。Release 附件才是安装包；源码改动应同步插件版本、变更记录并重新打包。

## 数据与技术边界

Webhooks 只允许企业微信官方 HTTPS 主机与机器人路径，不跟随重定向。队列有失败重试和过期清理；WP-Cron 依赖访问，低流量站点可能延迟。表单来源页面和 User Agent 由请求提供，可能缺失或被伪造。完整细节、卸载数据清理及正式上线前检查见[中文说明](elementor-wecom-inquiry/使用说明.md)。
