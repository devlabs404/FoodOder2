<?php
declare(strict_types=1);
require_once __DIR__ . '/../Database/db.php';
require_once __DIR__ . '/product_image.php';
require_once __DIR__ . '/MenuPickService.php';

function loadMenu(PDO $pdo, string $branchId, ?string $picksFile = null): array
{
    // 1. Menu items directly from Trade table
    $stmt = $pdo->prepare("SELECT Trade_ID, 
                                  CONVERT(varbinary(max), Trade_Name) as Trade_Name, 
                                  CONVERT(varbinary(max), Type_Name) as Type_Name, 
                                  CONVERT(varbinary(max), Unit_Name) as Unit_Name, 
                                  CONVERT(varbinary(max), Link_Part_image) as Link_Part_image,
                                  Sale_Price, Cost_Price, Food_Type, Trade_Stop_Sts
                           FROM Trade 
                           WHERE Branch_ID = ? 
                           ORDER BY Trade_ID ASC");
    $stmt->execute([$branchId]);
    $rawItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    // Categories come from Type; Trade stores the category name rather than Type_ID.
    $stmt = $pdo->prepare("SELECT Type_ID, CONVERT(varbinary(max), Type_Name) AS Type_Name
                           FROM [Type] WHERE Branch_ID = ? ORDER BY Type_ID ASC");
    $stmt->execute([$branchId]);
    $rawCategories = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    // Only confirmed kitchen states and non-cancelled bills count as orders.
    $rank = [];
    try {
        $stmt = $pdo->prepare("SELECT d.Trade_ID,
            SUM(CASE WHEN d.Fn_Doc_Date_Time >= DATEADD(day, -7, GETDATE()) THEN d.Qty ELSE 0 END) AS Q7,
            SUM(d.Qty) AS Q30, COUNT(DISTINCT d.Fn_Doc_No) AS O30,
            SUM(CASE WHEN d.Fn_Doc_Date_Time < DATEADD(day, -7, GETDATE()) THEN d.Qty ELSE 0 END) AS Prev23
            FROM Fnt_Detail d JOIN Fnt_Header h ON h.Branch_ID=d.Branch_ID AND h.Fn_Doc_No=d.Fn_Doc_No
            WHERE d.Branch_ID=? AND h.Doc_Sts IN (0,1)
              AND d.Fn_Doc_Date_Time >= DATEADD(day,-30,GETDATE()) AND d.Fn_Doc_Date_Time <= GETDATE()
              AND d.Qty > 0 AND d.Food_Que_STS IN ('S','P','W')
            GROUP BY d.Trade_ID");
        $stmt->execute([$branchId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rank[trim((string)$row['Trade_ID'])] = [
                'score' => (float)$row['Q7'] * .5 + (float)$row['Q30'] * .3 + (int)$row['O30'] * .2,
                'quantity' => (float)$row['Q30'],
                'recent' => (float)$row['Q7'],
                'trend' => ((float)$row['Q7'] / 7) / ((float)$row['Prev23'] / 23 + 1),
            ];
        }
        $stmt->closeCursor();
    } catch (Throwable $e) {
        appLog('warning', 'Recommendation ranking unavailable', ['error' => $e->getMessage()]);
    }

    // Staff picks. An unreadable file leaves the automatic ranking only.
    $stored = loadMenuPicks($branchId, $picksFile);
    $picksAvailable = $stored !== null;
    $picks = [];
    foreach ($stored ?? [] as $kind => $ids) $picks[$kind] = array_fill_keys(array_map('strval', $ids), true);

    $categories = [];

    $catMap = [];
    foreach ($rawCategories as $category) {
        $name = trim(Database::decodeThai($category['Type_Name']));
        $typeId = trim((string)$category['Type_ID']);
        if ($name === '' || $typeId === '') continue;
        $catId = 'type_' . $typeId;
        $catMap[$name] = $catId;
        $categories[] = ['id' => $catId, 'name' => $name];
    }
    $items = [];

    foreach ($rawItems as $r) {
        $cName = trim(Database::decodeThai($r['Type_Name']));

        $tName = Database::decodeThai($r['Trade_Name']);
        $uName = Database::decodeThai($r['Unit_Name']);
        $linkImg = Database::decodeThai($r['Link_Part_image']);
        $catId = $catMap[$cName] ?? '';

        $itemRank = $rank[trim((string)$r['Trade_ID'])] ?? null;
        $isRec = $itemRank !== null;
        $price = (float)$r['Sale_Price'];
        $img = $linkImg !== '' ? productImageUrl($linkImg) : 'assets/images/food-placeholder.svg';

        $items[] = [
            'id' => $r['Trade_ID'],
            'name' => $tName,
            'unit' => $uName,
            'foodType' => $r['Food_Type'],
            'category' => $catId,
            'price' => $price,
            'image' => $img,
            'hasImage' => $linkImg !== '',
            'recommended' => $isRec,
            'available' => trim((string)($r['Trade_Stop_Sts'] ?? '')) !== 'S',
            'recommendationScore' => $itemRank['score'] ?? 0,
            'recommendationQuantity' => $itemRank['quantity'] ?? 0,
            'trendScore' => $itemRank['trend'] ?? 0,
            'trendRecentQuantity' => $itemRank['recent'] ?? 0,
            'bestPick' => isset($picks['B'][trim((string)$r['Trade_ID'])]),
            'trendPick' => isset($picks['T'][trim((string)$r['Trade_ID'])]),
        ];
    }

    return [
        'mode' => 'live',
        'branch' => $branchId,
        'categories' => $categories,
        'items' => $items,
        'totalItems' => count($items),
        'picksAvailable' => $picksAvailable,
    ];
}
