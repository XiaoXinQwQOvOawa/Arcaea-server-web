<?php
declare(strict_types=1);

/**
 * Resend.com 邮件发送客户端
 * 文档：https://resend.com/docs/api-reference/emails/send-email
 */

require_once __DIR__ . '/bootstrap.php';

function resend_config(): array
{
    $config = app_config();
    return is_array($config['resend'] ?? null) ? $config['resend'] : [];
}

/**
 * 规范化 / 校验 Resend 发件地址（from）。
 * 支持 email@example.com 与 Name <email@example.com>。
 */
function normalize_from(string $from): ?string
{
    $from = trim($from);
    $from = (string)preg_replace('/[\r\n\t]+/', ' ', $from);
    $from = (string)preg_replace('/\s+/', ' ', $from);

    if ($from === '') {
        return null;
    }

    if (preg_match('/^[^\s<>@]+@[^\s<>@]+\.[^\s<>@]+$/', $from)) {
        return $from;
    }

    if (preg_match('/^(.+?)\s*<([^\s<>@]+@[^\s<>@]+\.[^\s<>@]+)>$/u', $from, $m)) {
        return trim($m[1]) . ' <' . $m[2] . '>';
    }

    return null;
}

/**
 * 发送一封 HTML 邮件。
 *
 * @return array{0: bool, 1: ?string} [是否成功, 错误信息]
 */
function resend_send(string $to, string $subject, string $html): array
{
    $conf = resend_config();

    if (empty($conf['enabled']) || empty($conf['api_key'])) {
        return [false, 'Resend 未配置：请填写 public/config.php 中的 api_key 并将 enabled 设为 true'];
    }

    $from = normalize_from((string)($conf['from'] ?? ''));
    if ($from === null) {
        return [
            false,
            '发件地址（from）格式不正确，当前值：' . var_export($conf['from'] ?? '', true)
            . '。请按 `Name <email@example.com>` 或 `email@example.com` 格式填写'
            . ' public/config.php 中的 from，且发件域名需在 Resend 后台完成验证',
        ];
    }

    $payload = [
        'from'    => $from,
        'to'      => [$to],
        'subject' => $subject,
        'html'    => $html,
    ];

    $ch = curl_init($conf['api_url'] ?? 'https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $conf['api_key'],
            'Content-Type: application/json',
        ],
    ]);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($errno !== 0) {
        return [false, '邮件发送失败（网络错误）：' . $error];
    }

    if ($status < 200 || $status >= 300) {
        $msg = 'HTTP ' . $status;
        $resp = json_decode((string)$body, true);
        if (is_array($resp) && !empty($resp['message'])) {
            $msg .= '：' . $resp['message'];
        }
        return [false, '邮件发送失败：' . $msg];
    }

    return [true, null];
}

/** 生成注册验证码邮件正文（HTML） */
function resend_verification_html(int $code, int $ttlSeconds): string
{
    $minutes = max(1, intdiv($ttlSeconds, 60));

    return '<div style="margin:0;padding:36px 16px;background:#0d0b13;font-family:\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;">'
        . '<div style="max-width:520px;margin:0 auto;border:1px solid rgba(196,176,255,.18);border-radius:20px;'
        . 'background:linear-gradient(160deg,#1b1726,#121019);padding:34px 30px;color:#efeaf9;">'
        . '<div style="font-size:12px;letter-spacing:4px;color:#a78be0;text-transform:uppercase;">Nightcord Console</div>'
        . '<div style="font-size:24px;font-weight:700;margin-top:10px;color:#f6f1ff;">Arcaea Server · 邮箱验证</div>'
        . '<p style="margin:18px 0 22px;font-size:14px;line-height:1.8;color:#b7aecb;">'
        . '感谢注册本服务器。请在注册页面输入下面的验证码，完成邮箱验证：</p>'
        . '<div style="padding:18px 0;border:1px dashed rgba(196,176,255,.45);border-radius:14px;'
        . 'background:rgba(167,139,224,.08);text-align:center;font-size:38px;font-weight:700;'
        . 'letter-spacing:10px;color:#d8c8ff;">' . $code . '</div>'
        . '<p style="margin:22px 0 0;font-size:13px;line-height:1.8;color:#8d84a5;">'
        . '验证码 ' . $minutes . ' 分钟内有效，请勿泄露给他人。如果不是你本人操作，请忽略这封邮件。</p>'
        . '<p style="margin:18px 0 0;font-size:12px;color:#6f6787;">25:00 · 深夜的旋律仍在继续</p>'
        . '</div></div>';
}

