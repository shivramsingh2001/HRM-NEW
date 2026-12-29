/*
 * Employee page → "Assign Reportees" on a manager's row (client/user/partials/assign-reportees).
 * Needs employee-bulk-edit.js (window.employeeSend).
 */
(function () {
    const CHUNK = 100; // the server takes at most 100 employees at a time
    const $id = id => document.getElementById(id);
    const popup = $id('reporteesModal'), form = $id('reporteesForm');
    if (!popup || !form) return;

    const select = $('#reporteesSelect'), button = form.querySelector('[type="submit"]');
    const people = n => n + (n === 1 ? ' Employee' : ' Employees');
    let manager = null, opened = 0, saving = false;

    select.select2(Object.assign({
        placeholder: 'Search by name, ID or email', width: '100%', closeOnSelect: false, dropdownParent: $(popup),
    }, window.PeopleSelect.look));

    function refresh() {
        const chosen = [...select[0].selectedOptions], having = chosen.filter(o => o.dataset.warn).length;
        const replace = form.elements.mode.value === 'replace', note = $id('reporteesNote');
        button.disabled = saving || chosen.length === 0;
        button.textContent = saving ? 'Saving…' : (chosen.length ? 'Assign ' + people(chosen.length) : 'Assign');
        note.classList.toggle('d-none', !(replace && having));
        note.textContent = people(having) + ' will no longer report to their current heads.';
    }

    function showFailed(failed) {
        $id('reporteesFailed').replaceChildren(...failed.map(f => {
            const line = document.createElement('li');
            line.textContent = f.name + ': ' + f.reason;
            return line;
        }));
        $id('reporteesFailed').classList.toggle('d-none', !failed.length);
    }

    async function load() {
        const turn = ++opened, now = $id('reporteesNow');
        select.empty().trigger('change');
        now.textContent = 'Loading…';
        try {
            const { current, options } = await window.employeeSend(manager.url);
            if (turn !== opened) return; // another manager was opened meanwhile
            now.textContent = current.length ? 'Reporting now (' + current.length + '): ' + current.join(', ') : 'Nobody reports to this manager yet.';
            options.forEach(o => {
                const option = new Option([o.name, o.employee_id, o.email].filter(Boolean).join(' '), o.user_id);
                Object.assign(option.dataset, { name: o.name, empid: o.employee_id || '', email: o.email || '', note: o.heads ? 'Reports to: ' + o.heads : 'No reporting head yet' });
                if (o.heads) option.dataset.warn = '1';
                select.append(option);
            });
            select.trigger('change');
        } catch (e) {
            if (turn === opened) now.textContent = 'Could not load the employees. Close and try again.';
        }
    }

    document.addEventListener('click', event => {
        const opener = event.target.closest('.js-assign-reportees');
        if (!opener || saving) return;
        manager = { id: Number(opener.dataset.id), url: opener.dataset.url };
        form.reset();
        showFailed([]);
        form.querySelector('.js-manager').textContent = opener.dataset.name;
        bootstrap.Modal.getOrCreateInstance(popup).show();
        load();
    });
    select.on('change', refresh);
    form.addEventListener('change', refresh);
    popup.addEventListener('hide.bs.modal', event => { if (saving) event.preventDefault(); });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const ids = (select.val() || []).map(Number), mode = form.elements.mode.value, failed = [];
        if (saving || !ids.length) return;
        saving = true;
        refresh();
        let done = 0, error = null;
        try {
            for (let i = 0; i < ids.length; i += CHUNK) {
                const { data } = await window.employeeSend(form.dataset.url, { action: 'reporting_head', mode: mode, heads: [manager.id], user_ids: ids.slice(i, i + CHUNK) });
                done += data.updated.length + data.unchanged.length;
                failed.push(...data.failed);
            }
        } catch (e) {
            error = e.message;
        }
        saving = false;
        if (done) toastr.success(people(done) + ' assigned.');
        if (error) toastr.error(error);
        if (!error && !failed.length) {
            refresh();
            bootstrap.Modal.getInstance(popup).hide();
            return;
        }
        showFailed(failed);
        load(); // those saved so far move to "Reporting now"
    });
})();
