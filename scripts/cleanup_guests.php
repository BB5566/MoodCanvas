<?php
/**
 * 清除超過 24 小時的未註冊訪客帳號與其資料
 * 同時清除 logs/ 內累積的速率限制與 AI 額度檔案
 * 將此腳本加入 Cronjob 定期執行 (例如每天一次)：
 * 0 2 * * * php /path/to/project/scripts/cleanup_guests.php
 */

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/config/config.php';

/**
 * 清除 logs/ 內累積的速率限制與額度檔案
 * - rate_limit_*、guest_limit_*、admin_login_fail_*：超過 7 天未修改即刪除
 * - ai_limit_*_*.json：只保留今天日期的檔案（含 ai_limit_global）
 *
 * @param string $dir logs 目錄
 * @return int 刪除的檔案數
 */
function cleanupRateLimitFiles($dir) {
    if (!is_dir($dir)) {
        return 0;
    }

    $deleted = 0;
    $staleCutoff = time() - 7 * 86400;

    foreach (['rate_limit_*', 'guest_limit_*', 'admin_login_fail_*'] as $pattern) {
        foreach (glob($dir . '/' . $pattern) ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $staleCutoff) {
                if (@unlink($file)) {
                    $deleted++;
                }
            }
        }
    }

    $todaySuffix = '_' . date('Y-m-d') . '.json';
    foreach (glob($dir . '/ai_limit_*_*.json') ?: [] as $file) {
        if (is_file($file) && substr($file, -strlen($todaySuffix)) !== $todaySuffix) {
            if (@unlink($file)) {
                $deleted++;
            }
        }
    }

    return $deleted;
}

$cleanedLimitFiles = cleanupRateLimitFiles(LOGS_PATH);
echo "清除了 {$cleanedLimitFiles} 個過期的速率限制／AI 額度檔案。\n";

$db = getDbConnection();
if (!$db) {
    die("資料庫連線失敗\n");
}

try {
    // 找出建立超過 24 小時，且為 guest 帳號的使用者
    // 跳脫底線，只比對真正的 guest_ 前綴（避免 guests、Guest1 等被誤刪）
    $sql = "SELECT id FROM users
            WHERE username LIKE 'guest\_%' ESCAPE '\\'
            AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)";

    // 對於 SQLite 的支援 (如果使用 SQLite，NOW() 會報錯，需要換寫法)
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $sql = "SELECT id FROM users
                WHERE username LIKE 'guest\_%' ESCAPE '\\'
                AND created_at < datetime('now', '-24 hours')";
    }

    $stmt = $db->query($sql);
    $guests = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($guests)) {
        echo "沒有需要清除的訪客帳號。\n";
        exit(0);
    }

    // 刪除訪客帳號 (資料庫層有 ON DELETE CASCADE 設定的話，diaries 會一併刪除)
    // 為了安全起見，這裡使用明確的 DELETE
    $count = 0;
    foreach ($guests as $guestId) {
        // 找出並刪除日記相關的圖片檔案 (假設需要實體檔案刪除)
        $diaryStmt = $db->prepare("SELECT image_path FROM diaries WHERE user_id = ? AND image_path IS NOT NULL");
        $diaryStmt->execute([$guestId]);
        $imagePaths = $diaryStmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($imagePaths as $path) {
            if (empty($path) || strpos($path, 'http') === 0) continue;
            $localPath = BASE_PATH . '/public/' . ltrim($path, '/');
            if (file_exists($localPath)) {
                @unlink($localPath);
            }
        }

        $delUserStmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $delUserStmt->execute([$guestId]);
        $count++;
    }

    echo "成功清除了 {$count} 個過期的訪客帳號。\n";

} catch (PDOException $e) {
    echo "執行清除任務時發生錯誤: " . $e->getMessage() . "\n";
    exit(1);
}
