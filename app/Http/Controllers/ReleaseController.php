<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Program;
use App\Models\Coordinator;
use App\Models\Facility;
use App\Models\ReceivingItem;
use App\Models\Release;
use App\Models\ReleaseItem;
use App\Models\ReleaseReturn;
use App\Models\PasItem;
use App\Models\AuditLog;
use App\Exports\ReleaseListExport;
use App\Traits\GeneratesCodes;
use App\Traits\ScopesProgramAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ReleaseController extends Controller
{
    use GeneratesCodes, ScopesProgramAccess;

    private function applyStatusTransition(Release $release, string $newStatus, ?string $previousStatus = null): void
    {
        $previousStatus = $previousStatus ?? $release->getRawOriginal('status') ?? $release->status;
        $wasCanceled = $previousStatus === 'Canceled';
        $isCanceled = $newStatus === 'Canceled';

        if ($wasCanceled === $isCanceled) {
            return;
        }

        foreach ($release->items as $releaseItem) {
            $outstanding = max(0, (int) $releaseItem->quantity_released - $releaseItem->returnedQuantity());
            if ($outstanding === 0) {
                continue;
            }

            $item = Item::whereKey($releaseItem->item_id)->lockForUpdate()->first();
            if (! $item) {
                continue;
            }

            if ($isCanceled) {
                $item->increment('quantity_on_hand', $outstanding);
            } else {
                if ((int) $item->quantity_on_hand < $outstanding) {
                    throw ValidationException::withMessages([
                        'status' => "Not enough stock to reactivate {$item->name}. Available: {$item->quantity_on_hand}, Required: {$outstanding}.",
                    ]);
                }

                $item->decrement('quantity_on_hand', $outstanding);
            }
        }
    }

    private function recordReturnMovement(
        Release $release,
        ReleaseItem $releaseItem,
        int $quantity,
        string $action,
        ?string $reason,
        ?string $operationToken = null
    ): void {
        ReleaseReturn::create([
            'release_id' => $release->id,
            'release_item_id' => $releaseItem->id,
            'quantity' => $quantity,
            'action' => $action,
            'reason' => $reason,
            'operation_token' => $operationToken,
            'user_id' => Auth::id(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'user_name' => Auth::user()?->name ?? 'System',
            'action' => $action,
            'module' => 'Release',
            'record_id' => $release->id,
            'record_label' => $release->release_number,
            'changes' => [
                'item' => $releaseItem->item_description,
                'quantity' => $quantity,
                'reason' => $reason,
            ],
            'ip_address' => request()->ip(),
        ]);
    }

    private function reverseReturnMovements(Release $release, ?string $reason): void
    {
        foreach ($release->items as $releaseItem) {
            $returned = (int) $releaseItem->returnTransactions()->sum('quantity');
            if ($returned <= 0) {
                continue;
            }

            $item = Item::whereKey($releaseItem->item_id)->lockForUpdate()->first();
            if (! $item || (int) $item->quantity_on_hand < $returned) {
                throw ValidationException::withMessages([
                    'status' => 'The returned stock has since been used. Reconcile inventory before correcting this return.',
                ]);
            }

            $item->decrement('quantity_on_hand', $returned);
            $this->recordReturnMovement(
                $release,
                $releaseItem,
                -$returned,
                'return_reversed',
                $reason ?: 'Return reversed by release status correction.'
            );
        }
    }

    public function updateStatus(Request $request, Release $release, string $status)
    {
        $allowed = ['released-through-pass', 'released', 'canceled', 'returned', 'unreleased'];
        if (!in_array($status, $allowed, true)) {
            return redirect()->back()->with('error', 'Invalid status.');
        }

        if ($status === 'returned') {
            return redirect()->route('releases.edit', $release)
                ->with('error', 'Select the returned items and quantities on the edit page.');
        }

        $newStatus = match ($status) {
            'released-through-pass' => 'Released through pass',
            'released'              => 'Released',
            'canceled'              => 'Canceled',
            default                 => 'Unreleased',
        };

        DB::transaction(function () use ($request, $release, $newStatus) {
            $release = Release::whereKey($release->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $release->status;
            $release->load(['items.returnTransactions']);

            if (in_array($newStatus, ['Released', 'Released through pass'], true) && $previousStatus !== 'Canceled') {
                $this->reverseReturnMovements($release, $request->input('status_reason'));
            }

            if (in_array($newStatus, ['Released', 'Released through pass'], true)) {
                $release->received_by = $request->input('received_by', $release->received_by);
                $release->date_released = $request->input('date_released', $release->date_released);
                $release->ptr_itr_ris_no = $request->input('ptr_itr_ris_no', $release->ptr_itr_ris_no);
            }

            if ($newStatus === 'Canceled') {
                $release->status_reason = $request->input('status_reason', $release->status_reason);
            }

            $release->status = $newStatus;
            $this->applyStatusTransition($release, $newStatus, $previousStatus);
            if ($previousStatus === 'Canceled' && $release->items->sum(
                fn (ReleaseItem $line): int => (int) $line->returnTransactions()->sum('quantity')
            ) > 0) {
                $release->status = 'Released/Returned';
            }
            $release->save();
        });

        return redirect()->route('releases.view', $release)->with('success', 'Release status updated.');
    }

    public function index(Request $request)
    {
        $query = Release::query()->with(['items.item.receivingItems.receiving.supplier', 'returnTransactions'])->latest('date_released');

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('release_number', 'like', '%' . $search . '%')
                    ->orWhere('pas_number', 'like', '%' . $search . '%')
                    ->orWhere('facility_name', 'like', '%' . $search . '%')
                    ->orWhere('ptr_itr_ris_no', 'like', '%' . $search . '%')
                    ->orWhere('status', 'like', '%' . $search . '%')
                    ->orWhereHas('items', function ($sq) use ($search) {
                        $sq->where('item_description', 'like', '%' . $search . '%')
                            ->orWhereHas('item.receivingItems', function ($receivingQuery) use ($search) {
                                $receivingQuery->where('item_code', 'like', '%' . $search . '%');
                            });
                    });
            });
        }

        $facility = trim((string) $request->input('facility', ''));
        if ($facility !== '') {
            $query->where('facility_name', 'like', '%' . $facility . '%');
        }

        $productCode = trim((string) $request->input('product_code', ''));
        if ($productCode !== '') {
            $query->whereHas('items.item.receivingItems', function ($q) use ($productCode) {
                $q->where('item_code', 'like', '%' . $productCode . '%');
            });
        }

        $period = $request->input('period', '');
        if ($period === 'today') {
            $query->whereDate('date_released', today());
        } elseif ($period === 'week') {
            $query->whereBetween('date_released', [now()->startOfWeek(), now()->endOfWeek()]);
        } elseif ($period === 'month') {
            $query->whereBetween('date_released', [now()->startOfMonth(), now()->endOfMonth()]);
        }

        $supplierType = strtoupper(trim((string) $request->input('supplier_type', '')));
        if (in_array($supplierType, ['GSO', 'DOH'], true)) {
            $query->whereHas('items.item.receivingItems.receiving.supplier', function ($q) use ($supplierType) {
                $q->where('supplier_type', $supplierType);
            });
        }

        $category = strtoupper(trim((string) $request->input('category', '')));
        if (in_array($category, ['MDL', 'DM', 'OTHER SUPPLIES'], true)) {
            $query->whereHas('items', function ($q) use ($category) {
                $q->where('category', $category);
            });
        }

        $pasNumber = trim((string) $request->input('pas_number', ''));
        if ($pasNumber !== '') {
            $query->where('pas_number', 'like', '%' . $pasNumber . '%');
        }

        $program = trim((string) $request->input('program', ''));
        if ($program !== '') {
            $query->where('health_program_coordinator', 'like', '%' . $program . '%');
        }

        $itemId = trim((string) $request->input('item', ''));
        if ($itemId !== '') {
            $query->whereHas('items', function ($q) use ($itemId) {
                $q->where('items.id', $itemId);
            });
        }

        $status = $request->input('status');
        if (!empty($status)) {
            $newStatus = match ($status) {
                'released-through-pass' => 'Released through pass',
                'released' => 'Released',
                'canceled' => 'Canceled',
                'returned' => 'Released/Returned',
                'unreleased' => 'Unreleased',
                default => $status,
            };

            $query->where('status', $newStatus);
        }

        $perPage = (int) $request->query('per_page', 15);

        if ($perPage <= 0) {
            $perPage = PHP_INT_MAX;
        }

        // Program users only see releases belonging to their own program(s).
        $this->scopeToViewablePrograms($query, 'health_program_coordinator');

        $releases = $query->paginate($perPage)->withQueryString();

        $programNames = $this->viewableProgramNames();
        $programs = Program::orderBy('name')->get();

        // Keep the program filter limited to what this account may view.
        if ($programNames !== []) {
            $programs = $programs->filter(fn ($p) => in_array($p->name, $programNames, true))->values();
        }

        return view('releases.index', compact('releases', 'programs', 'program', 'period', 'supplierType', 'category', 'programNames'));
    }

    public function exportList(Request $request)
    {
        $releases = $this->releaseListQuery($request)->get();

        return Excel::download(new ReleaseListExport($releases), 'Release_Records_' . now()->format('YmdHis') . '.xlsx');
    }

    public function printList(Request $request)
    {
        $releases = $this->releaseListQuery($request)->get();

        return view('releases.list-print', compact('releases'));
    }

    private function releaseListQuery(Request $request)
    {
        $query = Release::query()->with(['items.item.receivingItems.receiving.supplier', 'returnTransactions'])->latest('date_released');
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('release_number', 'like', '%' . $search . '%')
                    ->orWhere('pas_number', 'like', '%' . $search . '%')
                    ->orWhere('facility_name', 'like', '%' . $search . '%')
                    ->orWhere('ptr_itr_ris_no', 'like', '%' . $search . '%')
                    ->orWhere('status', 'like', '%' . $search . '%')
                    ->orWhereHas('items', function ($sq) use ($search) {
                        $sq->where('item_description', 'like', '%' . $search . '%')
                            ->orWhereHas('item.receivingItems', fn ($rq) => $rq->where('item_code', 'like', '%' . $search . '%'));
                    });
            });
        }
        if (($facility = trim((string) $request->input('facility', ''))) !== '') $query->where('facility_name', 'like', "%{$facility}%");
        if (($productCode = trim((string) $request->input('product_code', ''))) !== '') $query->whereHas('items.item.receivingItems', fn ($q) => $q->where('item_code', 'like', "%{$productCode}%"));
        if (($pasNumber = trim((string) $request->input('pas_number', ''))) !== '') $query->where('pas_number', 'like', "%{$pasNumber}%");
        if (($program = trim((string) $request->input('program', ''))) !== '') $query->where('health_program_coordinator', 'like', "%{$program}%");
        if (($period = $request->input('period', '')) === 'today') $query->whereDate('date_released', today());
        elseif ($period === 'week') $query->whereBetween('date_released', [now()->startOfWeek(), now()->endOfWeek()]);
        elseif ($period === 'month') $query->whereBetween('date_released', [now()->startOfMonth(), now()->endOfMonth()]);
        if (($supplierType = strtoupper(trim((string) $request->input('supplier_type', '')))) && in_array($supplierType, ['GSO', 'DOH'], true)) $query->whereHas('items.item.receivingItems.receiving.supplier', fn ($q) => $q->where('supplier_type', $supplierType));
        if (($category = strtoupper(trim((string) $request->input('category', '')))) && in_array($category, ['MDL', 'DM', 'OTHER SUPPLIES'], true)) $query->whereHas('items', fn ($q) => $q->where('category', $category));
        $status = $request->input('status');
        if ($status) {
            $status = match ($status) { 'released-through-pass' => 'Released through pass', 'released' => 'Released', 'canceled' => 'Canceled', 'returned' => 'Released/Returned', 'unreleased' => 'Unreleased', default => $status };
            $query->where('status', $status);
        }

        // Program users only see releases belonging to their own program(s).
        $this->scopeToViewablePrograms($query, 'health_program_coordinator');

        return $query;
    }

    public function view(Release $release)
    {
        $release->load(['items.item.receivingItems.receiving', 'items.returnTransactions', 'returnTransactions']);

        $this->authorizeProgramRecord($release, 'health_program_coordinator');

        $programUser = $this->isProgramScopedViewer();

        return view('releases.view', compact('release', 'programUser'));
    }

    public function print(Release $release)
    {
        $release->load(['items.item.receivingItems.receiving', 'items.returnTransactions', 'returnTransactions']);

        $this->authorizeProgramRecord($release, 'health_program_coordinator');

        return view('releases.print', compact('release'));
    }

    public function edit(Release $release)
    {
        $release->load('items.item.receivingItems.receiving', 'items.returnTransactions');
        $returnTotals = $release->items->mapWithKeys(
            fn (ReleaseItem $releaseItem): array => [$releaseItem->id => $releaseItem->returnedQuantity()]
        );
        $returnToken = (string) old('return_token', Str::uuid());
        $items = Item::with(['receivingItems', 'releaseItems.release', 'releaseItems.returnTransactions'])
            ->orderBy('name')
            ->get();
        $items->each(fn($i) => $i->attachCodeAvailability());
        $facilities = Facility::active()->orderBy('category')->orderBy('name')->get(['name', 'category']);
        $programs = Program::orderBy('name')->get();
        $coordinators = Coordinator::with('programs')->orderBy('full_name')->get();
        $pasUsage = $this->pasUsageSummary();

        $itemLotNumbers = ReceivingItem::select('item_id', 'lot_number')
            ->whereNotNull('lot_number')
            ->whereIn('item_id', $items->pluck('id'))
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy('item_id')
            ->map(fn($group) => $group->first()->lot_number);

        return view('releases.edit', compact('release', 'items', 'facilities', 'programs', 'coordinators', 'itemLotNumbers', 'returnTotals', 'returnToken', 'pasUsage'));
    }

    public function update(Request $request, Release $release)
    {
        $request->validate([
            'pas_number'                 => 'nullable|string|max:255',
            'health_program_coordinator' => 'nullable|string|max:255',
            'ptr_itr_ris_no'             => 'nullable|string|max:255',
            'source_docs_ptr_po_no'      => 'nullable|string|max:255',
            'facility_name'              => 'nullable|string|max:255',
            'received_by'                => 'nullable|string|max:255',
            'date_released'              => 'nullable|date',
            'status'                     => 'required|string|in:Unreleased,Released,Released through pass,Released/Returned,Canceled,Returned',
            'status_reason'              => 'nullable|string|max:1000',
            'reason_for_transfer'        => 'nullable|string',
            'reason_for_transfer_others' => 'nullable|string|max:255',
            'notes'                      => 'nullable|string',
            'items'                      => 'nullable|array',
            'items.*.item_id'            => 'nullable|exists:items,id',
            'items.*.item_description'   => 'required_with:items|string|max:1000',
            'items.*.quantity_released'  => 'required_with:items|integer|min:1',
            'items.*.uom'                => 'required_with:items|string|max:255',
            'items.*.unit_cost'          => 'required_with:items|numeric|min:0',
            'items.*.lot_number'         => 'nullable|string|max:255',
            'items.*.expiry_date'        => 'nullable|date',
            'returns'                    => 'nullable|array',
            'returns.*.selected'         => 'nullable|boolean',
            'returns.*.quantity'         => 'nullable|integer|min:0',
            'return_token'               => 'nullable|uuid',
        ]);

        DB::transaction(function () use ($request, $release) {
            $release = Release::whereKey($release->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $release->status;
            $requestedStatus = $request->input('status');
            $release->load('items.returnTransactions');

            if (in_array($requestedStatus, ['Returned', 'Released/Returned'], true)
                && ! in_array($previousStatus, ['Released', 'Released through pass', 'Released/Returned'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only released items can be returned.',
                ]);
            }

            $facilityName = $request->input('facility_name', $release->facility_name);
            $facilityCategory = $release->facility_category;
            if ($request->has('facility_name') && $facilityName !== $release->facility_name) {
                $facility = \App\Models\Facility::where('name', $facilityName)->first();
                $facilityCategory = $facility ? $facility->category : $request->input('facility_category', $release->facility_category);
            }
            if ($request->input('facility_category')) {
                $facilityCategory = $request->input('facility_category');
            }

            $release->fill($request->only([
                'pas_number', 'health_program_coordinator', 'ptr_itr_ris_no',
                'source_docs_ptr_po_no', 'facility_name',
                'received_by', 'date_released', 'status_reason', 'notes',
            ]));

            if ($request->has('reason_for_transfer')) {
                $release->reason_for_transfer = $request->input('reason_for_transfer') === 'Others'
                    ? $request->input('reason_for_transfer_others')
                    : $request->input('reason_for_transfer');
            }
            $release->facility_category = $facilityCategory;

            // Sync release items — delete removed, update changed, add new
            $existingItems = $release->items()->with('returnTransactions')->get()->keyBy('id');
            $submittedItems = $request->input('items', []);
            $submittedIds = [];

            foreach ($submittedItems as $itemData) {
                $itemId = $itemData['item_id'] ?? null;
                $description = trim((string) ($itemData['item_description'] ?? ''));

                if (empty($itemId) && $description !== '') {
                    $matchedItem = Item::whereRaw('LOWER(name) = ?', [Str::lower($description)])
                        ->orWhereRaw('LOWER(item_code) = ?', [Str::lower($description)])
                        ->first();
                    if (! $matchedItem) {
                        $matchedItem = Item::whereRaw('LOWER(name) like ?', ["%" . Str::lower($description) . "%"])
                            ->orWhereRaw('LOWER(item_code) like ?', ["%" . Str::lower($description) . "%"])
                            ->first();
                    }
                    $itemId = $matchedItem?->id;
                }

                if (empty($itemId) && empty($description)) {
                    continue;
                }

                $item = $itemId ? Item::find($itemId) : null;
                $qty  = (int) ($itemData['quantity_released'] ?? 0);
                $uom  = $itemData['uom'] ?? ($item?->unit ?? '');
                $cost = $itemData['unit_cost'] ?? ($item?->unit_cost ?? null);
                $lot  = $itemData['lot_number'] ?? null;
                $exp  = !empty($itemData['expiry_date']) ? $itemData['expiry_date'] : null;

                if ($itemId && $item) {
                    $category = $item->category;
                } else {
                    $category = $itemData['category'] ?? null;
                }

                // If item_data contains a hidden _release_item_id, try to update existing
                $releaseItemId = $itemData['_release_item_id'] ?? null;
                if ($releaseItemId && $existingItems->has($releaseItemId)) {
                    $existingItem = $existingItems[$releaseItemId];
                    $submittedIds[] = $releaseItemId;

                    $oldQty = (int) $existingItem->quantity_released;
                    $qtyDiff = $qty - $oldQty;
                    $oldItemId = $existingItem->item_id;
                    $returnedQuantity = $existingItem->returnedQuantity();
                    $hasReturnHistory = $existingItem->returnTransactions->isNotEmpty();

                    if ($qty < $returnedQuantity) {
                        throw ValidationException::withMessages([
                            'items' => "Released quantity for {$existingItem->item_description} cannot be less than the quantity already returned.",
                        ]);
                    }
                    if ($hasReturnHistory && (int) $itemId !== (int) $oldItemId) {
                        throw ValidationException::withMessages([
                            'items' => 'An item with return history cannot be replaced.',
                        ]);
                    }

                    $existingItem->update([
                        'item_id'           => $itemId,
                        'item_description'  => $description ?: ($item?->name ?? $existingItem->item_description),
                        'category'          => $category ?: $existingItem->category,
                        'quantity_released' => $qty,
                        'uom'               => $uom ?: $existingItem->uom,
                        'lot_number'        => $lot,
                        'unit_cost'         => $cost,
                        'expiry_date'       => $exp,
                    ]);

                    if ($previousStatus !== 'Canceled') {
                        if ((int) $itemId === (int) $oldItemId && $qtyDiff !== 0) {
                            $stockItem = Item::whereKey($oldItemId)->lockForUpdate()->first();
                            if ($stockItem) {
                                if ($qtyDiff > 0) {
                                    if ((int) $stockItem->quantity_on_hand < $qtyDiff) {
                                        throw ValidationException::withMessages([
                                            'items' => "Not enough stock for item {$stockItem->name}.",
                                        ]);
                                    }
                                    $stockItem->decrement('quantity_on_hand', $qtyDiff);
                                } else {
                                    $stockItem->increment('quantity_on_hand', abs($qtyDiff));
                                }
                            }
                        } elseif ((int) $itemId !== (int) $oldItemId) {
                            $oldStockItem = Item::whereKey($oldItemId)->lockForUpdate()->first();
                            $newStockItem = Item::whereKey($itemId)->lockForUpdate()->first();
                            if (! $newStockItem || (int) $newStockItem->quantity_on_hand < $qty) {
                                throw ValidationException::withMessages([
                                    'items' => 'Not enough stock for the replacement item.',
                                ]);
                            }
                            $oldStockItem?->increment('quantity_on_hand', $oldQty);
                            $newStockItem->decrement('quantity_on_hand', $qty);
                        }
                    }

                    // Propagate description/UOM/unit_cost changes to ReceivingItems
                    if ($item && $lot) {
                        \App\Models\ReceivingItem::where('item_id', $item->id)
                            ->where('lot_number', $lot)
                            ->update([
                                'item_description' => $description ?: $item->name,
                                'uom'         => $uom,
                                'unit_cost'   => $cost,
                            ]);
                    }
                } else {
                    $newItem = ReleaseItem::create([
                        'release_id'        => $release->id,
                        'item_id'           => $itemId,
                        'item_code'         => $itemData['item_code'] ?? null,
                        'item_description'  => $description ?: ($item?->name ?? ''),
                        'category'          => $category,
                        'quantity_released' => $qty,
                        'uom'               => $uom,
                        'lot_number'        => $lot,
                        'unit_cost'         => $cost,
                        'expiry_date'       => $exp,
                    ]);
                    $submittedIds[] = $newItem->id;

                    if ($item && $previousStatus !== 'Canceled') {
                        $stockItem = Item::whereKey($item->id)->lockForUpdate()->firstOrFail();
                        if ((int) $stockItem->quantity_on_hand < $qty) {
                            throw ValidationException::withMessages([
                                'items' => "Not enough stock for item {$item->name}. Available: {$stockItem->quantity_on_hand}, Requested: {$qty}.",
                            ]);
                        }
                        $stockItem->decrement('quantity_on_hand', $qty);

                        if ($lot) {
                            \App\Models\ReceivingItem::where('item_id', $item->id)
                                ->where('lot_number', $lot)
                                ->update([
                                    'item_description' => $description ?: $item->name,
                                    'uom'         => $uom,
                                    'unit_cost'   => $cost,
                                ]);
                        }
                    }
                }
            }

            // Delete removed release items — restore stock
            $removedItems = $existingItems->whereNotIn('id', $submittedIds)->values();
            foreach ($removedItems as $removed) {
                if ($removed->returnTransactions->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => 'An item with return history cannot be removed.',
                    ]);
                }
                if ($previousStatus !== 'Canceled') {
                    $stockItem = Item::whereKey($removed->item_id)->lockForUpdate()->first();
                    $stockItem?->increment('quantity_on_hand', (int) $removed->quantity_released);
                }
                $removed->delete();
            }

            $release->load('items.returnTransactions');

            if (in_array($requestedStatus, ['Released', 'Released through pass'], true) && $previousStatus !== 'Canceled') {
                $this->reverseReturnMovements($release, $request->input('status_reason'));
            } elseif (in_array($requestedStatus, ['Returned', 'Released/Returned'], true)) {
                $returnSelections = $request->input('returns', []);
                $releaseItemsById = $release->items->keyBy(fn (ReleaseItem $line): string => (string) $line->id);
                $unknownSelections = array_diff(array_map('strval', array_keys($returnSelections)), $releaseItemsById->keys()->all());
                if ($unknownSelections !== []) {
                    throw ValidationException::withMessages([
                        'returns' => 'A selected return item does not belong to this release.',
                    ]);
                }

                $duplicateOperation = $request->filled('return_token')
                    && ReleaseReturn::where('release_id', $release->id)
                        ->where('operation_token', $request->input('return_token'))
                        ->exists();
                $hasSelectedReturns = false;
                foreach ($returnSelections as $releaseItemId => $selection) {
                    if (! filter_var($selection['selected'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        continue;
                    }

                    $hasSelectedReturns = true;
                    $quantity = (int) ($selection['quantity'] ?? 0);
                    if ($quantity < 1) {
                        throw ValidationException::withMessages([
                            "returns.{$releaseItemId}.quantity" => 'Enter a return quantity greater than zero.',
                        ]);
                    }

                    $releaseItem = $releaseItemsById[(string) $releaseItemId];
                    if ($duplicateOperation) {
                        continue;
                    }

                    $returnedQuantity = (int) $releaseItem->returnTransactions()->sum('quantity');
                    $remainingQuantity = (int) $releaseItem->quantity_released - $returnedQuantity;
                    if ($quantity > $remainingQuantity) {
                        throw ValidationException::withMessages([
                            "returns.{$releaseItemId}.quantity" => "Return quantity cannot exceed the remaining balance of {$remainingQuantity}.",
                        ]);
                    }

                    $stockItem = Item::whereKey($releaseItem->item_id)->lockForUpdate()->firstOrFail();
                    $stockItem->increment('quantity_on_hand', $quantity);
                    $this->recordReturnMovement(
                        $release,
                        $releaseItem,
                        $quantity,
                        'return_processed',
                        $request->input('status_reason'),
                        $request->input('return_token')
                    );
                }

                if ($hasSelectedReturns && ! $request->filled('return_token')) {
                    throw ValidationException::withMessages([
                        'return_token' => 'Refresh the page and retry this return.',
                    ]);
                }
            }

            $release->load('items.returnTransactions');
            $returnedQuantity = $release->items->sum(fn (ReleaseItem $line): int => $line->returnedQuantity());

            if (in_array($requestedStatus, ['Returned', 'Released/Returned'], true)) {
                $release->status = $returnedQuantity > 0 ? 'Released/Returned' : (
                    $previousStatus === 'Released through pass' ? 'Released through pass' : 'Released'
                );
            } else {
                $release->status = $previousStatus === 'Canceled' && $returnedQuantity > 0 && in_array($requestedStatus, ['Released', 'Released through pass'], true)
                    ? 'Released/Returned'
                    : $requestedStatus;
            }

            $this->applyStatusTransition($release, $release->status, $previousStatus);
            $release->save();
        }, 3);

        return redirect()->route('releases.index')->with('success', 'Release details updated successfully.');
    }

    public function create()
    {
        $items = Item::with(['receivingItems', 'releaseItems.release', 'releaseItems.returnTransactions'])
            ->orderBy('name')
            ->get();
        $items->each(fn($i) => $i->attachCodeAvailability());
        $facilities = Facility::active()->orderBy('category')->orderBy('name')->get(['name', 'category']);
        $programs = Program::orderBy('name')->get();
        $coordinators = Coordinator::with('programs')->orderBy('full_name')->get();
        $pasUsage = $this->pasUsageSummary();

        // Fetch the latest lot_number for each item from receiving_items
        $itemLotNumbers = ReceivingItem::select('item_id', 'lot_number')
            ->whereNotNull('lot_number')
            ->whereIn('item_id', $items->pluck('id'))
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy('item_id')
            ->map(fn($group) => $group->first()->lot_number);

        // Auto-generate PTR/ITR/RIS No. in format: {TYPE}-yyyy-mm-XXXX
        $year = now()->format('Y');
        $month = now()->format('m');
        $ptrType = 'PTR'; // default type
        $prefix = "{$ptrType}-{$year}-{$month}-";

        // Get the last sequential number across ALL types (PTR, ITR, RIS) for this year-month
        $nextSeq = $this->nextYearSequence(Release::class, 'ptr_itr_ris_no', "%-{$year}-{$month}-%");

        $ptrNumber = $prefix . $nextSeq;

        return view('releases.create', compact('items', 'ptrNumber', 'year', 'month', 'itemLotNumbers', 'programs', 'coordinators', 'facilities', 'pasUsage'));
    }

    protected function pasUsageSummary(): array
    {
        $rows = PasItem::query()
            ->whereHas('pas', function ($q) {
                $q->where(function ($q) {
                    $q->where('property_allocation_slips.status', '!=', 'Canceled')
                        ->orWhereNull('property_allocation_slips.status');
                });
            })
            ->leftJoin('items', 'items.id', '=', 'pas_items.item_id')
            ->leftJoin(
                DB::raw('(SELECT MIN(id) as id, LOWER(name) as lname FROM items GROUP BY lname) as name_items'),
                'name_items.lname',
                '=',
                DB::raw('LOWER(pas_items.item_description)')
            )
            ->selectRaw('pas_items.item_code as item_code, COALESCE(pas_items.item_id, name_items.id) as uid, COALESCE(NULLIF(LOWER(TRIM(pas_items.item_description)), \'\'), LOWER(items.name)) as dkey, SUM(pas_items.quantity) as total')
            ->groupBy('item_code', 'uid', 'dkey')
            ->get();

        $byCode = [];
        $byDescription = [];
        $byId = [];

        foreach ($rows as $row) {
            $total = (float) ($row->total ?? 0);
            if ($total <= 0) {
                continue;
            }

            $code = trim((string) ($row->item_code ?? ''));
            $description = trim((string) ($row->dkey ?? ''));
            $uid = $row->uid !== null ? (int) $row->uid : 0;

            if ($code !== '') {
                $byCode[$code] = ($byCode[$code] ?? 0) + $total;
            }

            if ($description !== '') {
                $byDescription[$description] = ($byDescription[$description] ?? 0) + $total;
            }

            if ($uid > 0) {
                $byId[$uid] = ($byId[$uid] ?? 0) + $total;
            }
        }

        return ['by_code' => $byCode, 'by_description' => $byDescription, 'by_id' => $byId];
    }

    public function nextPtrNumber(string $type)
    {
        $type = strtoupper($type);
        if (!in_array($type, ['PTR', 'ITR', 'RIS'])) {
            return response()->json(['error' => 'Invalid type'], 400);
        }

        $year = now()->format('Y');
        $month = now()->format('m');
        $prefix = "{$type}-{$year}-{$month}-";

        // Get the last sequential number across ALL types (PTR, ITR, RIS) for this year-month
        $nextSeq = $this->nextYearSequence(Release::class, 'ptr_itr_ris_no', "%-{$year}-{$month}-%");

        return response()->json(['number' => $prefix . $nextSeq]);
    }

    public function store(Request $request)
    {
        // Map item descriptions to item IDs if the user entered a matching product name.
        $items = $request->input('items', []);
        foreach ($items as $index => $itemData) {
            if (empty($itemData['item_id']) && !empty($itemData['item_description'])) {
                $itemDescription = trim($itemData['item_description']);
                $lowerDescription = Str::lower($itemDescription);

                $matchedItem = Item::whereRaw('LOWER(name) = ?', [$lowerDescription])
                    ->orWhereRaw('LOWER(item_code) = ?', [$lowerDescription])
                    ->first();

                if (! $matchedItem) {
                    $matchedItem = Item::whereRaw('LOWER(name) like ?', ["%{$lowerDescription}%"] )
                        ->orWhereRaw('LOWER(item_code) like ?', ["%{$lowerDescription}%"] )
                        ->first();
                }

                if ($matchedItem) {
                    $items[$index]['item_id'] = $matchedItem->id;
                }
            }
        }
        $request->merge(['items' => $items]);

        // Status is set automatically after saving.
        $request->validate([
            'pas_number' => 'required|string|max:255',
            'health_program_coordinator' => 'required|string|max:255',
            'ptr_itr_ris_no' => 'required|string|max:255',
            'source_docs_ptr_po_no' => 'required|string|max:255',
            'facility_name' => 'required|string|max:255',
            'received_by' => 'required|string|max:255',
            'date_released' => 'nullable|date',
            'status' => 'required|string|max:255',
            'reason_for_transfer' => 'nullable|string',
            'reason_for_transfer_others' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.item_id' => 'required|exists:items,id',
            'items.*.item_description' => 'required|string|max:1000',
            'items.*.quantity_released' => 'required|integer|min:1',
            'items.*.uom' => 'required|string|max:255',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.expiry_date' => 'nullable|date',
        ]);

        try {
            DB::transaction(function () use ($request) {
                $facilityName = $request->input('facility_name');
                $facilityCategory = null;
                if ($facilityName) {
                    $facility = \App\Models\Facility::where('name', $facilityName)->first();
                    $facilityCategory = $facility ? $facility->category : null;
                }

                $release = Release::create([
                    'release_number' => 'REL-' . strtoupper(Str::random(8)),
                    'pas_number' => $request->input('pas_number'),
                    // After saving a new release slip, it starts as "Unreleased".
                    // Status will be updated later via dedicated actions.
                    'status' => 'Unreleased',
                    'health_program_coordinator' => $request->input('health_program_coordinator'),
                    'ptr_itr_ris_no' => $request->input('ptr_itr_ris_no'),
                    'source_docs_ptr_po_no' => $request->input('source_docs_ptr_po_no'),
                    'facility_name' => $facilityName,
                    'facility_category' => $facilityCategory,
                    'reason_for_transfer' => $request->input('reason_for_transfer') === 'Others'
                        ? $request->input('reason_for_transfer_others')
                        : $request->input('reason_for_transfer'),
                    'received_by' => $request->input('received_by'),
                    'date_released' => $request->input('date_released') ?: null,
                    'notes' => $request->input('notes'),
                ]);

                foreach ($request->input('items') as $itemData) {
                    $item = Item::find($itemData['item_id']);

                    if ($item && $item->quantity_on_hand < (int) $itemData['quantity_released']) {
                        $available = (int) $item->quantity_on_hand;
                        $requested = (int) $itemData['quantity_released'];

                        throw new \Exception(
                            "Not enough stock for item {$item->name}. Available: {$available}, Requested: {$requested}."
                        );
                    }

                    ReleaseItem::create([
                        'release_id' => $release->id,
                        'item_id' => $itemData['item_id'],
                        'item_code' => $itemData['item_code'] ?? null,
                        'item_description' => $itemData['item_description'] ?? $item->name,
                        'category' => $item->category,
                        'quantity_released' => $itemData['quantity_released'],
                        'uom' => $itemData['uom'] ?? $item->unit,
                        'lot_number' => $itemData['lot_number'] ?? null,
                        'unit_cost' => $itemData['unit_cost'] ?? null,
                        'expiry_date' => !empty($itemData['expiry_date']) ? $itemData['expiry_date'] : null,
                    ]);

                    $item->decrement('quantity_on_hand', (int) $itemData['quantity_released']);
                }
            });

            return redirect()->route('releases.index')->with('success', 'Release slip saved and inventory updated.');
        } catch (Throwable $e) {
            // Show as flash notification (layouts/app.blade.php reads session('error')).
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}
