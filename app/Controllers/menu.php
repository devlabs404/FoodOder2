<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/Services/functions.php';
require_once __DIR__ . '/../../app/Database/db.php';
require_once __DIR__ . '/../Services/MenuService.php';

$branchId = trim((string)($_GET['Branch_ID'] ?? $_GET['branch'] ?? (getenv('DEFAULT_BRANCH_ID') ?: '')));
if ($branchId === '') { jsonResponse(['error' => ['code' => 'MISSING_BRANCH', 'message' => 'กรุณาระบุรหัสสาขาใน URL หรือ DEFAULT_BRANCH_ID']], 400); }

$pdo = Database::getConnection();
if (!$pdo) {
    jsonResponse(['error' => ['code' => 'DATABASE_UNAVAILABLE', 'message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้']], 503);
}

try {
    if (($_GET['availability'] ?? '') === '1') {
        $stmt = $pdo->prepare('SELECT Trade_ID, Trade_Stop_Sts FROM Trade WHERE Branch_ID = ?');
        $stmt->execute([$branchId]);
        $available = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (trim((string)$row['Trade_Stop_Sts']) !== 'S') {
                $available[] = trim((string)$row['Trade_ID']);
            }
        }
        jsonResponse(['availableIds' => $available]);
    }
    jsonResponse(loadMenu($pdo, $branchId));

} catch (Throwable $e) {
    appLog('error', 'Menu request failed', ['error' => $e->getMessage()]);
    jsonResponse(['error' => ['code' => 'MENU_UNAVAILABLE', 'message' => 'ไม่สามารถโหลดข้อมูลเมนูได้']], 503);
}
