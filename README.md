# Arcaea 用户中心（PHP 8）

独立的前端用户中心，放在 `public/` 目录中，**不需要**注册到 Python 服务器的 `main.py`。
视觉采用 Nightcord / 世界计划 KND 风格的夜紫主题（25:00）。

## 功能

- 登录 / 注册（邀请码 + Resend.com 邮箱验证码 + Google reCAPTCHA v2）
- 找回密码：通过注册邮箱发送一次性重置链接，重置后游戏端需要重新登录
- 登录会话默认保持 30 天，关闭浏览器或 PHP 回收会话后不需要频繁重新登录
- 被封禁的账号无法登录网站，也无法申请密码重置；已登录的网站会话会被立即踢下线
- 控制台首页：个人 PTT、#框名次、服务器概况、前五名
- 我的账号：UID、好友码、绑定邮箱、注册时间、潜力值段位
- 用户设置：修改好友码 / 记忆源点 / QQ 头像，或自行开启 / 关闭「全解」
  （搭档、世界歌曲、世界场景、在线横幅；默认关闭，存放在 `user_kvdata` 的 `settings/full_unlock_*`）
- 好友码：用户可自行修改为 000000000 - 999999999 之间的 9 位数字（全局唯一）
- 导入数据：在浏览器本地解析官服 `st3`（SQLite 成绩存档）与 `un`（解锁进度），
  勾选后写入 `user_save`，支持冲突逐项覆盖 / 放弃
- 通知：管理员可在后台发布公告，所有玩家在网站右上角的铃铛里查看并标记已读
- QQ 头像：用户自行绑定 QQ 号，网页上用 QQ 头像替换名字首字头像（未绑定或加载失败时回退首字）
- **PTT 排行榜**：按 `rating_ptt` 排序，支持搜索、段位筛选、分页
- **#框排行榜**：以“头像 + 名次框”画廊展示服务器内的 #框名次，并显示对应的世界排名分（`world_rank_score`）
- 玩家档案：从排行榜点入，查看公开资料、段位进度与 PTT 曲线
- 公开页面只显示用户名、PTT、潜力值段位与加入时间，不展示其他玩家的 UID / 好友码（管理后台除外）
- 管理后台（拆分为七个页面）
  - 总览：用户、管理员、邀请码、最高 PTT、最近注册
  - 邀请码：批量生成 / 删除 / 按状态筛选 / 分页
  - 用户管理：创建用户、搜索玩家、查看状态、封禁 / 删除账号
  - 通知：发布 / 停用 / 删除公告，查看已读人数
  - 玩家工具：成绩 / PTT 查询、Memories、改密、封禁、删除成绩、曲包解锁、云存档同步
  - 内容管理：歌曲定数、角色、物品、购买项、奖励、兑换码
  - 系统工具：刷新全部成绩评分、全量云存档同步、数据库缓存刷新队列

> **#框** 指 Arcaea 游戏内头像旁边的世界排名编号（#1、#2 …）。
> 名次与 Python 服务器 `UserInfo.global_rank` 保持一致：按 `world_rank_score` 从高到低计算，
> 同分同名次，超过 `world_rank_max`（默认 200）不显示；与按 `rating_ptt` 排序的 PTT 排行榜是两套名次。

## 目录结构

