<?php

namespace App\Http\Controllers;

use App\Models\Coordinator;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Program;
use App\Models\Receiving;
use App\Models\ReceivingItem;
use App\Models\ReleaseItem;
use App\Models\Supplier;
use App\Imports\ReceivingImport;
use App\Traits\GeneratesCodes;
use App\Traits\ScopesProgramAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

class ReceivingController extends Controller
{
    use GeneratesCodes, ScopesProgramAccess;

    public function index(Request $request)
    {
        $query = $this->applyReceivingFilters(
            Receiving::with(['supplier', 'items'])->latest('date_received'),
            $request
        );

        // Program users only see receivings belonging to their own program(s).
        $this->scopeToViewablePrograms($query, 'stock_keeping_unit');

        $program = trim((string) $request->input('program', ''));

        $perPage = (int) $request->query('per_page', 15);

        if ($perPage <= 0) {
            $perPage = PHP_INT_MAX;
        }

        $receivings = $query->paginate($perPage)->withQueryString();

        $programNames = $this->viewableProgramNames();
        $programs = Program::orderBy('name')->get();

        // Keep the program filter limited to what this account may view.
        if ($programNames !== []) {
            $programs = $programs->filter(fn ($p) => in_array($p->name, $programNames, true))->values();
        }

        return view('receivings.index', compact('receivings', 'programs', 'program', 'programNames'));
    }

    public function export(Request $request)
    {
        $query = $this->applyReceivingFilters(
            Receiving::with(['supplier', 'items.item'])->latest('date_received'),
            $request
        );

        $this->scopeToViewablePrograms($query, 'stock_keeping_unit');

        $receivings = $query->get();

        $fileName = 'receivings-' . now()->format('Y-m-d-His') . '.csv';

        $headers = [
            'PURCHASE ORDER NO.',
            'SUPPLIER/DEALER',
            'ICS/PTR/RIS',
            'Date (PTR/RIS/ICS)',
            'Received By',
            'Product Code',
            'Item Description',
            'Lot/Batch/SR/Model No.',
            'Expiry Date/Est Useful Life',
            'Quantity',
            'UOM',
            'Cost',
            'Date Received',
            'Location',
            'Stock Keeping Unit (Program)',
            'Program Coordinator',
        ];

        $callback = function () use ($receivings, $headers) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);

