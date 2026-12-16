<?php
// scripts/verify_login_rate_limit.php
// 驗證登入失敗限制：同一 IP 第 6 次被擋、同一帳號第 11 次被擋、
// 以及 IP 計數不會因其他帳號登入成功而被清除。

$logDir = sys_get_temp_dir() . '/verify_login_rate_limit_' . getmypid();
define('LOGS_PATH', $logDir);
@mkdir($logDir, 0755, true);

require_once __DIR__ . '/../app/helpers/rate_limiter.php';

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

// 1) 同一 IP 第 6 次會被擋
$ip = '203.0.113.10';
for ($i = 1; $i <= 5; $i++) {
    verifyAssert(checkAndAddLoginAttempt('ip', $ip, 5), "IP 第 {$i} 次放行");
}
verifyAssert(!checkAndAddLoginAttempt('ip', $ip, 5), 'IP 第 6 次被擋');

// 2) 同一帳號第 11 次會被擋
$user = 'alice';
for ($i = 1; $i <= 10; $i++) {
    verifyAssert(checkAndAddLoginAttempt('user', $user, 10), "帳號第 {$i} 次放行");
}
verifyAssert(!checkAndAddLoginAttempt('user', $user, 10), '帳號第 11 次被擋');

// 3) IP 在擋住期間用另一個正確帳號登入，IP 計數不會歸零
$ip2 = '203.0.113.20';
for ($i = 1; $i <= 5; $i++) {
    checkAndAddLoginAttempt('ip', $ip2, 5);
}
clearLoginFailures('user', 'other_account');
verifyAssert(!checkAndAddLoginAttempt('ip', $ip2, 5), '其他帳號登入成功清除帳號計數後，IP 仍被擋');

foreach (glob(LOGS_PATH . '/*') ?: [] as $file) {
    @unlink($file);
}
@rmdir(LOGS_PATH);
echo "全部驗證通過。\n";
