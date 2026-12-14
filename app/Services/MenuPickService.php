<?php
declare(strict_types=1);
require_once __DIR__ . '/WriteServiceResult.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../Database/db.php';

const MENU_PICK_KINDS = ['best' => 'B', 'trend' => 'T'];

/** Staff picks live in a file under storage, so the POS database needs no extra table. */
function menuPickFile(): string
{
    return dirname(__DIR__, 2) . '/storage/menu-picks/picks.json';
}

/** Picks of one branch as ['B' => [ids], 'T' => [ids]], or null when the file cannot be read. */
function loadMenuPicks(string $branch, ?string $file = null): ?array
{
    $file ??= menuPickFile();
    if (!is_file($file)) return [];
    $handle = @fopen($file, 'r');
    if ($handle === false) return null;
    flock($handle, LOCK_SH);
    $data = json_decode((string)stream_get_contents($handle), true);
    flock($handle, LOCK_UN);
    fclose($handle);
    return is_array($data) ? ($data[$branch] ?? []) : null;
}

/** Add or remove one staff pick. */
function saveMenuPick(PDO $pdo, string $branch, string $id, string $kind, bool $selected, ?string $file = null): array
{
    $code = MENU_PICK_KINDS[$kind] ?? null;
    if ($code === null) return writeServiceResult(['error' => ['message' => 'ข้อมูลสินค้าไม่ถูกต้อง']], 400);
    $file ??= menuPickFile();
    $failed = writeServiceResult(['error' => ['message' => 'ไม่สามารถบันทึกเมนูที่เลือกได้ กรุณาติดต่อผู้ดูแลระบบ']], 503);
    $directory = dirname($file);
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) return $failed;
    $handle = @fopen($file, 'c+');
    if ($handle === false) return $failed;
    try {
        // One exclusive lock covers read and write.
        if (!flock($handle, LOCK_EX)) return $failed;
        $content = (string)stream_get_contents($handle);
        $data = $content === '' ? [] : json_decode($content, true);
        // Never overwrite a damaged file: the previous picks would be lost.
        if (!is_array($data)) return $failed;
        $ids = array_values(array_filter($data[$branch][$code] ?? [], static fn($stored) => (string)$stored !== $id));
        if ($selected) {
            // Hex literals keep non-ASCII text intact through the ODBC driver.
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM Trade WHERE Branch_ID = ? AND Trade_ID = CONVERT(nvarchar(35), ' . Database::hexThai($id) . ')');
            $stmt->execute([$branch]);
            $found = (int)$stmt->fetchColumn() > 0;
            $stmt->closeCursor();
            if (!$found) return writeServiceResult(['error' => ['message' => 'ไม่พบเมนูที่เลือก']], 404);
            $ids[] = $id;
        }
        $data[$branch][$code] = $ids;
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) return $failed;
        return writeServiceResult(['success' => true, 'selected' => $selected]);
    } catch (Throwable $e) {
        appLog('error', 'Menu pick update failed', ['error' => $e->getMessage()]);
        return $failed;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