            foreach ($receivings as $receiving) {
                $baseColumns = [
                    $receiving->po_number ?? '—',
                    $receiving->supplier?->company_name ?? '—',
                    $receiving->ics_ptr_ris ?? '—',
                    $receiving->document_date?->format('Y-m-d') ?? '—',
                    $receiving->received_by ?? '—',
                ];

                if ($receiving->items->isEmpty()) {
                    fputcsv($handle, array_merge($baseColumns, ['—', '—', '—', '—', '—', '—', '—', '—', '—', '—', '—']));
                    continue;
                }

                foreach ($receiving->items as $item) {
                    fputcsv($handle, array_merge($baseColumns, [
                        $item->item_code ?? '—',
                        $item->item_description ?? $item->item?->name ?? '—',
                        $item->lot_number ?? '—',
                        $item->expiry_date?->format('Y-m-d') ?? '—',
                        $item->quantity_received ?? '—',
                        $item->uom ?? $item->item?->unit ?? '—',
                        isset($item->unit_cost) ? number_format((float) $item->unit_cost, 2, '.', '') : '—',
                        $receiving->date_received?->format('Y-m-d') ?? '—',
                        $receiving->location ?? '—',
                        $receiving->stock_keeping_unit ?? '—',
                        $receiving->program_coordinator ?? '—',
                    ]));
                }
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $fileName, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function printList(Request $request)
    {
        $query = $this->applyReceivingFilters(
            Receiving::with(['supplier', 'items.item'])->latest('date_received'),
            $request
        );

        $this->scopeToViewablePrograms($query, 'stock_keeping_unit');

        $receivings = $query->get();

        return view('receivings.list-print', compact('receivings'));
    }

    public function view(Receiving $receiving)
    {
        $receiving->load('items.item');

        $this->authorizeProgramRecord($receiving, 'stock_keeping_unit');

        $programUser = $this->isProgramScopedViewer();

        return view('receivings.view', compact('receiving', 'programUser'));
    }

    public function print(Receiving $receiving)
    {
        $receiving->load('items.item');

        $this->authorizeProgramRecord($receiving, 'stock_keeping_unit');

        return view('receivings.print', compact('receiving'));
    }

    public function edit(Receiving $receiving)
    {
        $receiving->load('items.item');
        $suppliers    = Supplier::orderBy('company_name')->get();
        $items        = Item::orderBy('name')->get();
        $uoms         = Item::whereNotNull('unit')->where('unit', '!=', '')->orderBy('unit')->distinct()->pluck('unit')->all();
        $programs     = Program::orderBy('name')->get();
        $coordinators = Coordinator::with('programs')->orderBy('full_name')->get();

        $yy = now()->format('y');
        $mm = now()->format('m');

        $programSequences = [];
        foreach ($programs as $program) {
            if ($program->description) {
                $prefix = $program->description;
                $pattern = "{$prefix}-{$yy}-{$mm}%";
                $programSequences[$prefix] = (int) $this->nextYearSequence(ReceivingItem::class, 'item_code', $pattern);
            }
        }

        return view('receivings.edit', compact('receiving', 'suppliers', 'items', 'programs', 'coordinators', 'programSequences', 'uoms'));
    }

    public function update(Request $request, Receiving $receiving)
    {
        $request->validate([
            'supplier_id'        => 'required|exists:suppliers,id',
            'po_number'          => 'nullable|string|max:255',
            'ics_ptr_ris'        => 'nullable|string|max:255',
            'document_date'      => 'nullable|date',
            'date_received'      => 'required|date',
            'received_by'        => 'nullable|string|max:255',
            'stock_keeping_unit' => 'nullable|string|max:255',
            'program_coordinator'=> 'nullable|string|max:255',
            'items'              => 'required|array|min:1',
            'items.*.item_code'  => 'nullable|string|max:255',
            'items.*.item_description'  => 'required|string|max:255',
            'items.*.category' => 'nullable|in:DM,MDL,Other supplies',
            'items.*.uom'        => 'nullable|string|max:255',
            'items.*.quantity_received' => 'required|integer|min:1',
            'items.*.lot_number' => 'nullable|string|max:255',
            'items.*.expiry_date'=> 'nullable|date',
            'items.*.no_expiry'  => 'nullable|boolean',
            'items.*.unit_cost'  => 'nullable|numeric|min:0',
            'items.*.location'   => 'nullable|string|max:255',
            'items.*.reorder_level' => 'nullable|integer|min:0',
        ]);

        $syncedTotal = 0;

        DB::transaction(function () use ($request, $receiving, &$syncedTotal) {
            $receiving->update([
                'po_number'           => $request->input('po_number'),
                'source_document_number' => $request->input('po_number'),
                'ics_ptr_ris'         => $request->input('ics_ptr_ris'),
                'document_date'       => $request->input('document_date'),
                'supplier_id'         => $request->input('supplier_id'),
                'date_received'       => $request->input('date_received'),
                'received_by'         => $request->input('received_by'),
                'location'            => $request->input('location'),
                'stock_keeping_unit'  => $request->input('stock_keeping_unit'),
                'program_coordinator' => $request->input('program_coordinator'),
                'notes'               => $request->input('notes'),
            ]);

            $existingItems  = $receiving->items->keyBy('id');  // keyed by int
            $keptExistingIds = [];

            foreach ($request->input('items') as $itemData) {
                $receivingItemId = isset($itemData['receiving_item_id']) && $itemData['receiving_item_id'] !== ''
                    ? (int) $itemData['receiving_item_id']
                    : null;

                // Resolve or create the Item record
                $item = null;
                if (!empty($itemData['item_id'])) {
                    $item = Item::find((int) $itemData['item_id']);
                }
                if (!$item) {
                    $item = Item::whereMatchingName($itemData['item_description'])->first();
                }
                if (!$item) {
                    $item = Item::create([
                        'name'                => $itemData['item_description'],
                        'category'            => $itemData['category'] ?? null,
                        'unit'                => $itemData['uom'] ?? null,
                        'description'         => $itemData['item_description'],
                        'location'            => $itemData['location'] ?? null,
                        'stock_keeping_unit'  => $request->input('stock_keeping_unit'),
                        'program_coordinator' => $request->input('program_coordinator'),
                        'unit_cost'           => $itemData['unit_cost'] ?? null,
                        'reorder_level'       => $itemData['reorder_level'] ?? 0,
                        'quantity_on_hand'    => 0,
                    ]);
                } else {
                    $itemDataName = trim((string) ($itemData['item_description'] ?? ''));
                    $sameItemName = Item::normalizeName($item->name) === Item::normalizeName($itemDataName);
                    $item->fill([
                        'name'                => $sameItemName
                            ? $item->name
                            : ($itemDataName ?: $item->name),
                        'category'            => $itemData['category'] ?? $item->category,
                        'unit'                => $itemData['uom'] ?? $item->unit,
                        'description'         => $sameItemName
                            ? $item->description
                            : ($itemDataName ?: $item->description),
                        'location'            => $itemData['location'] ?? $item->location,
                        'stock_keeping_unit'  => $request->input('stock_keeping_unit') ?? $item->stock_keeping_unit,
                        'program_coordinator' => $request->input('program_coordinator') ?? $item->program_coordinator,
                        'reorder_level'       => $itemData['reorder_level'] ?? $item->reorder_level,
                    ]);
                    if (!empty($itemData['unit_cost'])) {
                        $item->unit_cost = $itemData['unit_cost'];
                    }
                    $item->save();
                }

                $newQty = (int) $itemData['quantity_received'];

                if ($receivingItemId && $existingItems->has($receivingItemId)) {
                    $existingRow = $existingItems[$receivingItemId];
                    $oldQty      = (int) $existingRow->quantity_received;
                    $oldItemId   = (int) $existingRow->item_id;
                    $oldLot      = $existingRow->lot_number;
                    $newItemId   = (int) $item->id;

                     $existingRow->update([
                        'item_id'           => $newItemId,
                        'item_code'         => $itemData['item_code'] ?? null,
                        'item_description'  => $itemData['item_description'],
                        'category'          => $itemData['category'] ?? null,
                        'purchase_source'   => $itemData['purchase_source'] ?? null,
                        'uom'               => $itemData['uom'] ?? null,
                        'lot_number'        => $itemData['lot_number'] ?? null,
                        'expiry_date'       => !empty($itemData['no_expiry']) ? null : (!empty($itemData['expiry_date']) ? $itemData['expiry_date'] : null),
                        'no_expiry'         => !empty($itemData['no_expiry']),
                        'quantity_received' => $newQty,
                        'unit_cost'         => $itemData['unit_cost'] ?? null,
                        'location'          => $itemData['location'] ?? null,
                    ]);

                    if ($oldItemId !== $newItemId) {
                        if ($oldItemId) {
                            Item::where('id', $oldItemId)->decrement('quantity_on_hand', $oldQty);
                        }
                        $item->increment('quantity_on_hand', $newQty);
                    } elseif ($oldQty !== $newQty) {
                        $item->increment('quantity_on_hand', $newQty - $oldQty);
                    }

                    // Propagate description / UOM / unit cost edits onto the
                    // released item copies so liquidation reports stay consistent.
                    $syncedTotal += $this->syncReleaseItems(
                        $item->id,
                        $oldLot,
                        $itemData['item_description'],
                        $itemData['uom'] ?? null,
                        isset($itemData['unit_cost']) ? (float) $itemData['unit_cost'] : null
                    );

                    $keptExistingIds[] = $receivingItemId;
                } else {
                    // New row
                    ReceivingItem::create([
                        'receiving_id'      => $receiving->id,
                        'item_id'           => $item->id,
                        'item_code'         => $itemData['item_code'] ?? null,
                        'item_description'  => $itemData['item_description'],
                        'category'          => $itemData['category'] ?? null,
                        'purchase_source'   => $itemData['purchase_source'] ?? null,
                        'uom'               => $itemData['uom'] ?? null,
                        'lot_number'        => $itemData['lot_number'] ?? null,
                        'expiry_date'       => !empty($itemData['no_expiry']) ? null : (!empty($itemData['expiry_date']) ? $itemData['expiry_date'] : null),
                        'no_expiry'         => !empty($itemData['no_expiry']),
                        'quantity_received' => $newQty,
                        'unit_cost'         => $itemData['unit_cost'] ?? null,
                        'location'          => $itemData['location'] ?? null,
                    ]);
                    $item->increment('quantity_on_hand', $newQty);
                }
            }

            // Remove rows that were deleted in the form and reverse their stock
            foreach ($existingItems as $id => $existingRow) {
                if (!in_array($id, $keptExistingIds, false)) {
                    if ($existingRow->item_id) {
                        Item::where('id', $existingRow->item_id)
                            ->decrement('quantity_on_hand', (int) $existingRow->quantity_received);
                    }
                    $existingRow->delete();
                }
            }
        });

        if ($syncedTotal > 0) {
            try {
                AuditLog::create([
                    'user_id'      => auth()->id(),
                    'user_name'    => auth()->user()?->name ?? 'System',
                    'action'       => 'updated',
                    'module'       => 'ReleaseItem',
                    'record_id'    => $receiving->id,
                    'record_label' => 'Receiving #'.$receiving->id.' → synced '.$syncedTotal.' released item(s)',
                    'changes'      => ['source' => 'Receiving edit'],
                    'ip_address'   => request()->ip(),
                ]);
            } catch (\Throwable) {
                // Never break the main flow due to audit failure
            }

            return redirect()->route('receivings.view', $receiving)
                ->with('success', "Receiving updated and inventory adjusted. {$syncedTotal} released item copy(ies) updated to match.");
        }

        return redirect()->route('receivings.view', $receiving)->with('success', 'Receiving updated and inventory adjusted.');
    }

    public function create()
    {
        $suppliers = Supplier::orderBy('company_name')->get();
        $items = Item::orderBy('name')->get();
        $uoms = Item::whereNotNull('unit')->where('unit', '!=', '')->orderBy('unit')->distinct()->pluck('unit')->all();
        $programs = Program::orderBy('name')->get();
        $coordinators = Coordinator::with('programs')->orderBy('full_name')->get();

        $yy = now()->format('y');
        $mm = now()->format('m');

        $programSequences = [];
        foreach ($programs as $program) {
            if ($program->description) {
                $prefix = $program->description;
                $pattern = "{$prefix}-{$yy}-{$mm}%";
                $programSequences[$prefix] = (int) $this->nextYearSequence(ReceivingItem::class, 'item_code', $pattern);
            }
        }

        $receivingNumber = $this->nextReceivingNumber();

        return view('receivings.create', compact('suppliers', 'items', 'programs', 'coordinators', 'receivingNumber', 'programSequences', 'uoms'));
    }

    private function nextReceivingNumber(): string
    {
        return 'REC-' . now()->format('Y-m') . '-0001';
    }

    public function store(Request $request)
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'po_number' => 'nullable|string|max:255',
            'ics_ptr_ris' => 'nullable|string|max:255',
            'document_date' => 'nullable|date',
            'date_received' => 'required|date',
            'received_by' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'stock_keeping_unit' => 'nullable|string|max:255',
            'program_coordinator' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.item_code' => [
                'nullable', 'string', 'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    if (empty($value)) return;
                    $codes = array_filter(array_column($request->input('items', []), 'item_code'));
                    if (count($codes) !== count(array_unique($codes))) {
                        $duplicates = array_filter(array_count_values($codes), fn($c) => $c > 1);
                        if (isset($duplicates[$value])) {
                            $fail("Product code '{$value}' is entered more than once in this form.");
                        }
                    }
                },
            ],
             'items.*.item_description' => 'required|string|max:255',
             'items.*.category' => 'nullable|in:DM,MDL,Other supplies',
             'items.*.uom' => 'nullable|string|max:255',
             'items.*.quantity_received' => 'required|integer|min:1',
              'items.*.lot_number' => 'nullable|string|max:255',
              'items.*.expiry_date' => 'nullable|date',
              'items.*.no_expiry' => 'nullable|boolean',
              'items.*.unit_cost' => 'nullable|numeric|min:0',
             'items.*.location' => 'nullable|string|max:255',
             'items.*.reorder_level' => 'nullable|integer|min:0',
         ]);


        try {
            DB::transaction(function () use ($request) {
                $documentNumber = $request->input('po_number') ?? $request->input('source_document_number');

                $receiving = Receiving::create([
                'po_number' => $documentNumber,
                'source_document_number' => $documentNumber,
                'ics_ptr_ris' => $request->input('ics_ptr_ris'),
                'document_date' => $request->input('document_date'),
                'supplier_id' => $request->input('supplier_id'),
                'date_received' => $request->input('date_received'),
                'received_by' => $request->input('received_by'),
                'location' => null,
                'stock_keeping_unit' => $request->input('stock_keeping_unit'),
                'program_coordinator' => $request->input('program_coordinator'),
                'notes' => $request->input('notes'),
                ]);

                foreach ($request->input('items') as $itemData) {
                // Product codes belong to receiving rows, so resolve the shared
                // inventory item by id or description instead.
                $item = null;
                if (!empty($itemData['item_id'])) {
                    $item = Item::find((int) $itemData['item_id']);
                }
                if (!$item) {
                    $item = Item::whereMatchingName($itemData['item_description'])->first();
                }

                if (!$item) {
                    $item = Item::create([
                        'name' => $itemData['item_description'],
                        'category' => $itemData['category'] ?? null,
                        'unit' => $itemData['uom'] ?? null,
                        'description' => $itemData['item_description'],
                        'location' => $itemData['location'] ?? null,
                        'stock_keeping_unit' => $request->input('stock_keeping_unit'),
                        'program_coordinator' => $request->input('program_coordinator'),
                        'unit_cost' => $itemData['unit_cost'] ?? null,
                        'reorder_level' => $itemData['reorder_level'] ?? 0,
                        'quantity_on_hand' => 0,
                    ]);
                } else {
                    $itemDataName = trim((string) ($itemData['item_description'] ?? ''));
                    $sameItemName = Item::normalizeName($item->name) === Item::normalizeName($itemDataName);
                    $item->fill([
                        'name'                => $sameItemName
                            ? $item->name
                            : ($itemDataName ?: $item->name),
                        'category'            => $itemData['category'] ?? $item->category,
                        'unit'                => $itemData['uom'] ?? $item->unit,
                        'description'         => $sameItemName
                            ? $item->description
                            : ($itemDataName ?: $item->description),
                        'location'            => $itemData['location'] ?? $item->location,
                        'stock_keeping_unit'  => $request->input('stock_keeping_unit') ?? $item->stock_keeping_unit,
                        'program_coordinator' => $request->input('program_coordinator') ?? $item->program_coordinator,
                        'reorder_level'       => $itemData['reorder_level'] ?? $item->reorder_level,
                    ]);

                    if (!empty($itemData['unit_cost'])) {
                        $item->unit_cost = $itemData['unit_cost'];
                    }

                    $item->save();
                }

                ReceivingItem::create([
                    'receiving_id'     => $receiving->id,
                    'item_id'          => $item->id,
                    'item_code'        => $itemData['item_code'] ?? null,
                    'category'         => $itemData['category'] ?? null,
                    'item_description' => $itemData['item_description'],
                    'quantity_received'=> $itemData['quantity_received'],
                    'uom'              => $itemData['uom'] ?? null,
                    'lot_number'       => $itemData['lot_number'] ?? null,
                    'expiry_date'      => !empty($itemData['no_expiry']) ? null : ($itemData['expiry_date'] ?? null),
                    'no_expiry'        => !empty($itemData['no_expiry']),
                    'unit_cost'        => $itemData['unit_cost'] ?? null,
                    'location'         => $itemData['location'] ?? null,
                ]);

                $item->increment('quantity_on_hand', $itemData['quantity_received']);
                }
            });
        } catch (\Throwable $exception) {
            Log::error('Receiving save failed.', [
                'user_id' => auth()->id(),
                'exception' => $exception,
            ]);

            return back()
                ->withInput()
                ->with('error', 'Receiving could not be saved: ' . $exception->getMessage());
        }

        return redirect()->route('receivings.index')->with('success', 'Receiving recorded and inventory updated.');
    }

    private function applyReceivingFilters($query, Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('ics_ptr_ris', 'like', '%' . $search . '%')
                    ->orWhere('po_number', 'like', '%' . $search . '%')
                    ->orWhere('received_by', 'like', '%' . $search . '%')
                    ->orWhere('source_document_number', 'like', '%' . $search . '%');
            });
        }

        $supplier = trim((string) $request->input('supplier', ''));
        if ($supplier !== '') {
            $query->whereHas('supplier', function ($q) use ($supplier) {
                $q->where('company_name', 'like', '%' . $supplier . '%');
            });
        }

        $poNumber = trim((string) $request->input('po_number', ''));
        if ($poNumber !== '') {
            $query->where('po_number', 'like', '%' . $poNumber . '%');
        }

        $receivedBy = trim((string) $request->input('received_by', ''));
        if ($receivedBy !== '') {
            $query->where('received_by', 'like', '%' . $receivedBy . '%');
        }

        $program = trim((string) $request->input('program', ''));
        if ($program !== '') {
            $query->where('stock_keeping_unit', 'like', '%' . $program . '%');
        }

        $startDate = $request->input('start_date');
        if ($startDate) {
            $query->whereDate('date_received', '>=', $startDate);
        }

        $endDate = $request->input('end_date');
        if ($endDate) {
            $query->whereDate('date_received', '<=', $endDate);
        }

        return $query;
    }

    /**
     * Propagate receiving-item edits (description, UOM, unit cost) onto the
     * matching released-item copies so the liquidation report reflects them.
     *
     * Matching rule: same item AND the same lot number the release was made
     * from (null lot matches null lot). Quantity released is never touched —
     * it is a historical fact of what physically left the warehouse.
     */
    private function syncReleaseItems(int $itemId, ?string $oldLotNumber, string $description, ?string $uom, ?float $unitCost): int
    {
        $releaseItems = ReleaseItem::where('item_id', $itemId)
            ->when(
                $oldLotNumber === null,
                fn ($q) => $q->whereNull('lot_number'),
                fn ($q) => $q->where('lot_number', $oldLotNumber)
            )
            ->get();

        $synced = 0;

        foreach ($releaseItems as $releaseItem) {
            $dirty = [];

            if (trim((string) $releaseItem->item_description) !== trim((string) $description)) {
                $dirty['item_description'] = $description;
            }

            if ((string) ($releaseItem->uom ?? '') !== (string) ($uom ?? '')) {
                $dirty['uom'] = $uom;
            }

            $currentCost = $releaseItem->unit_cost === null ? null : (float) $releaseItem->unit_cost;

            $costChanged = ($currentCost === null) !== ($unitCost === null)
                || ($unitCost !== null && abs($currentCost - $unitCost) > 0.000001);

            if ($costChanged) {
                $dirty['unit_cost'] = $unitCost;
            }

            if (!empty($dirty)) {
                $releaseItem->update($dirty);
                $synced++;
            }
        }

        return $synced;
    }

    // ------------------------------------------------------------------
    // Excel Import: Template Download
    // ------------------------------------------------------------------

    public function importTemplate()
    {
        $headers = [
            'Purchase Order / Source Document No.',
            'Supplier / Dealer',
            'ICS / PTR / RIS',
            'Date (PTR/RIS/ICS)',
            'Date Received',
            'Received By',
            'Stock Keeping Unit (Program)',
            'Program Coordinator',
            'Product Code',
            'Item Description',
            'Category',
            'UOM',
            'Lot / Batch / Model No.',
            'Expiry Date / Useful Life',
            'Quantity Received',
            'Unit Cost',
            'Location',
            'Reorder Level',
        ];

        $exampleRows = [
            [
                'PO-2026-0001',
                'MEDIPHARM SUPPLIES CORP',
                'RIS-2026-101',
                '2026-10-01',
                date('Y-m-d'),
                auth()->user()?->name ?? 'Receiving Officer',
                'Maternal & Child Health',
                'Dr. Maria Santos',
                'DM-26-10-0001',
                'Paracetamol 500mg Tablet',
                'DM',
                'bottle',
                'LOT2024A',
                '2027-12-31',
                100,
                12.50,
                'Shelf A-1',
                20,
            ],
            [
                'PO-2026-0001',
                'MEDIPHARM SUPPLIES CORP',
                'RIS-2026-101',
                '2026-10-01',
                date('Y-m-d'),
                auth()->user()?->name ?? 'Receiving Officer',
                'Maternal & Child Health',
                'Dr. Maria Santos',
                '',
                'Surgical Gloves Size 7.5 (Box of 100)',
                'DM',
                'box',
                'BATCH-8821',
                '2028-05-30',
                50,
                85.00,
                'Shelf B-2',
                10,
            ],
            [
                'PO-2026-0002',
                'GLOBAL HEALTH DIAGNOSTICS',
                'PTR-2026-045',
                '2026-10-05',
                date('Y-m-d'),
                auth()->user()?->name ?? 'Receiving Officer',
                'TB DOTS Program',
                'Juan Dela Cruz',
                '',
                'Blood Glucose Test Strips (50s)',
                'MDL',
                'box',
                'BG-2026-99',
                '2027-06-30',
                20,
                450.00,
                'Storage C',
                5,
            ],
        ];

        $filename = 'receiving-items-template.csv';

        $callback = function () use ($headers, $exampleRows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);
            foreach ($exampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    // ------------------------------------------------------------------
    // Excel Import: Preview Parse (AJAX / JSON)
    // ------------------------------------------------------------------

    private function resolveProgramName(string $value, Collection $programs): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        $normalized = mb_strtolower($value);
        $program = $programs->first(
            fn (Program $program) => mb_strtolower(trim($program->name)) === $normalized
        ) ?? $programs->first(
            fn (Program $program) => mb_strtolower(trim((string) $program->description)) === $normalized
        );

        return $program?->name ?? $value;
    }

    public function importPreview(Request $request)
    {
        $request->validate([
            'import_file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ]);

        try {
            $import = new ReceivingImport();
            Excel::import($import, $request->file('import_file'));

            $rows   = $import->getRows();
            $errors = $import->getRowErrors();

            if (empty($rows)) {
                return response()->json([
                    'success'   => false,
                    'message'   => 'The file appears to be empty or contains no readable data rows.',
                    'rows'      => [],
                    'rowErrors' => [],
                    'groups'    => [],
                ], 422);
            }

            // Map rowErrors by 0-based row index (spreadsheet row - 2)
            $errorsByIndex = [];
            foreach ($errors as $re) {
                $idx = $re['row'] - 2;
                if ($idx >= 0) {
                    $errorsByIndex[$idx] = $re['errors'];
                }
            }

            $allSuppliers = Supplier::orderBy('company_name')->get();
            $allPrograms = Program::all();
            $allowedPrograms = $this->isProgramScopedViewer() ? $this->viewableProgramNames() : null;

            // Group rows by PO / Source Doc No, ICS / PTR / RIS, and Stock Keeping Unit (Program)
            $groups = [];
            $lastGroupKey = null;
            $lastHeaderData = [
                'po_number'           => '',
                'supplier_dealer'     => '',
                'ics_ptr_ris'         => '',
                'document_date'       => '',
                'date_received'       => '',
                'received_by'         => '',
                'stock_keeping_unit'  => '',
                'program_coordinator' => '',
                'location'            => '',
                'notes'               => '',
            ];

            foreach ($rows as $index => $row) {
                $hasPo      = filled($row['po_number'] ?? null);
                $hasIcs     = filled($row['ics_ptr_ris'] ?? null);
                $hasProgram = filled($row['stock_keeping_unit'] ?? null);

                // Forward-fill if completely empty headers and we already have a group
                if (!$hasPo && !$hasIcs && !$hasProgram && $lastGroupKey !== null) {
                    $row['po_number']           = $lastHeaderData['po_number'];
                    $row['supplier_dealer']     = !empty($row['supplier_dealer']) ? $row['supplier_dealer'] : $lastHeaderData['supplier_dealer'];
                    $row['ics_ptr_ris']         = $lastHeaderData['ics_ptr_ris'];
                    $row['document_date']       = !empty($row['document_date']) ? $row['document_date'] : $lastHeaderData['document_date'];
                    $row['date_received']       = !empty($row['date_received']) ? $row['date_received'] : $lastHeaderData['date_received'];
                    $row['received_by']         = !empty($row['received_by']) ? $row['received_by'] : $lastHeaderData['received_by'];
                    $row['stock_keeping_unit']  = $lastHeaderData['stock_keeping_unit'];
                    $row['program_coordinator'] = !empty($row['program_coordinator']) ? $row['program_coordinator'] : $lastHeaderData['program_coordinator'];
                    $row['location']            = !empty($row['location']) ? $row['location'] : $lastHeaderData['location'];
                    $row['notes']               = !empty($row['notes']) ? $row['notes'] : $lastHeaderData['notes'];
                }

                $po  = trim((string) ($row['po_number'] ?? ''));
                $ics = trim((string) ($row['ics_ptr_ris'] ?? ''));
                $sku = $this->resolveProgramName(
                    (string) ($row['stock_keeping_unit'] ?? ''),
                    $allPrograms
                );
                $row['stock_keeping_unit'] = $sku;

                $groupKey = mb_strtoupper($po) . '|||' . mb_strtoupper($ics) . '|||' . mb_strtoupper($sku);

                if (!isset($groups[$groupKey])) {
                    $supplierName = trim((string) ($row['supplier_dealer'] ?? ''));
                    $matchedSupplier = null;
                    if ($supplierName !== '') {
                        $lower = mb_strtolower($supplierName);
                        $matchedSupplier = $allSuppliers->first(function ($s) use ($lower) {
                            $comp = mb_strtolower($s->company_name);
                            return $comp === $lower || (strlen($lower) > 3 && (str_contains($comp, $lower) || str_contains($lower, $comp)));
                        });
                    }

                    $groupErrors = [];
                    if ($allowedPrograms !== null && $sku !== '' && !in_array($sku, $allowedPrograms, true)) {
                        $groupErrors[] = "Program '{$sku}' is not accessible by your account.";
                    }

                    $groups[$groupKey] = [
                        'group_index'         => count($groups),
                        'group_key'           => $groupKey,
                        'po_number'           => $po,
                        'ics_ptr_ris'         => $ics,
                        'stock_keeping_unit'  => $sku,
                        'supplier_dealer'     => $supplierName,
                        'supplier_id'         => $matchedSupplier?->id,
                        'matched_supplier'    => $matchedSupplier?->company_name,
                        'document_date'       => $row['document_date'] ?? '',
                        'date_received'       => !empty($row['date_received']) ? $row['date_received'] : now()->toDateString(),
                        'received_by'         => $row['received_by'] ?? '',
                        'program_coordinator' => $row['program_coordinator'] ?? '',
                        'location'            => $row['location'] ?? '',
                        'notes'               => $row['notes'] ?? '',
                        'items'               => [],
                        'errors'              => $groupErrors,
                        'error_count'         => count($groupErrors),
                    ];
                } else {
                    if (empty($groups[$groupKey]['supplier_dealer']) && !empty($row['supplier_dealer'])) {
                        $groups[$groupKey]['supplier_dealer'] = trim($row['supplier_dealer']);
                        $lower = mb_strtolower(trim($row['supplier_dealer']));
                        $matchedSupplier = $allSuppliers->first(function ($s) use ($lower) {
                            $comp = mb_strtolower($s->company_name);
                            return $comp === $lower || (strlen($lower) > 3 && (str_contains($comp, $lower) || str_contains($lower, $comp)));
                        });
                        $groups[$groupKey]['supplier_id'] = $matchedSupplier?->id;
                        $groups[$groupKey]['matched_supplier'] = $matchedSupplier?->company_name;
                    }
                    if (empty($groups[$groupKey]['document_date']) && !empty($row['document_date'])) {
                        $groups[$groupKey]['document_date'] = $row['document_date'];
                    }
                    if (empty($groups[$groupKey]['received_by']) && !empty($row['received_by'])) {
                        $groups[$groupKey]['received_by'] = $row['received_by'];
                    }
                    if (empty($groups[$groupKey]['program_coordinator']) && !empty($row['program_coordinator'])) {
                        $groups[$groupKey]['program_coordinator'] = $row['program_coordinator'];
                    }
                    if (empty($groups[$groupKey]['location']) && !empty($row['location'])) {
                        $groups[$groupKey]['location'] = $row['location'];
                    }
                    if (empty($groups[$groupKey]['notes']) && !empty($row['notes'])) {
                        $groups[$groupKey]['notes'] = $row['notes'];
                    }
                }

                $row['original_row'] = $index + 2;
                $rowErrors = $errorsByIndex[$index] ?? [];
                $row['errors'] = $rowErrors;

                if (!empty($rowErrors)) {
                    $groups[$groupKey]['errors'] = array_merge($groups[$groupKey]['errors'], $rowErrors);
                    $groups[$groupKey]['error_count'] += count($rowErrors);
                }

                $groups[$groupKey]['items'][] = $row;

                $lastGroupKey = $groupKey;
                $lastHeaderData = [
                    'po_number'           => $row['po_number'] ?? '',
                    'supplier_dealer'     => $row['supplier_dealer'] ?? '',
                    'ics_ptr_ris'         => $row['ics_ptr_ris'] ?? '',
                    'document_date'       => $row['document_date'] ?? '',
                    'date_received'       => $row['date_received'] ?? '',
                    'received_by'         => $row['received_by'] ?? '',
                    'stock_keeping_unit'  => $row['stock_keeping_unit'] ?? '',
                    'program_coordinator' => $row['program_coordinator'] ?? '',
                    'location'            => $row['location'] ?? '',
                    'notes'               => $row['notes'] ?? '',
                ];
            }

            // Extract primary receiving header information from rows
            $headerData = [
                'po_number'           => '',
                'supplier_dealer'     => '',
                'ics_ptr_ris'         => '',
                'document_date'       => '',
                'date_received'       => '',
                'received_by'         => '',
                'stock_keeping_unit'  => '',
                'program_coordinator' => '',
            ];

            foreach ($rows as $r) {
                foreach ($headerData as $k => $v) {
                    if (empty($headerData[$k]) && !empty($r[$k])) {
                        $headerData[$k] = $r[$k];
                    }
                }
            }

            $groupsList = array_values($groups);

            return response()->json([
                'success'        => true,
                'is_multi_group' => count($groupsList) > 1,
                'total_groups'   => count($groupsList),
                'total_items'    => count($rows),
                'total_errors'   => count($errors),
                'groups'         => $groupsList,
                'headerData'     => $headerData,
                'rows'           => $rows,
                'rowErrors'      => $errors,
                'count'          => count($rows),
                'errorCount'     => count($errors),
            ]);
        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();
            $messages = [];
            foreach ($failures as $failure) {
                foreach ($failure->errors() as $err) {
                    $messages[] = 'Row ' . $failure->row() . ': ' . $err;
                }
            }
            return response()->json([
                'success'   => false,
                'message'   => 'Validation errors in the file.',
                'details'   => $messages,
                'rows'      => [],
                'rowErrors' => [],
                'groups'    => [],
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Receiving Excel import failed', ['exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Could not read the file: ' . $e->getMessage(),
                'rows'    => [],
                'rowErrors' => [],
                'groups'  => [],
            ], 422);
        }
    }

    // ------------------------------------------------------------------
    // Excel Import: Bulk Store Multiple Receivings
    // ------------------------------------------------------------------

    public function importStore(Request $request)
    {
        $groups = $request->input('groups', []);

        if (empty($groups) || !is_array($groups)) {
            return response()->json([
                'success' => false,
                'message' => 'No receiving data provided for import.',
            ], 422);
        }

        $allPrograms = Program::all();
        foreach ($groups as &$group) {
            $group['stock_keeping_unit'] = $this->resolveProgramName(
                (string) ($group['stock_keeping_unit'] ?? ''),
                $allPrograms
            );
        }
        unset($group);

        if ($this->isProgramScopedViewer()) {
            $allowed = $this->viewableProgramNames();
            foreach ($groups as $grp) {
                $sku = trim((string) ($grp['stock_keeping_unit'] ?? ''));
                if ($sku !== '' && !in_array($sku, $allowed, true)) {
                    return response()->json([
                        'success' => false,
                        'message' => "Permission denied: you cannot import records for program '{$sku}'.",
                    ], 403);
                }
            }
        }

        $allSuppliers = Supplier::all();
        $allProgramsByName = $allPrograms->keyBy('name');

        $yy = now()->format('y');
        $mm = now()->format('m');

        $createdReceivingIds = [];
        $totalItemsCreated = 0;

        try {
            DB::transaction(function () use (
                $groups,
                $allSuppliers,
                $allProgramsByName,
                $yy,
                $mm,
                &$createdReceivingIds,
                &$totalItemsCreated
            ) {
                $runningSequences = [];

                foreach ($groups as $group) {
                    $itemsData = $group['items'] ?? [];
                    if (empty($itemsData)) {
                        continue;
                    }

                    // 1. Resolve Supplier
                    $supplierId = !empty($group['supplier_id']) ? (int) $group['supplier_id'] : null;
                    if (!$supplierId || !$allSuppliers->contains('id', $supplierId)) {
                        $supplierName = trim((string) ($group['supplier_dealer'] ?? ''));
                        if ($supplierName !== '') {
                            $lower = mb_strtolower($supplierName);
                            $matched = $allSuppliers->first(function ($s) use ($lower) {
                                return mb_strtolower($s->company_name) === $lower;
                            });

                            if ($matched) {
                                $supplierId = $matched->id;
                            } else {
                                $type = stripos($supplierName, 'DOH') !== false ? 'DOH' : 'GSO';
                                $newSup = Supplier::create([
                                    'company_name'  => $supplierName,
                                    'supplier_type' => $type,
                                ]);
                                $allSuppliers->push($newSup);
                                $supplierId = $newSup->id;
                            }
                        } else {
                            $first = $allSuppliers->first();
                            if ($first) {
                                $supplierId = $first->id;
                            } else {
                                $newSup = Supplier::create([
                                    'company_name'  => 'General Supplier',
                                    'supplier_type' => 'GSO',
                                ]);
                                $allSuppliers->push($newSup);
                                $supplierId = $newSup->id;
                            }
                        }
                    }

                    // 2. Dates & Group Info
                    $naValues  = ['na', 'n/a', 'n.a.', 'n.a', 'none', '-', '--', 'nil', 'null'];
                    $rawDocDate  = trim((string) ($group['document_date'] ?? ''));
                    $rawDateRec  = trim((string) ($group['date_received'] ?? ''));
                    $docDate      = (!empty($rawDocDate) && !in_array(strtolower($rawDocDate), $naValues))
                        ? date('Y-m-d', strtotime($rawDocDate)) : null;
                    $dateReceived = (!empty($rawDateRec) && !in_array(strtolower($rawDateRec), $naValues))
                        ? date('Y-m-d', strtotime($rawDateRec)) : now()->toDateString();
                    $poNumber     = trim((string) ($group['po_number'] ?? '')) ?: null;
                    $icsPtrRis    = trim((string) ($group['ics_ptr_ris'] ?? '')) ?: null;
                    $receivedBy   = trim((string) ($group['received_by'] ?? '')) ?: (auth()->user()?->name ?? 'System Import');
                    $sku          = trim((string) ($group['stock_keeping_unit'] ?? '')) ?: null;
                    $coord        = trim((string) ($group['program_coordinator'] ?? '')) ?: null;
                    $loc          = trim((string) ($group['location'] ?? '')) ?: null;
                    $notes        = trim((string) ($group['notes'] ?? '')) ?: ('Bulk imported from Excel on ' . now()->format('Y-m-d H:i'));

                    // 3. Create Receiving
                    $receiving = Receiving::create([
                        'po_number'              => $poNumber,
                        'source_document_number' => $poNumber,
                        'ics_ptr_ris'            => $icsPtrRis,
                        'document_date'          => $docDate,
                        'supplier_id'            => $supplierId,
                        'date_received'          => $dateReceived,
                        'received_by'            => $receivedBy,
                        'stock_keeping_unit'     => $sku,
                        'program_coordinator'    => $coord,
                        'location'               => $loc,
                        'notes'                  => $notes,
                    ]);

                    $createdReceivingIds[] = $receiving->id;

                    // Determine program prefix for auto-generating product codes
                    $progPrefix = 'DM';
                    if ($sku && isset($allProgramsByName[$sku]) && !empty($allProgramsByName[$sku]->description)) {
                        $progPrefix = strtoupper(trim($allProgramsByName[$sku]->description));
                    }

                    // 4. Create Receiving Items & Inventory Items
                    foreach ($itemsData as $itemData) {
                        $desc = trim((string) ($itemData['item_description'] ?? ''));
                        if ($desc === '') {
                            continue;
                        }

                        $qty = (int) ($itemData['quantity_received'] ?? 0);
                        if ($qty <= 0) {
                            $qty = 1;
                        }

                        // Product Code
                        $itemCode = trim((string) ($itemData['item_code'] ?? ''));
                        if ($itemCode === '') {
                            if (!isset($runningSequences[$progPrefix])) {
                                $pattern = "{$progPrefix}-{$yy}-{$mm}%";
                                $runningSequences[$progPrefix] = (int) $this->nextYearSequence(ReceivingItem::class, 'item_code', $pattern);
                            }
                            $seq = $runningSequences[$progPrefix]++;
                            $itemCode = "{$progPrefix}-{$yy}-{$mm}-" . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                        }

                        // Find or create catalog Item
                        $catItem = Item::whereMatchingName($desc)->first();
                        $uom = trim((string) ($itemData['uom'] ?? '')) ?: null;
                        $cost = isset($itemData['unit_cost']) && is_numeric($itemData['unit_cost']) ? (float) $itemData['unit_cost'] : null;
                        $itemLoc = trim((string) ($itemData['location'] ?? '')) ?: $loc;
                        $cat = trim((string) ($itemData['category'] ?? 'DM')) ?: 'DM';
                        $reorder = isset($itemData['reorder_level']) && is_numeric($itemData['reorder_level']) ? (int) $itemData['reorder_level'] : 0;

                        if (!$catItem) {
                            $catItem = Item::create([
                                'name'                => $desc,
                                'category'            => $cat,
                                'unit'                => $uom,
                                'description'         => $desc,
                                'location'            => $itemLoc,
                                'stock_keeping_unit'  => $sku,
                                'program_coordinator' => $coord,
                                'unit_cost'           => $cost,
                                'reorder_level'       => $reorder,
                                'quantity_on_hand'    => 0,
                            ]);
                        } else {
                            $catItem->fill([
                                'category'            => $cat ?: $catItem->category,
                                'unit'                => $uom ?: $catItem->unit,
                                'location'            => $itemLoc ?: $catItem->location,
                                'stock_keeping_unit'  => $sku ?: $catItem->stock_keeping_unit,
                                'program_coordinator' => $coord ?: $catItem->program_coordinator,
                            ]);
                            if ($cost !== null) {
                                $catItem->unit_cost = $cost;
                            }
                            $catItem->save();
                        }

                        // Expiry date parsing
                        $expiry = null;
                        $noExpiry = false;
                        
                        // Check if no_expiry was explicitly set in the request
                        if (!empty($itemData['no_expiry'])) {
                            $noExpiry = true;
                        } else {
                            $naValues = ['na', 'n/a', 'n.a.', 'n.a', 'none', '-', '--', 'nil', 'null'];
                            $rawExpiry = trim((string) ($itemData['expiry_date'] ?? ''));
                            if (!empty($rawExpiry) && !in_array(strtolower($rawExpiry), $naValues)) {
                                $parsedExp = date_create($rawExpiry);
                                if ($parsedExp) {
                                    $expiry = $parsedExp->format('Y-m-d');
                                }
                            } elseif (!empty($rawExpiry) && in_array(strtolower($rawExpiry), $naValues)) {
                                $noExpiry = true;
                            }
                        }

                        // Lot number
                        $lot = trim((string) ($itemData['lot_number'] ?? '')) ?: null;

                        // Create ReceivingItem
                        ReceivingItem::create([
                            'receiving_id'      => $receiving->id,
                            'item_id'           => $catItem->id,
                            'item_code'         => $itemCode,
                            'category'          => $cat,
                            'item_description'  => $desc,
                            'quantity_received' => $qty,
                            'uom'               => $uom,
                            'lot_number'        => $lot,
                            'expiry_date'       => $expiry,
                            'no_expiry'         => $noExpiry,
                            'unit_cost'         => $cost,
                            'location'          => $itemLoc,
                        ]);

                        // Increment quantity on hand
                        $catItem->increment('quantity_on_hand', $qty);
                        $totalItemsCreated++;
                    }

                    // Audit log for this receiving
                    try {
                        AuditLog::create([
                            'user_id'      => auth()->id(),
                            'user_name'    => auth()->user()?->name ?? 'System',
                            'action'       => 'created',
                            'module'       => 'Receiving',
                            'record_id'    => $receiving->id,
                            'record_label' => 'Receiving #' . $receiving->id . ' (PO: ' . ($receiving->po_number ?? 'N/A') . ', SKU: ' . ($receiving->stock_keeping_unit ?? 'N/A') . ')',
                            'changes'      => ['source' => 'Bulk Excel Import', 'items_count' => count($itemsData)],
                            'ip_address'   => request()->ip(),
                        ]);
                    } catch (\Throwable) {}
                }
            });

            $countReceivings = count($createdReceivingIds);
            $idsStr = '#' . implode(', #', $createdReceivingIds);
            $msg = "Successfully imported {$countReceivings} receiving(s) ({$idsStr}) with {$totalItemsCreated} total item(s).";

            session()->flash('success', $msg);

            return response()->json([
                'success'          => true,
                'message'          => $msg,
                'receivings_count' => $countReceivings,
                'items_count'      => $totalItemsCreated,
                'receiving_ids'    => $createdReceivingIds,
                'redirect_url'     => route('receivings.index'),
            ]);
        } catch (\Throwable $e) {
            Log::error('Bulk receiving import failed', ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Import could not be completed: ' . $e->getMessage(),
            ], 500);
        }
    }
}