```
public/
├── index.php              # 控制台首页（需登录）
├── login.php              # 登录页
├── register.php           # 注册页
├── forgot-password.php    # 找回密码：发送重置邮件
├── reset-password.php     # 设置新密码
├── config.php             # 站点 / 数据库 / 邮件 / 段位 / 通知配置
├── .htaccess              # 关闭目录浏览
├── includes/              # 应用内部模块（禁止直接访问）
│   ├── bootstrap.php      # 配置、会话、CSRF、通用工具
│   ├── db.php             # SQLite（PDO）连接
│   ├── auth.php           # 登录 / 注册 / 封禁 / 好友码 / 管理员判定
│   ├── invite.php         # 邀请码
│   ├── admin.php          # 后台统计 / 用户清理
│   ├── admin_players.php  # 后台：玩家 / 成绩 / 云存档
│   ├── admin_content.php  # 后台：歌曲 / 角色 / 物品 / 购买 / 奖励 / 兑换码
│   ├── admin_system.php   # 后台：缓存刷新
│   ├── ranking.php        # 排行榜、#框名次、潜力值段位
│   ├── notification.php   # 网站通知
│   ├── password_reset.php # 密码重置令牌
│   ├── import_save.php    # 官服 st3 / un 数据导入
│   ├── recaptcha.php      # Google reCAPTCHA v2
│   ├── mailer.php         # Resend 邮件
│   └── layout.php         # 全站布局与展示辅助
├── pages/
│   ├── profile.php        # 我的账号
│   ├── settings.php       # 用户设置（好友码 / 记忆源点 / 全解开关 / QQ）
│   ├── import-save.php    # 导入官服 st3 / un 数据
│   ├── ptt-history.php    # PTT 记录
│   ├── ranking.php        # PTT 排行榜
│   ├── frame.php          # #框排行榜
│   └── player.php         # 玩家档案
├── admin/
│   ├── index.php          # 后台总览
│   ├── invites.php        # 邀请码管理
│   ├── users.php          # 用户管理
│   ├── notifications.php  # 通知管理
│   ├── players.php        # 玩家工具
│   ├── content.php        # 内容管理
│   └── system.php         # 系统工具
├── api/
│   ├── send_code.php      # AJAX：发送邮箱验证码
│   ├── notifications_read.php # AJAX：标记通知已读
│   ├── query_player.php   # 公开查分：好友码 / 用户名
│   └── import_save.php    # AJAX：导入 st3 / un 数据
├── actions/
│   └── logout.php         # 退出登录
└── assets/
    ├── style.css
    ├── main.js
    ├── import-save.js
    ├── ptt-chart.js
    └── vendor/            # sql.js（MIT，浏览器本地解析 SQLite）
```

## 环境要求

- PHP >= 8.1，需要扩展：`pdo_mysql`、`curl`、`session`
- MySQL >= 8.0
- Python 服务器（arcaea-server）已启动过一次，完成 MySQL 建库建表
  （若检测到旧版 SQLite 数据库，会自动导入）

## 使用方法

1. 先运行一次 Python 服务器，自动创建 MySQL 数据库与表结构：

   ```bash
   python main.py
   ```

2. 编辑 `public/config.php`：

   - `db`：MySQL 连接信息（`host` / `port` / `database` / `user` / `password` / `charset`），
     需要与 Python `config.py` 的 `MYSQL_*` 保持一致
   - `site_url`：站点对外地址，用于密码重置邮件里的链接；留空时按请求自动推断
   - `score_clear_bonus`：成绩 rating 计算用的 CLEAR_BONUS，需与 Python 一致（默认 0.2）
   - `ptt_best10_weight` / `ptt_best50_weight`：PTT 权重，需与 Python
     `core/config_manager.py` 的 `BEST10_WEIGHT` / `BEST50_WEIGHT` 一致（默认 1/60）
   - `resend.api_key` / `resend.from`：Resend.com 配置
   - `resend.enabled`：配置完成后设为 `true`
   - `session_lifetime`：登录会话有效期（秒），默认 30 天
   - `session_save_path`：会话文件目录，留空时使用系统临时目录下的 `arcaea_web_sessions`
   - `session_save_handler`：会话存储方式，`files`（默认）或 `redis`。
     宝塔等面板会把 php.ini 的 `session.save_handler` 设为 `redis`，
     服务器没有可用 Redis 时会出现 `Redis connection not available` 警告，保持 `files` 即可
   - `session_redis`：`session_save_handler` 为 `redis` 时的连接信息（`host` / `port` / `auth` / `database` / `prefix` / `timeout`），
     Redis 连接失败时会自动回退到本地文件
   - `password_reset_ttl` / `password_reset_cooldown`：重置链接有效期与同账号发信冷却
   - `password_reset_daily_limit`：同一账号 24 小时内最多申请重置密码的次数（默认 2）
   - `recaptcha.enabled` / `site_key` / `secret_key`：Google reCAPTCHA v2（复选框）配置
   - `ptt_frames`：潜力值段位范围与配色（默认 0 / 3.5 / 7 / 10 / 11 / 12 / 12.5 / 13）
   - `ptt_hidden_label`：隐藏潜力值时展示的文字（默认「潜力值隐藏」）
   - `ranking_page_size` / `frame_page_size`：排行榜每页人数

