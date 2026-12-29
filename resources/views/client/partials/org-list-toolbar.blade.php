{{--
    Search, filters and the Table / Cards switch of the Department and Designation pages.
    Works on every `.js-org-item` inside #orgList (see `data-*` there); script: public/assets/js/org-list.js.
    $label (e.g. "Departments"), $total, $searchHint, $withHead (bool), $withCards (default true; false = table only)
--}}
<style>
    .org-view-switch .btn { width: 34px; height: 34px; padding: 0; display: inline-flex; align-items: center; justify-content: center;
        background: #fff; border: 1.5px solid #e2e8f0; color: #64748b; }
    .org-view-switch .btn.active { background: #0D6EFD; border-color: #0D6EFD; color: #fff; }
    #orgList th button { all: unset; cursor: pointer; white-space: nowrap; }
    #orgList th button:focus-visible { outline: 2px solid #0D6EFD; outline-offset: 2px; border-radius: 3px; }
    #orgList th button::after { content: '↕'; margin-left: 4px; opacity: .35; }
    #orgList th[aria-sort="ascending"] button::after { content: '↑'; opacity: 1; color: #0D6EFD; }
    #orgList th[aria-sort="descending"] button::after { content: '↓'; opacity: 1; color: #0D6EFD; }
    #orgList td { font-size: 12px; vertical-align: middle; }
    #orgList .org-name { font-weight: 600; color: #0f172a; }
    #orgList .org-desc { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #475569; }
    #orgList .org-actions { display: inline-flex; gap: 5px; }
</style>
<div class="filter-wrapper mb-3" id="orgToolbar">
    <div class="filter-header">
        <div class="filter-title"><i class="feather-filter"></i> Filter {{ $label }}
            <span id="orgCount" aria-live="polite">{{ $total }} of {{ $total }}</span></div>
    </div>
    <div class="filter-row">
        <div class="filter-item search">
            <div class="search-wrapper">
                <i class="feather-search"></i>
                <input type="text" class="form-control" data-org-filter="search" placeholder="{{ $searchHint }}" aria-label="Search {{ strtolower($label) }}" autocomplete="off">
            </div>
        </div>
        <div class="filter-item">
            <select class="filter-select" data-org-filter="status" aria-label="Status">
                <option value="">All Status</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
        </div>
        @if ($withHead)
            <div class="filter-item">
                <select class="filter-select" data-org-filter="head" aria-label="Department head">
                    <option value="">Any Head</option>
                    <option value="1">Has a Head</option>
                    <option value="0">No Head</option>
                </select>
            </div>
        @endif
        <div class="filter-item">
            <select class="filter-select" data-org-filter="staffed" aria-label="Employees">
                <option value="">Any Employees</option>
                <option value="1">With Employees</option>
                <option value="0">No Employees</option>
            </select>
        </div>
        <div class="filter-item" style="min-width: auto;">
            <button type="button" class="reset-btn" id="orgReset" title="Reset filters" aria-label="Reset filters"><i class="feather-refresh-cw"></i></button>
        </div>
        @if ($withCards ?? true)
        <div class="filter-item" style="min-width: auto;">
            <div class="btn-group org-view-switch" role="group" aria-label="View">
                <button type="button" class="btn active" data-org-view="table" title="Table view" aria-label="Table view" aria-pressed="true"><i class="feather-list"></i></button>
                <button type="button" class="btn" data-org-view="cards" title="Card view" aria-label="Card view" aria-pressed="false"><i class="feather-grid"></i></button>
            </div>
        </div>
        @endif
    </div>
</div>
