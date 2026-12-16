<?php
// scripts/verify_login_rate_limit.php
// 驗證登入失敗限制：同 IP 15 分鐘內成功登入 10 次不被擋、
// IP 失敗達上限 (20 次) 被擋、同一帳號第 11 次被擋、
// 以及 IP 計數不會因其他帳號登入成功而被清除。

$logDir = sys_get_temp_dir() . '/verify_login_rate_limit_' . getmypid();
define('LOGS_PATH', $logDir);
@mkdir($logDir, 0755, true);

require_once __DIR__ . '/../app/helpers/rate_limiter.php';

define('VERIFY_IP_MAX', 20);
define('VERIFY_USER_MAX', 10);

function verifyAssert($condition, $message) {
    if ($condition) {
        echo "PASS: {$message}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$message}\n");
    foreach (glob(LOGS_PATH . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir(LOGS_PATH);
    exit(1);
}

// 1) 同一 IP 15 分鐘內成功登入 10 次，都不會被擋，且不增加 IP 計數
$ipSuccess = '203.0.113.11';
for ($i = 1; $i <= 10; $i++) {
    verifyAssert(getLoginFailureCount('ip', $ipSuccess) < VERIFY_IP_MAX, "同一 IP 第 {$i} 次成功登入前未被擋");
    clearLoginFailures('user', "success_user_{$i}");
    verifyAssert(getLoginFailureCount('ip', $ipSuccess) < VERIFY_IP_MAX, "同一 IP 第 {$i} 次成功登入後仍未達上限");
}
verifyAssert(getLoginFailureCount('ip', $ipSuccess) === 0, '成功登入不增加 IP 失敗計數');
// 該 IP 仍可正常累計失敗直到上限
for ($i = 1; $i <= VERIFY_IP_MAX; $i++) {
    addLoginFailure('ip', $ipSuccess);
}
verifyAssert(getLoginFailureCount('ip', $ipSuccess) >= VERIFY_IP_MAX, '成功登入後同一 IP 仍可被正常計數並達上限');

// 2) 同一 IP 失敗達上限後被擋
$ip = '203.0.113.10';
for ($i = 1; $i <= VERIFY_IP_MAX; $i++) {
    verifyAssert(getLoginFailureCount('ip', $ip) < VERIFY_IP_MAX, "IP 第 {$i} 次失敗前仍放行");
    addLoginFailure('ip', $ip);
}
verifyAssert(getLoginFailureCount('ip', $ip) >= VERIFY_IP_MAX, 'IP 失敗達上限後被擋');

// 3) 同一帳號失敗達上限後被擋
$user = 'alice';
for ($i = 1; $i <= VERIFY_USER_MAX; $i++) {
    verifyAssert(getLoginFailureCount('user', $user) < VERIFY_USER_MAX, "帳號第 {$i} 次失敗前仍放行");
    addLoginFailure('user', $user);
}
verifyAssert(getLoginFailureCount('user', $user) >= VERIFY_USER_MAX, '帳號失敗達上限後被擋');

// 4) IP 在擋住期間清除帳號計數後，IP 仍被擋
$ip2 = '203.0.113.20';
for ($i = 1; $i <= VERIFY_IP_MAX; $i++) {
    addLoginFailure('ip', $ip2);
}
clearLoginFailures('user', 'other_account');
verifyAssert(getLoginFailureCount('ip', $ip2) >= VERIFY_IP_MAX, '其他帳號登入成功清除帳號計數後，IP 仍被擋');

foreach (glob(LOGS_PATH . '/*') ?: [] as $file) {
    @unlink($file);
}
@rmdir(LOGS_PATH);
echo "全部驗證通過。\n";