3. 启动前端：

   ```bash
   php -S 0.0.0.0:8000 -t public
   ```

   或使用 Apache / Nginx，将站点根目录指向 `public/`。
   使用 Apache 时，`includes/.htaccess` 会阻止直接访问内部模块。

4. 浏览器访问 `http://127.0.0.1:8000/`，会跳转到登录页。

> 静态资源（CSS / JS / 图标）通过 `asset_url()` 自动附带文件修改时间版本号。
> 部署新文件后 URL 会自动变化，不需要手动清理浏览器或 Cloudflare 缓存。

## 排行榜规则

- PTT 排行榜只统计 `rating_ptt > 0` 且未隐藏 PTT（`is_hide_rating = 0`）的玩家。
- PTT 名次使用 SQLite 窗口函数 `ROW_NUMBER()` 计算，排序为：
  `rating_ptt DESC, join_date ASC, user_id ASC`。
- #框名次按 `world_rank_score` 从高到低计算（同分同名次），
  与 Python 服务器 `core/user.py` 的 `UserInfo.global_rank` 一致；
  隐藏 PTT 的玩家仍占用名次，只是不在页面上展示。
  `public/config.php` 中的 `world_rank_enabled` / `world_rank_max` 需要与
  Python `config.py` 的 `ENABLE_WORLD_RANK` / `WORLD_RANK_MAX` 保持一致。
- PTT 页面统一显示到小数点后三位。
- 潜力值段位与 Arcaea Wiki 一致，页面直接展示范围，背景色随段位变化：
  - 0.000—3.499（灰）
  - 3.500—6.999（绿）
  - 7.000—9.999（蓝）
  - 10.000—10.999（紫）
  - 11.000—11.999（红）
  - 12.000—12.499（黑，★）
  - 12.500—12.999（黑，★★）
  - 13.000及以上（黑，★★★）
  - 隐藏潜力值时显示「潜力值隐藏」
- 12.000 起显示一颗星（摘星），12.500 起两颗星（双星），13.000 起三颗星（三星）。
- 段位阈值与文字可以在 `config.php` 的 `ptt_frames` / `ptt_hidden_label` 中调整。

## 账号与安全

- 好友码可以在「用户设置」页自行修改：必须是 9 位数字（000000000 - 999999999），且不能与其他玩家重复。
  修改后需要重新登录游戏客户端才会同步。
- 封禁状态与 Python 服务器一致：
  - `password = ''` 为永久封禁；
  - `ban_flag` 为 `"天数:封禁结束毫秒时间戳"`，结束时间未到为临时封禁。
  - 被封禁的账号不能登录网站，也不能申请密码重置；已经登录的网站会话会在下一次请求时被踢下线。
- 密码重置：
  - 用户在登录页点击「忘记密码」，填写注册邮箱后收到一封带一次性链接的邮件；
  - 令牌只以 SHA-256 散列保存在 `web_password_reset` 表，默认 30 分钟过期、单次使用；
  - 重置成功后会让该账号在游戏端已有的 `login` token 失效，需要使用新密码重新登录；
  - 同一账号 24 小时内最多发出 2 封重置邮件（`password_reset_daily_limit`，发送失败的不计入），
    超出后提示明天再试或联系管理员；重新申请会让旧链接立即失效；
  - 邮箱不存在 / 账号被封禁时不会发信，但页面提示保持一致，避免枚举账号。
