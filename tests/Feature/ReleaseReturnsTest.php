<?php

use App\Models\AuditLog;
use App\Http\Controllers\DashboardController;
use App\Exports\LiquidationExport;
use App\Models\Item;
use App\Models\Release;
use App\Models\ReleaseItem;
use App\Models\ReleaseReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function makeReturnRelease(int $quantity = 10): array
{
    $user = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true]);
    $item = Item::create([
        'name' => 'Return Test Item',
        'category' => 'MDL',
        'unit' => 'pcs',
        'quantity_on_hand' => 90,
        'reorder_level' => 0,
    ]);
    $release = Release::create([
        'release_number' => 'REL-' . Str::upper(Str::random(8)),
        'status' => 'Released',
        'date_released' => today(),
        'facility_name' => 'Test Facility',
        'facility_category' => 'Hospitals',
    ]);
    $releaseItem = ReleaseItem::create([
        'release_id' => $release->id,
        'item_id' => $item->id,
        'item_code' => 'CODE-RET-001',
        'item_description' => $item->name,
        'quantity_released' => $quantity,
        'uom' => 'pcs',
        'unit_cost' => 25,
    ]);

    return compact('user', 'item', 'release', 'releaseItem');
}

function releaseUpdatePayload(Release $release, ReleaseItem $releaseItem, string $status, array $returns = [], ?string $token = null): array
{
    return [
        'status' => $status,
        'pas_number' => $release->pas_number,
        'health_program_coordinator' => $release->health_program_coordinator,
        'ptr_itr_ris_no' => $release->ptr_itr_ris_no,
        'source_docs_ptr_po_no' => $release->source_docs_ptr_po_no,
        'facility_name' => $release->facility_name,
        'received_by' => $release->received_by,
        'date_released' => today()->toDateString(),
        'items' => [[
            '_release_item_id' => $releaseItem->id,
            'item_id' => $releaseItem->item_id,
            'item_description' => $releaseItem->item_description,
            'quantity_released' => $releaseItem->quantity_released,
            'uom' => $releaseItem->uom,
            'unit_cost' => $releaseItem->unit_cost,
        ]],
        'returns' => $returns,
        'return_token' => $token ?? (string) Str::uuid(),
    ];
}

it('records partial returns once and reverses them as an audited correction when status returns to released', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $token = (string) Str::uuid();
    $returnPayload = releaseUpdatePayload($release, $releaseItem, 'Returned', [
        $releaseItem->id => ['selected' => '1', 'quantity' => '4'],
    ], $token);

    $this->actingAs($user)->put(route('releases.update', $release), $returnPayload)->assertRedirect(route('releases.index'));

    expect($item->fresh()->quantity_on_hand)->toBe(94)
        ->and($release->fresh()->status)->toBe('Released/Returned')
        ->and(ReleaseReturn::where('release_item_id', $releaseItem->id)->sum('quantity'))->toBe(4)
        ->and(AuditLog::where('module', 'Release')->where('action', 'return_processed')->count())->toBe(1);

    $this->actingAs($user)
        ->get(route('releases.index'))
        ->assertOk()
        ->assertSee('Released/Returned');
    $this->actingAs($user)
        ->get(route('releases.view', $release))
        ->assertOk()
        ->assertSee('Correction History')
        ->assertSee('Returned to stock');
    $this->actingAs($user)
        ->get(route('reports.liquidation'))
        ->assertOk()
        ->assertSee('Returned: 4')
        ->assertSee('6')
        ->assertSee('>Returned</span>', false)
        ->assertDontSee('Returned and Released')
        ->assertDontSee('Released/Returned');
    $this->actingAs($user)
        ->get(route('reports.liquidation.export', ['release' => $release->id]))
        ->assertOk();

    $this->actingAs($user)->put(route('releases.update', $release), $returnPayload)->assertRedirect(route('releases.index'));
    expect($item->fresh()->quantity_on_hand)->toBe(94)
        ->and(ReleaseReturn::where('release_item_id', $releaseItem->id)->count())->toBe(1);

    $this->actingAs($user)->put(
        route('releases.update', $release),
        releaseUpdatePayload($release->fresh(), $releaseItem->fresh(), 'Released')
    )->assertRedirect(route('releases.index'));

    expect($item->fresh()->quantity_on_hand)->toBe(90)
        ->and($release->fresh()->status)->toBe('Released')
        ->and(ReleaseReturn::where('release_item_id', $releaseItem->id)->sum('quantity'))->toBe(0)
        ->and(ReleaseReturn::where('release_item_id', $releaseItem->id)->count())->toBe(2)
        ->and(AuditLog::where('module', 'Release')->where('action', 'return_reversed')->count())->toBe(1);
});

