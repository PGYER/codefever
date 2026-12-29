# 更新

`CodeFever Community 版本` 会根据 `CodeFever` 功能更新以及社区反馈不定期进行版本更新，对于 [从零开始安装](install_from_scratch.md) 和 [Docker 镜像安装](install_via_docker.md) 两种方式安装的用户来说，更新方式可能有所差异。

## 保留历史数据更新

> - 如果您使用 `Docker 方式安装`, 请在执行下面步骤前需要先执行 `docker container exec -it codefever /bin/bash` 登录到 `codefever` 容器的 `shell` 上

> - 执行此更新步骤后, 配置文件 `config.yaml` 和 `env.yaml` 中的内容可能会被重置。 如果你对这两个文件做过修改，更新前请备份您的修改。

按照以下步骤进行 `CodeFever` 的更新

- 运行 `cd /data/www/codefever-community` 进入指定目录
- 运行 `git pull origin master`
- 运行 `cd misc` 进入配置脚本目录
- 运行 `sh ./update.sh` 执行更新操作

## 升级前检查

- 先备份数据库和配置。数据库会给非空登录邮箱添加唯一索引。升级前运行以下查询，若有结果，请先核实各账号归属并处理重复地址。脚本遇到重复地址会停止，不会合并或删除账号。多个没有邮箱的手机号账号可以保留。

    SELECT u_email, COUNT(*) FROM cc_users WHERE u_email <> '' GROUP BY u_email HAVING COUNT(*) > 1;

- 启用 MFA 的用户需提前配置 SSH 公钥并将 Git 远端地址改为 SSH。升级后这些账号不能使用密码通过 Git HTTP 访问仓库。
- 限制历史 API 和 SQL 日志及备份的读取权限，检查访问记录，按保留策略清理历史日志。对可能已暴露的密码、MFA 密钥、Webhook 密钥和其他凭证进行轮换。更新不会删除历史日志。

## 更新会话和邮箱验证码

- 运行上面的更新脚本，或在应用数据库中依次执行 `misc/db_email_codes.sql` 和 `misc/db_account_access.sql` 并在项目根目录执行 `php misc/initialize_secrets.php`。新安装和新版 Docker 入口脚本会自动执行初始化。
- 初始化脚本只替换模板中的占位符。已有部署请检查 `env.yaml` 中的 `session.key` 和 `gateway.token`。如果使用过默认值、共享值或泄露过的值，请分别运行一次 `openssl rand -hex 32`，把两个不同的结果写入对应字段。密钥缺失、相同或短于 32 个字符时应用会拒绝启动。
- Docker 部署需使用包含补丁的镜像。重建容器前请安全备份配置。多实例需使用相同的密钥和数据库。更新后重启 PHP、网关与后台进程，并确认应用和 Git 用户可以读取配置。
- 旧登录会话和旧邮箱验证码会失效，用户需重新登录或申请新验证码。旧版 `totp.salt` 不再参与邮箱验证。确认 PHP 的 `mail()` 可以通过本机邮件服务发信。反向代理应将可信客户端地址传给 PHP 的 `REMOTE_ADDR`，以免用户共用同一限额。
- 确认 PHP 已启用 GD。头像会转换成静态 PNG，原图限制为 5 MiB、每边最多 4096 像素、总计最多 4194304 像素。旧头像读取时也会检查，无法读取的请重新上传。清除代理中已缓存的旧头像。
- 重启处理 authorized_keys 的后台进程，使其与新版应用同时生效。核对现有公钥和备份，人工恢复缺失的有效条目。新增公钥支持 Ed25519、RSA 和 NIST P-256、P-384、P-521 ECDSA。

## 不保留历史数据更新

直接选择你喜欢的安装方式，参照 [从零开始安装](install_from_scratch.md) 和 [Docker 镜像安装](install_via_docker.md) 文档重新安装即可。