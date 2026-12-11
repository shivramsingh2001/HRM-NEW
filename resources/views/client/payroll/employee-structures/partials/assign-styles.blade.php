{{-- Styles for partials/assign-fields (scoped to .payroll-assign-fields). --}}
<style>
    .payroll-assign-fields .form-section { background: #fbfcfe; border: 1px solid #eaeef5; border-radius: 8px; padding: 10px; margin-bottom: 8px; }
    .payroll-assign-fields .form-section h6 { font-size: 10px; font-weight: 700; color: #1a2236; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 6px; }
    .payroll-assign-fields label { font-size: 10.5px; font-weight: 600; margin-bottom: 2px; }
    .payroll-assign-fields .form-control { font-size: 10.5px; padding: 4px 8px; height: auto; }
    .payroll-assign-fields .row > [class*="col-"] { margin-bottom: 4px !important; }
    .payroll-assign-fields .component-row { display: flex; align-items: center; gap: 8px; padding: 5px 0; border-bottom: 1px solid #f4f6fb; }
    .payroll-assign-fields .component-row:last-child { border-bottom: none; }
    .payroll-assign-fields .component-row .comp-name { flex: 1; font-size: 11.5px; font-weight: 600; }
    .payroll-assign-fields .component-row .method-field select { font-size: 10px; padding: 3px 6px; height: auto; width: 105px; }
    .payroll-assign-fields .component-row .value-field input { font-size: 10.5px; padding: 3px 8px; height: auto; width: 115px; }
    .payroll-assign-fields .component-row-locked { opacity: .45; }
    .payroll-assign-fields .component-row-locked .comp-name::after { content: ' (not in this structure)'; font-weight: 400; font-size: 9.5px; color: #9aa1b1; }
    .payroll-assign-fields .base-components-row {
        display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px;
        padding: 4px 0 8px 26px; margin-top: -4px; border-bottom: 1px solid #f4f6fb;
    }
    .payroll-assign-fields .base-components-label { font-size: 9px; font-weight: 600; color: var(--gray-500); text-transform: uppercase; }
    .payroll-assign-fields .base-comp-check {
        display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 400;
        background: #eef2ff; border: 1px solid #dbe2fb; border-radius: 999px; padding: 2px 8px; cursor: pointer;
    }
    .payroll-assign-fields .base-comp-check input { margin: 0; }
    .payroll-assign-fields #componentsTotalNotice { color: var(--gray-600); }
    .payroll-assign-fields #componentsTotalNotice.components-over-budget { color: var(--danger); }
</style>
