# Arcaea Server Web

Arcaea 私服的用户中心与排行榜前端（PHP 8），配合 Rust 后端使用。

- 前端仓库：<https://github.com/XiaoXinQwQOvOawa/Arcaea-server-web>
- 后端仓库（Rust）：<https://github.com/XiaoXinQwQOvOawa/Arcaea-server-rust>
- 开源协议：**GPL-3.0**

## 功能

- 登录 / 注册（邀请码 + 邮箱验证码 + Google reCAPTCHA v2）
- 找回 / 重置密码（邮件一次性链接，重置后游戏端需重新登录）
- 控制台：个人 PTT、#框名次、服务器概况、Top 5
- 我的账号：UID、好友码、绑定邮箱、注册时间、潜力值段位
- 用户设置：改好友码 / 记忆源点 / QQ 头像；搭档、世界歌曲、世界场景、在线横幅全解开关
- 导入官服存档（`st3` 成绩 / `un` 解锁）到云存档，冲突可逐项覆盖或放弃
- PTT 排行榜、#框排行榜、玩家档案（含 PTT 曲线）
- 站内通知：后台发布，玩家在铃铛里查看并标记已读
- 管理后台：总览 / 邀请码 / 用户 / 通知 / 玩家工具 / 内容管理 / 系统工具 / 封禁申诉
- 查分 API：`api/query_player.php`（免登录，返回 JSON）

## 环境要求

- PHP >= 8.1，扩展：`pdo_mysql`、`curl`、`session`
- MySQL >= 8.0
- 先启动 Rust 后端（自动建库建表），前端与后端共用同一个数据库

## 部署

1. 按后端仓库 README 启动 `arcaea-server`，完成数据库初始化。
2. 编辑 `config.php`：数据库连接、`site_url`、Resend、reCAPTCHA、会话与段位等。
3. 用 Apache / Nginx 指向本目录，或本地起服：

   ```bash
   php -S 0.0.0.0:8000
   ```

4. 浏览器访问站点，会自动跳转登录页。

## 配置

`config.php` 主要配置项：

| 配置 | 说明 |
| --- | --- |
| `db` | MySQL 连接，需与后端一致 |
| `site_url` | 站点对外地址，密码重置邮件链接使用；留空自动推断 |
| `resend` | Resend.com 邮件服务 |
| `recaptcha` | Google reCAPTCHA v2（复选框） |
| `session_*` | 会话有效期与存储方式（`files` / `redis`） |
| `ptt_frames` / `world_rank_*` | 潜力值段位与 #框名次 |

> `score_clear_bonus`、`ptt_best10_weight`、`ptt_best50_weight`、`full_unlock_default`、
> `world_rank_enabled` / `world_rank_max` 需与后端保持一致。

## 目录结构

```
.
├── index.php              # 控制台首页（需登录）
├── login.php              # 登录
├── register.php           # 注册
├── forgot-password.php    # 找回密码
├── reset-password.php     # 设置新密码
├── banned.php             # 封禁申诉
├── config.php             # 站点 / 数据库 / 邮件 / 段位配置
├── .htaccess              # 关闭目录浏览
├── includes/              # 内部模块（auth / db / ranking / admin / 邮件 / 导入…）
├── pages/                 # 登录后页面（账号 / 设置 / 导入 / 排行榜 / 档案…）
├── admin/                 # 管理后台
├── api/                   # AJAX 与查分接口
├── actions/               # logout 等动作
└── assets/                # CSS / JS / 图标 / vendor
```

## 协议

本项目以 **GPL-3.0** 协议开源，详见 [LICENSE](LICENSE)。
Rust 后端同样使用 GPL-3.0。
