<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/Services/MenuService.php';
require_once dirname(__DIR__, 2) . '/app/Services/MenuPickService.php';

beforeEach(function () {
    $this->file = sys_get_temp_dir() . '/menu-picks-' . bin2hex(random_bytes(8)) . '/picks.json';
    $this->pickPdo = function (int $found = 1): PDO {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchColumn')->willReturn($found);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        return $pdo;
    };
});

afterEach(function () {
    if (is_file($this->file)) unlink($this->file);
    if (is_dir(dirname($this->file))) rmdir(dirname($this->file));
});

it('saves and removes picks per branch and section', function () {
    saveMenuPick(($this->pickPdo)(), '001', 'A', 'best', true, $this->file);
    saveMenuPick(($this->pickPdo)(), '001', 'B', 'trend', true, $this->file);
    saveMenuPick(($this->pickPdo)(), '002', 'C', 'best', true, $this->file);

    expect(loadMenuPicks('001', $this->file))->toBe(['B' => ['A'], 'T' => ['B']]);

    saveMenuPick(($this->pickPdo)(), '001', 'A', 'best', false, $this->file);
    expect(loadMenuPicks('001', $this->file))->toBe(['B' => [], 'T' => ['B']])
        ->and(loadMenuPicks('002', $this->file))->toBe(['B' => ['C']]);
});

it('marks staff picks on the menu', function () {
    saveMenuPick(($this->pickPdo)(), '001', 'A', 'best', true, $this->file);
    $product = [
        'Trade_Name' => '', 'Type_Name' => '', 'Unit_Name' => '', 'Link_Part_image' => '',
        'Sale_Price' => 50, 'Food_Type' => 'FOOD', 'Trade_Stop_Sts' => '',
    ];
    $stmt = $this->createMock(PDOStatement::class);
    $stmt->method('fetchAll')->willReturnOnConsecutiveCalls([$product + ['Trade_ID' => 'A '], $product + ['Trade_ID' => 'B']], [], []);
    $pdo = $this->createMock(PDO::class);
    $pdo->method('prepare')->willReturn($stmt);
    $menu = loadMenu($pdo, '001', $this->file);

    expect($menu['picksAvailable'])->toBeTrue()
        ->and(array_column($menu['items'], 'bestPick'))->toBe([true, false])
        ->and(array_column($menu['items'], 'trendPick'))->toBe([false, false]);
});

it('keeps every pick in a section', function () {
    foreach (range(1, 8) as $n) saveMenuPick(($this->pickPdo)(), '001', "I$n", 'best', true, $this->file);

    expect(loadMenuPicks('001', $this->file)['B'])->toHaveCount(8);
});

it('rejects an unknown section and a missing product without creating picks', function () {
    expect(saveMenuPick(($this->pickPdo)(), '001', 'A', 'other', true, $this->file)['status'])->toBe(400)
        ->and(saveMenuPick(($this->pickPdo)(0), '001', 'A', 'best', true, $this->file)['status'])->toBe(404)
        ->and(file_exists($this->file) ? filesize($this->file) : 0)->toBe(0);
});

it('does not overwrite a damaged picks file', function () {
    mkdir(dirname($this->file));
    file_put_contents($this->file, '{broken');

    expect(saveMenuPick(($this->pickPdo)(), '001', 'A', 'best', true, $this->file)['status'])->toBe(503)
        ->and(file_get_contents($this->file))->toBe('{broken')
        ->and(loadMenuPicks('001', $this->file))->toBeNull();
});
