<?php

use App\Models\Release;
use App\Models\ReleaseItem;

it('prints release items on separate pages by category', function () {
    $release = new Release([
        'release_number' => 'REL-001',
        'ptr_itr_ris_no' => 'PTR-001',
        'notes' => 'Emergency response',
    ]);
    $release->forceFill(['id' => 1]);
    $release->setRelation('items', collect([
        ...array_fill(0, 21, 'DM'),
        'MDL',
        'Other supplies',
    ])->map(function ($category, $index) {
        $item = new ReleaseItem([
            'category' => $category,
            'item_description' => "Item {$index}",
            'quantity_released' => 1,
            'unit_cost' => 1,
        ]);
        $item->forceFill(['id' => $index + 1]);

        return $item;
    }));

    $html = view('releases.print', compact('release'))->render();

    preg_match_all('/<div class="category-heading">([^<]+)<\/div>/', $html, $matches);
    preg_match_all('/<td class="col-amt text-end fw-bold">₱ ([^<]+)<\/td>/', $html, $totalMatches);

    expect($matches[1])->toBe(['DM', 'DM', 'MDL', 'Other supplies'])
        ->and($html)->toContain('Page 1 of 4')
        ->and($html)->toContain('Page 4 of 4')
        ->and(substr_count($html, 'class="sig-table"'))->toBe(16)
        ->and(substr_count($html, 'Purpose / Activity: Emergency response'))->toBe(4)
        ->and($totalMatches[1])->toBe(['21.00', '21.00', '1.00', '1.00']);
});
