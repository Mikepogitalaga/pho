<?php

use App\Http\Controllers\DashboardController;
use App\Models\Item;
use App\Models\Receiving;
use App\Models\ReceivingItem;
use App\Models\Release;
use App\Models\ReleaseItem;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('calculates inventory value from all items using quantity on hand multiplied by unit cost', function () {
    Item::create([
        'name' => 'Item Without Receiving',
        'category' => 'General',
        'unit' => 'pcs',
        'quantity_on_hand' => 10,
        'reorder_level' => 0,
        'unit_cost' => 2.50,
        'stock_keeping_unit' => 'SKU-001',
        'program_coordinator' => 'Program A',
    ]);

    $itemWithReceiving = Item::create([
        'name' => 'Item With Receiving',
        'category' => 'General',
        'unit' => 'pcs',
        'quantity_on_hand' => 3,
        'reorder_level' => 0,
        'unit_cost' => 1.00,
        'stock_keeping_unit' => 'SKU-002',
        'program_coordinator' => 'Program B',
    ]);

    $supplier = Supplier::create([
        'company_name' => 'Test Supplier',
    ]);

    $receiving = Receiving::create([
        'receiving_number' => 'RCV-0001',
        'supplier_id' => $supplier->id,
        'date_received' => now()->toDateString(),
    ]);

    ReceivingItem::create([
        'receiving_id' => $receiving->id,
        'item_id' => $itemWithReceiving->id,
        'quantity_received' => 3,
        'unit_cost' => 1.00,
        'category' => 'General',
        'item_description' => 'Item With Receiving',
    ]);

    $view = app(DashboardController::class)->index();

    expect($view->getData()['inventoryValue'])->toBe(28.0);
});

it('values only the remaining receiving-code stock after earlier batches are released', function () {
    $item = Item::create([
        'name' => 'Mixed Cost Item',
        'category' => 'General',
        'unit' => 'pcs',
        'quantity_on_hand' => 20,
        'reorder_level' => 0,
        'unit_cost' => 20.00,
        'stock_keeping_unit' => 'SKU-MIXED',
        'program_coordinator' => 'Program A',
    ]);

    $supplier = Supplier::create(['company_name' => 'Test Supplier']);
    $receiving = Receiving::create([
        'receiving_number' => 'RCV-MIXED-COST',
        'supplier_id' => $supplier->id,
        'date_received' => now()->toDateString(),
    ]);

    foreach ([
        ['code' => 'CODE-25', 'cost' => 25.00],
        ['code' => 'CODE-20-A', 'cost' => 20.00],
        ['code' => 'CODE-20-B', 'cost' => 20.00],
    ] as $batch) {
        ReceivingItem::create([
            'receiving_id' => $receiving->id,
            'item_id' => $item->id,
            'item_code' => $batch['code'],
            'quantity_received' => 20,
            'unit_cost' => $batch['cost'],
            'category' => 'General',
            'item_description' => 'Mixed Cost Item',
        ]);
    }

    $release = Release::create([
        'release_number' => 'REL-MIXED-COST',
        'date_released' => now()->toDateString(),
        'status' => 'Released',
    ]);
    foreach (['CODE-25', 'CODE-20-A'] as $code) {
        ReleaseItem::create([
            'release_id' => $release->id,
            'item_id' => $item->id,
            'item_code' => $code,
            'item_description' => 'Mixed Cost Item',
            'quantity_released' => 20,
        ]);
    }

    $view = app(DashboardController::class)->index();

    expect($view->getData()['inventoryValue'])->toBe(400.0);
});

it('values remaining stock per receiving code on the GSO and DOH dashboards', function () {
    foreach (['GSO', 'DOH'] as $type) {
        $item = Item::create([
            'name' => "{$type} Mixed Cost Item",
            'category' => 'General',
            'unit' => 'pcs',
            'quantity_on_hand' => 20,
            'reorder_level' => 0,
            'unit_cost' => 20.00,
            'stock_keeping_unit' => "SKU-{$type}",
            'program_coordinator' => 'Program A',
        ]);

        $supplier = Supplier::create([
            'company_name' => "{$type} Supplier",
            'supplier_type' => $type,
        ]);
        $receiving = Receiving::create([
            'receiving_number' => "RCV-{$type}-MIXED-COST",
            'supplier_id' => $supplier->id,
            'date_received' => now()->toDateString(),
        ]);

        foreach ([
            ['code' => "{$type}-CODE-25", 'cost' => 25.00],
            ['code' => "{$type}-CODE-20-A", 'cost' => 20.00],
            ['code' => "{$type}-CODE-20-B", 'cost' => 20.00],
        ] as $batch) {
            ReceivingItem::create([
                'receiving_id' => $receiving->id,
                'item_id' => $item->id,
                'item_code' => $batch['code'],
                'quantity_received' => 20,
                'unit_cost' => $batch['cost'],
                'category' => 'General',
                'item_description' => "{$type} Mixed Cost Item",
            ]);
        }

        $release = Release::create([
            'release_number' => "REL-{$type}-MIXED-COST",
            'date_released' => now()->toDateString(),
            'status' => 'Released',
        ]);
        foreach (["{$type}-CODE-25", "{$type}-CODE-20-A"] as $code) {
            ReleaseItem::create([
                'release_id' => $release->id,
                'item_id' => $item->id,
                'item_code' => $code,
                'item_description' => "{$type} Mixed Cost Item",
                'quantity_released' => 20,
            ]);
        }
    }

    $controller = app(DashboardController::class);
    $gsoData = $controller->gsoIndex()->getData();
    $dohData = $controller->dohIndex()->getData();

    expect($gsoData['inventoryValue'])->toBe(400.0)
        ->and($gsoData['netInventory'])->toBe(20)
        ->and($dohData['inventoryValue'])->toBe(400.0)
        ->and($dohData['netInventory'])->toBe(20);
});
