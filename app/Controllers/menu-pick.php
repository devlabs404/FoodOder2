<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/Services/functions.php';
require_once __DIR__ . '/../../app/Database/db.php';
require_once __DIR__ . '/../../app/Security/session.php';
require_once __DIR__ . '/../Services/MenuPickService.php';
require_once __DIR__ . '/../Services/AuditLog.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') jsonResponse(['error' => ['message' => 'Method not allowed']], 405);
if (empty($_SESSION['Em_Id'])) jsonResponse(['error' => ['message' => 'กรุณาเข้าสู่ระบบพนักงาน']], 401);
$branch = trim((string)($_POST['branch'] ?? ''));
$id = trim((string)($_POST['id'] ?? ''));
$kind = (string)($_POST['kind'] ?? '');
$selected = (string)($_POST['selected'] ?? '');
$configuredBranch = trim((string)(getenv('DEFAULT_BRANCH_ID') ?: ''));
if ($branch === '' || $configuredBranch === '' || $branch !== $configuredBranch || $id === '' || mb_strlen($id, 'UTF-8') > 35
    || !isset(MENU_PICK_KINDS[$kind]) || !in_array($selected, ['0', '1'], true)) jsonResponse(['error' => ['message' => 'ข้อมูลสินค้าไม่ถูกต้อง']], 400);
$pdo = Database::getConnection();
if (!$pdo) jsonResponse(['error' => ['message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้']], 503);
$result = saveMenuPick($pdo, $branch, $id, $kind, $selected === '1');
auditEvent('menu_pick.save', $result['status'] < 400 ? 'success' : 'failure', ['branch' => $branch, 'subject' => $id, 'details' => ['kind' => $kind, 'selected' => $selected === '1']]);
jsonResponse($result['body'], $result['status']);
