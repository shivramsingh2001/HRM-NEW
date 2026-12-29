/*
 * Employee page: row selection (#ltBulkBar) and the bulk edit popup (#bulkEditModal,
 * client/user/partials/bulk-edit). Employees are sent 100 at a time, one field per save.
 */
(function () {
    const CHUNK = 100;
    const KEEP = 'employeeBulkSelection'; // ticked ids, kept while moving between pages / filters of this list
    const selected = new Set();
    const $id = id => document.getElementById(id);
    const rows = () => [...document.querySelectorAll('.lt-row-sel')];
    const people = n => n + (n === 1 ? ' Employee' : ' Employees');

    /* The ticked employees of this page: tracking and push-to-device work on these. */
    window.ltSelectedIds = () => rows().filter(c => c.checked).map(c => c.value);
    window.ltClearSelection = function () { selected.clear(); refresh(); };

    function remember() {
        try { sessionStorage.setItem(KEEP, JSON.stringify([...selected])); } catch (e) { /* the selection is only a convenience */ }
    }

    /* Only when this list opened itself (next page, filter, reload): coming from any other page starts empty. */
    function recall() {
        const type = (performance.getEntriesByType('navigation')[0] || {}).type;
        let fromList = false;
        try {
            const from = new URL(document.referrer);
            fromList = from.origin === location.origin && from.pathname === location.pathname;
        } catch (e) { /* no referrer */ }
        if (type !== 'reload' && !(type === 'navigate' && fromList)) return;
        try { JSON.parse(sessionStorage.getItem(KEEP) || '[]').forEach(id => selected.add(String(id))); } catch (e) { /* no storage */ }
    }

    function refresh() {
        remember();
        const boxes = rows(), bar = $id('ltBulkBar'), all = $id('ltSelectAll');
        boxes.forEach(c => { c.checked = selected.has(c.value); });
        const onPage = boxes.filter(c => c.checked).length;
        if (all) {
            all.checked = boxes.length > 0 && onPage === boxes.length;
            all.indeterminate = onPage > 0 && !all.checked;
        }
        if (!bar) return;
        bar.classList.toggle('d-none', selected.size === 0);
        bar.classList.toggle('d-flex', selected.size > 0);
        const elsewhere = selected.size - onPage;
        $id('ltBulkCount').textContent = selected.size + ' selected' + (elsewhere ? ' (' + elsewhere + ' on other pages)' : '');
        const matching = $id('beSelectMatching');
        if (matching) matching.classList.toggle('d-none', !(all && all.checked) || selected.size >= Number(matching.dataset.total));
        bar.querySelectorAll('.js-page-only').forEach(b => {
            b.disabled = selected.size > onPage;
            b.title = b.disabled ? 'Works only on the employees ticked on this page' : '';
        });
    }

    async function send(url, body) {
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: body ? JSON.stringify(body) : undefined,
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok || !json.status) {
            throw new Error(json.errors ? Object.values(json.errors)[0][0] : (response.status === 419 ? 'Your session has ended. Reload the page.' : json.message || 'Something went wrong. Please try again.'));
        }
        return json;
    }

    window.employeeSend = send; // also used by assign-reportees.js

    async function selectMatching(button) {
        button.disabled = true;
        try {
            const query = new URLSearchParams(location.search);
            query.delete('page');
            (await send(button.dataset.url + '?' + query)).ids.forEach(id => selected.add(String(id)));
            refresh();
        } catch (e) {
            toastr.error(e.message);
        }
        button.disabled = false;
    }

    // ------------------------------------------------------------- download

    /* Ticked employees, or everyone matching the filters — not only this page. */
    window.exportEmployees = function (format, withPrivate) {
        const f = $id('employeeExportForm');
        f.elements.format.value = format;
        f.elements.private.value = withPrivate ? 1 : 0;
        f.elements.user_ids.value = [...selected].join(',');
        f.submit();
        toastr.info('Preparing the file…');
    };

    function bindExport() {
        const popup = $id('employeeExportModal');
        if (!popup) return;
        popup.addEventListener('show.bs.modal', () => {
            const who = popup.querySelector('.js-export-who'), total = Number(who.dataset.total);
            who.textContent = selected.size ? people(selected.size) + ' (selected)' : 'All ' + people(total) + ' matching the filters';
            $id('employeeExportPrivate').checked = false;
        });
        $id('employeeExportFull').addEventListener('click', () => {
            window.exportEmployees('full', $id('employeeExportPrivate').checked);
            bootstrap.Modal.getInstance(popup).hide();
        });
    }

    // ---------------------------------------------------------------- popup

    let modal, form, action, ids = [], opened = 0, saving = false, changed = false;
    const field = name => form.querySelector(`[name="${name}"]`);
    const picked = name => $(field(name)).val() || [];
    const mode = name => form.querySelector(`[name="${name}"]:checked`).value;
    const show = (element, on) => element.classList.toggle('d-none', !on);
    const closeButton = (text, main) => {
        const button = form.querySelector('.js-be-close');
        button.textContent = text;
        button.classList.toggle('btn-primary', main);
        button.classList.toggle('btn-modal-cancel', !main);
    };
    const dateBoxes = () => [...form.querySelectorAll('.js-be-date')];

    function open(button) {
        action = button.dataset.bulkEdit;
        ids = [...selected];
        changed = false;
        opened++;
        form.reset();
        $(form).find('.js-be-multi, .js-be-single').val(null).trigger('change');
        form.querySelectorAll('[data-be]').forEach(e => show(e, e.dataset.be === action));
        show(form.querySelector('.js-be-form'), true);
        show(form.querySelector('.js-be-result'), false);
        show(form.querySelector('.js-be-save'), true);
        closeButton('Cancel', false);
        form.querySelector('.js-be-save').textContent = 'Update ' + people(ids.length);
        $id('bulkEditTitle').textContent = 'Update ' + button.textContent.trim();
        locationMode();
        bootstrap.Modal.getOrCreateInstance(modal).show();
        loadCurrent(opened);
    }

    async function loadCurrent(turn) {
        const list = form.querySelector('.js-be-current'), more = form.querySelector('.js-be-more');
        list.textContent = '';
        list.append(line('Loading…', ''));
        more.textContent = ids.length > CHUNK ? `First ${CHUNK} of ${ids.length} shown.` + (action === 'joining_date' ? ' Set the same date for everyone, or choose fewer employees to set each date.' : '') : '';
        try {
            const { employees } = await send(modal.dataset.valuesUrl, { action: action, user_ids: ids.slice(0, CHUNK) });
            if (turn !== opened) return; // another popup was opened meanwhile
            list.textContent = '';
            const each = action === 'joining_date' && ids.length <= CHUNK;
            employees.forEach(e => list.append(line(e.name, each ? dateBox(e) : e.current, e.employee_id)));
        } catch (e) {
            if (turn !== opened) return;
            list.textContent = '';
            list.append(line('Could not load the current values.', ''));
        }
    }

    /* Built with textContent, so a name can never be read as HTML. */
    function line(name, value, code) {
        const row = document.createElement('div'), left = document.createElement('div'), bold = document.createElement('b');
        row.className = 'be-row';
        bold.textContent = name;
        left.append(bold, code ? ` (${code})` : '');
        const right = value instanceof Element ? value : document.createElement('span');
        if (!(value instanceof Element)) right.textContent = value;
        row.append(left, right);
        return row;
    }

    function dateBox(employee) {
        const input = document.createElement('input');
        input.type = 'date';
        input.className = 'form-control js-be-date';
        input.value = input.dataset.before = employee.date || '';
        input.dataset.id = employee.user_id;
        input.setAttribute('aria-label', 'Joining date of ' + employee.name);
        if (field('joining_date').value) input.value = field('joining_date').value;
        return input;
    }

    function locationMode() {
        const value = field('location_mode').value;
        show(form.querySelector('.js-be-locations'), value === 'replace' || value === 'add');
        show(form.querySelector('.js-be-add-hint'), value === 'add');
    }

    /* What to save: {data, ids}, or a text saying what is missing. */
    function read() {
        switch (action) {
            case 'reporting_head':
                return picked('heads').length ? { data: { heads: picked('heads'), mode: mode('heads_mode') }, ids } : 'Choose at least one reporting head.';
            case 'leave_types':
                return picked('leave_types').length ? { data: { leave_types: picked('leave_types'), mode: mode('leave_mode') }, ids } : 'Choose at least one leave type.';
            case 'work_location': {
                const type = field('type').value, how = field('location_mode').value, needs = how === 'replace' || how === 'add';
                if (!type && how === 'keep') return 'Choose a work type or a location to change.';
                if (needs && !picked('locations').length) return 'Choose at least one attendance location.';
                return { data: Object.assign({ type: type || null, location_mode: how }, needs ? { locations: picked('locations') } : {}), ids };
            }
            case 'joining_date': {
                if (ids.length > CHUNK) return field('joining_date').value ? { data: { joining_date: field('joining_date').value }, ids } : 'Enter a joining date.';
                const edited = dateBoxes().filter(i => i.value !== i.dataset.before);
                if (edited.some(i => !i.value)) return 'A joining date cannot be empty.';
                if (!edited.length) return 'No date was changed.';
                return { data: { dates: Object.fromEntries(edited.map(i => [i.dataset.id, i.value])) }, ids: edited.map(i => i.dataset.id) };
            }
            default: {
                const value = field(action).value;
                const move = action === 'company' ? { transfer_date: field('transfer_date').value || null, transfer_reason: field('transfer_reason').value || null } : {};
                return value ? { data: Object.assign({ value: value === 'none' ? null : value }, move), ids } : 'Choose a value first.';
            }
        }
    }

    async function save() {
        const job = read();
        if (typeof job === 'string') { toastr.info(job); return; }
        const button = form.querySelector('.js-be-save'), total = { updated: [], unchanged: [], failed: [] };
        let done = 0, problem = null;
        saving = true;
        button.disabled = true;
        for (let i = 0; i < job.ids.length && !problem; i += CHUNK) {
            const part = job.ids.slice(i, i + CHUNK);
            button.textContent = job.ids.length > CHUNK ? `Saving ${done} of ${job.ids.length}…` : 'Saving…';
            try {
                const { data } = await send(modal.dataset.updateUrl, Object.assign({ action: action, user_ids: part }, job.data));
                Object.keys(total).forEach(key => total[key].push(...data[key]));
                done += part.length;
            } catch (e) {
                problem = e.message;
            }
        }
        saving = false;
        button.disabled = false;
        button.textContent = 'Update ' + people(ids.length);
        changed = total.updated.length > 0;
        if (problem && done === 0) { toastr.error(problem, '', { timeOut: 9000 }); return; } // nothing saved: the form stays open
        result(total, problem, job.ids.length - done);
    }

    function result(total, problem, left) {
        const box = form.querySelector('.js-be-result'), title = document.createElement('div');
        title.className = 'fw-semibold mb-2';
        title.textContent = [[total.updated, 'updated'], [total.unchanged, 'already the same'], [total.failed, 'not updated']]
            .filter(([list]) => list.length).map(([list, text]) => `${list.length} ${text}`).join(', ') + '.';
        box.textContent = '';
        box.append(title);
        if (problem) {
            const note = document.createElement('div');
            note.className = 'alert alert-warning py-2';
            note.textContent = `Stopped: ${problem} ${people(left)} not saved yet; you can run the update again.`;
            box.append(note);
        }
        if (total.failed.length) {
            const list = document.createElement('div');
            list.className = 'be-current-list';
            total.failed.forEach(f => list.append(line(f.name, f.reason)));
            box.append(list);
        }
        show(form.querySelector('.js-be-form'), false);
        show(box, true);
        show(form.querySelector('.js-be-save'), false);
        closeButton('Done', true);
    }

    function setUpPopup() {
        modal = $id('bulkEditModal');
        if (!modal) return;
        form = modal.querySelector('form');
        const parent = { dropdownParent: $(modal), width: '100%' };
        $(form).find('.js-be-multi').each(function () {
            // Keep the order of choosing: the first head / location is the main one.
            $(this).select2(Object.assign({ placeholder: this.dataset.placeholder, closeOnSelect: false }, this.name === 'heads' ? window.PeopleSelect.look : {}, parent))
                .on('select2:select', e => { $(e.params.data.element).detach().appendTo(this); $(this).trigger('change'); });
        });
        $(form).find('.js-be-single').select2(parent);
        form.addEventListener('submit', e => { e.preventDefault(); if (!saving) save(); });
        field('location_mode').addEventListener('change', locationMode);
        field('joining_date').addEventListener('change', e => dateBoxes().forEach(i => { i.value = e.target.value || i.dataset.before; }));
        modal.addEventListener('hide.bs.modal', e => { if (saving) e.preventDefault(); });
        modal.addEventListener('hidden.bs.modal', () => {
            if (!changed) return;
            location.reload();
        });
        document.querySelectorAll('[data-bulk-edit]').forEach(b => b.addEventListener('click', () => open(b)));
    }

    document.addEventListener('DOMContentLoaded', function () {
        recall();
        rows().forEach(c => c.addEventListener('change', () => { selected[c.checked ? 'add' : 'delete'](c.value); refresh(); }));
        const all = $id('ltSelectAll');
        if (all) all.addEventListener('change', () => { rows().forEach(c => selected[all.checked ? 'add' : 'delete'](c.value)); refresh(); });
        const matching = $id('beSelectMatching');
        if (matching) matching.addEventListener('click', () => selectMatching(matching));
        bindExport();
        setUpPopup();
        refresh();
    });
})();