it('rejects a return greater than the remaining quantity without changing stock', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();

    $this->actingAs($user)
        ->from(route('releases.edit', $release))
        ->put(route('releases.update', $release), releaseUpdatePayload($release, $releaseItem, 'Returned', [
            $releaseItem->id => ['selected' => '1', 'quantity' => '11'],
        ]))
        ->assertSessionHasErrors(["returns.{$releaseItem->id}.quantity"]);

    expect($item->fresh()->quantity_on_hand)->toBe(90)
        ->and(ReleaseReturn::count())->toBe(0)
        ->and($release->fresh()->status)->toBe('Released');
});

it('rejects negative return quantities and does not move stock', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();

    $this->actingAs($user)
        ->from(route('releases.edit', $release))
        ->put(route('releases.update', $release), releaseUpdatePayload($release, $releaseItem, 'Returned', [
            $releaseItem->id => ['selected' => '1', 'quantity' => '-1'],
        ]))
        ->assertSessionHasErrors(["returns.{$releaseItem->id}.quantity"]);

    expect($item->fresh()->quantity_on_hand)->toBe(90)
        ->and(ReleaseReturn::count())->toBe(0);
});

it('processes multiple selected lines together and treats a repeated token as one operation', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $secondItem = Item::create([
        'name' => 'Second Return Test Item',
        'category' => 'MDL',
        'unit' => 'pcs',
        'quantity_on_hand' => 15,
        'reorder_level' => 0,
    ]);
    $secondReleaseItem = ReleaseItem::create([
        'release_id' => $release->id,
        'item_id' => $secondItem->id,
        'item_description' => $secondItem->name,
        'quantity_released' => 5,
        'uom' => 'pcs',
        'unit_cost' => 10,
    ]);
    $token = (string) Str::uuid();
    $payload = releaseUpdatePayload($release, $releaseItem, 'Returned', [
        $releaseItem->id => ['selected' => '1', 'quantity' => '3'],
        $secondReleaseItem->id => ['selected' => '1', 'quantity' => '2'],
    ], $token);
    $payload['items'][] = [
        '_release_item_id' => $secondReleaseItem->id,
        'item_id' => $secondItem->id,
        'item_description' => $secondItem->name,
        'quantity_released' => 5,
        'uom' => 'pcs',
        'unit_cost' => 10,
    ];

    $this->actingAs($user)->put(route('releases.update', $release), $payload)->assertRedirect(route('releases.index'));
    expect($item->fresh()->quantity_on_hand)->toBe(93)
        ->and($secondItem->fresh()->quantity_on_hand)->toBe(17)
        ->and(ReleaseReturn::where('operation_token', $token)->count())->toBe(2);

    $this->actingAs($user)->put(route('releases.update', $release), $payload)->assertRedirect(route('releases.index'));
    expect($item->fresh()->quantity_on_hand)->toBe(93)
        ->and($secondItem->fresh()->quantity_on_hand)->toBe(17)
        ->and(ReleaseReturn::where('operation_token', $token)->count())->toBe(2);
});

