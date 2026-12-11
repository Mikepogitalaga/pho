<?php

namespace App\Http\Controllers;

use App\Exports\ItemsExport;
use App\Models\Item;
use App\Models\Program;
use App\Models\ReceivingItem;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ItemController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->query('search');
        $status = $request->query('status');
        $category = $request->query('category');
        $program = $request->query('program');
        $supplierType = $request->query('supplier_type');

        $query = Item::query()->where(function ($q) {
            $q->whereHas('receivingItems')
                ->orWhere('quantity_on_hand', '>', 0);
        });

        if ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhereHas('receivingItems', function ($receivingQuery) use ($search) {
                        $receivingQuery->where('item_code', 'like', "%{$search}%");
                    })
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('unit', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('stock_keeping_unit', 'like', "%{$search}%")
                    ->orWhere('program_coordinator', 'like', "%{$search}%");
            });
        }

        if ($status) {
            if ($status === 'available') {
                $query->where('quantity_on_hand', '>', 0)
                    ->whereColumn('quantity_on_hand', '>', 'reorder_level');
            } elseif ($status === 'low') {
                $query->where('quantity_on_hand', '>', 0)
                    ->where('quantity_on_hand', '<=', 20)
                    ->where(function ($q) {
                        $q->where(function ($q2) {
                            $q2->whereNotNull('reorder_level')
                                ->where('reorder_level', '>', 0)
                                ->whereColumn('quantity_on_hand', '<=', 'reorder_level');
                        })->orWhere(function ($q2) {
                            $q2->whereNull('reorder_level')
                                ->orWhere('reorder_level', 0);
                        });
                    });
            } elseif ($status === 'out') {
                $query->where('quantity_on_hand', '<=', 0);
            }
        }

        if ($category) {
            $query->where('category', $category);
        }

        if ($supplierType && in_array($supplierType, ['DOH', 'GSO'])) {
            $query->whereHas('receivingItems.receiving.supplier', function ($q) use ($supplierType) {
                $q->where('supplier_type', $supplierType);
            });
        }

        $user = auth()->user();
        $programNames = [];
        $userProgramNames = [];
        $userProgramScoped = false;

        if ($user) {
            $programIds = $user->all_programs;

            if ($programIds->isNotEmpty()) {
                $userProgramNames = Program::whereIn('id', $programIds)
                    ->pluck('name')
                    ->unique()
                    ->values()
                    ->toArray();

                if (! empty($userProgramNames)) {
                    $userProgramScoped = true;

                    if ($program && in_array($program, $userProgramNames)) {
                        $programNames = [$program];
                    } else {
                        $programNames = $userProgramNames;
                        $program = '';
                    }

                    $query->whereIn('stock_keeping_unit', $programNames);
                }
            }
        }

        if (! $userProgramScoped && $program) {
            $programNames = [$program];
            $query->where('stock_keeping_unit', $program);
        }

        $categories = Item::select('category')
            ->whereNotNull('category')
            ->where('category', '<>', '')
            ->groupBy('category')
            ->orderBy('category')
            ->pluck('category');

        $programs = Program::orderBy('name')->get();

        $groupedItems = $query->with('nextExpiryItem', 'receivingItems.receiving.supplier')->orderBy('name')->get()
            ->groupBy(fn (Item $item) => Item::normalizeName($item->name))
            ->map(function ($items) {
                $item = $items->first();
                $item->quantity_on_hand = $items->sum('quantity_on_hand');
                $item->product_codes = $items->flatMap(fn ($i) => $i->receivingItems)
                    ->pluck('item_code')
                    ->filter()
                    ->unique()
                    ->values();
                $item->record_count = $items->flatMap(fn ($i) => $i->receivingItems)->count();

                $item->supplier_types = $items->flatMap(fn ($i) => $i->receivingItems)
                    ->map(fn ($ri) => $ri->receiving?->supplier?->supplier_type)
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values()
                    ->implode(', ');
                $item->item_code = $item->product_codes->first();

                return $item;
            })
            ->values();

        $perPageParam = $request->query('per_page', 15);

        if ($perPageParam === 'all') {
            $perPage = PHP_INT_MAX;
        } else {
            $perPage = (int) $perPageParam;

            if ($perPage <= 0) {
                $perPage = 15;
            }
        }

        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $items = new LengthAwarePaginator(
            $groupedItems->forPage($currentPage, $perPage)->values(),
            $groupedItems->count(),
            $perPage,
            $currentPage,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );
        $items->withQueryString();

        $supplierStats = DB::table('receivings')
            ->join('suppliers', 'receivings.supplier_id', '=', 'suppliers.id')
            ->join('receiving_items', 'receivings.id', '=', 'receiving_items.receiving_id')
            ->join('items', 'receiving_items.item_id', '=', 'items.id')
            ->whereIn('suppliers.supplier_type', ['DOH', 'GSO']);

        if (! empty($programNames)) {
            $supplierStats->whereIn('items.stock_keeping_unit', $programNames);
        }

        $supplierStats = $supplierStats->select(
            'suppliers.supplier_type',
            DB::raw("COUNT(DISTINCT LOWER(REPLACE(REPLACE(REPLACE(REPLACE(items.name, ' ', ''), CHAR(9), ''), CHAR(10), ''), CHAR(13), ''))) as item_count"),
            DB::raw('SUM(receiving_items.quantity_received) as units_received')
        )
            ->groupBy('suppliers.supplier_type')
            ->get()
            ->keyBy('supplier_type');

        foreach (['DOH', 'GSO'] as $type) {
            $supplierStats->put($type, $supplierStats->get($type, (object) [
                'item_count' => 0,
                'units_received' => 0,
            ]));
        }

        return view('items.index', compact('items', 'search', 'status', 'category', 'categories', 'supplierStats', 'programs', 'program', 'userProgramNames', 'userProgramScoped', 'supplierType'));
    }

    public function show(Item $item)
    {
        $user = auth()->user();
        $programNames = [];

        if ($user && $user->program_id) {
            $programIds = $user->all_programs;

            if (! empty($programIds)) {
                $programNames = Program::whereIn('id', $programIds)
                    ->pluck('name')
                    ->unique()
                    ->values()
                    ->toArray();

                if (! empty($programNames) && ! in_array($item->stock_keeping_unit, $programNames)) {
                    abort(404);
                }
            }
        }

        $itemGroups = Item::whereMatchingName($item->name)
            ->when(!empty($programNames), function ($query) use ($programNames) {
                $query->whereIn('stock_keeping_unit', $programNames);
            })
            ->with([
                'nextExpiryItem',
                'receivingItems' => fn ($query) => $query->with('receiving.supplier')->orderBy('item_code'),
                'releaseItems.release.returnTransactions',
                'releaseItems.returnTransactions',
            ])
            ->orderBy('location')
            ->get()
            ->each(fn ($groupedItem) => $groupedItem->attachCodeAvailability());

        $totalReleased = $itemGroups->sum(fn ($groupedItem) => $groupedItem->releaseItems
            ->filter(fn ($ri) => ($ri->release?->status ?? '') !== 'Canceled')
            ->sum(fn ($ri) => max(0, (int) $ri->quantity_released - $ri->returnedQuantity())));
        $totalReceived = $itemGroups->sum(fn ($groupedItem) => $groupedItem->receivingItems->sum('quantity_received'));
        $totalStock = $itemGroups->sum('quantity_on_hand');
        $deductionPercentage = $totalReceived > 0 ? round(($totalReleased / $totalReceived) * 100) : 0;

        $items = $itemGroups->flatMap(function ($groupedItem) {
            $receivingByCode = $groupedItem->receivingItems
                ->groupBy('item_code');

            if ($receivingByCode->isEmpty()) {
                $receivingByCode = collect(['' => collect()]);
            }

            return $receivingByCode->map(function ($receivingItems, $productCode) use ($groupedItem) {
                $row = clone $groupedItem;
                $source = $receivingItems->sortByDesc('created_at')->first();
                $receiving = $source?->receiving;
                $row->item_code = $productCode ?: null;
                $row->receivingItems = $receivingItems;
                $row->quantity_on_hand = $receivingItems->isNotEmpty()
                    ? $receivingItems->sum(fn ($ri) => $ri->available_quantity ?? $ri->quantity_received)
                    : $groupedItem->quantity_on_hand;
                if ($source) {
                    $row->category = $source->category ?: $row->category;
                    $row->unit = $source->uom ?: $row->unit;
                    $row->unit_cost = $source->unit_cost ?? $row->unit_cost;
                    $row->location = $receiving?->location ?: $row->location;
                    $row->stock_keeping_unit = $receiving?->stock_keeping_unit ?: $row->stock_keeping_unit;
                    $row->program_coordinator = $receiving?->program_coordinator ?: $row->program_coordinator;
                }
                $row->setRelation('nextExpiryItem', $receivingItems->sortBy('expiry_date')->first());

                return $row;
            });
        })->values();

        $statsRows = DB::table('receivings')
            ->join('suppliers', 'receivings.supplier_id', '=', 'suppliers.id')
            ->join('receiving_items', 'receivings.id', '=', 'receiving_items.receiving_id')
            ->join('items', 'receiving_items.item_id', '=', 'items.id')
            ->where('items.name', $item->name)
            ->whereIn('suppliers.supplier_type', ['DOH', 'GSO'])
            ->select(
                'suppliers.supplier_type',
                DB::raw('SUM(receiving_items.quantity_received) as units_received')
            )
            ->groupBy('suppliers.supplier_type')
            ->get()
            ->keyBy('supplier_type');

        $supplierStats = collect(['DOH', 'GSO'])->mapWithKeys(fn ($type) => [
            $type => (object) [
                'item_count' => $statsRows->has($type) ? 1 : 0,
                'units_received' => $statsRows->get($type)?->units_received ?? 0,
            ],
        ]);

        $deductionHistory = [];

        foreach ($itemGroups as $groupedItem) {
            foreach ($groupedItem->releaseItems as $releaseItem) {
                $release = $releaseItem->release;
                $isCanceled = $release->status === 'Canceled';
                $itemStatus = $isCanceled ? 'Cancel' : ($releaseItem->returnedQuantity() > 0 ? 'Returned' : 'Released');

                $deductionHistory[] = [
                    'date' => $release->date_released,
                    'type' => 'Release',
                    'direction' => 'deduct',
                    'item_code' => $groupedItem->item_code,
                    'reference' => $release->ptr_itr_ris_no ?? $release->release_number,
                    'quantity' => $releaseItem->quantity_released,
                    'facility' => $release->facility_name,
                    'status' => $itemStatus,
                    'reason' => $release->status_reason ?? null,
                    'release_id' => $release->id,
                ];

                foreach ($releaseItem->returnTransactions as $returnMovement) {
                    $deductionHistory[] = [
                        'date' => $returnMovement->created_at,
                        'type' => $returnMovement->action === 'return_reversed' ? 'Return correction' : 'Returned to stock',
                        'direction' => $returnMovement->quantity > 0 ? 'restore' : 'deduct',
                        'item_code' => $groupedItem->item_code,
                        'reference' => $release->ptr_itr_ris_no ?? $release->release_number,
                        'quantity' => abs((int) $returnMovement->quantity),
                        'facility' => $release->facility_name,
                        'status' => $itemStatus,
                        'reason' => $returnMovement->reason,
                        'release_id' => $release->id,
                    ];
                }

                if ($isCanceled) {
                    $restoredQuantity = max(0, (int) $releaseItem->quantity_released - $releaseItem->returnedQuantity());
                    if ($restoredQuantity === 0) {
                        continue;
                    }
                    $deductionHistory[] = [
                        'date' => $release->updated_at,
                        'type' => $release->status,
                        'direction' => 'restore',
                        'item_code' => $groupedItem->item_code,
                        'reference' => $release->ptr_itr_ris_no ?? $release->release_number,
                        'quantity' => $restoredQuantity,
                        'facility' => $release->facility_name,
                        'status' => 'Cancel',
                        'reason' => $release->status_reason ?? null,
                        'release_id' => $release->id,
                    ];
                }
            }
        }

        usort($deductionHistory, function ($a, $b) {
            $aTimestamp = $a['date']?->timestamp ?? 0;
            $bTimestamp = $b['date']?->timestamp ?? 0;

            return $bTimestamp - $aTimestamp;
        });

        return view('items.show', compact('item', 'items', 'totalStock', 'totalReleased', 'deductionPercentage', 'deductionHistory', 'supplierStats'));
    }

    public function productCodeShow(Item $item, $productCode)
    {
        $itemIds = Item::whereMatchingName($item->name)->pluck('id');
        $receivingItem = ReceivingItem::whereIn('item_id', $itemIds)
            ->where('item_code', $productCode)
            ->with('receiving.supplier')
            ->latest('id')
            ->firstOrFail();

        $productItems = Item::whereIn('id', $itemIds)
            ->with([
                'receivingItems.receiving.supplier',
                'releaseItems.release.returnTransactions',
                'releaseItems.returnTransactions',
            ])
            ->get()
            ->each(fn (Item $productItem) => $productItem->attachCodeAvailability());
        $receivingItems = $productItems->flatMap(fn (Item $productItem) => $productItem->receivingItems)
            ->filter(fn (ReceivingItem $line) => strcasecmp(trim((string) $line->item_code), (string) $productCode) === 0)
            ->values();
        $matchingLots = $receivingItems->pluck('lot_number')->filter()->map(fn ($lot) => strtolower(trim((string) $lot)))->unique();
        $releaseItems = $productItems->flatMap(fn (Item $productItem) => $productItem->releaseItems)
            ->filter(function ($releaseItem) use ($productCode, $matchingLots) {
                if (strcasecmp(trim((string) $releaseItem->item_code), (string) $productCode) === 0) {
                    return true;
                }

                return trim((string) $releaseItem->item_code) === ''
                    && trim((string) $releaseItem->lot_number) !== ''
                    && $matchingLots->contains(strtolower(trim((string) $releaseItem->lot_number)));
            })
            ->values();

        $product = clone $item;
        $product->item_code = $receivingItem->item_code;
        $product->quantity_on_hand = (int) $receivingItems->sum(fn (ReceivingItem $line) => $line->available_quantity ?? 0);
        $product->setRelation('receivingItems', $receivingItems);
        $product->setRelation('releaseItems', $releaseItems);
        $source = $receivingItems->sortByDesc('created_at')->first();
        if ($source) {
            $product->category = $source->category ?: $product->category;
            $product->unit = $source->uom ?: $product->unit;
            $product->unit_cost = $source->unit_cost ?? $product->unit_cost;
            $product->location = $source->location ?: $source->receiving?->location ?: $product->location;
            $product->stock_keeping_unit = $source->receiving?->stock_keeping_unit ?: $product->stock_keeping_unit;
        }
        $product->setRelation('nextExpiryItem', $receivingItems->sortBy('expiry_date')->first());

        $totalReleased = $product->releaseItems
            ->filter(fn ($ri) => ($ri->release?->status ?? '') !== 'Canceled')
            ->sum(fn ($ri) => max(0, (int) $ri->quantity_released - $ri->returnedQuantity()));
        $totalReceived = $receivingItems->sum('quantity_received');
        $totalStock = $product->quantity_on_hand;
        $deductionPercentage = $totalReceived > 0 ? round(($totalReleased / $totalReceived) * 100) : 0;

        $deductionHistory = [];
        foreach ($product->releaseItems as $releaseItem) {
            $release = $releaseItem->release;

            $isCanceled = $release->status === 'Canceled';
            $itemStatus = $isCanceled ? 'Cancel' : ($releaseItem->returnedQuantity() > 0 ? 'Returned' : 'Released');

            // Original release row — always shown
            $deductionHistory[] = [
                'date' => $release->date_released,
                'type' => 'Release',
                'direction' => 'deduct',
                'item_code' => $releaseItem->item_code ?: $product->item_code,
                'reference' => $release->ptr_itr_ris_no ?? $release->release_number,
                'quantity' => $releaseItem->quantity_released,
                'facility' => $release->facility_name,
                'status' => $itemStatus,
                'reason' => $release->status_reason ?? null,
                'release_id' => $release->id,
            ];

            foreach ($releaseItem->returnTransactions as $returnMovement) {
                $deductionHistory[] = [
                    'date' => $returnMovement->created_at,
                    'type' => $returnMovement->action === 'return_reversed' ? 'Return correction' : 'Returned to stock',
                    'direction' => $returnMovement->quantity > 0 ? 'restore' : 'deduct',
                    'item_code' => $releaseItem->item_code ?: $product->item_code,
                    'reference' => $release->ptr_itr_ris_no ?? $release->release_number,
                    'quantity' => abs((int) $returnMovement->quantity),
                    'facility' => $release->facility_name,
                    'status' => $itemStatus,
                    'reason' => $returnMovement->reason,
                    'release_id' => $release->id,
                ];
            }

            if ($isCanceled) {
                $restoredQuantity = max(0, (int) $releaseItem->quantity_released - $releaseItem->returnedQuantity());
                if ($restoredQuantity === 0) {
                    continue;
                }
                $deductionHistory[] = [
                    'date' => $release->updated_at,
                    'type' => $release->status,
                    'direction' => 'restore',
                    'item_code' => $releaseItem->item_code ?: $product->item_code,
                    'reference' => $release->ptr_itr_ris_no ?? $release->release_number,
                    'quantity' => $restoredQuantity,
                    'facility' => $release->facility_name,
                    'status' => 'Cancel',
                    'reason' => $release->status_reason ?? null,
                    'release_id' => $release->id,
                ];
            }
        }

        usort($deductionHistory, function ($a, $b) {
            $aTimestamp = $a['date']?->timestamp ?? 0;
            $bTimestamp = $b['date']?->timestamp ?? 0;

            return $bTimestamp - $aTimestamp;
        });

        return view('items.productcode-show', compact('item', 'product', 'totalStock', 'totalReleased', 'deductionPercentage', 'deductionHistory'));
    }

    public function export(Request $request)
    {
        [$items, $title] = $this->filteredItems($request);
        $filename = 'Items_'.preg_replace('/[^A-Za-z0-9\-]/', '_', $title).'.xlsx';

        return Excel::download(new ItemsExport($items, $title), $filename);
    }

    public function printView(Request $request)
    {
        [$items, $title] = $this->filteredItems($request);

        return view('items.print', compact('items', 'title'));
    }

    private function filteredItems(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');
        $category = trim((string) $request->query('category', ''));
        $program = trim((string) $request->query('program', ''));
        $supplierType = $request->query('supplier_type');

        $query = Item::query()->where(function ($q) {
            $q->whereHas('receivingItems')
                ->orWhere('quantity_on_hand', '>', 0);
        });

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('receivingItems', function ($receivingQuery) use ($search) {
                        $receivingQuery->where('item_code', 'like', "%{$search}%");
                    })
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('unit', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('stock_keeping_unit', 'like', "%{$search}%")
                    ->orWhere('program_coordinator', 'like', "%{$search}%");
            });
        }

        if ($status === 'available') {
            $query->where('quantity_on_hand', '>', 0)->whereColumn('quantity_on_hand', '>', 'reorder_level');
        } elseif ($status === 'low') {
            $query->where('quantity_on_hand', '>', 0)->where('quantity_on_hand', '<=', 20)
                ->where(function ($q) {
                    $q->where(function ($q2) {
                        $q2->whereNotNull('reorder_level')->where('reorder_level', '>', 0)->whereColumn('quantity_on_hand', '<=', 'reorder_level');
                    })->orWhere(function ($q2) {
                        $q2->whereNull('reorder_level')->orWhere('reorder_level', 0);
                    });
                });
        } elseif ($status === 'out') {
            $query->where('quantity_on_hand', '<=', 0);
        }

        if ($category) {
            $query->where('category', $category);
        }

        if ($supplierType && in_array($supplierType, ['DOH', 'GSO'])) {
            $query->whereHas('receivingItems.receiving.supplier', function ($q) use ($supplierType) {
                $q->where('supplier_type', $supplierType);
            });
        }

        $user = auth()->user();
        $userProgramScoped = false;

        if ($user) {
            $programIds = $user->all_programs;

            if ($programIds->isNotEmpty()) {
                $programNames = Program::whereIn('id', $programIds)
                    ->pluck('name')
                    ->unique()
                    ->values()
                    ->toArray();

                if (! empty($programNames)) {
                    $userProgramScoped = true;

                    if ($program && in_array($program, $programNames)) {
                        $query->where('stock_keeping_unit', $program);
                    } else {
                        $query->whereIn('stock_keeping_unit', $programNames);
                        $program = '';
                    }
                }
            }
        }

        if (! $userProgramScoped && $program) {
            $query->where('stock_keeping_unit', $program);
        }

        $items = $query->with('receivingItems')->orderBy('name')->get()->map(function ($item) {
            $item->product_codes = $item->receivingItems->pluck('item_code')->filter()->unique()->values();
            $item->item_code = $item->product_codes->first();

            return $item;
        });

        // Build a human-readable title based on active filters
        $parts = [];
        if ($status === 'low') {
            $parts[] = 'Low Stock';
        } elseif ($status === 'out') {
            $parts[] = 'Out of Stock';
        } elseif ($status === 'available') {
            $parts[] = 'Available';
        }
        if ($category) {
            $parts[] = $category;
        }
        if ($program) {
            $parts[] = $program;
        }
        if ($search) {
            $parts[] = '"'.$search.'"';
        }
        $title = $parts ? implode(' · ', $parts).' Items' : 'All Items';

        return [$items, $title];
    }
}
