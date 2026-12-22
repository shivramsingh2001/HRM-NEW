{{--
    "Expense details" side drawer for Team Expenses (view-all): opened by the eye icon
    (.view-expense-details) of a row, which carries every field as JSON in data-details —
    App\Support\ExpenseDetails::for($expense) for a single expense, ::forClaim($group) for a
    multi-line claim (GRP-…). Same layout for both: header (employee, code, status), summary tiles
    (claimed / paid / balance / expenses), claim info, then one card per expense with its type, km,
    amount, receipts, approval, and payments. Read-only — approve / reject stay in the row.
    Everything is written with textContent (never HTML). Place inside @section('create-modal').
--}}
<x-ui.drawer id="expenseDetailsDrawer" title="Expense details" subtitle="Everything about this expense" width="560px">
    <div class="exd">
        <div class="exd-head">
            <div class="exd-avatar"></div>
            <div class="exd-who">
                <div class="exd-name"></div>
                <div class="exd-email"></div>
            </div>
            <div class="exd-codebox">
                <div class="exd-code"></div>
                <span class="badge exd-status"></span>
            </div>
        </div>
        <div class="exd-flags"></div>

        <div class="exd-tiles">
            <div class="exd-tile"><div class="exd-tile-label">Claimed</div><div class="exd-tile-value exd-claimed"></div></div>
            <div class="exd-tile"><div class="exd-tile-label">Paid</div><div class="exd-tile-value exd-paid text-success"></div></div>
            <div class="exd-tile"><div class="exd-tile-label">Balance</div><div class="exd-tile-value exd-balance text-danger"></div></div>
            <div class="exd-tile exd-tile-count"><div class="exd-tile-label">Expenses</div><div class="exd-tile-value exd-count"></div></div>
        </div>

        <div class="exd-grid"></div>
        <div class="exd-desc-wrap">
            <div class="exd-label">Description</div>
            <div class="exd-desc"></div>
        </div>

        <div class="exd-section-title"><span class="exd-lines-title"></span></div>
        <div class="exd-lines"></div>
    </div>
</x-ui.drawer>

