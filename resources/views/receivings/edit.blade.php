@extends('layouts.app')

@section('title', 'Edit Receiving')
@section('pageHeading', 'Edit Receiving')
@section('pageSubheading', 'Update receiving slip details. Stock will be adjusted automatically.')

@push('styles')
<style>
.item-description-input {
    width: 100%;
    min-height: 42px;
    height: 42px;
    padding: 0.65rem 0.85rem;
    line-height: 1.45;
    border: 1px solid var(--border, #cbd5e1);
    border-radius: 0.6rem;
    background: var(--surface-muted, #f8fafc);
    color: var(--text, #1e293b);
    resize: none;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    box-sizing: border-box;
    font-family: inherit;
    font-size: 0.88rem;
    transition: height 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
}
.item-description-input:focus,
.item-description-input.expanded {
    white-space: normal !important;
    overflow-y: auto !important;
    border-color: rgba(37, 99, 235, 0.45);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}
</style>
@endpush

@section('content')
    <section class="card">

        <div class="section-header">
            <a href="{{ route('receivings.view', $receiving) }}" class="btn btn-secondary">Back to Receiving</a>
        </div>

        <form action="{{ route('receivings.update', $receiving) }}" method="POST" class="stack" id="editReceivingForm">
            @csrf
            @method('PUT')

            <div class="form-grid-2">
                <div class="form-group">
                    <label>Purchase Order / Source Document No.</label>
                    <input name="po_number" value="{{ old('po_number', $receiving->po_number) }}" />
                </div>
                <div class="form-group">
                    <label>Supplier / Dealer</label>
                    <select name="supplier_id" required>
                        <option value="">Select supplier</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(old('supplier_id', $receiving->supplier_id) == $supplier->id)>{{ $supplier->company_name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label>ICS / PTR / RIS</label>
                    <input name="ics_ptr_ris" value="{{ old('ics_ptr_ris', $receiving->ics_ptr_ris) }}" />
                </div>
                <div class="form-group">
                    <label>Date (PTR/RIS/ICS)</label>
                    <input type="date" name="document_date" value="{{ old('document_date', $receiving->document_date?->toDateString()) }}" />
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label>Date Received</label>
                    <input type="date" name="date_received" value="{{ old('date_received', $receiving->date_received->toDateString()) }}" required />
                </div>
                <div class="form-group">
                    <label>Received By</label>
                    <input name="received_by" value="{{ old('received_by', $receiving->received_by) }}" />
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label>Stock Keeping Unit (Program)</label>
                    <div style="position:relative;">
                        <input name="stock_keeping_unit" id="programInput" value="{{ old('stock_keeping_unit', $receiving->stock_keeping_unit) }}" autocomplete="off" style="width:100%;" />
                        <div id="programDropdown" style="position:absolute;top:100%;left:0;width:100%;z-index:1000;display:none;"></div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Program Coordinator</label>
                    <div style="position:relative;">
                        <input name="program_coordinator" id="coordinatorInput" value="{{ old('program_coordinator', $receiving->program_coordinator) }}" autocomplete="off" style="width:100%;" />
                        <div id="coordinatorDropdown" style="position:absolute;top:100%;left:0;width:100%;z-index:1000;display:none;"></div>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label>Notes</label>
                <textarea name="notes" rows="2">{{ old('notes', $receiving->notes) }}</textarea>
            </div>

            <div>
                <h3 class="section-card-title">Received Items <span style="color: var(--danger);">*</span></h3>
                @error('items')
                    <span style="color: var(--danger); font-size: 0.82rem; margin-top: 0.25rem; display: block;">{{ $message }}</span>
                @enderror

                <div id="receiving-items" class="stack">
                    <template id="receiving-item-template">
                        <div class="section-card receiving-item-row">
                            <div class="item-row-header">
                                <div class="item-row-title">Item</div>
                                <div class="item-row-actions">
                                    <button type="button" class="btn btn-link item-toggle-button">Hide</button>
                                    <button type="button" class="btn btn-danger remove-item-button">Delete</button>
                                </div>
                            </div>
                            <div class="item-row-body">
                                <input type="hidden" class="receiving-item-id" name="items[0][receiving_item_id]" value="" />
                                <input type="hidden" class="item-id-hidden" name="items[0][item_id]" value="" />
                                <div class="form-grid-4">
                                    <div class="form-group" style="position:relative;">
                                        <label>Product Code</label>
                                        <input class="item-code-input" name="items[0][item_code]" />
                                        <span class="product-code-error" style="display:none;color:var(--danger);font-size:0.8rem;margin-top:0.2rem;"></span>
                                    </div>
                                    <div class="form-group" style="position:relative;">
                                        <label>Item Description</label>
                                        <textarea class="item-description-input" name="items[0][item_description]" required autocomplete="off" rows="1" placeholder="Enter or search description..."></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Category</label>
                                        <select class="item-category-input" name="items[0][category]">
                                            <option value="DM">DM</option>
                                            <option value="MDL">MDL</option>
                                            <option value="Other supplies">Other supplies</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>UOM</label>
                                        <input class="item-uom-input" name="items[0][uom]" list="uom-options-receiving" />
                                    </div>
                                </div>
                                <div class="form-grid-4">
                                    <div class="form-group">
                                        <label>Lot / Batch / Model No.</label>
                                        <input class="item-lot-input" name="items[0][lot_number]" />
                                    </div>
                                    <div class="form-group">
                                        <label>Expiry Date / Useful Life</label>
                                        <input type="date" class="item-expiry-input" name="items[0][expiry_date]" />
                                    </div>
                                    <div class="form-group">
                                        <label>Quantity Received</label>
                                        <input type="number" class="item-quantity-input" name="items[0][quantity_received]" min="1" required />
                                    </div>
                                    <div class="form-group">
                                        <label>Unit Cost</label>
                                        <input type="number" step="0.01" class="item-unit-cost-input" name="items[0][unit_cost]" />
                                    </div>
                                </div>
                                <div class="form-grid-4">
                                    <div class="form-group">
                                        <label>Location</label>
                                        <input class="item-location-input" name="items[0][location]" />
                                    </div>
                                    <div class="form-group">
                                        <label>Reorder Level</label>
                                        <input type="number" class="item-reorder-level-input" name="items[0][reorder_level]" value="0" min="0" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    @php $oldItems = old('items'); @endphp

                    @foreach($receiving->items as $index => $ri)
                        @php
                            $oi = $oldItems[$index] ?? null;
                        @endphp
                        <div class="section-card receiving-item-row" data-index="{{ $index }}">
                            <div class="item-row-header">
                                <div class="item-row-title">Item {{ $index + 1 }}</div>
                                <div class="item-row-actions">
                                    <button type="button" class="btn btn-link item-toggle-button">Hide</button>
                                    <button type="button" class="btn btn-danger remove-item-button" @if($index === 0) style="display:none;" @endif>Delete</button>
                                </div>
                            </div>
                            <div class="item-row-body">
                                <input type="hidden" class="receiving-item-id" name="items[{{ $index }}][receiving_item_id]" value="{{ $ri->id }}" />
                                <input type="hidden" class="item-id-hidden" name="items[{{ $index }}][item_id]" value="{{ $oi['item_id'] ?? $ri->item_id }}" />
                                <div class="form-grid-4">
                                    <div class="form-group" style="position:relative;">
                                        <label>Product Code</label>
                                         <input class="item-code-input" name="items[{{ $index }}][item_code]" value="{{ $oi['item_code'] ?? $ri->item_code }}" data-existing="true" />
                                    </div>
                                    <div class="form-group" style="position:relative;">
                                        <label>Item Description</label>
                                        <textarea class="item-description-input" name="items[{{ $index }}][item_description]" required autocomplete="off" rows="1" placeholder="Enter or search description...">{{ $oi['item_description'] ?? $ri->item_description }}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Category</label>
                                        <select class="item-category-input" name="items[{{ $index }}][category]">
                                            <option value="DM" @selected(($oi['category'] ?? $ri->category ?? 'DM') === 'DM')>DM</option>
                                            <option value="MDL" @selected(($oi['category'] ?? $ri->category ?? '') === 'MDL')>MDL</option>
                                            <option value="Other supplies" @selected(($oi['category'] ?? $ri->category ?? '') === 'Other supplies')>Other supplies</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>UOM</label>
                                        <input class="item-uom-input" name="items[{{ $index }}][uom]" value="{{ $oi['uom'] ?? $ri->uom }}" list="uom-options-receiving" />
                                    </div>
                                </div>
                                <div class="form-grid-4">
                                    <div class="form-group">
                                        <label>Lot / Batch / Model No.</label>
                                        <input class="item-lot-input" name="items[{{ $index }}][lot_number]" value="{{ $oi['lot_number'] ?? $ri->lot_number }}" />
                                    </div>
                                    <div class="form-group">
                                        <label>Expiry Date / Useful Life</label>
                                        <div style="display:flex; gap:0.5rem; align-items:flex-end;">
                                            <input type="date" class="item-expiry-input" name="items[{{ $index }}][expiry_date]" value="{{ $oi['expiry_date'] ?? $ri->expiry_date?->toDateString() }}" style="flex:1;" />
                                            <label style="display:flex; align-items:center; gap:0.35rem; cursor:pointer; font-size:0.85rem; white-space:nowrap; margin-bottom:0;">
                                                <input type="checkbox" class="item-no-expiry-checkbox" name="items[{{ $index }}][no_expiry]" value="1" @checked(!empty($oi['no_expiry']) || !empty($ri->no_expiry)) style="width:16px; height:16px; accent-color:var(--primary);" />
                                                <span>No Expiry (N/A)</span>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Quantity Received</label>
                                        <input type="number" class="item-quantity-input" name="items[{{ $index }}][quantity_received]" value="{{ $oi['quantity_received'] ?? $ri->quantity_received }}" min="1" required />
                                    </div>
                                    <div class="form-group">
                                        <label>Unit Cost</label>
                                        <input type="number" step="0.01" class="item-unit-cost-input" name="items[{{ $index }}][unit_cost]" value="{{ $oi['unit_cost'] ?? $ri->unit_cost }}" />
                                    </div>
                                </div>
                                <div class="form-grid-4">
                                    <div class="form-group">
                                        <label>Location</label>
                                        <input class="item-location-input" name="items[{{ $index }}][location]" value="{{ $oi['location'] ?? $ri->location ?? $receiving->location }}" />
                                    </div>
                                    <div class="form-group">
                                        <label>Reorder Level</label>
                                        <input type="number" class="item-reorder-level-input" name="items[{{ $index }}][reorder_level]" value="{{ $oi['reorder_level'] ?? ($ri->item?->reorder_level ?? '') }}" min="0" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="button" id="add-receiving-item-button" class="btn btn-secondary" style="margin-top:0.75rem;">Add another item</button>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="{{ route('receivings.view', $receiving) }}" class="btn btn-ghost">Cancel</a>
            </div>
        </form>
    </section>

    <datalist id="item-options-receiving" style="display:none;">
        @foreach($items as $item)
            <option value="{{ $item->name }}" data-id="{{ $item->id }}" data-category="{{ $item->category }}" data-uom="{{ $item->unit }}" data-cost="{{ $item->unit_cost }}" data-reorder-level="{{ $item->reorder_level }}"></option>
        @endforeach
    </datalist>
    <datalist id="program-options" style="display:none;">
        @foreach($programs as $program)
            <option value="{{ $program->name }}" data-description="{{ $program->description }}"></option>
        @endforeach
    </datalist>
    <datalist id="coordinator-options" style="display:none;">
        @foreach($coordinators as $coordinator)
            <option value="{{ $coordinator->full_name }}" data-programs="{{ $coordinator->assigned_programs }}"></option>
        @endforeach
    </datalist>
    <datalist id="uom-options-receiving" style="display:none;">
        @foreach($uoms as $uom)
            <option value="{{ $uom }}"></option>
        @endforeach
    </datalist>

    @push('scripts')
    <script>
    (function() {
        var currentYear = new Date().getFullYear().toString().slice(-2);
        var currentMonth = String(new Date().getMonth() + 1).padStart(2, '0');
        var currentCodePrefix = '';
        var codeSequences = {};
        var programSequences = @json($programSequences ?? []);

        var itemsData = Array.from(document.querySelectorAll('#item-options-receiving option')).map(function(opt) {
            return {
                id: opt.dataset.id,
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                code: opt.dataset.code,
                category: opt.dataset.category,
                uom: opt.dataset.uom,
                cost: opt.dataset.cost,
                reorderLevel: opt.dataset.reorderLevel,
            };
        });

        var programsData = Array.from(document.querySelectorAll('#program-options option')).map(function(opt) {
            return {
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                description: (opt.dataset.description || '').trim(),
            };
        });
        var coordinatorsData = Array.from(document.querySelectorAll('#coordinator-options option')).map(function(opt) {
            return { name: opt.value, nameLower: opt.value.toLowerCase(), assignedPrograms: opt.dataset.programs || '' };
        });

        function resolveProgramPrefix(programValue) {
            var normalized = (programValue || '').trim().toLowerCase();
            if (!normalized) {
                return '';
            }

            var matched = programsData.find(function(program) {
                return program.nameLower === normalized;
            });

            return matched ? (matched.description || '') : '';
        }

        function bindAutocompleteList(input, dataList, dropdown, onSelect) {
            function showOptions(q) {
                dropdown.innerHTML = '';
                var lower = q.toLowerCase().trim();
                var seen = {};
                var filtered = (lower ? dataList.filter(function(i) { return i.nameLower.indexOf(lower) !== -1; }) : dataList)
                    .filter(function(i) { if (seen[i.nameLower]) return false; seen[i.nameLower] = true; return true; });
                if (!filtered.length) { dropdown.style.display = 'none'; return; }
                Object.assign(dropdown.style, { background: 'var(--surface,#fff)', border: '1px solid var(--border,#ddd)', maxHeight: '200px', overflowY: 'auto', boxShadow: '0 4px 6px rgba(0,0,0,.1)', marginTop: '4px' });
                filtered.forEach(function(item) {
                    var opt = document.createElement('div');
                    opt.style.cssText = 'padding:10px 12px;cursor:pointer;border-bottom:1px solid #f0f0f0;';
                    opt.textContent = item.name;
                    opt.addEventListener('mouseover', function() { this.style.background = '#f5f5f5'; });
                    opt.addEventListener('mouseout',  function() { this.style.background = 'transparent'; });
                    opt.addEventListener('click', function() { input.value = item.name; dropdown.style.display = 'none'; if (onSelect) onSelect(item); });
                    dropdown.appendChild(opt);
                });
                dropdown.style.display = 'block';
            }
            input.addEventListener('input', function() { showOptions(this.value); });
            input.addEventListener('focus', function() { showOptions(this.value); });
            input.addEventListener('blur',  function() { setTimeout(function() { dropdown.style.display = 'none'; }, 200); });
        }

        var programInput      = document.getElementById('programInput');
        var coordinatorInput  = document.getElementById('coordinatorInput');
        var programDropdown   = document.getElementById('programDropdown');
        var coordinatorDropdown = document.getElementById('coordinatorDropdown');

        function refreshAllNewItemCodes() {
            var prefix = currentCodePrefix;
            if (!prefix) return;
            var dbSeq = programSequences[prefix] || 0;
            var maxExistingReadonly = 0;
            Array.from(document.querySelectorAll('.item-code-input')).forEach(function(input) {
                if (input.dataset.existing === 'true') {
                    var val = input.value || '';
                    var match = val.match(new RegExp('^' + prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '-\\d{2}-\\d{2}-(\\d{4})$'));
                    if (match) { var seq = parseInt(match[1], 10); if (seq > maxExistingReadonly) maxExistingReadonly = seq; }
                }
            });
            var nextSeq = Math.max(dbSeq, maxExistingReadonly + 1);
            codeSequences[prefix] = nextSeq;
            Array.from(document.querySelectorAll('.item-code-input')).forEach(function(input) {
                if (input.dataset.existing === 'true') return;
                var shouldSync = input.dataset.generated === 'true' || !(input.value || '').trim();
                if (!shouldSync) {
                    return;
                }
                input.value = prefix + '-' + currentYear + '-' + currentMonth + '-' + String(nextSeq).padStart(4, '0');
                input.dataset.generated = 'true';
                nextSeq++;
            });
            codeSequences[prefix] = nextSeq;
        }

        function bindProgramCodeSync(programInput, onChange) {
            if (!programInput) {
                return;
            }

            function syncProgramCode() {
                currentCodePrefix = resolveProgramPrefix(programInput.value);
                if (currentCodePrefix) {
                    onChange();
                }
            }

            programInput.addEventListener('input', syncProgramCode);
            programInput.addEventListener('change', syncProgramCode);
            syncProgramCode();
        }

        if (programInput && programDropdown) {
            bindAutocompleteList(programInput, programsData, programDropdown, function(item) {
                currentCodePrefix = item.description || '';
                var matched = coordinatorsData.find(function(c) { return c.assignedPrograms.toLowerCase().indexOf(item.nameLower) !== -1; });
                if (matched && coordinatorInput && !coordinatorInput.value.trim()) coordinatorInput.value = matched.name;
                refreshAllNewItemCodes();
            });
            bindProgramCodeSync(programInput, refreshAllNewItemCodes);
        }
        if (coordinatorInput && coordinatorDropdown) {
            bindAutocompleteList(coordinatorInput, coordinatorsData, coordinatorDropdown, function(item) {
                if (item.assignedPrograms && programInput && !programInput.value.trim()) {
                    var prog = item.assignedPrograms.split(', ')[0] || '';
                    programInput.value = prog;
                    currentCodePrefix = resolveProgramPrefix(prog);
                    refreshAllNewItemCodes();
                }
            });
        }

        // Init prefix from existing program value
        if (programInput && programInput.value.trim()) {
            currentCodePrefix = resolveProgramPrefix(programInput.value);
            if (currentCodePrefix) {
                refreshAllNewItemCodes();
            }
        }

        function recalcNextSeq() {
            var container = document.getElementById('receiving-items');
            var maxNewSeqs = {};
            Array.from(container.querySelectorAll('.item-code-input')).forEach(function(input) {
                var val = input.value || '';
                var matchNew = val.match(/^([A-Za-z0-9_-]+)-\d{2}-\d{2}-(\\d{4})$/);
                if (matchNew) {
                    var prefix = matchNew[1];
                    var seq = parseInt(matchNew[2], 10);
                    if (!maxNewSeqs[prefix] || seq > maxNewSeqs[prefix]) {
                        maxNewSeqs[prefix] = seq;
                    }
                }
            });

            Object.keys(maxNewSeqs).forEach(function(prefix) {
                var dbSeq = programSequences[prefix] || 0;
                codeSequences[prefix] = Math.max(dbSeq, maxNewSeqs[prefix] + 1);
            });
        }

        function renumberAllItemCodes() {
            var container = document.getElementById('receiving-items');
            var prefix = currentCodePrefix;
            if (!prefix) return;

            var inputs = Array.from(container.querySelectorAll('.item-code-input'));
            var dbSeq = programSequences[prefix] || 0;
            var maxExistingReadonly = 0;

            inputs.forEach(function(input) {
                if (input.dataset.existing === 'true') {
                    var val = input.value || '';
                    var match = val.match(new RegExp('^' + prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '-\\d{2}-\\d{2}-(\\d{4})$'));
                    if (match) {
                        var s = parseInt(match[1], 10);
                        if (s > maxExistingReadonly) maxExistingReadonly = s;
                    }
                }
            });

            var seq = Math.max(dbSeq, maxExistingReadonly + 1);

            inputs.forEach(function(input) {
                if (input.dataset.existing !== 'true' && input.dataset.generated === 'true') {
                    input.value = prefix + '-' + currentYear + '-' + currentMonth + '-' + String(seq).padStart(4, '0');
                    seq++;
                }
            });

            codeSequences[prefix] = seq;
        }

        function getNextSequence(prefix) {
            if (!codeSequences[prefix]) {
                var dbSeq = programSequences[prefix] || 0;
                var maxExisting = 0;
                Array.from(document.querySelectorAll('.item-code-input')).forEach(function(input) {
                    var val = input.value || '';
                    var match = val.match(new RegExp('^' + prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '-\\d{2}-\\d{2}-(\\d{4})$'));
                    if (match) { var seq = parseInt(match[1], 10); if (seq > maxExisting) maxExisting = seq; }
                });
                codeSequences[prefix] = Math.max(dbSeq, maxExisting > 0 ? maxExisting + 1 : 0);
            }
            return codeSequences[prefix]++;
        }

        function generateNextCode() {
            if (!currentCodePrefix) return '';
            var seq = getNextSequence(currentCodePrefix);
            return currentCodePrefix + '-' + currentYear + '-' + currentMonth + '-' + String(seq).padStart(4, '0');
        }

        function bindItemAutocomplete(row) {
            var descInput     = row.querySelector('.item-description-input');
            var codeInput     = row.querySelector('.item-code-input');
            var categoryInput = row.querySelector('.item-category-input');
            var uomInput      = row.querySelector('.item-uom-input');
            var costInput     = row.querySelector('.item-unit-cost-input');
            var reorderLevelInput = row.querySelector('.item-reorder-level-input');
            var itemIdHidden  = row.querySelector('.item-id-hidden');

            if (!descInput) return;

            var dd = document.createElement('div');
            dd.className = 'autocomplete-dropdown';
            dd.style.cssText = 'position:absolute;background:var(--surface);color:var(--text);border:1px solid rgba(128,128,128,0.35);max-height:200px;overflow-y:auto;width:100%;z-index:1000;display:none;box-shadow:0 4px 6px rgba(0,0,0,.15);top:100%;left:0;margin-top:4px;';
            descInput.parentElement.style.position = 'relative';
            descInput.parentElement.appendChild(dd);

            function syncItem(item) {
                descInput.value = item.name;
                if (categoryInput) {
                    var cat = item.category || 'DM';
                    if (cat !== 'DM' && cat !== 'MDL' && cat !== 'Other supplies') cat = 'DM';
                    categoryInput.value = cat;
                }
                if (uomInput)     uomInput.value     = item.uom || '';
                if (costInput)    costInput.value    = item.cost || '';
                if (reorderLevelInput) reorderLevelInput.value = item.reorderLevel || 0;
                if (itemIdHidden) itemIdHidden.value = item.id || '';
            }

            descInput.addEventListener('input', function() {
                if (itemIdHidden && itemIdHidden.value) {
                    itemIdHidden.value = '';
                }
            });

            function showOptions(q) {
                dd.innerHTML = '';
                var lower = q.toLowerCase().trim();
                if (!lower) { dd.style.display = 'none'; return; }
                var seen = {};
                var filtered = itemsData.filter(function(i) { return i.nameLower.indexOf(lower) !== -1; })
                    .filter(function(i) { if (seen[i.nameLower]) return false; seen[i.nameLower] = true; return true; });
                if (!filtered.length) { dd.style.display = 'none'; return; }
                filtered.forEach(function(item) {
                    var opt = document.createElement('div');
                    opt.style.cssText = 'padding:10px 12px;cursor:pointer;border-bottom:1px solid #f0f0f0;';
                    opt.textContent = item.name;
                    opt.addEventListener('mouseover', function() { this.style.background = '#f5f5f5'; });
                    opt.addEventListener('mouseout',  function() { this.style.background = 'transparent'; });
                    opt.addEventListener('click', function() { syncItem(item); dd.style.display = 'none'; });
                    dd.appendChild(opt);
                });
                dd.style.display = 'block';
            }

            descInput.addEventListener('input', function() { showOptions(this.value); });
            descInput.addEventListener('focus', function() { showOptions(this.value); });
            descInput.addEventListener('blur',  function() { setTimeout(function() { dd.style.display = 'none'; }, 200); });

            // Clear duplicate error on manual code edit
            if (codeInput) {
                codeInput.addEventListener('input', function() {
                    this.dataset.generated = 'false';
                    this.style.borderColor = '';
                    var errorSpan = this.parentElement.querySelector('.product-code-error');
                    if (errorSpan) errorSpan.style.display = 'none';
                });
            }
        }

        function bindRowActions(row) {
            var body         = row.querySelector('.item-row-body');
            var toggleButton = row.querySelector('.item-toggle-button');
            var removeButton = row.querySelector('.remove-item-button');

            toggleButton.addEventListener('click', function() {
                var hidden = body.style.display === 'none';
                body.style.display = hidden ? '' : 'none';
                toggleButton.textContent = hidden ? 'Hide' : 'Show';
            });
            removeButton.addEventListener('click', function() {
                row.remove();
                updateIndexes();
                if (currentCodePrefix) {
                    renumberAllItemCodes();
                }
            });
        }

        function bindExpiryFix(row) {
            var expiryInput = row.querySelector('.item-expiry-input');
            var noExpiryCheckbox = row.querySelector('.item-no-expiry-checkbox');
            if (!expiryInput) return;

            function toggleExpiryInput() {
                if (noExpiryCheckbox && noExpiryCheckbox.checked) {
                    expiryInput.disabled = true;
                    expiryInput.value = '';
                    expiryInput.style.opacity = '0.5';
                } else {
                    expiryInput.disabled = false;
                    expiryInput.style.opacity = '1';
                }
            }

            if (noExpiryCheckbox) {
                noExpiryCheckbox.addEventListener('change', toggleExpiryInput);
                toggleExpiryInput();
            }

            expiryInput.addEventListener('blur', function() {
                var val = this.value;
                if (!val) return;
                var parts = val.split('-');
                if (parts.length !== 3) return;
                var year = parseInt(parts[0], 10);
                var month = parseInt(parts[1], 10);
                var day = parseInt(parts[2], 10);
                if (isNaN(year) || isNaN(month) || isNaN(day)) return;

                var lastDay = new Date(year, month, 0).getDate();
                if (day > lastDay) {
                    var fixedMonth = String(month).padStart(2, '0');
                    var fixedDay = String(lastDay).padStart(2, '0');
                    this.value = year + '-' + fixedMonth + '-' + fixedDay;
                }
            });
        }

        function bindDescriptionExpand(row) {
            var desc = row.querySelector('.item-description-input');
            if (!desc) return;

            function autoExpand() {
                desc.classList.add('expanded');
                desc.style.whiteSpace = 'normal';
                desc.style.height = 'auto';
                var scrollH = desc.scrollHeight;
                var targetHeight = Math.max(42, Math.min(scrollH + 4, 200));
                desc.style.height = targetHeight + 'px';
                desc.title = desc.value || '';
            }

            function collapse() {
                desc.classList.remove('expanded');
                desc.style.whiteSpace = 'nowrap';
                desc.style.height = '42px';
                desc.title = desc.value || '';
                desc.scrollTop = 0;
            }

            desc.addEventListener('focus', autoExpand);
            desc.addEventListener('click', autoExpand);
            desc.addEventListener('input', autoExpand);
            desc.addEventListener('blur', collapse);

            desc.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                }
            });

            if (desc.value) {
                desc.title = desc.value;
            }
        }

        function updateIndexes() {
            var container = document.getElementById('receiving-items');
            Array.from(container.querySelectorAll('.receiving-item-row')).forEach(function(row, index) {
                row.dataset.index = index;
                row.querySelector('.item-row-title').textContent = 'Item ' + (index + 1);
                row.querySelectorAll('input, select, textarea').forEach(function(f) {
                    f.name = f.name.replace(/items\[\d+\]/, 'items[' + index + ']');
                });
                var deleteButton = row.querySelector('.remove-item-button');
                if (deleteButton) {
                    deleteButton.style.display = index === 0 ? 'none' : '';
                }
            });
            recalcNextSeq();
        }

        function addItemRow() {
            var template = document.getElementById('receiving-item-template');
            var clone    = template.content.cloneNode(true);
            var row      = clone.querySelector('.receiving-item-row');
            var container = document.getElementById('receiving-items');

            recalcNextSeq();

            var codeInput = row.querySelector('.item-code-input');
            if (codeInput) {
                codeInput.value = generateNextCode();
                codeInput.dataset.generated = 'true';
            }
            bindItemAutocomplete(row);
            bindRowActions(row);
            bindExpiryFix(row);
            bindDescriptionExpand(row);
            container.appendChild(row);
            updateIndexes();
        }

        // Init existing rows
        Array.from(document.querySelectorAll('#receiving-items .receiving-item-row')).forEach(function(row) {
            bindItemAutocomplete(row);
            bindRowActions(row);
            bindExpiryFix(row);
            bindDescriptionExpand(row);
        });
        updateIndexes();
        recalcNextSeq();

        // Add new row
        document.getElementById('add-receiving-item-button').addEventListener('click', addItemRow);

        // Dirty guard
        var formDirty = false;
        var isSubmitting = false;
        var form = document.getElementById('editReceivingForm');
        form.querySelectorAll('input, select, textarea').forEach(function(el) {
            el.addEventListener('input',  function() { formDirty = true; });
            el.addEventListener('change', function() { formDirty = true; });
        });
        window.addEventListener('beforeunload', function(e) {
            if (formDirty && !isSubmitting) { e.preventDefault(); e.returnValue = ''; }
        });
        document.querySelectorAll('a').forEach(function(link) {
            link.addEventListener('click', function(e) {
                if (isSubmitting) return;
                if (formDirty && !confirm('You have unsaved changes. Leaving this page will discard them. Are you sure?')) e.preventDefault();
            });
        });

        form.addEventListener('submit', function(e) {
            isSubmitting = true;

            // Duplicate product code check
            var codes = [];
            var hasDuplicate = false;

            document.querySelectorAll('.item-code-input').forEach(function(input) {
                var errorSpan = input.parentElement.querySelector('.product-code-error');
                input.style.borderColor = '';
                if (errorSpan) errorSpan.style.display = 'none';
            });

            document.querySelectorAll('.item-code-input').forEach(function(input) {
                var val = input.value.trim();
                if (val) codes.push({ val: val, input: input });
            });

            var seen = {};
            codes.forEach(function(entry) { seen[entry.val] = (seen[entry.val] || 0) + 1; });

            codes.forEach(function(entry) {
                if (seen[entry.val] > 1) {
                    hasDuplicate = true;
                    entry.input.style.borderColor = 'var(--danger)';
                    var errorSpan = entry.input.parentElement.querySelector('.product-code-error');
                    if (errorSpan) {
                        errorSpan.textContent = "Product code '" + entry.val + "' is entered more than once in this form.";
                        errorSpan.style.display = 'block';
                    }
                }
            });

            if (hasDuplicate) {
                isSubmitting = false;
                e.preventDefault();
                alert('Please fix the duplicate product code(s) before saving.');
                return;
            }

            formDirty = false;
        });

        new MutationObserver(function() {
            document.querySelectorAll('#receiving-items input, #receiving-items select, #receiving-items textarea').forEach(function(el) {
                el.removeEventListener('input',  function() { formDirty = true; });
                el.removeEventListener('change', function() { formDirty = true; });
                el.addEventListener('input',  function() { formDirty = true; });
                el.addEventListener('change', function() { formDirty = true; });
            });
        }).observe(document.getElementById('receiving-items'), { childList: true, subtree: true });
    })();
    </script>
    @endpush
@endsection