- 登录会话默认保持 30 天（`session_lifetime`），关闭浏览器后不需要重新登录。
  修改 `session_name` 会让旧会话立即失效。

## 导入官服数据

- 页面：`pages/import-save.php`，登录后从侧栏「导入数据」进入。
- 文件位置：官服 Android 设备上的
  `/data/user/0/moe.low.arc/files/st3`（成绩 SQLite 数据库）与
  `/data/user/0/moe.low.arc/files/un`（解锁进度，plist 或 JSON）。
  访问该目录需要 root / adb / Shizuku，建议先复制到电脑再上传。
- 解析完全在浏览器本地完成（`sql.js` + DOMParser），原始文件不会上传到服务器；
  `api/import_save.php` 只接收用户勾选后的 JSON 数据。
- 映射关系：
  - `st3.scores` → `scores_data`（同一谱面只保留最高分）
  - `st3.cleartypes` → `clearlamps_data`（同一谱面只保留最高 Clear）
  - `un` → `unlocklist_data`（`unlock_key` / `complete`）
- 保存时服务器会先读取当前 `user_save`，再按选择合并；已存在的项目会显示进度冲突，
  可以逐项或一键选择「覆盖 / 放弃」。
- 写入格式与 Python `SaveData` 一致：`{"":[...]}` 包装的 JSON；
  不会改动未选中的段（`clearedsongs` / `story` 等保持原样）。
- 每次导入写回后会把 `installid_data` 中的最后一位数字替换成另一位数字
  （没有可用值时会生成新的 UUID），避免与官服原安装标识完全相同。
- 写入 `user_save` 后会立即执行「云存档同步到成绩」，按当前 `chart` 定数重算
  `best_score` 的 `rating` / `score_v2`，并重算 `user.rating_ptt` 与 `world_rank_score`。
  游戏客户端仍需同步云存档才能看到新的成绩与解锁进度。

## 查分 API

- 地址：`api/query_player.php`，无需登录，返回 JSON。
- 参数（至少提供一项，好友码优先）：
  - `user_code`（或 `code`）：好友码，1-10 位数字；
  - `name`（或 `username`）：用户名，精确匹配；
  - `limit` / `offset`：可选，分页返回 `best_scores`；`limit=0`（默认）返回全部。
- 示例：

  ```text
  GET /api/query_player.php?user_code=123456789
  GET /api/query_player.php?name=玩家名&limit=30
  POST /api/query_player.php
  Content-Type: application/json

  {"user_code": "123456789", "name": "玩家名"}
  ```

- 返回内容：
  - `user`：账号信息（user_id、用户名、好友码、PTT、注册时间、搭档、封禁状态、#框名次等）；
    隐藏 PTT 的玩家 `rating_ptt` / `world_rank` / `world_rank_score` 为 `null`；
  - `summary`：Best 成绩数量与 best10 / best30 / best50 / recent10 平均分；
  - `best_scores`：全部 Best 成绩，按 rating 从高到低，含曲名、难度、定数、分数、单曲 rating、score_v2 与 Clear 信息；
  - `recent_scores`：recent30 最近成绩，按游玩时间从新到旧。
- 不返回邮箱、密码、token 等敏感字段。

## 通知

- 管理员在「管理后台 → 通知」发布公告，标题 1-60 字符、内容 1-1000 字符。
- 所有登录玩家在右上角铃铛里看到启用中的通知；未读数量显示在铃铛角标上。
- 玩家点击「全部已读」后，已读记录写入 `web_notification_read`。
- 通知可以停用（不再展示）或删除（同时删除已读记录）；已停用的通知仍保留在后台列表。

