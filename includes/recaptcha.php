<?php
declare(strict_types=1);

/**
 * Google reCAPTCHA v2 人机验证
 *
 * 配置见 config.php 的 recaptcha 段。未填写 site_key / secret_key 时自动视为关闭，
 * 不会阻断登录、注册或密码重置。
 *
 * 使用 v2 复选框（「我不是机器人」），高风险时由 Google 弹出图片选择挑战。
 */

require_once __DIR__ . '/bootstrap.php';

function recaptcha_config(): array
{
    $config = app_config();
    return is_array($config['recaptcha'] ?? null) ? $config['recaptcha'] : [];
}

function recaptcha_enabled(): bool
{
    $conf = recaptcha_config();
    return !empty($conf['enabled'])
        && trim((string)($conf['site_key'] ?? '')) !== ''
        && trim((string)($conf['secret_key'] ?? '')) !== '';
}

function recaptcha_site_key(): string
{
    return trim((string)(recaptcha_config()['site_key'] ?? ''));
}

/** 输出表单里的 reCAPTCHA 组件（未启用时不输出任何内容） */
function render_recaptcha_widget(): void
{
    if (!recaptcha_enabled()) {
        return;
    }

    echo '<div class="recaptcha-wrap">';
    echo '<div class="g-recaptcha" data-sitekey="' . e(recaptcha_site_key()) . '"'
        . ' data-theme="dark"></div>';
    echo '</div>';
}

/** 输出 reCAPTCHA 脚本（放在 </body> 前，未启用时不输出） */
function render_recaptcha_script(): void
{
    if (!recaptcha_enabled()) {
        return;
    }

    $scriptUrl = trim((string)(recaptcha_config()['script_url'] ?? 'https://www.google.com/recaptcha/api.js'));
    if ($scriptUrl === '') {
        $scriptUrl = 'https://www.google.com/recaptcha/api.js';
    }
    $separator = strpos($scriptUrl, '?') === false ? '?' : '&';

    echo '<script src="' . e($scriptUrl . $separator . 'hl=zh-CN') . '" async defer></script>';
}

/**
 * 认证表单提交失败后重置 reCAPTCHA。
 * v2 的 token 只能使用一次，不重置的话用户修正表单后再次提交会报重复验证。
 */
function render_recaptcha_reset_after_post(): void
{
    if (!recaptcha_enabled() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    echo '<script>(function(){var n=0;function r(){'
        . 'if(window.grecaptcha&&window.grecaptcha.reset){try{window.grecaptcha.reset();}catch(e){}}'
        . 'else if(n++<100){setTimeout(r,100);}'
        . '}r();})();</script>';
}

/**
 * 服务端校验 reCAPTCHA token。
 *
 * @return array{0: bool, 1: ?string} [是否通过, 错误信息]
 */
function recaptcha_verify(?string $token): array
{
    if (!recaptcha_enabled()) {
        return [true, null];
    }

    $token = trim((string)$token);
    if ($token === '') {
        return [false, '请先完成人机验证'];
    }

    $conf = recaptcha_config();
    $payload = [
        'secret'   => (string)$conf['secret_key'],
        'response' => $token,
    ];

    $remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if ($remoteIp !== '') {
        $payload['remoteip'] = $remoteIp;
    }

    $ch = curl_init((string)($conf['verify_url'] ?? 'https://www.google.com/recaptcha/api/siteverify'));
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    ]);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    if ($errno !== 0) {
        return [false, '人机验证服务暂时不可用，请稍后重试（' . $error . '）'];
    }

    if ($status < 200 || $status >= 300) {
        return [false, '人机验证服务暂时不可用（HTTP ' . $status . '）'];
    }

    $result = json_decode((string)$body, true);
    if (!is_array($result)) {
        return [false, '人机验证响应异常，请刷新页面后重试'];
    }

    if (!empty($result['success'])) {
        return [true, null];
    }

    $codes = is_array($result['error-codes'] ?? null) ? $result['error-codes'] : [];
    if (in_array('timeout-or-duplicate', $codes, true)) {
        return [false, '人机验证已过期或重复使用，请刷新页面后重试'];
    }
    if (in_array('invalid-input-response', $codes, true)) {
        return [false, '人机验证失败，请重新验证'];
    }
    if (in_array('invalid-input-secret', $codes, true)) {
        return [false, '人机验证配置错误，请联系管理员'];
    }

    return [false, '人机验证失败，请刷新页面后重试'];
}
