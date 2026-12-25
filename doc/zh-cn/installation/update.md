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

## 更新会话和邮箱验证码

- 升级前备份数据库和配置。运行上面的更新脚本，或在应用数据库中执行一次 `misc/db_email_codes.sql` 并在项目根目录执行 `php misc/initialize_secrets.php`。新安装和新版 Docker 入口脚本会自动执行初始化。
- 初始化脚本只替换模板中的占位符。已有部署请检查 `env.yaml` 中的 `session.key` 和 `gateway.token`。如果使用过默认值、共享值或泄露过的值，请分别运行一次 `openssl rand -hex 32`，把两个不同的结果写入对应字段。密钥缺失、相同或短于 32 个字符时应用会拒绝启动。
- Docker 部署需使用包含补丁的镜像。重建容器前请安全备份配置。多实例需使用相同的密钥和数据库。更新后重启 PHP、网关与后台进程，并确认应用和 Git 用户可以读取配置。
- 旧登录会话和旧邮箱验证码会失效，用户需重新登录或申请新验证码。旧版 `totp.salt` 不再参与邮箱验证。确认 PHP 的 `mail()` 可以通过本机邮件服务发信。反向代理应将可信客户端地址传给 PHP 的 `REMOTE_ADDR`，以免用户共用同一限额。

## 不保留历史数据更新

直接选择你喜欢的安装方式，参照 [从零开始安装](install_from_scratch.md) 和 [Docker 镜像安装](install_via_docker.md) 文档重新安装即可。