## Google reCAPTCHA v2

- 在 `config.php` 的 `recaptcha` 中填写 `site_key` / `secret_key` 并将 `enabled` 设为 `true` 后，
  登录、注册、找回密码、重置密码、封禁申诉表单会显示 reCAPTCHA v2 复选框（「我不是机器人」），
  并在服务端校验 token。
- 高风险时由 Google 弹出图片选择挑战（消防栓、摩托车、红绿灯等）。
- 未填写密钥时自动视为关闭，不影响原有登录流程。
- 密钥必须是 **v2（复选框）** 类型；v3 密钥不会渲染复选框。
- 本地调试可以使用 Google 官方测试密钥（始终通过）：
  - `site_key`：`6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI`
  - `secret_key`：`6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe`

## 全解开关

- 用户可以在「用户设置」页分别开启 / 关闭四个全解开关（搭档、世界歌曲、世界场景、在线横幅），默认全部关闭。
- 设置保存在 `user_kvdata` 表：`class = 'settings'`，四个 key 分别为
  `full_unlock_character`、`full_unlock_world_song`、`full_unlock_world_unlock`、`full_unlock_online_banner`，
  `value = 0/1`。Python 服务器在每次请求中按功能读取（`core/sql.py: get_user_full_unlock`）。
- 开启「全解搭档」后读取 `user_char_full`；网页保存时和 Python 生成搭档列表时都会补齐
  `user_char_full` 中缺失的搭档记录，避免旧账号缺少后来新增的搭档。
- 开启「全解世界歌曲」后解锁全部世界歌曲；是否包含地图奖励歌曲由 Python `config.py` 的
  `WORLD_SONG_FULL_UNLOCK_WITHOUT_MAP` 控制。
- 关闭对应开关后恢复为真实的 `user_char` / `user_item` 数据，全解期间不会修改这些真实数据。
- 旧版的单开关 `settings/full_unlock` 仍作为兼容回退：没有分项记录时沿用旧值；
  在网页保存一次后会删除旧记录。
- 网页 `config.php` 的 `full_unlock_default` 与 Python `config.py` 的 `FULL_UNLOCK_DEFAULT`
  需要保持一致，用于用户从未设置过开关时的默认值。
- 切换后需要重新登录游戏客户端才会刷新搭档与物品列表。

## QQ 头像

- 用户可在「用户设置」页自行绑定 / 解绑 QQ 号，格式为 5-12 位数字且不能以 0 开头。
- QQ 号保存在 `user_kvdata` 表：`class = 'profile'`、`key = 'qq'`、`value = QQ 号`，由网页端读写，Python 服务器不感知。
- 未显式绑定 QQ 号时，如果注册邮箱是「QQ号@qq.com」，会自动使用邮箱中的 QQ 号作为头像；
  显式绑定始终优先于邮箱推导。
- 网页通过 `https://q.qlogo.cn/headimg_dl?dst_uin=<QQ>&spec=140` 显示头像，
  未绑定、邮箱不是 QQ 邮箱或头像加载失败时回退为名字首字。
- 头像在控制台、我的账号、玩家档案、PTT 排行榜、#框画廊和管理后台统一生效。
- 公开页面不会以文字形式展示 QQ 号。

## 邀请码与管理员

- 注册必须填写邀请码；邀请码由管理员在后台批量生成，12 位大写字母数字，用过即失效。
- 邀请码表 `invite_code` 已加入游戏数据库 schema（`database/init/tables.sql`），
  新库初始化或旧库升级时自动创建；数据库迁移会把旧库中的邀请码一起带到新库。
  网页端保留 `CREATE TABLE IF NOT EXISTS`，仅用于兼容尚未升级的旧数据库。
- **管理员判定**：`user_role` 表中存在该 `user_id` 记录。
  内置的 `2000000 / admin` 账号已移除（数据库升级到 `v2.12.1.20` 时会自动清理），
  请给自己的账号手动添加一条记录：`INSERT INTO user_role VALUES(<你的 user_id>, 'admin');`。
