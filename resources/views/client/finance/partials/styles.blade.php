<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
<style>
    .fin-stats { grid-template-columns: repeat(4, 1fr); }
    @media (max-width: 768px) { .fin-stats { grid-template-columns: repeat(2, 1fr); } }
    .fin-table th, .fin-table td { font-size: 12px; padding: 8px 10px; vertical-align: middle; }
    .fin-table .fin-name { font-weight: 600; color: #0f172a; }
    .fin-sub { font-size: 11px; color: #64748b; }
    .fin-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .fin-badge { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; }
    .fin-in_review { background: #eff6ff; color: #0b5ed7; }
    .fin-on_hold { background: #fef3c7; color: #92400e; }
    .fin-ready { background: #ede9fe; color: #5b21b6; }
    .fin-settled { background: #dcfce7; color: #166534; }
    .fin-reversed { background: #fee2e2; color: #991b1b; }
    .fin-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 14px; border-bottom: 1px solid #e5e7eb; }
    .fin-bar .fin-count { font-size: 12px; font-weight: 600; margin-right: auto; }
    .fin-struck { color: #94a3b8; text-decoration: line-through; }
    .fin-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; }
    .fin-facts dt { font-size: 11px; color: #64748b; font-weight: 500; }
    .fin-facts dd { font-size: 13px; color: #0f172a; font-weight: 600; margin: 0; overflow-wrap: anywhere; }
    .fin-events { list-style: none; margin: 0; padding: 0; }
    .fin-events li { font-size: 12px; padding: 8px 0; border-bottom: 1px solid #f1f5f9; }
</style>