<style>
    .exd { font-size: 12px; color: #334155; }
    .exd-head { display: flex; align-items: center; gap: 10px; padding-bottom: 10px; border-bottom: 1px solid #e2e8f0; }
    .exd-avatar { width: 40px; height: 40px; border-radius: 50%; background: #EFF6FF; color: #0D6EFD; font-weight: 700;
        display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .exd-who { flex: 1; min-width: 0; }
    .exd-name { font-size: 13.5px; font-weight: 700; color: #0f172a; }
    .exd-email { font-size: 11.5px; color: #64748b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .exd-codebox { text-align: right; }
    .exd-code { font-size: 13px; font-weight: 700; color: #0D6EFD; margin-bottom: 3px; }
    .exd-flags { margin-top: 8px; }
    .exd-flags:empty { display: none; }
    .exd .badge { font-size: 10px; font-weight: 600; }
    .exd-flags .badge, .exd-card-flags .badge { margin: 0 4px 4px 0; }
    .exd-tiles { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 12px 0; }
    .exd-tiles.no-count { grid-template-columns: repeat(3, 1fr); }
    .exd-tiles.no-count .exd-tile-count { display: none; }
    .exd-tile { background: #F8FAFC; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; }
    .exd-tile-label { font-size: 10.5px; color: #64748b; text-transform: uppercase; letter-spacing: .3px; }
    .exd-tile-value { font-size: 14px; font-weight: 700; color: #0f172a; }
    .exd-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px; }
    .exd-label { font-size: 10.5px; color: #64748b; text-transform: uppercase; letter-spacing: .3px; }
    .exd-value { font-weight: 600; color: #0f172a; word-break: break-word; }
    .exd-desc-wrap { margin-top: 10px; }
    .exd-desc { background: #F8FAFC; border-radius: 6px; padding: 8px 10px; white-space: pre-wrap; word-break: break-word; }
    .exd-section-title { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: .4px; margin: 14px 0 6px; }
    .exd-card { border: 1px solid #e2e8f0; border-left: 3px solid #0D6EFD; border-radius: 8px; padding: 10px 12px; margin-bottom: 10px; }
    .exd-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
    .exd-card-no { font-size: 11px; color: #64748b; font-weight: 600; }
    .exd-card-type { font-size: 13px; font-weight: 700; color: #0f172a; }
    .exd-card-amount { font-size: 15px; font-weight: 700; color: #0D6EFD; text-align: right; white-space: nowrap; }
    .exd-card-meta { font-size: 11.5px; color: #64748b; margin-top: 2px; }
    .exd-card-km { color: #0B5ED7; font-weight: 600; }
    .exd-card-desc { margin-top: 6px; white-space: pre-wrap; word-break: break-word; }
    .exd-card-flags { margin-top: 6px; }
    .exd-card-flags:empty { display: none; }
    .exd-kv { width: 100%; border-collapse: collapse; margin-top: 6px; }
    .exd-kv td { padding: 4px 0; border-top: 1px dashed #e2e8f0; vertical-align: top; }
    .exd-kv td:first-child { width: 34%; color: #64748b; padding-right: 8px; }
    .exd-kv td:last-child { color: #0f172a; font-weight: 500; white-space: pre-wrap; word-break: break-word; }
    .exd-sub { font-size: 10.5px; font-weight: 700; color: #475569; text-transform: uppercase; margin-top: 8px; }
    .exd-pay { display: flex; justify-content: space-between; gap: 8px; padding: 4px 0; border-top: 1px dashed #e2e8f0; }
    .exd-receipts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
    .exd-receipts a { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #e2e8f0; border-radius: 6px;
        padding: 3px 8px 3px 3px; color: #334155; text-decoration: none; max-width: 100%; background: #fff; }
    .exd-receipts a:hover { border-color: #0D6EFD; color: #0D6EFD; }
    .exd-receipts img { width: 38px; height: 38px; object-fit: cover; border-radius: 4px; }
    .exd-receipts i { font-size: 16px; padding: 0 4px 0 6px; }
    .exd-receipts span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 150px; }
    .exd-muted { color: #94a3b8; }
    @media (max-width: 575px) { .exd-tiles { grid-template-columns: repeat(2, 1fr); } .exd-grid { grid-template-columns: 1fr; } }
</style>

<script>
    /* Fill the details drawer from the clicked row's data-details (text only — never HTML). */
    (function () {
        function el(tag, cls, text) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined && text !== null) n.textContent = text;
            return n;
        }
        function badge(text, cls) { return el('span', 'badge ' + (cls || 'bg-secondary'), text); }
        function kvTable(rows) {
            var t = el('table', 'exd-kv'), b = el('tbody');
            rows.forEach(function (r) {
                if (r[1] === null || r[1] === undefined || r[1] === '') return;
                var tr = el('tr');
                tr.appendChild(el('td', '', r[0]));
                tr.appendChild(el('td', '', r[1]));
                b.appendChild(tr);
            });
            t.appendChild(b);
            return b.children.length ? t : null;
        }
        function receipts(list) {
            var box = el('div', 'exd-receipts');
            (list || []).forEach(function (r) {
                if (!r.url) return;
                var a = el('a');
                a.href = r.url; a.target = '_blank'; a.rel = 'noopener'; a.title = r.name;
                if (r.is_image) { var img = el('img'); img.src = r.url; img.alt = r.name; a.appendChild(img); }
                else a.appendChild(el('i', 'feather-file-text'));
                a.appendChild(el('span', '', r.name));
                box.appendChild(a);
            });
            if (!box.children.length) box.appendChild(el('span', 'exd-muted', 'No receipts attached.'));
            return box;
        }
        function card(l) {
            var c = el('div', 'exd-card');
            var head = el('div', 'exd-card-head'), left = el('div');
            var no = el('div', 'exd-card-no', l.number + ' ');
            no.appendChild(badge(l.status, l.status_class));
            left.appendChild(no);
            left.appendChild(el('div', 'exd-card-type', l.type));
            var meta = el('div', 'exd-card-meta', l.date || '');
            if (l.km) { meta.appendChild(document.createTextNode(' · ')); meta.appendChild(el('span', 'exd-card-km', l.km)); }
            left.appendChild(meta);
            head.appendChild(left);
            head.appendChild(el('div', 'exd-card-amount', l.amount));
            c.appendChild(head);

            var flags = el('div', 'exd-card-flags');
            (l.flags || []).forEach(function (f) { flags.appendChild(badge(f.text, f.cls)); });
            c.appendChild(flags);
            if (l.description) c.appendChild(el('div', 'exd-card-desc', l.description));

            var approval = kvTable([
                ['Approved by', l.approved], ['Approval remarks', l.approval_remarks],
                ['Rejected by', l.rejected], ['Rejection reason', l.rejection_reason],
                ['Withdrawn', l.withdrawn_reason], ['Paid so far', l.paid],
            ]);
            if (approval) c.appendChild(approval);

            if ((l.payments || []).length) {
                c.appendChild(el('div', 'exd-sub', 'Payments'));
                l.payments.forEach(function (p) {
                    var row = el('div', 'exd-pay');
                    row.appendChild(el('span', '', [p.date, p.mode, p.reference ? 'Ref ' + p.reference : null].filter(Boolean).join(' · ')));
                    row.appendChild(el('strong', '', p.amount));
                    c.appendChild(row);
                });
            }
            c.appendChild(el('div', 'exd-sub', 'Receipts'));
            c.appendChild(receipts(l.receipts));
            return c;
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.view-expense-details');
            if (!btn) return;
            var d;
            try { d = JSON.parse(btn.getAttribute('data-details') || '{}'); } catch (err) { return; }
            var drawer = document.getElementById('expenseDetailsDrawer');
            var q = function (sel) { return drawer.querySelector(sel); };
            var isClaim = d.kind === 'claim', emp = d.employee || {}, tot = d.totals || {};

            var title = document.getElementById('expenseDetailsDrawerLabel');
            if (title) title.textContent = isClaim ? 'Claim details' : 'Expense details';
            var sub = document.getElementById('expenseDetailsDrawerSubtitle');
            if (sub) sub.textContent = isClaim ? 'One claim with ' + tot.count + ' expenses' : 'Everything about this expense';

            q('.exd-avatar').textContent = emp.initials || '';
            q('.exd-name').textContent = (emp.name || '') + (emp.code ? ' (' + emp.code + ')' : '');
            q('.exd-email').textContent = emp.email || '';
            q('.exd-code').textContent = d.code || '';
            var st = q('.exd-status');
            st.className = 'badge exd-status ' + (d.status_class || 'bg-secondary');
            st.textContent = d.status || '';

            var flags = q('.exd-flags');
            flags.innerHTML = '';
            if (d.raised_by) flags.appendChild(badge('Raised by ' + d.raised_by + ' on behalf', 'bg-soft-primary text-primary'));

            q('.exd-claimed').textContent = tot.claimed || '';
            q('.exd-paid').textContent = tot.paid || '';
            q('.exd-balance').textContent = tot.balance || '';
            q('.exd-count').textContent = tot.count || '';
            q('.exd-tiles').classList.toggle('no-count', !isClaim);

            var grid = q('.exd-grid');
            grid.innerHTML = '';
            [['Requirement', d.requirement], [isClaim ? 'Dates' : 'Date', d.date], ['Project', d.project || 'None'],
             ['Submitted', d.submitted_at]].forEach(function (r) {
                if (!r[1]) return;
                var cell = el('div');
                cell.appendChild(el('div', 'exd-label', r[0]));
                cell.appendChild(el('div', 'exd-value', r[1]));
                grid.appendChild(cell);
            });

            // A single expense's description is shown on its card; a claim's shared one up here.
            q('.exd-desc-wrap').style.display = isClaim && d.description ? '' : 'none';
            q('.exd-desc').textContent = isClaim ? (d.description || '') : '';

            q('.exd-lines-title').textContent = isClaim ? 'Expenses in this claim (' + (d.lines || []).length + ')' : 'Expense';
            var lines = q('.exd-lines');
            lines.innerHTML = '';
            (d.lines || []).forEach(function (l) {
                if (!isClaim && !l.description) l.description = 'No description';
                lines.appendChild(card(l));
            });

            bootstrap.Offcanvas.getOrCreateInstance(drawer).show();
        });
    })();
</script>