- 删除账号会清理主库与日志库中该 `user_id` 的全部数据，并释放其使用过的邀请码。

## 后台创建用户

- 管理后台「用户管理」页可以直接创建账号，不需要邮箱验证码与邀请码。
- 必填项只有用户名；邮箱、初始密码与邀请码均为选填。
- 初始密码留空时自动生成，只在创建成功后的提示中显示一次；邮箱留空时玩家无法自助找回密码。
- 好友码按注册规则自动生成（9 位数字，随机且不与现有玩家重复）。
- 填写邀请码时，该邀请码会在同一事务内被标记为已使用。
- 新账号与注册账号完全一致（user_id 递增、初始角色 0 / 1、全解锁搭档、默认记忆源点），创建后可立即登录游戏与网站。

## 旧版 web 管理页迁移

- 旧版 Flask 的 `/web` 管理页（`latest version/web/` 与 `templates/web/`）已经删除，
  `main.py` 不再注册 `web.login` / `web.index` blueprint。
- 原管理页的全部功能已迁移到 `public/admin/`：
  - 玩家查询、单玩家成绩 / PTT、全玩家列表 → `admin/players.php`
  - Memories、改密、封禁、删除成绩、曲包解锁、云存档同步 → `admin/players.php`
  - 歌曲 / 谱面定数、角色、物品、购买项、奖励、兑换码 → `admin/content.php`
  - 旧数据库上传合并、刷新全部评分、全量云存档同步 → `admin/system.php`
- 「刷新 song / bundle / map 内存缓存」仍然需要运行中的 Python 进程执行。
  系统工具不会调用游戏 HTTP API，而是向共享 MySQL 的 `config` 表写入刷新标记：
  - `admin_cache_refresh_songhash`
  - `admin_cache_refresh_bundle`
  - `admin_cache_refresh_worldmap`
- Python 服务在后续请求前读取标记，并执行原有缓存刷新逻辑。
  管理后台提交后不需要配置 `python_admin_url` 或 `python_admin_token`，
  也不需要开放任何内部 HTTP 管理接口。
- 管理后台写入标记会立即完成；Python 在后续游戏请求前应用刷新。
  检查间隔可通过 Python `config.py` 的 `CACHE_REFRESH_POLL_INTERVAL` 调整（默认 1 秒）。

## 与 Python 服务器的一致性

- 密码：SHA-256（hex），与 `hashlib.sha256(password).hexdigest()` 一致。
- 注册逻辑与 `core/user.py` 的 `UserRegister.register()` 一致：
  - `user_id`：`max(user_id) + 1`，空表从 `2000001` 开始
  - 好友码：9 位随机数字，全局唯一
  - 初始角色 `user_char`（角色 0、1）与全解锁 `user_char_full`
  - 初始记忆源点由 `default_memories` 控制
- 登录校验与 `server/auth.py` 一致；网页登录不会写入 `login` 表，不影响设备数限制。
- 网页端新增的 `web_notification`、`web_notification_read`、`web_password_reset` 已加入
  `database/init/tables.sql` 与 Python `core/constant.py` 的 `DATABASE_MIGRATE_TABLES`，
  数据库升级时会和 `invite_code` 一样被保留下来。

## 安全说明

- 验证码只以 SHA-256 散列形式保存在 PHP 会话中，有有效期与错误次数限制；
- 密码重置令牌只保存 SHA-256 散列，单次使用、默认 30 分钟过期；
- 同一邮箱有重发冷却，同一 IP 每天有发送次数上限；
- 表单带有 CSRF 校验，管理后台所有操作都需登录且 `user_role` 有记录；
- `config.php` 含真实密钥时请勿提交到公开仓库；
- 生产环境建议启用 HTTPS，会话 Cookie 会自动带上 `Secure` 标记。
