@extends('layouts.app')

@section('title', 'New Receiving')
@section('pageHeading', 'New Receiving')
@section('pageSubheading', 'Record supply receipts and update stock automatically.')

@push('styles')
<style>
/* ===== Base Input Styles ===== */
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
.preview-table-input {
    width: 100%;
    box-sizing: border-box;
    padding: 0.4rem 0.55rem;
    font-size: 0.82rem;
    border: 1px solid var(--border, #cbd5e1);
    border-radius: 0.4rem;
    background: var(--surface, #fff);
    color: var(--text, #1e293b);
    line-height: 1.4;
    transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
}
.preview-table-input:focus {
    border-color: var(--primary, #2563eb);
    outline: none;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    background: var(--surface, #fff);
}
.preview-table-input:disabled {
    background: var(--surface-muted, #f1f5f9);
    color: var(--text-muted, #94a3b8);
    cursor: not-allowed;
}
.preview-item-desc {
    width: 100%;
    min-height: 36px;
    height: 36px;
    padding: 0.35rem 0.5rem;
    line-height: 1.35;
    border: 1px solid var(--border, #cbd5e1);
    border-radius: 0.4rem;
    background: var(--surface, #fff);
    color: var(--text, #1e293b);
    resize: none;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    box-sizing: border-box;
    font-family: inherit;
    font-size: 0.82rem;
    transition: height 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
}
.preview-item-desc:focus,
.preview-item-desc.expanded {
    white-space: normal !important;
    overflow-y: auto !important;
    border-color: rgba(37, 99, 235, 0.45);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    min-height: 52px;
}

/* ===== Import Panel Styles ===== */
#importPanelBody > div {
    background: var(--surface-raised, #f8fafc) !important;
    border-color: var(--border, #e2e8f0) !important;
}

#importDropZone {
    border-color: var(--border, #cbd5e1) !important;
    background: var(--surface, #fff) !important;
}
#importDropZone:hover,
#importDropZone.drag-over {
    border-color: var(--primary, #2563eb) !important;
    background: rgba(37, 99, 235, 0.04) !important;
}

#importDropZone svg {
    color: var(--text-muted, #94a3b8) !important;
}

/* ===== Import Preview Container ===== */
#importPreviewContainer {
    animation: fadeIn 0.2s ease;
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(-4px); }
    to { opacity: 1; transform: translateY(0); }
}

.preview-summary-bar {
    background: var(--surface, #fff) !important;
    border: 1px solid var(--border, #cbd5e1) !important;
    border-radius: 0.65rem !important;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05) !important;
}

/* ===== Receiving Group Card ===== */
.receiving-group-card {
    border: 1px solid var(--border, #cbd5e1) !important;
    border-radius: 0.75rem !important;
    background: var(--surface, #fff) !important;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04) !important;
    overflow: hidden;
    transition: box-shadow 0.2s, border-color 0.2s;
}
.receiving-group-card:hover {
    box-shadow: 0 4px 16px rgba(0,0,0,0.06) !important;
}
.receiving-group-card .group-header {
    background: var(--surface-raised, #f8fafc) !important;
    border-bottom: 1px solid var(--border, #e2e8f0) !important;
}

/* ===== Meta Grid ===== */
.meta-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 1rem;
    padding: 1rem;
    background: var(--surface, #fff);
    border-bottom: 1px solid var(--border, #e2e8f0);
}
.meta-field {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}
.meta-label {
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--text-muted, #475569);
    text-transform: uppercase;
    letter-spacing: 0.05em;
}
.meta-field .preview-table-input,
.meta-field .preview-table-input-group {
    width: 100%;
}
.preview-table-input-group {
    display: flex;
    gap: 0.4rem;
    align-items: flex-start;
}
.preview-table-input-group .preview-table-input {
    flex: 1;
}
.preview-table-input-group .btn {
    white-space: nowrap;
    flex-shrink: 0;
}

/* ===== Items Table ===== */
.items-table-wrapper {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.preview-items-table {
    width: 100%;
    min-width: 1200px;
    border-collapse: collapse;
    font-size: 0.8rem;
}
.preview-items-table thead th {
    background: var(--surface-raised, #f1f5f9) !important;
    color: var(--text-muted, #475569) !important;
    font-weight: 600;
    padding: 0.6rem 0.55rem;
    border-bottom: 2px solid var(--border, #e2e8f0);
    text-align: left;
    white-space: nowrap;
    position: sticky;
    top: 0;
    z-index: 1;
}
.preview-items-table tbody td {
    padding: 0.5rem 0.55rem;
    border-bottom: 1px solid var(--border, #f1f5f9);
    vertical-align: middle;
}
.preview-items-table tbody tr {
    transition: background 0.15s;
}
.preview-items-table tbody tr:hover {
    background: var(--surface-raised, #f8fafc) !important;
}
.preview-items-table tbody tr.has-error {
    background: rgba(220, 38, 38, 0.05) !important;
    border-left: 3px solid var(--danger, #dc2626);
}
.preview-items-table .preview-row-num {
    color: var(--text-muted, #64748b);
    font-weight: 600;
    font-size: 0.75rem;
    text-align: center;
    min-width: 35px;
}

/* ===== Input Cells ===== */
.preview-items-table .preview-table-input,
.preview-items-table .preview-item-desc,
.preview-items-table select.preview-table-input {
    font-size: 0.8rem;
    min-height: 34px;
}
.preview-items-table .preview-item-desc {
    min-height: 34px;
}
.preview-items-table .preview-item-desc.expanded {
    min-height: 56px;
}

/* ===== Expiry Cell with N/A Checkbox ===== */
.expiry-cell {
    display: flex !important;
    gap: 0.5rem !important;
    align-items: flex-end !important;
}
.expiry-cell .preview-table-input {
    flex: 1;
    min-width: 0;
}
.expiry-cell .no-expiry-label {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    cursor: pointer;
    font-size: 0.72rem;
    white-space: nowrap;
    margin-bottom: 0;
    padding: 0.15rem 0.5rem;
    border-radius: 9999px;
    background: var(--surface-muted, #f1f5f9);
    border: 1px solid var(--border, #e2e8f0);
    color: var(--text, #1e293b);
    transition: all 0.15s;
    flex-shrink: 0;
}
.expiry-cell .no-expiry-label:hover {
    background: var(--surface-raised, #e2e8f0);
}
.expiry-cell .no-expiry-label input[type="checkbox"] {
    width: 15px;
    height: 15px;
    accent-color: var(--primary, #2563eb);
    cursor: pointer;
}
.expiry-cell .no-expiry-label input[type="checkbox"]:checked + span {
    color: var(--primary, #2563eb);
    font-weight: 600;
}

/* ===== Action Buttons ===== */
.remove-preview-row-btn {
    padding: 0.3rem 0.55rem !important;
    font-size: 0.75rem !important;
    background: rgba(220, 38, 38, 0.1) !important;
    color: var(--danger, #dc2626) !important;
    border: 1px solid rgba(220, 38, 38, 0.25) !important;
    border-radius: 0.4rem !important;
    cursor: pointer;
    transition: all 0.15s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.remove-preview-row-btn:hover {
    background: var(--danger, #dc2626) !important;
    color: #fff !important;
    border-color: var(--danger, #dc2626) !important;
}

/* ===== Card Footer ===== */
.card-footer {
    background: var(--surface, #fff) !important;
    border-top: 1px solid var(--border, #f1f5f9) !important;
    padding: 0.75rem 1rem !important;
}

/* ===== Error Summary ===== */
#importRowErrorSummary {
    background: rgba(234, 179, 8, 0.08) !important;
    border-color: rgba(234, 179, 8, 0.35) !important;
    border-radius: 0.65rem !important;
}
#importRowErrorSummary li {
    padding: 0.2rem 0;
}

/* ===== Responsive ===== */
@media (max-width: 1024px) {
    .meta-grid {
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 0.75rem;
    }
    .preview-items-table {
        min-width: 1000px;
    }
}

@media (max-width: 768px) {
    .meta-grid {
        grid-template-columns: 1fr;
    }
    .preview-items-table {
        min-width: 900px;
        font-size: 0.75rem;
    }
    .preview-items-table th,
    .preview-items-table td {
        padding: 0.4rem 0.4rem;
    }
    .preview-table-input,
    .preview-item-desc {
        padding: 0.3rem 0.45rem;
        font-size: 0.78rem;
    }
    .expiry-cell .no-expiry-label {
        font-size: 0.68rem;
        padding: 0.1rem 0.4rem;
    }
    .receiving-group-card .group-header {
        flex-direction: column;
        align-items: flex-start !important;
    }
}

@media (max-width: 480px) {
    .preview-items-table {
        min-width: 800px;
    }
    .preview-summary-bar {
        flex-direction: column;
        align-items: flex-start !important;
    }
}

/* ===== Dark Mode Adjustments ===== */
@media (prefers-color-scheme: dark) {
    .receiving-group-card,
    #importPanelBody > div,
    .preview-summary-bar,
    .items-table-wrapper,
    .meta-grid {
        background: var(--surface, #1e293b) !important;
        border-color: var(--border, #334155) !important;
    }
    .preview-items-table thead th {
        background: var(--surface-raised, #334155) !important;
        border-bottom-color: var(--border, #475569) !important;
    }
    .preview-items-table tbody td {
        border-bottom-color: var(--border, #334155) !important;
    }
    .preview-items-table tbody tr:hover {
        background: var(--surface-raised, #334155) !important;
    }
    .preview-table-input,
    .preview-item-desc {
        background: var(--surface, #1e293b) !important;
        border-color: var(--border, #475569) !important;
        color: var(--text, #f1f5f9) !important;
    }
    .preview-table-input:focus {
        background: var(--surface, #1e293b) !important;
    }
    .expiry-cell .no-expiry-label {
        background: var(--surface-muted, #334155) !important;
        border-color: var(--border, #475569) !important;
        color: var(--text, #f1f5f9) !important;
    }
    .expiry-cell .no-expiry-label:hover {
        background: var(--surface-raised, #475569) !important;
    }
    .expiry-cell .preview-table-input:disabled {
        background: var(--surface-muted, #1e293b) !important;
        color: var(--text-muted, #64748b) !important;
    }
}
</style>
@endpush

@section('content')
    <section class="card">

        <div class="section-header">
            <a href="{{ route('receivings.index') }}" class="btn btn-secondary">Back to Receivings</a>
        </div>

        {{-- ═══════════════════════════════════════════════════════════ --}}
        {{-- EXCEL IMPORT PANEL                                          --}}
        {{-- ═══════════════════════════════════════════════════════════ --}}
        <div id="excelImportPanel" style="margin-bottom:1.5rem;">
            <button type="button" id="toggleImportPanel" class="btn btn-secondary"
                style="display:flex;align-items:center;gap:0.5rem;">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" style="flex-shrink:0;">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
                </svg>
                Import Items from Excel / CSV
            </button>

            <div id="importPanelBody" style="display:none;margin-top:1rem;">
                <div style="background:var(--surface-raised,#f8fafc);border:1px solid var(--border,#e2e8f0);border-radius:0.75rem;padding:1.25rem;">

                    {{-- Header row --}}
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem;margin-bottom:1rem;">
                        <div>
                            <h3 style="margin:0;font-size:1rem;font-weight:600;">Bulk Import Received Items</h3>
                            <p style="margin:0.2rem 0 0;font-size:0.82rem;color:var(--text-muted,#64748b);">
                                Upload an Excel (.xlsx) or CSV file to pre-fill the items list below. Review and correct any errors before saving.
                            </p>
                        </div>
                        <a href="{{ route('receivings.import-template') }}"
                            style="font-size:0.82rem;color:var(--primary,#2563eb);display:flex;align-items:center;gap:0.35rem;white-space:nowrap;text-decoration:none;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            Download Template CSV
                        </a>
                    </div>

                    {{-- File upload area --}}
                    <div id="importDropZone"
                        style="border:2px dashed var(--border,#cbd5e1);border-radius:0.6rem;padding:1.75rem 1rem;text-align:center;cursor:pointer;transition:border-color 0.2s,background 0.2s;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color:var(--text-muted,#94a3b8);margin:0 auto 0.5rem;display:block;">
                            <polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/>
                            <path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/>
                        </svg>
                        <p style="margin:0 0 0.5rem;font-weight:600;font-size:0.9rem;">
                            Drop your Excel or CSV file here
                        </p>
                        <p style="margin:0 0 0.75rem;font-size:0.8rem;color:var(--text-muted,#64748b);">
                            Accepted: .xlsx, .xls, .csv — max 5 MB
                        </p>
                        <label for="excelImportFile" class="btn btn-primary"
                            style="cursor:pointer;display:inline-flex;align-items:center;gap:0.4rem;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            Choose File
                        </label>
                        <input type="file" id="excelImportFile" accept=".xlsx,.xls,.csv" style="display:none;" />
                        <div id="selectedFileName" style="margin-top:0.6rem;font-size:0.82rem;color:var(--text-muted,#64748b);"></div>
                    </div>

                    {{-- Upload progress / loading --}}
                    <div id="importLoading" style="display:none;margin-top:1rem;text-align:center;padding:1rem;font-size:0.9rem;color:var(--text-muted,#64748b);">
                        <div style="display:inline-block;width:20px;height:20px;border:3px solid var(--border,#e2e8f0);border-top-color:var(--primary,#2563eb);border-radius:50%;animation:spin 0.7s linear infinite;vertical-align:middle;margin-right:0.5rem;"></div>
                        Parsing file, please wait…
                    </div>

                    {{-- Global error box --}}
                    <div id="importGlobalError" style="display:none;margin-top:1rem;padding:0.8rem 1rem;background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);border-radius:0.6rem;font-size:0.87rem;color:var(--danger,#dc2626);"></div>

                    {{-- Row-level error summary --}}
                    <div id="importRowErrorSummary" style="display:none;margin-top:1rem;padding:0.8rem 1rem;background:rgba(234,179,8,0.08);border:1px solid rgba(234,179,8,0.35);border-radius:0.6rem;">
                        <div style="font-weight:600;font-size:0.87rem;color:#92400e;margin-bottom:0.4rem;">
                            ⚠ Some rows have validation warnings — review them below before importing.
                            Rows with errors will be highlighted in red.
                        </div>
                        <ul id="importRowErrorList" style="margin:0 0 0 1.2rem;padding:0;font-size:0.82rem;color:#92400e;"></ul>
                    </div>

                    {{-- Preview Container --}}
                    <div id="importPreviewContainer" style="display:none;margin-top:1rem;">
                        {{-- Top Action & Summary Bar --}}
                        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem;padding:0.85rem 1rem;background:var(--surface,#fff);border:1px solid var(--border,#cbd5e1);border-radius:0.6rem;margin-bottom:1rem;box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                            <div>
                                <div id="importSummaryTitle" style="font-size:0.95rem;font-weight:700;color:var(--text,#1e293b);display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                                    Bulk Import Preview
                                </div>
                                <div id="importPreviewCount" style="font-size:0.82rem;color:var(--text-muted,#64748b);margin-top:0.25rem;"></div>
                            </div>
                            <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
                                <button type="button" id="importAllReceivingsBtn" class="btn btn-primary"
                                    style="display:flex;align-items:center;gap:0.45rem;font-weight:600;box-shadow:0 2px 4px rgba(37,99,235,0.25);">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    <span id="importAllBtnText">Import All Receivings Directly</span>
                                </button>
                                <button type="button" id="importConfirmBtn" class="btn btn-secondary"
                                    style="display:none;align-items:center;gap:0.4rem;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                    Fill Form with 1st Receiving
                                </button>
                                <button type="button" id="importCancelBtn" class="btn btn-secondary">
                                    Clear
                                </button>
                            </div>
                        </div>

                        {{-- Multi-Receiving Groups Container --}}
                        <div id="importGroupsContainer" style="display:flex;flex-direction:column;gap:1.25rem;"></div>
                    </div>
                </div>
            </div>
        </div>
        {{-- END EXCEL IMPORT PANEL --}}

        <form action="{{ route('receivings.store') }}" method="POST" class="stack" id="receivingForm">
            @csrf

            @if(session('error'))
                <div style="color:var(--danger);padding:0.8rem 1rem;background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);border-radius:0.6rem;">
                    <strong>Unable to save receiving</strong>
                    <div style="margin-top:0.25rem;">{{ session('error') }}</div>
                </div>
            @endif

            @if($errors->any())
                <div style="color:var(--danger);padding:0.8rem 1rem;background:rgba(220,38,38,0.08);border:1px solid rgba(220,38,38,0.25);border-radius:0.6rem;">
                    <strong>Please correct the following:</strong>
                    <ul style="margin:0.35rem 0 0 1.25rem;">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="form-grid-2">
                <div class="form-group">
                    <label>Purchase Order / Source Document No.</label>
                    <input name="po_number" value="{{ old('po_number') }}" />
                </div>
                <div class="form-group">
                    <label>Supplier / Dealer</label>
                    <select name="supplier_id" required>
                        <option value="">Select supplier</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->company_name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label>ICS / PTR / RIS</label>
                    <input name="ics_ptr_ris" value="{{ old('ics_ptr_ris') }}" />
                </div>
                <div class="form-group">
                    <label>Date (PTR/RIS/ICS)</label>
                    <input type="date" name="document_date" value="{{ old('document_date') }}" />
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label>Date Received</label>
                    <input type="date" name="date_received" value="{{ old('date_received', now()->toDateString()) }}" required />
                </div>
                <div class="form-group">
                    <label>Received By</label>
                    <input name="received_by" value="{{ old('received_by') }}" />
                </div>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label>Stock Keeping Unit (Program)</label>
                    <div style="position:relative;">
                        <input name="stock_keeping_unit" id="programInput" value="{{ old('stock_keeping_unit') }}" autocomplete="off" style="width:100%;" />
                        <div id="programDropdown" style="position:absolute;top:100%;left:0;width:100%;z-index:1000;display:none;"></div>
                    </div>
                </div>
                <div class="form-group">
                    <label>Program Coordinator</label>
                    <div style="position:relative;">
                        <input name="program_coordinator" id="coordinatorInput" value="{{ old('program_coordinator') }}" autocomplete="off" style="width:100%;" />
                        <div id="coordinatorDropdown" style="position:absolute;top:100%;left:0;width:100%;z-index:1000;display:none;"></div>
                    </div>
                </div>
            </div>

            <div>
                <h3 class="section-card-title">Received Items <span style="color: var(--danger);">*</span></h3>
                @error('items')
                    <span style="color: var(--danger); font-size: 0.82rem; margin-top: 0.25rem; display: block;">{{ $message }}</span>
                @enderror
                @if($errors->hasAny(array_map(fn($i) => "items.{$i}.item_code", range(0, 20))))
                    <div style="color:var(--danger);font-size:0.82rem;margin-top:0.25rem;padding:0.6rem 0.9rem;background:rgba(220,38,38,0.07);border:1px solid rgba(220,38,38,0.2);border-radius:0.6rem;">
                        @foreach($errors->get('items.*.item_code') as $msgs)
                            @foreach($msgs as $msg)
                                <div>{{ $msg }}</div>
                            @endforeach
                        @endforeach
                    </div>
                @endif
                <div id="receiving-items" class="stack">
                    {{-- Item template for JS cloning --}}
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
                                <div class="form-grid-4">
                                    <div class="form-group" style="position: relative;">
                                        <label>Product Code</label>
                                        <input class="item-code-input" name="items[0][item_code]" />
                                        <span class="product-code-error" style="display:none;color:var(--danger);font-size:0.8rem;margin-top:0.2rem;"></span>
                                    </div>
                                    <div class="form-group" style="position: relative;">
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
                                        <div style="display:flex; gap:0.5rem; align-items:flex-end;">
                                            <input type="date" class="item-expiry-input" name="items[0][expiry_date]" style="flex:1;" />
                                            <label style="display:flex; align-items:center; gap:0.35rem; cursor:pointer; font-size:0.85rem; white-space:nowrap; margin-bottom:0;">
                                                <input type="checkbox" class="item-no-expiry-checkbox" name="items[0][no_expiry]" value="1" style="width:16px; height:16px; accent-color:var(--primary);" />
                                                <span>No Expiry (N/A)</span>
                                            </label>
                                        </div>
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

                    {{-- Render initial items from old input or default --}}
                    @php
                        $oldReceivedItems = collect(old('items', []))->values()->all();
                        if (empty($oldReceivedItems)) {
                            $oldReceivedItems = [[
                                'item_code' => '',
                                'item_description' => '',
                                'category' => '',
                                'uom' => '',
                                'lot_number' => '',
                                'expiry_date' => '',
                                'quantity_received' => '',
                                'unit_cost' => '',
                                'location' => '',
                                'reorder_level' => '',
                            ]];
                        }
                    @endphp

                    @foreach($oldReceivedItems as $index => $oldItem)
                        <div class="section-card receiving-item-row" data-index="{{ $index }}">
                            <div class="item-row-header">
                                <div class="item-row-title">Item {{ $index + 1 }}</div>
                                <div class="item-row-actions">
                                    <button type="button" class="btn btn-link item-toggle-button">Hide</button>
                                    <button type="button" class="btn btn-danger remove-item-button" @if($index === 0) style="display:none;" @endif>Delete</button>
                                </div>
                            </div>
                            <div class="item-row-body">
                                <div class="form-grid-4">
                                    <div class="form-group" style="position: relative;">
                                        <label>Product Code</label>
                                        <input class="item-code-input" name="items[{{ $index }}][item_code]" value="{{ $oldItem['item_code'] ?? '' }}" />
                                        <span class="product-code-error" style="display:none;color:var(--danger);font-size:0.8rem;margin-top:0.2rem;"></span>
                                    </div>
                                    <div class="form-group" style="position: relative;">
                                        <label>Item Description</label>
                                        <textarea class="item-description-input" name="items[{{ $index }}][item_description]" required autocomplete="off" rows="1" placeholder="Enter or search description...">{{ $oldItem['item_description'] ?? '' }}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Category</label>
                                        <select class="item-category-input" name="items[{{ $index }}][category]">
                                            <option value="DM" @selected(($oldItem['category'] ?? 'DM') === 'DM')>DM</option>
                                            <option value="MDL" @selected(($oldItem['category'] ?? '') === 'MDL')>MDL</option>
                                            <option value="Other supplies" @selected(($oldItem['category'] ?? '') === 'Other supplies')>Other supplies</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>UOM</label>
                                        <input class="item-uom-input" name="items[{{ $index }}][uom]" value="{{ $oldItem['uom'] ?? '' }}" list="uom-options-receiving" />
                                    </div>
                                </div>
                                <div class="form-grid-4">
                                    <div class="form-group">
                                        <label>Lot / Batch / Model No.</label>
                                        <input class="item-lot-input" name="items[{{ $index }}][lot_number]" value="{{ $oldItem['lot_number'] ?? '' }}" />
                                    </div>
                                    <div class="form-group">
                                        <label>Expiry Date / Useful Life</label>
                                        <div style="display:flex; gap:0.5rem; align-items:flex-end;">
                                            <input type="date" class="item-expiry-input" name="items[{{ $index }}][expiry_date]" value="{{ $oldItem['expiry_date'] ?? '' }}" style="flex:1;" />
                                            <label style="display:flex; align-items:center; gap:0.35rem; cursor:pointer; font-size:0.85rem; white-space:nowrap; margin-bottom:0;">
                                                <input type="checkbox" class="item-no-expiry-checkbox" name="items[{{ $index }}][no_expiry]" value="1" @checked(!empty($oldItem['no_expiry'])) style="width:16px; height:16px; accent-color:var(--primary);" />
                                                <span>No Expiry (N/A)</span>
                                            </label>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Quantity Received</label>
                                        <input type="number" class="item-quantity-input" name="items[{{ $index }}][quantity_received]" value="{{ $oldItem['quantity_received'] ?? '' }}" min="1" required />
                                    </div>
                                    <div class="form-group">
                                        <label>Unit Cost</label>
                                        <input type="number" step="0.01" class="item-unit-cost-input" name="items[{{ $index }}][unit_cost]" value="{{ $oldItem['unit_cost'] ?? '' }}" />
                                    </div>
                                </div>
                                <div class="form-grid-4">
                                    <div class="form-group">
                                        <label>Location</label>
                                        <input class="item-location-input" name="items[{{ $index }}][location]" value="{{ $oldItem['location'] ?? '' }}" />
                                    </div>
                                    <div class="form-group">
                                        <label>Reorder Level</label>
                                        <input type="number" class="item-reorder-level-input" name="items[{{ $index }}][reorder_level]" value="{{ $oldItem['reorder_level'] ?? '' }}" min="0" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="button" id="add-receiving-item-button" class="btn btn-secondary" style="margin-top: 0.75rem;">Add another item</button>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Receiving</button>
                <a href="{{ route('receivings.index') }}" class="btn btn-ghost" id="receivingCancelBtn">Cancel</a>
            </div>
        </form>
    </section>

    {{-- Autocomplete data sources --}}
    <datalist id="item-options-receiving" style="display:none;">
        @foreach($items as $item)
            <option value="{{ $item->name }}" data-category="{{ $item->category }}" data-uom="{{ $item->unit }}" data-cost="{{ $item->unit_cost }}" data-reorder-level="{{ $item->reorder_level }}"></option>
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
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                code: opt.dataset.code,
                category: opt.dataset.category,
                uom: opt.dataset.uom,
                cost: opt.dataset.cost,
                reorderLevel: opt.dataset.reorderLevel,
            };
        });

        // ---- Program & Coordinator Autocomplete Data ----
        var programsData = Array.from(document.querySelectorAll('#program-options option')).map(function(opt) {
            return {
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                description: (opt.dataset.description || '').trim(),
            };
        });

        var coordinatorsData = Array.from(document.querySelectorAll('#coordinator-options option')).map(function(opt) {
            return {
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                assignedPrograms: opt.dataset.programs || '',
            };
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
            function showOptions(searchText) {
                dropdown.innerHTML = '';
                var searchLower = searchText.toLowerCase().trim();
                var filtered = searchLower
                    ? dataList.filter(function(item) { return item.nameLower.indexOf(searchLower) !== -1; })
                    : dataList;

                if (filtered.length === 0) {
                    dropdown.style.display = 'none';
                    return;
                }

                // Deduplicate
                var seen = {};
                var unique = filtered.filter(function(item) {
                    var lower = item.nameLower;
                    if (seen[lower]) return false;
                    seen[lower] = true;
                    return true;
                });

                Object.assign(dropdown.style, {
                    background: 'var(--surface,#fff)', border: '1px solid var(--border,#ddd)',
                    maxHeight: '200px', overflowY: 'auto', boxShadow: '0 4px 6px rgba(0,0,0,.1)', marginTop: '4px'
                });

                unique.forEach(function(item) {
                    var option = document.createElement('div');
                    option.style.cssText = [
                        'padding: 10px 12px; cursor: pointer;',
                        'border-bottom: 1px solid #f0f0f0;'
                    ].join('');
                    option.textContent = item.name;
                    option.addEventListener('mouseover', function() {
                        this.style.backgroundColor = '#f5f5f5';
                    });
                    option.addEventListener('mouseout', function() {
                        this.style.backgroundColor = 'transparent';
                    });
                    option.addEventListener('click', function() {
                        input.value = item.name;
                        dropdown.style.display = 'none';
                        if (onSelect) onSelect(item);
                    });
                    dropdown.appendChild(option);
                });
                dropdown.style.display = 'block';
            }

            input.addEventListener('input', function() {
                showOptions(this.value);
            });

            input.addEventListener('blur', function() {
                setTimeout(function() { dropdown.style.display = 'none'; }, 200);
            });

            input.addEventListener('focus', function() {
                showOptions(this.value);
            });
        }

        // ---- Program Autocomplete ----
        var programInput = document.getElementById('programInput');
        var coordinatorInput = document.getElementById('coordinatorInput');
        var programDropdown = document.getElementById('programDropdown');
        var coordinatorDropdown = document.getElementById('coordinatorDropdown');

        function refreshAllItemCodes() {
            var container = document.getElementById('receiving-items');
            var prefix = currentCodePrefix;
            if (!prefix) return;

            var regex = new RegExp('^' + prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '-\\d{2}-\\d{2}-(\\d{4})$');
            var maxExistingSeq = 0;

            Array.from(container.querySelectorAll('.item-code-input')).forEach(function(input) {
                var val = input.value || '';
                var match = val.match(regex);
                if (match) {
                    var seq = parseInt(match[1], 10);
                    if (seq > maxExistingSeq) {
                        maxExistingSeq = seq;
                    }
                }
            });

            var dbSeq = programSequences[prefix] || 0;
            var nextSeq = Math.max(dbSeq, maxExistingSeq);
            codeSequences[prefix] = nextSeq;

            Array.from(container.querySelectorAll('.item-code-input')).forEach(function(input) {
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
                var matchedCoordinator = coordinatorsData.find(function(c) {
                    return c.assignedPrograms.toLowerCase().indexOf(item.nameLower) !== -1;
                });
                if (matchedCoordinator && coordinatorInput) {
                    coordinatorInput.value = matchedCoordinator.name;
                }
                refreshAllItemCodes();
            });
            bindProgramCodeSync(programInput, refreshAllItemCodes);
        }

        if (coordinatorInput && coordinatorDropdown) {
            bindAutocompleteList(coordinatorInput, coordinatorsData, coordinatorDropdown, function(item) {
                if (item.assignedPrograms && programInput) {
                    var programs = item.assignedPrograms.split(', ');
                    if (programs.length > 0) {
                        if (!programInput.value.trim() || programsData.some(function(p) { return p.nameLower === programInput.value.trim().toLowerCase(); })) {
                            programInput.value = programs[0];
                            currentCodePrefix = resolveProgramPrefix(programs[0]);
                            refreshAllItemCodes();
                        }
                    }
                }
            });
        }
        // ---- End Program & Coordinator Autocomplete ----

        function getNextSequence(prefix) {
            if (!codeSequences[prefix]) {
                var dbSeq = programSequences[prefix] || 0;
                var maxExisting = 0;
                Array.from(document.querySelectorAll('.item-code-input')).forEach(function(input) {
                    var val = input.value || '';
                    var match = val.match(new RegExp('^' + prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '-\\d{2}-\\d{2}-(\\d{4})$'));
                    if (match) {
                        var seq = parseInt(match[1], 10);
                        if (seq > maxExisting) maxExisting = seq;
                    }
                });
                codeSequences[prefix] = Math.max(dbSeq, maxExisting);
            }
            return codeSequences[prefix]++;
        }

        function generateNextCode() {
            if (!currentCodePrefix) return '';
            var seq = getNextSequence(currentCodePrefix);
            return currentCodePrefix + '-' + currentYear + '-' + currentMonth + '-' + String(seq).padStart(4, '0');
        }

        function createAutocompleteDropdown(descriptionInput, codeInput, categoryInput, uomInput, unitCostInput) {
            var dropdown = descriptionInput.parentElement.querySelector('.autocomplete-dropdown');
            if (dropdown) dropdown.remove();

            dropdown = document.createElement('div');
            dropdown.className = 'autocomplete-dropdown';
            dropdown.style.cssText = [
                'position: absolute; background: var(--surface); color: var(--text);',
                'border: 1px solid rgba(128,128,128,0.35);',
                'max-height: 200px; overflow-y: auto; width: 100%; z-index: 1000;',
                'display: none; box-shadow: 0 4px 6px rgba(0,0,0,.15);',
                'top: 100%; left: 0; margin-top: 4px;'
            ].join('');
            descriptionInput.parentElement.style.position = 'relative';
            descriptionInput.parentElement.appendChild(dropdown);
            return dropdown;
        }

        function bindAutocomplete(row) {
            var descriptionInput = row.querySelector('.item-description-input');
            var codeInput = row.querySelector('.item-code-input');
            var categoryInput = row.querySelector('.item-category-input');
            var uomInput = row.querySelector('.item-uom-input');
            var unitCostInput = row.querySelector('.item-unit-cost-input');
            var reorderLevelInput = row.querySelector('.item-reorder-level-input');

            if (!descriptionInput) return;

            var dropdown = createAutocompleteDropdown(descriptionInput, codeInput, categoryInput, uomInput, unitCostInput);

            function syncFromSelection(item) {
                descriptionInput.value = item.name;
                descriptionInput.title = item.name;
                if (descriptionInput.classList.contains('expanded')) {
                    descriptionInput.style.whiteSpace = 'normal';
                    descriptionInput.style.height = 'auto';
                    var scrollH = descriptionInput.scrollHeight;
                    descriptionInput.style.height = Math.max(42, Math.min(scrollH + 4, 200)) + 'px';
                }
                if (categoryInput) {
                    var cat = item.category || 'DM';
                    if (cat !== 'DM' && cat !== 'MDL' && cat !== 'Other supplies') cat = 'DM';
                    categoryInput.value = cat;
                }
                if (uomInput) uomInput.value = item.uom || '';
                if (unitCostInput) unitCostInput.value = item.cost || '';
                if (reorderLevelInput) reorderLevelInput.value = item.reorderLevel || 0;
            }

            descriptionInput.addEventListener('input', function() {
                var searchText = this.value.trim();
                dropdown.innerHTML = '';

                if (!searchText) {
                    dropdown.style.display = 'none';
                    return;
                }

                var searchLower = searchText.toLowerCase();
                var filtered = itemsData.filter(function(item) {
                    return item.nameLower.indexOf(searchLower) === 0;
                });

                if (filtered.length === 0) {
                    dropdown.style.display = 'none';
                    return;
                }

                // Deduplicate by name
                var seen = {};
                var uniqueFiltered = filtered.filter(function(item) {
                    var lower = item.nameLower;
                    if (seen[lower]) return false;
                    seen[lower] = true;
                    return true;
                });

                uniqueFiltered.forEach(function(item) {
                    var option = document.createElement('div');
                    option.style.cssText = [
                        'padding: 10px 12px; cursor: pointer;',
                        'border-bottom: 1px solid #f0f0f0;'
                    ].join('');
                    option.textContent = item.name;
                    option.addEventListener('mouseover', function() {
                        this.style.backgroundColor = '#f5f5f5';
                    });
                    option.addEventListener('mouseout', function() {
                        this.style.backgroundColor = 'transparent';
                    });
                    option.addEventListener('click', function() {
                        syncFromSelection(item);
                        dropdown.style.display = 'none';
                    });
                    dropdown.appendChild(option);
                });

                dropdown.style.display = 'block';
            });

            descriptionInput.addEventListener('blur', function() {
                setTimeout(function() { dropdown.style.display = 'none'; }, 200);
            });

            descriptionInput.addEventListener('focus', function() {
                if (this.value.trim()) {
                    this.dispatchEvent(new Event('input'));
                }
            });
        }

        function bindRowActions(row) {
            var body = row.querySelector('.item-row-body');
            var toggleButton = row.querySelector('.item-toggle-button');
            var removeButton = row.querySelector('.remove-item-button');
            var container = document.getElementById('receiving-items');

            toggleButton.addEventListener('click', function() {
                if (body.style.display === 'none') {
                    body.style.display = '';
                    toggleButton.textContent = 'Hide';
                } else {
                    body.style.display = 'none';
                    toggleButton.textContent = 'Show';
                }
            });

            removeButton.addEventListener('click', function() {
                row.remove();
                updateIndexes();
                if (currentCodePrefix) {
                    renumberAllItemCodes();
                }
            });

            // Clear duplicate error on input
            var codeInput = row.querySelector('.item-code-input');
            if (codeInput) {
                codeInput.addEventListener('input', function() {
                    this.dataset.generated = 'false';
                    this.style.borderColor = '';
                    var errorSpan = this.parentElement.querySelector('.product-code-error');
                    if (errorSpan) errorSpan.style.display = 'none';
                });
            }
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

        function recalcNextSeq() {
            var container = document.getElementById('receiving-items');
            var maxNewSeqs = {};
            Array.from(container.querySelectorAll('.item-code-input')).forEach(function(input) {
                var val = input.value || '';
                var matchNew = val.match(/^([A-Za-z]+)-\d{2}-\d{2}-(\d{4})$/);
                if (matchNew) {
                    var prefix = matchNew[1];
                    var seq = parseInt(matchNew[2], 10);
                    if (!maxNewSeqs[prefix] || seq > maxNewSeqs[prefix]) {
                        maxNewSeqs[prefix] = seq;
                    }
                }
            });

            Object.keys(maxNewSeqs).forEach(function(prefix) {
                codeSequences[prefix] = maxNewSeqs[prefix] + 1;
            });
        }

        function renumberAllItemCodes() {
            var container = document.getElementById('receiving-items');
            var prefix = currentCodePrefix;
            if (!prefix) return;

            var inputs = Array.from(container.querySelectorAll('.item-code-input'));
            var dbSeq = programSequences[prefix] || 0;
            var seq = dbSeq;

            inputs.forEach(function(input) {
                if (input.dataset.generated === 'true') {
                    input.value = prefix + '-' + currentYear + '-' + currentMonth + '-' + String(seq).padStart(4, '0');
                    seq++;
                }
            });

            codeSequences[prefix] = seq;
        }

        function updateIndexes() {
            var container = document.getElementById('receiving-items');
            Array.from(container.querySelectorAll('.receiving-item-row')).forEach(function(row, index) {
                row.dataset.index = index;
                row.querySelector('.item-row-title').textContent = 'Item ' + (index + 1);

                row.querySelectorAll('input, select, textarea').forEach(function(field) {
                    var fieldName = field.name;
                    field.name = fieldName.replace(/items\[\d+\]/, 'items[' + index + ']');
                });

                var deleteButton = row.querySelector('.remove-item-button');
                if (index === 0) {
                    deleteButton.style.display = 'none';
                } else {
                    deleteButton.style.display = '';
                }
            });
            recalcNextSeq();
        }

        function addItemRow() {
            var template = document.getElementById('receiving-item-template');
            var clone = template.content.cloneNode(true);
            var row = clone.querySelector('.receiving-item-row');
            var container = document.getElementById('receiving-items');

            recalcNextSeq();

            var codeInput = row.querySelector('.item-code-input');
            if (codeInput) {
                codeInput.value = generateNextCode();
                codeInput.dataset.generated = 'true';
            }

            bindAutocomplete(row);
            bindRowActions(row);
            bindExpiryFix(row);
            bindDescriptionExpand(row);
            container.appendChild(row);
            updateIndexes();
        }

        // Initialize existing rows
        Array.from(document.querySelectorAll('#receiving-items .receiving-item-row')).forEach(function(row) {
            bindAutocomplete(row);
            bindRowActions(row);
            bindExpiryFix(row);
            bindDescriptionExpand(row);
        });
        updateIndexes();
        recalcNextSeq();

        // Add item button
        document.getElementById('add-receiving-item-button').addEventListener('click', addItemRow);

        // ---- Dirty-form / leave-site guard ----
        var formDirty = false;
        var isSubmitting = false; // Add this to track submission
        function markDirty() { formDirty = true; }

        document.getElementById('receivingForm').querySelectorAll('input, select, textarea').forEach(function(el) {
            el.addEventListener('input', markDirty);
            el.addEventListener('change', markDirty);
        });

        window.addEventListener('beforeunload', function(e) {
            // Only show warning if dirty and NOT submitting
            if (formDirty && !isSubmitting) { 
                e.preventDefault(); 
                e.returnValue = ''; 
            }
        });

        document.querySelectorAll('a').forEach(function(link) {
            link.addEventListener('click', function(e) {
                // If submitting, allow navigation without confirmation
                if (isSubmitting) return; 
                
                if (formDirty && !confirm('You have unsaved changes. Leaving this page will discard them. Are you sure you want to leave?')) {
                    e.preventDefault();
                }
            });
        });

        document.getElementById('receivingForm').addEventListener('submit', function(e) {
            // Mark the form as submitting immediately so beforeunload does not
            // warn while the browser is sending a valid save request.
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
            codes.forEach(function(entry) {
                seen[entry.val] = (seen[entry.val] || 0) + 1;
            });

            codes.forEach(function(entry) {
                if (seen[entry.val] > 1) {
                    hasDuplicate = true;
                    entry.input.style.borderColor = 'var(--danger)';
                    var errorSpan = entry.input.parentElement.querySelector('.product-code-error');
                    if (errorSpan) {
                        errorSpan.textContent = 'Duplicate product code: "' + entry.val + '"';
                        errorSpan.style.display = 'block';
                    }
                    // Expand the row if it is collapsed
                    var row = entry.input.closest('.receiving-item-row');
                    if (row) {
                        var body = row.querySelector('.item-row-body');
                        var toggle = row.querySelector('.item-toggle-button');
                        if (body && body.style.display === 'none') {
                            body.style.display = '';
                            if (toggle) toggle.textContent = 'Hide';
                        }
                    }
                }
            });

            if (hasDuplicate) {
                isSubmitting = false;
                e.preventDefault();
                // Scroll to first error
                var first = document.querySelector('.product-code-error[style*="block"]');
                if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            formDirty = false;
        });

        var receivingItemsContainer = document.getElementById('receiving-items');
        new MutationObserver(function() {
            receivingItemsContainer.querySelectorAll('input, select, textarea').forEach(function(el) {
                el.removeEventListener('input', markDirty);
                el.removeEventListener('change', markDirty);
                el.addEventListener('input', markDirty);
                el.addEventListener('change', markDirty);
            });
        }).observe(receivingItemsContainer, { childList: true, subtree: true });
        // ---- End guard ----
    })();

    // ════════════════════════════════════════════════════════════════
    // EXCEL IMPORT PANEL
    // ════════════════════════════════════════════════════════════════
    (function () {
        // --- Element refs ---
        var toggleBtn          = document.getElementById('toggleImportPanel');
        var panelBody          = document.getElementById('importPanelBody');
        var fileInput          = document.getElementById('excelImportFile');
        var dropZone           = document.getElementById('importDropZone');
        var loadingEl          = document.getElementById('importLoading');
        var globalErr          = document.getElementById('importGlobalError');
        var rowErrSummary      = document.getElementById('importRowErrorSummary');
        var rowErrList         = document.getElementById('importRowErrorList');
        var previewContainer   = document.getElementById('importPreviewContainer');
        var groupsContainer    = document.getElementById('importGroupsContainer');
        var summaryTitleEl     = document.getElementById('importSummaryTitle');
        var previewCountEl     = document.getElementById('importPreviewCount');
        var importAllBtn       = document.getElementById('importAllReceivingsBtn');
        var importAllBtnText   = document.getElementById('importAllBtnText');
        var confirmBtn         = document.getElementById('importConfirmBtn');
        var cancelBtn          = document.getElementById('importCancelBtn');
        var selectedFileNameEl = document.getElementById('selectedFileName');

        var importedGroups     = [];   // array of grouped receiving objects
        var importedRows       = [];   // flat rows array
        var importedHeaderData = null; // first detected PO, supplier, date, program etc.
        var importUrl          = '{{ route("receivings.import-preview") }}';
        var bulkStoreUrl       = '{{ route("receivings.import-store") }}';
        var availableSuppliers = @json($suppliers->map(fn($s) => ['id' => $s->id, 'name' => $s->company_name]));
        var programsData       = Array.from(document.querySelectorAll('#program-options option')).map(function (opt) {
            return {
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                description: (opt.dataset.description || '').trim(),
            };
        });
        var coordinatorsData   = Array.from(document.querySelectorAll('#coordinator-options option')).map(function (opt) {
            return {
                name: opt.value,
                nameLower: opt.value.toLowerCase(),
                assignedPrograms: opt.dataset.programs || '',
            };
        });

        // ── Toggle open/close ────────────────────────────────────────
        toggleBtn.addEventListener('click', function () {
            panelBody.style.display = (panelBody.style.display === 'none') ? 'block' : 'none';
        });

        // ── File input change ────────────────────────────────────────
        fileInput.addEventListener('change', function () {
            if (this.files[0]) handleFile(this.files[0]);
        });

        // ── Drag-and-drop ────────────────────────────────────────────
        dropZone.addEventListener('dragover', function (e) {
            e.preventDefault();
            dropZone.style.borderColor  = 'var(--primary, #2563eb)';
            dropZone.style.background   = 'rgba(37,99,235,0.04)';
        });
        dropZone.addEventListener('dragleave', function () {
            dropZone.style.borderColor = '';
            dropZone.style.background  = '';
        });
        dropZone.addEventListener('drop', function (e) {
            e.preventDefault();
            dropZone.style.borderColor = '';
            dropZone.style.background  = '';
            var file = e.dataTransfer.files[0];
            if (file) handleFile(file);
        });

        // ── Reset panel state ────────────────────────────────────────
        function resetState() {
            importedGroups                 = [];
            importedRows                   = [];
            importedHeaderData             = null;
            loadingEl.style.display        = 'none';
            globalErr.style.display        = 'none';
            globalErr.innerHTML            = '';
            rowErrSummary.style.display    = 'none';
            rowErrList.innerHTML           = '';
            previewContainer.style.display = 'none';
            groupsContainer.innerHTML      = '';
            previewCountEl.innerHTML       = '';
            if (importAllBtn) importAllBtn.disabled = false;
            if (confirmBtn)   confirmBtn.disabled   = false;
        }

        // ── Handle a picked/dropped file ─────────────────────────────
        function handleFile(file) {
            resetState();
            selectedFileNameEl.textContent = file.name;
            loadingEl.innerHTML =
                '<div style="display:inline-block;width:20px;height:20px;border:3px solid var(--border,#e2e8f0);border-top-color:var(--primary,#2563eb);border-radius:50%;animation:spin 0.7s linear infinite;vertical-align:middle;margin-right:0.5rem;"></div>' +
                'Parsing file and grouping receivings, please wait…';
            loadingEl.style.display = 'block';

            var fd = new FormData();
            fd.append('import_file', file);

            // Grab CSRF token from the existing form
            var tokenInput = document.querySelector('#receivingForm input[name="_token"]');
            if (tokenInput) fd.append('_token', tokenInput.value);

            fetch(importUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd,
            })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, data: data };
                });
            })
            .then(function (result) {
                loadingEl.style.display = 'none';

                if (!result.ok || !result.data.success) {
                    var msg = escHtml(result.data.message || 'Import failed.');
                    if (result.data.details && result.data.details.length) {
                        msg += '<ul style="margin:0.4rem 0 0 1rem;">' +
                            result.data.details.map(function (d) {
                                return '<li>' + escHtml(d) + '</li>';
                            }).join('') + '</ul>';
                    }
                    globalErr.innerHTML     = '<strong>Import Error:</strong> ' + msg;
                    globalErr.style.display = 'block';
                    return;
                }

                renderPreview(result.data);
            })
            .catch(function (err) {
                loadingEl.style.display = 'none';
                globalErr.textContent   = 'Network error: ' + err.message;
                globalErr.style.display = 'block';
            });
        }

        // ── Render the preview table and groups ──────────────────────
        function renderPreview(data) {
            importedGroups     = data.groups || [];
            importedRows       = data.rows || [];
            importedHeaderData = data.headerData || null;

            var rowErrors   = data.rowErrors || [];
            var totalGroups = importedGroups.length;
            var totalItems  = data.total_items || importedRows.length;
            var totalErrors = data.total_errors || rowErrors.length;
            var validItems  = Math.max(0, totalItems - totalErrors);

            // Summary Title
            var groupBadgeColor = totalGroups > 1 ? 'var(--primary,#2563eb)' : '#059669';
            summaryTitleEl.innerHTML =
                '<span style="background:' + groupBadgeColor + ';color:#fff;padding:0.2rem 0.65rem;border-radius:9999px;font-size:0.8rem;font-weight:700;">' +
                totalGroups + ' Receiving' + (totalGroups > 1 ? 's' : '') + ' Detected</span> ' +
                '<span style="font-size:0.9rem;font-weight:600;color:var(--text);">' +
                (totalGroups > 1 ? 'editable preview per Purchase Order, ICS/PTR/RIS & Program' : 'editable preview') +
                '</span>';

            previewCountEl.innerHTML =
                '<span style="color:var(--success);font-weight:600;">✓ ' + validItems + ' valid item' + (validItems === 1 ? '' : 's') + '</span>' +
                (totalErrors > 0
                    ? ' &nbsp;|&nbsp; <span style="color:var(--danger);font-weight:600;">⚠ ' + totalErrors + ' with warnings</span>'
                    : '') +
                ' &nbsp;|&nbsp; Total: <strong>' + totalItems + ' item' + (totalItems === 1 ? '' : 's') + '</strong> across <strong>' + totalGroups + ' receiving' + (totalGroups === 1 ? '' : 's') + '</strong>. All fields are editable for double checking.';

            importAllBtnText.textContent = 'Import All (' + totalGroups + ' Receiving' + (totalGroups > 1 ? 's' : '') + ', ' + totalItems + ' Items)';

            if (totalGroups === 1) {
                confirmBtn.style.display = 'inline-flex';
                confirmBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Fill Form with This Receiving';
            } else {
                confirmBtn.style.display = 'inline-flex';
                confirmBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Fill Form with 1st Receiving';
            }

            // Render each group card
            groupsContainer.innerHTML = '';
            importedGroups.forEach(function (group, gIdx) {
                var card = document.createElement('div');
                card.className = 'receiving-group-card';
                card.dataset.groupIndex = gIdx;

                // Top Bar
                var headerHtml =
                    '<div class="group-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.6rem;padding:0.75rem 1rem;">' +
                        '<div style="display:flex;align-items:center;gap:0.6rem;flex-wrap:wrap;">' +
                            '<span class="group-num-badge">Receiving #' + (gIdx + 1) + '</span>' +
                            '<span class="group-item-count-badge">' +
                                group.items.length + ' item' + (group.items.length === 1 ? '' : 's') +
                            '</span>' +
                        '</div>' +
                        '<div style="display:flex;gap:0.4rem;align-items:center;">' +
                            '<button type="button" class="btn btn-secondary fill-group-btn" style="font-size:0.78rem;padding:0.35rem 0.65rem;display:flex;align-items:center;gap:0.3rem;">' +
                                '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>' +
                                'Fill Form with this Receiving' +
                            '</button>' +
                        '</div>' +
                    '</div>';

                // Supplier dropdown options
                var supplierOptions = '<option value="">— Select Supplier —</option>';
                var foundSup = false;
                availableSuppliers.forEach(function (sup) {
                    var selected = (group.supplier_id && String(group.supplier_id) === String(sup.id)) ? 'selected' : '';
                    if (selected) foundSup = true;
                    supplierOptions += '<option value="' + sup.id + '" ' + selected + '>' + escHtml(sup.name) + '</option>';
                });

                var isCustom = false;
                var customName = '';
                if (!foundSup && group.supplier_dealer) {
                    isCustom = true;
                    customName = group.supplier_dealer;
                    supplierOptions = '<option value="__custom__" selected>+ Custom: "' + escHtml(customName) + '"</option>' + supplierOptions;
                }

                // Header Fields Grid (All 8 header fields) - using CSS classes
                var metaHtml =
                    '<div class="meta-grid">' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Purchase Order / Source Document No.</label>' +
                            '<input type="text" class="preview-table-input group-po-input" value="' + escHtml(group.po_number || '') + '" placeholder="PO / Source Doc No.">' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Supplier / Dealer</label>' +
                            '<div class="preview-table-input-group">' +
                                '<select class="preview-table-input group-supplier-select">' + supplierOptions + '</select>' +
                                '<input type="text" class="preview-table-input group-supplier-custom" placeholder="New Supplier Name" value="' + escHtml(customName) + '" style="display:' + (isCustom ? 'block' : 'none') + ';">' +
                            '</div>' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">ICS / PTR / RIS</label>' +
                            '<input type="text" class="preview-table-input group-ics-input" value="' + escHtml(group.ics_ptr_ris || '') + '" placeholder="ICS / PTR / RIS">' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Date (PTR/RIS/ICS)</label>' +
                            '<input type="date" class="preview-table-input group-document-date" value="' + escHtml(cleanDateOrBlank(group.document_date)) + '">' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Date Received</label>' +
                            '<input type="date" class="preview-table-input group-date-received" value="' + escHtml(cleanDateOrBlank(group.date_received) || '{{ now()->toDateString() }}') + '">' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Received By</label>' +
                            '<input type="text" class="preview-table-input group-received-by" value="' + escHtml(group.received_by || '') + '" placeholder="Received By">' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Stock Keeping Unit (Program)</label>' +
                            '<div style="position:relative;">' +
                                '<input type="text" class="preview-table-input group-program-input" autocomplete="off" value="' + escHtml(group.stock_keeping_unit || '') + '" placeholder="Search / select program...">' +
                                '<div class="preview-program-dd" style="display:none;position:absolute;top:100%;left:0;right:0;z-index:1100;border:1px solid var(--border);border-radius:0.4rem;max-height:180px;overflow-y:auto;box-shadow:0 4px 10px rgba(0,0,0,.12);margin-top:2px;"></div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="meta-field">' +
                            '<label class="meta-label">Program Coordinator</label>' +
                            '<div style="position:relative;">' +
                                '<input type="text" class="preview-table-input group-coordinator" autocomplete="off" value="' + escHtml(group.program_coordinator || '') + '" placeholder="Search / select coordinator...">' +
                                '<div class="preview-coordinator-dd" style="display:none;position:absolute;top:100%;left:0;right:0;z-index:1100;border:1px solid var(--border);border-radius:0.4rem;max-height:180px;overflow-y:auto;box-shadow:0 4px 10px rgba(0,0,0,.12);margin-top:2px;"></div>' +
                            '</div>' +
                        '</div>' +
                    '</div>';

                // Items Table Header and Container
                var tableHeaderHtml =
                    '<div style="padding:0.6rem 1rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;border-bottom:1px solid var(--border);">' +
                        '<strong style="font-size:0.85rem;color:var(--text);">Received Items *</strong>' +
                        '<span style="font-size:0.75rem;color:var(--text-muted);">All item fields are editable directly in the table below</span>' +
                    '</div>' +
                    '<div class="items-table-wrapper">' +
                        '<table class="preview-items-table">' +
                            '<thead>' +
                                '<tr>' +
                                    '<th class="preview-row-num">#</th>' +
                                    '<th style="min-width:140px;">Product Code</th>' +
                                    '<th style="min-width:240px;">Item Description</th>' +
                                    '<th style="width:110px;">Category</th>' +
                                    '<th style="width:90px;">UOM</th>' +
                                    '<th style="min-width:125px;">Lot / Batch / Model</th>' +
                                    '<th style="width:140px;">Expiry Date / Useful Life</th>' +
                                    '<th style="width:80px;">Qty Rec.</th>' +
                                    '<th style="width:95px;">Unit Cost</th>' +
                                    '<th style="min-width:110px;">Location</th>' +
                                    '<th style="width:85px;">Reorder Lvl</th>' +
                                    '<th style="width:40px;text-align:center;">Action</th>' +
                                '</tr>' +
                            '</thead>' +
                            '<tbody class="preview-items-tbody"></tbody>' +
                        '</table>' +
                    '</div>' +
                    '<div class="card-footer" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;padding:0.75rem 1rem;border-top:1px solid var(--border);">' +
                        '<button type="button" class="btn btn-secondary add-row-to-group-btn" style="font-size:0.78rem;padding:0.3rem 0.65rem;display:flex;align-items:center;gap:0.35rem;">' +
                            '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>' +
                            'Add Item Row' +
                        '</button>' +
                        '<button type="button" class="btn btn-link remove-group-btn" style="font-size:0.76rem;padding:0;text-decoration:none;">' +
                            'Remove this Receiving' +
                        '</button>' +
                    '</div>';

                card.innerHTML = headerHtml + metaHtml + tableHeaderHtml;
                var tbody = card.querySelector('.preview-items-tbody');

                // Populate item rows
                group.items.forEach(function (item, itIdx) {
                    var tr = createPreviewItemRow(item, itIdx);
                    tbody.appendChild(tr);
                });

                // Bind supplier select toggling custom input
                var supSelect = card.querySelector('.group-supplier-select');
                var supCustom = card.querySelector('.group-supplier-custom');
                if (supSelect && supCustom) {
                    supSelect.addEventListener('change', function () {
                        if (this.value === '__custom__') {
                            supCustom.style.display = 'block';
                            supCustom.focus();
                        } else {
                            supCustom.style.display = 'none';
                        }
                    });
                }

                // ── Program autocomplete ────────────────────────────────────
                var progInput = card.querySelector('.group-program-input');
                var progDd    = card.querySelector('.preview-program-dd');
                var coordInput = card.querySelector('.group-coordinator');
                var coordDd    = card.querySelector('.preview-coordinator-dd');

                if (progInput && progDd) {
                    bindPreviewAutocomplete(progInput, programsData, progDd, function(item) {
                        // Auto-fill coordinator when program is selected
                        if (coordInput) {
                            var matchedCoord = coordinatorsData.find(function(c) {
                                return c.assignedPrograms.toLowerCase().indexOf(item.nameLower) !== -1;
                            });
                            if (matchedCoord && (!coordInput.value.trim() ||
                                coordinatorsData.some(function(c) { return c.nameLower === coordInput.value.trim().toLowerCase(); }))) {
                                coordInput.value = matchedCoord.name;
                            }
                        }
                    });
                }

                if (coordInput && coordDd) {
                    bindPreviewAutocomplete(coordInput, coordinatorsData, coordDd, function(item) {
                        // Auto-fill program when coordinator is selected
                        if (progInput && item.assignedPrograms) {
                            var progs = item.assignedPrograms.split(', ');
                            if (progs.length > 0 && (!progInput.value.trim() ||
                                programsData.some(function(p) { return p.nameLower === progInput.value.trim().toLowerCase(); }))) {
                                progInput.value = progs[0];
                            }
                        }
                    });
                }

                // Bind "Fill Form with this Receiving"
                var fillBtn = card.querySelector('.fill-group-btn');
                if (fillBtn) {
                    fillBtn.addEventListener('click', function () {
                        fillFormWithGroupCard(card);
                    });
                }

                // Bind "Add Item Row"
                var addRowBtn = card.querySelector('.add-row-to-group-btn');
                if (addRowBtn) {
                    addRowBtn.addEventListener('click', function () {
                        var currentRows = tbody.querySelectorAll('.preview-item-row');
                        var newRow = createPreviewItemRow({ quantity_received: 1, reorder_level: 0, category: 'DM' }, currentRows.length);
                        tbody.appendChild(newRow);
                        updateSummaryCounts();
                        var newDesc = newRow.querySelector('.preview-item-desc');
                        if (newDesc) newDesc.focus();
                    });
                }

                // Bind "Remove this Receiving"
                var removeGrpBtn = card.querySelector('.remove-group-btn');
                if (removeGrpBtn) {
                    removeGrpBtn.addEventListener('click', function () {
                        if (confirm('Remove this receiving from the bulk import?')) {
                            card.remove();
                            updateSummaryCounts();
                        }
                    });
                }

                groupsContainer.appendChild(card);
            });

            previewContainer.style.display = 'block';

            // Row-error summary list
            if (totalErrors > 0) {
                rowErrList.innerHTML = '';
                rowErrors.forEach(function (re) {
                    var li = document.createElement('li');
                    li.innerHTML = '<strong>Row ' + re.row + ':</strong> ' + re.errors.map(escHtml).join('; ');
                    rowErrList.appendChild(li);
                });
                rowErrSummary.style.display = 'block';
            }
        }

        // ── Helper to create an editable preview item row ─────────────
        function createPreviewItemRow(itemData, itIdx) {
            var tr = document.createElement('tr');
            tr.className = 'preview-item-row';

            var item = itemData || {};
            var itemHasErr = item.errors && item.errors.length > 0;
            if (itemHasErr) {
                tr.classList.add('has-error');
            }

            var cat = item.category || 'DM';

            tr.innerHTML =
                '<td class="preview-row-num">' + (itIdx + 1) + '</td>' +
                '<td>' +
                    '<input type="text" class="preview-table-input preview-item-code" placeholder="[Auto]" value="' + escHtml(item.item_code || '') + '" style="font-family:monospace;font-size:0.78rem;">' +
                '</td>' +
                '<td>' +
                    '<textarea class="preview-item-desc" rows="1" placeholder="Enter description..." required>' + escHtml(item.item_description || '') + '</textarea>' +
                '</td>' +
                '<td>' +
                    '<select class="preview-table-input preview-item-cat">' +
                        '<option value="DM"' + (cat === 'DM' ? ' selected' : '') + '>DM</option>' +
                        '<option value="MDL"' + (cat === 'MDL' ? ' selected' : '') + '>MDL</option>' +
                        '<option value="Other supplies"' + (cat === 'Other supplies' ? ' selected' : '') + '>Other supplies</option>' +
                    '</select>' +
                '</td>' +
                '<td>' +
                    '<input type="text" class="preview-table-input preview-item-uom" list="uom-options-receiving" placeholder="UOM" value="' + escHtml(item.uom || '') + '">' +
                '</td>' +
                '<td>' +
                    '<input type="text" class="preview-table-input preview-item-lot" placeholder="Lot / Batch" value="' + escHtml(item.lot_number || '') + '">' +
                '</td>' +
                '<td>' +
                    '<div class="expiry-cell">' +
                        '<input type="date" class="preview-table-input preview-item-expiry" value="' + escHtml(cleanDateOrBlank(item.expiry_date)) + '">' +
                        '<label class="no-expiry-label">' +
                            '<input type="checkbox" class="preview-item-no-expiry" ' + (item.no_expiry ? 'checked' : '') + '>' +
                            '<span>N/A</span>' +
                        '</label>' +
                    '</div>' +
                '</td>' +
                '<td>' +
                    '<input type="number" min="1" class="preview-table-input preview-item-qty" required value="' + escHtml(item.quantity_received || 1) + '" style="font-weight:600;">' +
                '</td>' +
                '<td>' +
                    '<input type="number" step="0.01" class="preview-table-input preview-item-cost" placeholder="0.00" value="' + (item.unit_cost !== null && item.unit_cost !== undefined ? escHtml(item.unit_cost) : '') + '">' +
                '</td>' +
                '<td>' +
                    '<input type="text" class="preview-table-input preview-item-location" placeholder="Location" value="' + escHtml(item.location || '') + '">' +
                '</td>' +
                '<td>' +
                    '<input type="number" min="0" class="preview-table-input preview-item-reorder" placeholder="0" value="' + escHtml(item.reorder_level !== undefined ? item.reorder_level : 0) + '">' +
                '</td>' +
                '<td style="text-align:center;">' +
                    '<button type="button" class="remove-preview-row-btn" title="Remove this item row">✕</button>' +
                '</td>';

            // Auto-expand description on focus / click / input
            var descEl = tr.querySelector('.preview-item-desc');
            if (descEl) {
                function autoExp() {
                    descEl.classList.add('expanded');
                    descEl.style.whiteSpace = 'normal';
                    descEl.style.height = 'auto';
                    var scrollH = descEl.scrollHeight;
                    descEl.style.height = Math.max(36, Math.min(scrollH + 4, 180)) + 'px';
                    descEl.title = descEl.value || '';
                }
                function collExp() {
                    descEl.classList.remove('expanded');
                    descEl.style.whiteSpace = 'nowrap';
                    descEl.style.height = '36px';
                    descEl.title = descEl.value || '';
                    descEl.scrollTop = 0;
                }
                descEl.addEventListener('focus', autoExp);
                descEl.addEventListener('click', autoExp);
                descEl.addEventListener('input', autoExp);
                descEl.addEventListener('blur', collExp);
                descEl.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') e.preventDefault();
                });
                if (descEl.value) descEl.title = descEl.value;
            }

            // Remove item row listener
            var removeBtn = tr.querySelector('.remove-preview-row-btn');
            if (removeBtn) {
                removeBtn.addEventListener('click', function () {
                    var currentTbody = tr.closest('tbody');
                    tr.remove();
                    if (currentTbody) {
                        currentTbody.querySelectorAll('.preview-item-row').forEach(function (r, idx) {
                            var numTd = r.querySelector('.preview-row-num');
                            if (numTd) numTd.textContent = idx + 1;
                        });
                    }
                    updateSummaryCounts();
                });
            }

            // No Expiry checkbox listener
            var noExpiryCb = tr.querySelector('.preview-item-no-expiry');
            var expiryInp = tr.querySelector('.preview-item-expiry');
            if (noExpiryCb && expiryInp) {
                function togglePreviewExpiry() {
                    if (noExpiryCb.checked) {
                        expiryInp.disabled = true;
                        expiryInp.value = '';
                        expiryInp.style.opacity = '0.5';
                    } else {
                        expiryInp.disabled = false;
                        expiryInp.style.opacity = '1';
                    }
                }
                noExpiryCb.addEventListener('change', togglePreviewExpiry);
                togglePreviewExpiry();
            }

            return tr;
        }

        // ── NA date cleaner ──────────────────────────────────────────
        function cleanDateOrBlank(val) {
            if (!val) return '';
            var naValues = ['na', 'n/a', 'n.a.', 'n.a', 'none', '-', '--', 'nil', 'null'];
            if (naValues.indexOf(String(val).toLowerCase().trim()) !== -1) return '';
            return val;
        }

        // ── Preview-card custom autocomplete dropdown ────────────────
        function bindPreviewAutocomplete(input, dataList, dropdown, onSelect) {
            function showOptions(searchText) {
                dropdown.innerHTML = '';
                var searchLower = (searchText || '').toLowerCase().trim();
                var filtered = searchLower
                    ? dataList.filter(function(item) { return item.nameLower.indexOf(searchLower) !== -1; })
                    : dataList.slice(0, 40);

                if (filtered.length === 0) {
                    dropdown.style.display = 'none';
                    return;
                }

                filtered.forEach(function(item) {
                    var opt = document.createElement('div');
                    opt.style.cssText = 'padding:0.55rem 0.75rem;cursor:pointer;font-size:0.82rem;border-bottom:1px solid var(--border,#f0f0f0);color:var(--text,#1e293b);';
                    opt.textContent = item.name;
                    opt.addEventListener('mouseover', function() { this.style.background = 'var(--surface-raised,#f1f5f9)'; });
                    opt.addEventListener('mouseout',  function() { this.style.background = ''; });
                    opt.addEventListener('mousedown', function(e) {
                        e.preventDefault();
                        input.value = item.name;
                        dropdown.style.display = 'none';
                        if (onSelect) onSelect(item);
                    });
                    dropdown.appendChild(opt);
                });
                dropdown.style.display = 'block';
            }

            input.addEventListener('input',  function() { showOptions(this.value); });
            input.addEventListener('focus',  function() { showOptions(this.value); });
            input.addEventListener('blur',   function() { setTimeout(function() { dropdown.style.display = 'none'; }, 220); });
        }

        // ── Helper to update summary counts and badges ────────────────
        function updateSummaryCounts() {
            var cards = groupsContainer.querySelectorAll('.receiving-group-card');
            var totalCards = cards.length;
            var totalItems = 0;
            cards.forEach(function(c, cIdx) {
                var numRows = c.querySelectorAll('.preview-item-row').length;
                totalItems += numRows;
                var badge = c.querySelector('.group-item-count-badge');
                if (badge) badge.textContent = numRows + ' item' + (numRows === 1 ? '' : 's');
                var cardBadge = c.querySelector('.group-num-badge');
                if (cardBadge) cardBadge.textContent = 'Receiving #' + (cIdx + 1);
            });

            if (totalCards === 0) {
                resetState();
                return;
            }

            summaryTitleEl.innerHTML =
                '<span style="background:var(--primary,#2563eb);color:#fff;padding:0.2rem 0.65rem;border-radius:9999px;font-size:0.8rem;font-weight:700;">' +
                totalCards + ' Receiving' + (totalCards > 1 ? 's' : '') + ' Ready</span> ' +
                '<span style="font-size:0.9rem;font-weight:600;color:var(--text,#1e293b);">' +
                (totalCards > 1 ? 'editable preview per Purchase Order, ICS/PTR/RIS & Program' : 'editable preview') +
                '</span>';

            previewCountEl.innerHTML =
                'Total: <strong>' + totalItems + ' item' + (totalItems === 1 ? '' : 's') + '</strong> across <strong>' + totalCards + ' receiving' + (totalCards === 1 ? '' : 's') + '</strong>. All fields are editable for double checking.';

            importAllBtnText.textContent = 'Import All (' + totalCards + ' Receiving' + (totalCards > 1 ? 's' : '') + ', ' + totalItems + ' Items)';

            if (totalCards === 1) {
                confirmBtn.style.display = 'inline-flex';
                confirmBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Fill Form with This Receiving';
            } else {
                confirmBtn.style.display = 'inline-flex';
                confirmBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Fill Form with 1st Receiving';
            }
        }

        // ── Collect full payload from a single receiving card ────────
        function collectGroupPayload(card) {
            if (!card) return null;

            var poInp        = card.querySelector('.group-po-input');
            var supSelect    = card.querySelector('.group-supplier-select');
            var supCustomInp = card.querySelector('.group-supplier-custom');
            var icsInp       = card.querySelector('.group-ics-input');
            var docDateInp   = card.querySelector('.group-document-date');
            var dateRecInp   = card.querySelector('.group-date-received');
            var recByInp     = card.querySelector('.group-received-by');
            var progInp      = card.querySelector('.group-program-input');
            var coordInp     = card.querySelector('.group-coordinator');

            var supplierId = null;
            var supplierDealer = '';

            if (supSelect) {
                if (supSelect.value === '__custom__') {
                    supplierDealer = (supCustomInp && supCustomInp.value) ? supCustomInp.value.trim() : (supSelect.selectedOptions[0]?.textContent || '');
                } else if (supSelect.value) {
                    supplierId = supSelect.value;
                    supplierDealer = supSelect.selectedOptions[0] ? supSelect.selectedOptions[0].textContent.trim() : '';
                } else if (supCustomInp && supCustomInp.value.trim()) {
                    supplierDealer = supCustomInp.value.trim();
                }
            }

            var items = [];
            var rows = card.querySelectorAll('.preview-item-row');
            rows.forEach(function (tr) {
                var codeInp    = tr.querySelector('.preview-item-code');
                var descInp    = tr.querySelector('.preview-item-desc');
                var catInp     = tr.querySelector('.preview-item-cat');
                var uomInp     = tr.querySelector('.preview-item-uom');
                var lotInp     = tr.querySelector('.preview-item-lot');
                var expiryInp  = tr.querySelector('.preview-item-expiry');
                var noExpiryInp = tr.querySelector('.preview-item-no-expiry');
                var qtyInp     = tr.querySelector('.preview-item-qty');
                var costInp    = tr.querySelector('.preview-item-cost');
                var locInp     = tr.querySelector('.preview-item-location');
                var reorderInp = tr.querySelector('.preview-item-reorder');

                var desc = descInp ? descInp.value.trim() : '';
                if (desc === '') return;

                var noExpiry = noExpiryInp ? noExpiryInp.checked : false;

                items.push({
                    item_code:         codeInp ? codeInp.value.trim() : '',
                    item_description:  desc,
                    category:          catInp ? catInp.value : 'DM',
                    uom:               uomInp ? uomInp.value.trim() : '',
                    lot_number:        lotInp ? lotInp.value.trim() : '',
                    expiry_date:       noExpiry ? '' : (expiryInp ? expiryInp.value : ''),
                    no_expiry:         noExpiry,
                    quantity_received: qtyInp ? (parseInt(qtyInp.value, 10) || 1) : 1,
                    unit_cost:         costInp && costInp.value !== '' ? parseFloat(costInp.value) : null,
                    location:          locInp ? locInp.value.trim() : '',
                    reorder_level:     reorderInp && reorderInp.value !== '' ? parseInt(reorderInp.value, 10) : 0,
                });
            });

            return {
                po_number:           poInp ? poInp.value.trim() : '',
                supplier_id:         supplierId,
                supplier_dealer:     supplierDealer,
                ics_ptr_ris:         icsInp ? icsInp.value.trim() : '',
                document_date:       docDateInp ? docDateInp.value : '',
                date_received:       dateRecInp && dateRecInp.value ? dateRecInp.value : '{{ now()->toDateString() }}',
                received_by:         recByInp ? recByInp.value.trim() : '',
                stock_keeping_unit:  progInp ? progInp.value.trim() : '',
                program_coordinator: coordInp ? coordInp.value.trim() : '',
                items:               items,
            };
        }

        // ── "Fill Form with Specific Receiving Card" helper ──────────
        function fillFormWithGroupCard(card) {
            var payload = collectGroupPayload(card);
            if (!payload) return;
            if (!payload.items || !payload.items.length) {
                alert('This receiving does not have any items with a description to fill into the form.');
                return;
            }

            var setVal = function(name, val) {
                var inp = document.querySelector('#receivingForm [name="' + name + '"]');
                if (inp) {
                    inp.value = (val !== null && val !== undefined) ? val : '';
                    inp.dispatchEvent(new Event('input', { bubbles: true }));
                    inp.dispatchEvent(new Event('change', { bubbles: true }));
                }
            };

            setVal('po_number',           payload.po_number);
            setVal('ics_ptr_ris',         payload.ics_ptr_ris);
            setVal('document_date',       payload.document_date);
            setVal('date_received',       payload.date_received || '{{ now()->toDateString() }}');
            setVal('received_by',         payload.received_by);
            setVal('stock_keeping_unit',  payload.stock_keeping_unit);
            setVal('program_coordinator', payload.program_coordinator);

            // Auto-select matching supplier if available
            var supSelect = document.querySelector('#receivingForm select[name="supplier_id"]');
            if (supSelect) {
                if (payload.supplier_id) {
                    supSelect.value = payload.supplier_id;
                    supSelect.dispatchEvent(new Event('change', { bubbles: true }));
                } else if (payload.supplier_dealer) {
                    var needle = payload.supplier_dealer.toLowerCase().trim();
                    for (var s = 0; s < supSelect.options.length; s++) {
                        var opt = supSelect.options[s];
                        var optText = opt.text.toLowerCase().trim();
                        if (opt.value && (optText === needle || (needle.length > 2 && optText.includes(needle)) || (optText.length > 2 && needle.includes(optText)))) {
                            supSelect.value = opt.value;
                            supSelect.dispatchEvent(new Event('change', { bubbles: true }));
                            break;
                        }
                    }
                }
            }

            var container = document.getElementById('receiving-items');
            var addBtn    = document.getElementById('add-receiving-item-button');
            var allRows   = container.querySelectorAll('.receiving-item-row');

            // Remove all rows except the first, then clear the first
            allRows.forEach(function (r, i) { if (i > 0) r.remove(); });
            var firstRow = container.querySelector('.receiving-item-row');
            if (firstRow) clearRow(firstRow);

            // Populate rows
            payload.items.forEach(function (rowData, i) {
                var targetRow;
                if (i === 0) {
                    targetRow = container.querySelector('.receiving-item-row');
                } else {
                    if (addBtn) addBtn.click();
                    var current = container.querySelectorAll('.receiving-item-row');
                    targetRow   = current[current.length - 1];
                }
                if (targetRow) fillRow(targetRow, rowData);
            });

            // Update next code sequence based on imported items so subsequent manual "Add Item" won't collide
            if (typeof recalcNextSeq === 'function') {
                recalcNextSeq();
            }

            // Collapse the panel and scroll to the form
            panelBody.style.display = 'none';
            document.getElementById('receivingForm').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        // ── "Fill Form with 1st Receiving" button ───────────────────
        confirmBtn.addEventListener('click', function () {
            var firstCard = groupsContainer.querySelector('.receiving-group-card');
            if (firstCard) {
                fillFormWithGroupCard(firstCard);
            }
        });

        // ── "Import All Receivings Directly" button ──────────────────
        importAllBtn.addEventListener('click', function () {
            var cards = groupsContainer.querySelectorAll('.receiving-group-card');
            if (!cards.length) return;

            var payloadGroups = [];
            var totalItemsCount = 0;

            for (var c = 0; c < cards.length; c++) {
                var payload = collectGroupPayload(cards[c]);
                if (payload && payload.items && payload.items.length > 0) {
                    payloadGroups.push(payload);
                    totalItemsCount += payload.items.length;
                }
            }

            if (payloadGroups.length === 0) {
                alert('No valid items found across any receiving groups. Please make sure item descriptions are filled.');
                return;
            }

            var confirmMsg = 'You are about to import ' + payloadGroups.length + ' separate receiving(s) with ' + totalItemsCount + ' total item(s) directly into the inventory system.\n\n' +
                'Do you want to proceed and save now?';

            if (!confirm(confirmMsg)) return;

            // Show loading state
            importAllBtn.disabled = true;
            confirmBtn.disabled   = true;
            loadingEl.innerHTML   =
                '<div style="display:inline-block;width:20px;height:20px;border:3px solid var(--border,#e2e8f0);border-top-color:var(--primary,#2563eb);border-radius:50%;animation:spin 0.7s linear infinite;vertical-align:middle;margin-right:0.5rem;"></div>' +
                'Saving ' + payloadGroups.length + ' receiving(s) and updating inventory stock, please wait…';
            loadingEl.style.display = 'block';
            globalErr.style.display = 'none';

            var tokenInput = document.querySelector('#receivingForm input[name="_token"]');
            var token = tokenInput ? tokenInput.value : '';

            fetch(bulkStoreUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    groups: payloadGroups,
                    _token: token,
                }),
            })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { ok: res.ok, data: data };
                });
            })
            .then(function (result) {
                loadingEl.style.display = 'none';
                importAllBtn.disabled   = false;
                confirmBtn.disabled     = false;

                if (!result.ok || !result.data.success) {
                    var msg = escHtml(result.data.message || 'Bulk import failed.');
                    globalErr.innerHTML     = '<strong>Import Error:</strong> ' + msg;
                    globalErr.style.display = 'block';
                    return;
                }

                // Redirect to receivings list upon successful bulk save!
                if (result.data.redirect_url) {
                    window.location.href = result.data.redirect_url;
                } else {
                    window.location.href = '{{ route("receivings.index") }}';
                }
            })
            .catch(function (err) {
                loadingEl.style.display = 'none';
                importAllBtn.disabled   = false;
                confirmBtn.disabled     = false;
                globalErr.textContent   = 'Network error while saving: ' + err.message;
                globalErr.style.display = 'block';
            });
        });

        function clearRow(row) {
            ['.item-code-input', '.item-description-input', '.item-uom-input',
             '.item-lot-input', '.item-expiry-input', '.item-quantity-input',
             '.item-unit-cost-input', '.item-location-input'].forEach(function (cls) {
                var el = row.querySelector(cls);
                if (el) el.value = '';
            });
            var rl = row.querySelector('.item-reorder-level-input');
            if (rl) rl.value = '0';
            var ci = row.querySelector('.item-code-input');
            if (ci) ci.dataset.generated = 'false';
        }

        function fillRow(row, data) {
            function set(cls, val) {
                var el = row.querySelector(cls);
                if (el) el.value = (val !== null && val !== undefined) ? val : '';
            }

            var codeInput = row.querySelector('.item-code-input');
            if (codeInput) {
                var codeVal = (data.item_code !== null && data.item_code !== undefined) ? String(data.item_code).trim() : '';
                if (codeVal !== '') {
                    codeInput.value = codeVal;
                }
                // Crucial: mark as not generated so selecting a program doesn't overwrite imported product codes
                codeInput.dataset.generated = 'false';
            }

            set('.item-description-input',  data.item_description);
            var descInput = row.querySelector('.item-description-input');
            if (descInput) {
                descInput.title = data.item_description || '';
            }
            set('.item-uom-input',           data.uom);
            set('.item-lot-input',           data.lot_number);
            set('.item-expiry-input',        data.expiry_date);
            set('.item-quantity-input',      data.quantity_received);
            set('.item-unit-cost-input',     data.unit_cost);
            set('.item-location-input',      data.location);
            set('.item-reorder-level-input', data.reorder_level !== undefined ? data.reorder_level : 0);

            var catSel = row.querySelector('.item-category-input');
            if (catSel && data.category) catSel.value = data.category;
        }

        // ── "Clear" button ───────────────────────────────────────────
        cancelBtn.addEventListener('click', function () {
            resetState();
            fileInput.value                = '';
            selectedFileNameEl.textContent = '';
        });

        // ── Helpers ──────────────────────────────────────────────────
        function escHtml(str) {
            return String(str)
                .replace(/&/g,  '&amp;')
                .replace(/</g,  '&lt;')
                .replace(/>/g,  '&gt;')
                .replace(/"/g,  '&quot;');
        }

        // Ensure @keyframes spin exists (used by the loading spinner)
        if (!document.getElementById('importSpinStyle')) {
            var s = document.createElement('style');
            s.id  = 'importSpinStyle';
            s.textContent = '@keyframes spin { to { transform: rotate(360deg); } }';
            document.head.appendChild(s);
        }
    })();
    // ════════════════════════════════════════════════════════════════
    // END EXCEL IMPORT PANEL
    // ════════════════════════════════════════════════════════════════
    </script>

    @endpush
@endsection