it('reactivates a canceled release with its existing return quantity and no duplicate stock movement', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $this->actingAs($user)->put(route('releases.update', $release), releaseUpdatePayload($release, $releaseItem, 'Returned', [
        $releaseItem->id => ['selected' => '1', 'quantity' => '4'],
    ]))->assertRedirect(route('releases.index'));

    $this->actingAs($user)->put(
        route('releases.update', $release),
        releaseUpdatePayload($release->fresh(), $releaseItem->fresh(), 'Canceled')
    )->assertRedirect(route('releases.index'));
    expect($item->fresh()->quantity_on_hand)->toBe(100);

    $this->actingAs($user)->put(
        route('releases.update', $release),
        releaseUpdatePayload($release->fresh(), $releaseItem->fresh(), 'Released')
    )->assertRedirect(route('releases.index'));

    expect($item->fresh()->quantity_on_hand)->toBe(94)
        ->and($release->fresh()->status)->toBe('Released/Returned')
        ->and(ReleaseReturn::where('release_item_id', $releaseItem->id)->sum('quantity'))->toBe(4);
});

it('shows every released item in the edit return modal', function () {
    ['user' => $user, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();

    $this->actingAs($user)
        ->get(route('releases.edit', $release))
        ->assertOk()
        ->assertSee('Record returned items')
        ->assertSee("returns[{$releaseItem->id}][selected]", false)
        ->assertSee('max="10"', false);
});

it('subtracts returned quantities from dashboard release totals', function () {
    ['item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    ReleaseReturn::create([
        'release_id' => $release->id,
        'release_item_id' => $releaseItem->id,
        'quantity' => 4,
        'action' => 'return_processed',
        'reason' => 'Dashboard metric test',
    ]);
    $release->update(['status' => 'Released/Returned']);

    $dashboard = app(DashboardController::class)->index();

    expect($dashboard->getData()['totalReleased'])->toBe(6)
        ->and($dashboard->getData()['topReleasedItems']->first()['total'])->toBe(6);
});

it('shows liquidation status per item code rather than applying the PTR status to every line', function () {
    ['user' => $user, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $otherItem = Item::create([
        'name' => 'Unreturned Test Item',
        'category' => 'MDL',
        'unit' => 'pcs',
        'quantity_on_hand' => 20,
        'reorder_level' => 0,
    ]);
    ReleaseItem::create([
        'release_id' => $release->id,
        'item_id' => $otherItem->id,
        'item_code' => 'CODE-REL-002',
        'item_description' => $otherItem->name,
        'quantity_released' => 5,
        'uom' => 'pcs',
        'unit_cost' => 10,
    ]);
    ReleaseReturn::create([
        'release_id' => $release->id,
        'release_item_id' => $releaseItem->id,
        'quantity' => 2,
        'action' => 'return_processed',
        'reason' => 'Per-item status test',
    ]);

    $this->actingAs($user)
        ->get(route('reports.liquidation'))
        ->assertOk()
        ->assertSee('CODE-RET-001')
        ->assertSee('CODE-REL-002')
        ->assertSee('badge badge-warning">Returned</span>', false)
        ->assertSee('badge badge-success">Released</span>', false)
        ->assertDontSee('Released/Returned');
    $this->actingAs($user)
        ->get(route('releases.view', $release))
        ->assertOk()
        ->assertSee('badge badge-warning">Returned</span>', false)
        ->assertSee('badge badge-success">Released</span>', false);
    $this->actingAs($user)
        ->get(route('releases.print-list'))
        ->assertOk()
        ->assertSee('CODE-RET-001')
        ->assertSee('CODE-REL-002')
        ->assertSee('>Returned</td>', false)
        ->assertSee('>Released</td>', false);
});

it('calculates master-file disposal quantities and values net of returns', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $this->actingAs($user)->put(route('releases.update', $release), releaseUpdatePayload($release, $releaseItem, 'Returned', [
        $releaseItem->id => ['selected' => '1', 'quantity' => '4'],
    ]))->assertRedirect(route('releases.index'));

    $response = $this->actingAs($user)->get(route('reports.master-file'));
    $response->assertOk();

    $row = collect($response->viewData('rows'))->firstWhere('name', 'Return Test Item');
    expect($row)->not->toBeNull()
        ->and($item->fresh()->quantity_on_hand)->toBe(94)
        ->and($row['disposal_hospitals'])->toBe(6)
        ->and($row['disposal_cost'])->toBe(150.0)
        ->and($row['ending_qty'])->toBe(94);

    $this->actingAs($user)->get(route('reports.master-file.export'))->assertOk();
});