/** 生成封禁申诉通知邮件正文（HTML，发给管理员） */
function resend_ban_appeal_html(array $info): string
{
    $safe = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

    $playerName = $safe((string)($info['name'] ?? '未知玩家'));
    $userCode = $safe((string)($info['user_code'] ?? '—'));
    $reason = $safe((string)($info['ban_reason'] ?? ''));
    $banType = $safe((string)($info['ban_type_text'] ?? '—'));
    $content = nl2br($safe((string)($info['content'] ?? '')));
    $contact = $safe((string)($info['contact'] ?? ''));
    $createdAt = $safe((string)($info['created_at_text'] ?? ''));
    $adminUrl = $safe((string)($info['admin_url'] ?? ''));

    return '<div style="margin:0;padding:36px 16px;background:#0d0b13;font-family:\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;">'
        . '<div style="max-width:560px;margin:0 auto;border:1px solid rgba(196,176,255,.18);border-radius:20px;'
        . 'background:linear-gradient(160deg,#1b1726,#121019);padding:34px 30px;color:#efeaf9;">'
        . '<div style="font-size:12px;letter-spacing:4px;color:#a78be0;text-transform:uppercase;">Nightcord Console</div>'
        . '<div style="font-size:24px;font-weight:700;margin-top:10px;color:#f6f1ff;">Arcaea Server · 封禁申诉</div>'
        . '<p style="margin:18px 0 22px;font-size:14px;line-height:1.8;color:#b7aecb;">'
        . '玩家 <strong style="color:#f6f1ff;">' . $playerName . '</strong> 提交了封禁申诉，点击下面的按钮前往申诉管理页处理：</p>'
        . '<p style="margin:0 0 22px;text-align:center;">'
        . '<a href="' . $adminUrl . '" style="display:inline-block;padding:13px 30px;border-radius:12px;'
        . 'background:linear-gradient(160deg,#b394ef,#8b6dd0);color:#120f1a;font-size:14px;font-weight:700;'
        . 'text-decoration:none;">处理该申诉</a></p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px;color:#b7aecb;margin:0 0 20px;">'
        . '<tr><td style="padding:6px 0;color:#8d84a5;width:96px;">玩家</td><td style="padding:6px 0;color:#efeaf9;">'
        . $playerName . '（好友码 ' . $userCode . '）</td></tr>'
        . '<tr><td style="padding:6px 0;color:#8d84a5;">封禁类型</td><td style="padding:6px 0;color:#efeaf9;">' . $banType . '</td></tr>'
        . '<tr><td style="padding:6px 0;color:#8d84a5;">封禁原因</td><td style="padding:6px 0;color:#efeaf9;">'
        . ($reason !== '' ? $reason : '未填写') . '</td></tr>'
        . '<tr><td style="padding:6px 0;color:#8d84a5;">提交时间</td><td style="padding:6px 0;color:#efeaf9;">' . $createdAt . '</td></tr>'
        . '<tr><td style="padding:6px 0;color:#8d84a5;">联系方式</td><td style="padding:6px 0;color:#efeaf9;">'
        . ($contact !== '' ? $contact : '未填写') . '</td></tr>'
        . '</table>'
        . '<div style="margin:0 0 8px;font-size:13px;color:#8d84a5;">申诉内容：</div>'
        . '<div style="padding:16px 18px;border:1px dashed rgba(196,176,255,.45);border-radius:14px;'
        . 'background:rgba(167,139,224,.08);font-size:13px;line-height:1.9;color:#d8c8ff;">' . $content . '</div>'
        . '<p style="margin:18px 0 0;font-size:12px;line-height:1.8;color:#8d84a5;word-break:break-all;">'
        . '如果按钮无法点击，请复制以下链接到浏览器打开：<br>'
        . '<a href="' . $adminUrl . '" style="color:#cdb9ff;">' . $adminUrl . '</a></p>'
        . '<p style="margin:18px 0 0;font-size:12px;color:#6f6787;">25:00 · 深夜的旋律仍在继续</p>'
        . '</div></div>';
}

