{{-- Multi-select of people inside a popup: <div class="people-select"><select multiple>…; option look: .emp-opt --}}
@once
    <style>
        .people-select .select2-container { width: 100% !important; }
        .people-select .select2-container .select2-selection--multiple { height: auto !important; max-height: 130px; overflow-y: auto; }
        /* counted in the box height, so the chosen names stay in view */
        .people-select .select2-container .select2-selection--multiple .select2-search--inline { float: none; display: block; height: 28px; }
        .emp-opt .org-now { color: #b45309; }
    </style>
@endonce