it('shows liquidation RIS, returned, and net costs in the item total columns', function () {
    ['user' => $user, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $this->actingAs($user)->put(route('releases.update', $release), releaseUpdatePayload($release, $releaseItem, 'Returned', [
        $releaseItem->id => ['selected' => '1', 'quantity' => '4'],
    ]))->assertRedirect(route('releases.index'));

    $release = Release::with(['items.item', 'items.returnTransactions'])->findOrFail($release->id);
    $html = (new LiquidationExport(collect([$release])))->view()->render();

    expect($html)->toContain('<td class="text-right">250.00</td>')
        ->toContain('<td class="text-right">100.00</td>')
        ->toContain('<td class="text-right">150.00</td>');
});

it('aggregates master-file disposal rows per item across item codes', function () {
    ['user' => $user, 'release' => $release] = makeReturnRelease();
    $firstItem = Item::create([
        'name' => 'Multi-code Item',
        'category' => 'MDL',
        'unit' => 'pcs',
        'quantity_on_hand' => 8,
        'reorder_level' => 0,
    ]);
    $secondItem = Item::create([
        'name' => 'Multi-code Item',
        'category' => 'MDL',
        'unit' => 'pcs',
        'quantity_on_hand' => 12,
        'reorder_level' => 0,
    ]);
    $rhuRelease = Release::create([
        'release_number' => 'REL-' . Str::upper(Str::random(8)),
        'status' => 'Released',
        'date_released' => today(),
        'facility_name' => 'RHU Facility',
        'facility_category' => "RHU's",
    ]);
    foreach ([[$release, $firstItem, 'CODE-A', 3], [$rhuRelease, $secondItem, 'CODE-B', 5]] as [$itemRelease, $item, $code, $quantity]) {
        ReleaseItem::create([
            'release_id' => $itemRelease->id,
            'item_id' => $item->id,
            'item_code' => $code,
            'item_description' => $item->name,
            'quantity_released' => $quantity,
            'uom' => 'pcs',
            'unit_cost' => 10,
        ]);
    }

    $response = $this->actingAs($user)->get(route('reports.master-file'));
    $response->assertOk();

    $rows = collect($response->viewData('rows'))->filter(fn ($row) => $row['name'] === 'Multi-code Item');
    expect($rows)->toHaveCount(1)
        ->and($rows->first()['disposals_qty'])->toBe(8)
        ->and($rows->first()['disposal_hospitals'])->toBe(3)
        ->and($rows->first()['disposal_rhu'])->toBe(5)
        ->and($response->viewData('summary')['disposal_facilities']['Hospitals'])->toBe(13)
        ->and($response->viewData('summary')['disposal_facilities']['RHU'])->toBe(5)
        ->and($response->viewData('summary')['disposals'])->toBe(18)
        ->and($response->viewData('summary')['disposal_cost'])->toBe(330.0);

    $response->assertDontSee('CODE-A')
        ->assertDontSee('CODE-B')
        ->assertDontSee('Total cost:')
        ->assertDontSee('Cost:');
});

it('refuses to reverse returns if the returned inventory has already been consumed', function () {
    ['user' => $user, 'item' => $item, 'release' => $release, 'releaseItem' => $releaseItem] = makeReturnRelease();
    $this->actingAs($user)->put(route('releases.update', $release), releaseUpdatePayload($release, $releaseItem, 'Returned', [
        $releaseItem->id => ['selected' => '1', 'quantity' => '4'],
    ]))->assertRedirect(route('releases.index'));

    $item->update(['quantity_on_hand' => 1]);
    $this->actingAs($user)
        ->from(route('releases.edit', $release))
        ->put(route('releases.update', $release), releaseUpdatePayload($release->fresh(), $releaseItem->fresh(), 'Released'))
        ->assertSessionHasErrors('status');

    expect($item->fresh()->quantity_on_hand)->toBe(1)
        ->and($release->fresh()->status)->toBe('Released/Returned')
        ->and(ReleaseReturn::where('release_item_id', $releaseItem->id)->sum('quantity'))->toBe(4);
});