/** 生成解封通知邮件正文（HTML，发给玩家） */
function resend_unban_html(string $name, ?string $newPassword): string
{
    $safeName = htmlspecialchars($name !== '' ? $name : '玩家', ENT_QUOTES, 'UTF-8');

    $passwordBlock = '';
    if ($newPassword !== null && $newPassword !== '') {
        $safePassword = htmlspecialchars($newPassword, ENT_QUOTES, 'UTF-8');
        $passwordBlock = '<div style="margin:22px 0 0;">'
            . '<div style="margin:0 0 8px;font-size:13px;color:#8d84a5;">由于永久封禁时登录密码已被清除，系统为你生成了临时密码：</div>'
            . '<div style="padding:18px 0;border:1px dashed rgba(196,176,255,.45);border-radius:14px;'
            . 'background:rgba(167,139,224,.08);text-align:center;font-size:26px;font-weight:700;'
            . 'letter-spacing:4px;color:#d8c8ff;">' . $safePassword . '</div>'
            . '<p style="margin:14px 0 0;font-size:13px;line-height:1.8;color:#8d84a5;">'
            . '请使用该临时密码登录网站或游戏，并在「用户设置」中尽快修改为自己的密码。</p>'
            . '</div>';
    }

    return '<div style="margin:0;padding:36px 16px;background:#0d0b13;font-family:\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;">'
        . '<div style="max-width:520px;margin:0 auto;border:1px solid rgba(196,176,255,.18);border-radius:20px;'
        . 'background:linear-gradient(160deg,#1b1726,#121019);padding:34px 30px;color:#efeaf9;">'
        . '<div style="font-size:12px;letter-spacing:4px;color:#a78be0;text-transform:uppercase;">Nightcord Console</div>'
        . '<div style="font-size:24px;font-weight:700;margin-top:10px;color:#f6f1ff;">Arcaea Server · 账号已解封</div>'
        . '<p style="margin:18px 0 22px;font-size:14px;line-height:1.8;color:#b7aecb;">'
        . $safeName . '，你的账号已完成核查并解除封禁，现在可以正常登录了。</p>'
        . $passwordBlock
        . '<p style="margin:22px 0 0;font-size:13px;line-height:1.8;color:#8d84a5;">'
        . '请遵守服务器规则，祝游戏愉快。如果这不是你本人的操作，请忽略这封邮件。</p>'
        . '<p style="margin:18px 0 0;font-size:12px;color:#6f6787;">25:00 · 深夜的旋律仍在继续</p>'
        . '</div></div>';
}

/** 生成密码重置邮件正文（HTML） */
function resend_password_reset_html(string $name, string $link, int $ttlSeconds): string
{
    $minutes = max(1, intdiv($ttlSeconds, 60));
    $safeName = htmlspecialchars($name !== '' ? $name : '玩家', ENT_QUOTES, 'UTF-8');
    $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

    return '<div style="margin:0;padding:36px 16px;background:#0d0b13;font-family:\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;">'
        . '<div style="max-width:520px;margin:0 auto;border:1px solid rgba(196,176,255,.18);border-radius:20px;'
        . 'background:linear-gradient(160deg,#1b1726,#121019);padding:34px 30px;color:#efeaf9;">'
        . '<div style="font-size:12px;letter-spacing:4px;color:#a78be0;text-transform:uppercase;">Nightcord Console</div>'
        . '<div style="font-size:24px;font-weight:700;margin-top:10px;color:#f6f1ff;">Arcaea Server · 密码重置</div>'
        . '<p style="margin:18px 0 22px;font-size:14px;line-height:1.8;color:#b7aecb;">'
        . $safeName . '，我们收到了重置你的网站登录密码的请求。点击下面的按钮设置新密码：</p>'
        . '<p style="margin:0 0 22px;text-align:center;">'
        . '<a href="' . $safeLink . '" style="display:inline-block;padding:13px 30px;border-radius:12px;'
        . 'background:linear-gradient(160deg,#b394ef,#8b6dd0);color:#120f1a;font-size:14px;font-weight:700;'
        . 'text-decoration:none;">重置密码</a></p>'
        . '<p style="margin:0 0 18px;font-size:12px;line-height:1.8;color:#8d84a5;word-break:break-all;">'
        . '如果按钮无法点击，请复制以下链接到浏览器打开：<br>'
        . '<a href="' . $safeLink . '" style="color:#cdb9ff;">' . $safeLink . '</a></p>'
        . '<p style="margin:0;font-size:13px;line-height:1.8;color:#8d84a5;">'
        . '链接 ' . $minutes . ' 分钟内有效，只能使用一次。重置成功后，游戏端需要使用新密码重新登录。'
        . '如果不是你本人操作，请忽略这封邮件，你的密码不会被修改。</p>'
        . '<p style="margin:18px 0 0;font-size:12px;color:#6f6787;">25:00 · 深夜的旋律仍在继续</p>'
        . '</div></div>';
}
