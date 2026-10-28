# 后续开发约束

给下一次改这个仓库的人，包括 AI。先读本文件，再改代码。用户面向的安装说明在 `elementor-wecom-inquiry/使用说明.md`，不要把开发约束写进那份说明。

## 项目

WordPress 插件，把 Elementor Pro 经典表单或 Contact Form 7 的询盘放进数据库队列，再由 WP-Cron 发到企业微信群机器人。核心是单文件类 `EWCI`：

- `elementor-wecom-inquiry/elementor-wecom-inquiry.php`
- 目录名、文本域 `elementor-wecom-inquiry`、选项键 `ewci_settings`、队列表 `{prefix}ewci_queue` 都不要改名
- 插件头 `Version` 是版本来源。当前发布版本是 1.1.0
- 源码是压缩排版，多数方法一行。没有明确要求时不要重排、不要拆文件、不要顺手重构队列、锁、重试或后台保存

Elementor Pro 和 Contact Form 7 都不是硬依赖。只装其中一个、两个都装、或两个都没装，插件都不能致命错误。

## 不要做

- 不要挂钩 `wp_mail`、PHPMailer、`wp_mail_succeeded`、`wp_mail_failed`、WP Mail SMTP、FluentSMTP，也不要解析已经渲染的邮件。CF7 自己会调用 `wp_mail()`，SMTP 插件只负责发信。
- 不要用 `wpcf7_mail_sent`。SMTP 失败时它不运行，通知会被丢掉。
- CF7 入口是 `wpcf7_before_send_mail`，`accepted_args` 必须是 1。`EWCI::record_cf7($contact_form)` 只接收表单。不要声明第二个参数，不要按引用接收，不要给跳过邮件的标志赋值。漏写 `&` 比误改 `$skip_mail` 安全。
- 状态不是 `init`、提交是垃圾、已中止，或 `WPCF7_Submission::get_instance()` 不可用时，直接返回，不入队。
- `get_meta('do_not_store')` 为真时不写队列，日志里也不留询盘正文。
- 不要改 Elementor 钩子 `elementor_pro/forms/new_record` 的字段过滤和消息正文。Elementor 仍排除全部 hidden 字段。不要把这套规则套到 CF7：CF7 的普通 hidden（如 UTM）要保留。
- 不要改 Webhook 白名单、队列拆分、重试、数据库锁、保留清理和管理员保存逻辑。
- 不要信任 `X-Forwarded-For`、`CF-Connecting-IP` 或其他代理头。Elementor 只校验 `REMOTE_ADDR`。CF7 只校验 `get_meta('remote_ip')`，它本质上仍是 `REMOTE_ADDR`，合法 IPv6 必须保留。CDN 后可能是代理地址，文档里保持这个限制。
- 数据库失败和异常只写现有的笼统 `error_log`。不要记录 URL、IP、User Agent、字段内容或 Webhook。
- 不要把真实 Webhook、服务器密钥、客户询盘、数据库导出或 `wp-config.php` 提交进仓库。

## 两条入队路径

两条路径共用 `EWCI::enqueue($name, $text)`。正文结构必须一致：标题、字段、分隔线、元数据。字段之间是空行（`implode("\n\n", $body)`），元数据块内部是单换行。

元数据标签固定为 `Date`、`Time`、`Page URL`、`User Agent`、`Remote IP`。不要写成 Agent。来源行分别是 `Powered by: Elementor` 和 `Powered by: Contact Form 7`。五个开关 `date`、`time`、`page`、`ua`、`ip` 对两边都生效，缺失时用“未获取到”。

Elementor：

- 时间用接收记录时的 `time()`，再 `wp_date('Y-m-d')` / `wp_date('H:i:s')`。
- 页面先取 `$_POST['referrer']`，再取 `HTTP_REFERER`。
- User Agent 取 `HTTP_USER_AGENT`。
- 上传字段只输出“客户提交了附件”。

Contact Form 7：

- 时间用 `get_meta('timestamp')`，再 `wp_date`。不要用邮件标签 `[_date]`、`[_time]`，它们跟随站点日期时间格式。
- User Agent 用 `get_meta('user_agent')`。
- 名单匹配的是 `$contact_form->title()`，大小写敏感、完全匹配，和 Elementor 共用 include/exclude。标题为空时，队列里的表单名用 `Contact Form 7 #{id}`；这个回退名不参与名单匹配。
- 跳过 submit、quiz、captcha、下划线开头字段、`_ewci_page_url`，以及名称匹配 captcha、honeypot、password、nonce、csrf、anti-spam 的字段。额外排除名单按字段名或标签，英文大小写不敏感。
- 标签优先从该表单模板里对应控件的包裹 label，或紧挨在标签前的纯文本恢复；没有则用字段名。去掉 HTML。
- `uploaded_files()` 是临时路径，posted 文件值可能是哈希。路径、URL、哈希都不能出现，只输出“客户提交了附件”。空值跳过。多值沿用 `EWCI::value()`。

## 页面 URL

不要把 `$submission->get_meta('url')` 当主来源。REST 提交时，CF7 只有在 `HTTP_REFERER` 以 `untrailingslashit(home_url())` 开头时才采用它，随后 `sanitize_url`。浏览器不会把 `#fragment` 放进 Referer。失败时回退值可能是 REST 路由。`container_post_id` 的固定链接没有片段、查询串和访客实际路径大小写。

