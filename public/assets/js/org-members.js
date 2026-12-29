/*
 * Department / designation / branch detail page: add several employees, remove one.
 * Markup: client/partials/org-members.
 */
(function () {
    const CHUNK = 100; // the server takes at most 100 employees at a time
    const $id = id => document.getElementById(id);

    async function send(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify(body),
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok || !json.status) {
            throw new Error(json.errors ? Object.values(json.errors)[0][0] : (response.status === 419 ? 'Your session has ended. Reload the page.' : json.message || 'Something went wrong. Please try again.'));
        }
        return json;
    }

    function bindAdd(form) {
        const select = $('#orgAddEmployees'), button = form.querySelector('[type="submit"]');
        const note = $id('orgMoveNote'), failedList = $id('orgAddFailed');
        const people = n => n + (n === 1 ? ' Employee' : ' Employees');
        let saving = false, saved = false;

        // Built with .text(), so a name can never be read as HTML.
        const row = item => {
            if (!item.id) return item.text;
            const d = item.element.dataset;
            const $row = $('<span class="emp-opt"><span class="emp-opt-text"><span class="emp-opt-name"></span><span class="emp-opt-email"></span></span></span>');
            $row.find('.emp-opt-name').text(d.name + (d.empid ? ' (' + d.empid + ')' : ''));
            $row.find('.emp-opt-email').text(d.now ? 'Now in: ' + d.now : 'No ' + form.dataset.field + ' yet').toggleClass('org-now', !!d.now);
            return $row;
        };
        select.select2({
            placeholder: 'Search by name, ID or email', width: '100%', closeOnSelect: false,
            dropdownParent: $('#orgAddModal'), dropdownCssClass: 'emp-opt-dropdown',
            templateResult: row, templateSelection: item => (item.element ? item.element.dataset.name : item.text),
        });

        function refresh() {
            const chosen = [...select[0].selectedOptions], moving = chosen.filter(o => o.dataset.now).length;
            button.disabled = saving || chosen.length === 0;
            button.textContent = saving ? 'Saving…' : (chosen.length ? 'Add ' + people(chosen.length) : 'Add');
            note.classList.toggle('d-none', moving === 0);
            note.textContent = people(moving) + ' will be moved here from another ' + form.dataset.field + '.';
        }
        select.on('change', refresh);

        // Branch page: adds everyone, or one department, to those already chosen.
        const quick = $id('orgQuick');
        if (quick) quick.addEventListener('change', () => {
            if (!quick.value) return;
            [...select[0].options].forEach(o => { if (quick.value === 'all' || o.dataset.department === quick.value) o.selected = true; });
            quick.value = '';
            select.trigger('change');
        });

        form.addEventListener('submit', async event => {
            event.preventDefault();
            const ids = (select.val() || []).map(Number);
            if (saving || !ids.length) return;
            saving = true;
            refresh();
            const failed = [];
            let error = null;
            try {
                for (let i = 0; i < ids.length; i += CHUNK) {
                    const { data } = await send(form.dataset.url, { action: form.dataset.field, value: Number(form.dataset.group), user_ids: ids.slice(i, i + CHUNK) });
                    saved = saved || data.updated.length > 0;
                    failed.push(...data.failed);
                }
            } catch (e) {
                error = e.message;
            }
            if (!error && !failed.length) {
                toastr.success(people(ids.length) + ' added.');
                setTimeout(() => location.reload(), 700); // the button stays off until then
                return;
            }
            saving = false;
            if (error) toastr.error(error);
            failedList.replaceChildren(...failed.map(f => {
                const line = document.createElement('li');
                line.textContent = f.name + ': ' + f.reason;
                return line;
            }));
            failedList.classList.toggle('d-none', !failed.length);
            refresh();
        });
        // Some were saved and some were not: show the new list once the popup is closed.
        $id('orgAddModal').addEventListener('hidden.bs.modal', () => {
            if (saved && !saving) { location.reload(); return; }
            if (!saving) select.val(null).trigger('change');
        });
    }

    function bindRemove(form) {
        const button = form.querySelector('[type="submit"]');
        let userId = null;
        document.addEventListener('click', event => {
            const opener = event.target.closest('.js-org-remove');
            if (!opener) return;
            userId = Number(opener.dataset.user);
            $id('orgRemoveName').textContent = opener.dataset.name;
            bootstrap.Modal.getOrCreateInstance($id('orgRemoveModal')).show();
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (button.disabled) return;
            button.disabled = true;
            try {
                const { message } = await send(form.dataset.url, { field: form.dataset.field, group_id: Number(form.dataset.group), user_id: userId });
                toastr.success(message);
                setTimeout(() => location.reload(), 700);
            } catch (e) {
                toastr.error(e.message);
                button.disabled = false;
            }
        });
    }

    if ($id('orgAddForm')) bindAdd($id('orgAddForm'));
    if ($id('orgRemoveForm')) bindRemove($id('orgRemoveForm'));
})();