现有实现：

1. `wpcf7_form_hidden_fields` 增加 `_ewci_page_url`。CF7 在 `sanitize_posted_data()` 里丢掉下划线字段，所以它不会进 `posted_data` 和邮件标签。
2. 只有前端脚本 `contact-form-7` 已 enqueue 时，才在 `wp_footer` 优先级 1 用 `wp_add_inline_script(..., 'before')` 注入脚本。脚本在 `submit` 捕获阶段把正在提交的表单里的该字段设为 `location.href`，必须早于 CF7 组装 FormData。`wpcf7submit` 太晚。
3. 服务端读 `$_POST['_ewci_page_url']`：必须是字符串，最长 2048 字节，只允许 http/https，拒绝 userinfo，主机与 `home_url()` 的主机大小写不敏感且完全相同。
4. 先 `sanitize_url` / `esc_url_raw`。消毒后片段丢失，且原片段只含 `[A-Za-z0-9._~-]`（例如 `#inquiryUser`）时，把片段接回去。不允许引号、尖括号、空白或脚本。
5. 回退顺序：通过校验的隐藏字段；否则仅当 `get_meta('url')` 是同一站点且不是 REST 路由时使用它；否则用 `container_post_id` 的 permalink；否则“未获取到”。

## 测试

只扩展 `tests/isolated.php`。沿用 PHP CLI、`EWCI_WP_LOAD`、`pre_http_request` 拦截和假 `$wpdb`。不要访问真实企业微信，不要要求安装或激活 CF7。测试站里如果已经启用本插件，脚本会拒绝运行，因为它要自行加载仓库里的源码。

```powershell
$env:EWCI_WP_LOAD = "C:\Users\Administrator\Local Sites\test\app\public\wp-load.php"
& "C:\Users\Administrator\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe" `
  -c "C:\Users\Administrator\AppData\Roaming\Local\run\CY65b-8LL\conf\php\php.ini" `
  -d display_errors=0 -d error_reporting=E_ERROR `
  "D:\Documents\ChatGPT\微信群组机器人\tests\isolated.php"
```

本机记录（2026-10-28，路径以后可能变化）：

- 用上面的 Local PHP 8.2.29。不要用 `D:\php-8.1.32-nts-Win32-vs16-x64\php.exe`，它的 `extension_dir` 不对，加载不了这个 WordPress。
- 测试站 `wp-config.php` 的 `DB_HOST` 是 `localhost`，MySQL 实际听在 `127.0.0.1:10006`。CLI 连不上时，只在进程内提前定义 `DB_HOST` 为 `127.0.0.1:10006`。不要把这段 prepend 或数据库配置提交进仓库。
- 测试站启用了 Elementor，没有启用 Elementor Pro Forms，也没有激活 Contact Form 7。CF7 6.1.5 源码在 `wp-content\plugins\contact-form-7`，只用于对照钩子，测试不依赖它。
- `home_url()` 的主机是 `test.local`。

1.1.0 的隔离结果是 66 passed, 0 failed。Elementor 的 `FakeEWCIRecord` 必须继续通过：来源行仍是 Elementor，隐藏字段仍被排除。CF7 至少要守住这些断言：正文和换行、`Powered by: Contact Form 7`、垃圾或中止不插入、回调不能中止邮件、下划线字段不出现、文件只有“客户提交了附件”、`#inquiryUser` 经消毒后仍在、外站 URL 和 userinfo 被拒绝、`do_not_store` 不插入。

尚未做真实 CF7 提交，也尚未做企业微信、数据库并发和 WP-Cron 端到端验证。不要把隔离测试写成已经上线验证。

## 版本和发布

仓库是私有的：`https://github.com/goodtimebaga-alt/elementor-wecom-inquiry`。默认分支 `main`。1.0.0 和 1.1.0 都在 `main` 上打附注标签。功能分支使用 `codex/` 前缀。

改版本时一起改：

- 插件头 `Version`
- `README.md`
- `CHANGELOG.md`（仓库里保持 LF，保留旧版本条目）
- `elementor-wecom-inquiry/使用说明.md`（仓库里保持 LF）

发布沿用 1.0.0：

1. 在对应提交上打附注标签，例如 `v1.1.0`。
2. 安装包只包含插件目录里的 `elementor-wecom-inquiry.php` 和 `使用说明.md`。ZIP 条目使用正斜杠，顶层目录名是 `elementor-wecom-inquiry/`。不要把测试、README 或本文件打进去。
3. 私有 GitHub Release 上传这个 ZIP。用户安装必须用 Release 附件，不要用 GitHub 自动生成的 Source code 包。
4. Release 说明要写明尚未完成的真实环境验证。

本地 `elementor-wecom-inquiry.zip` 被 `.gitignore` 忽略，只作为 Release 附件，不进 Git。

## 不要提交的本地文件

分析过程留下的 `_lines/`、`_pretty.php`、`_src_dump.txt`、`_src_pretty.txt` 不是交付物。`.gitignore` 用 `/_*` 忽略仓库根目录下划线开头的临时文件。不要把它们加进版本库，也不要把客户数据、日志或数据库转储加进去。
