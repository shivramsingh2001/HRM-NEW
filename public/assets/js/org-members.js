/*
 * Department / designation / branch / group company detail page: add several employees, remove one.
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

    /* Company page only: date and reason of the transfer. */
    const transfer = form => form.elements.transfer_date
        ? { transfer_date: form.elements.transfer_date.value || null, transfer_reason: form.elements.transfer_reason.value || null } : {};

    function bindAdd(form) {
        const select = $('#orgAddEmployees'), button = form.querySelector('[type="submit"]');
        const note = $id('orgMoveNote'), failedList = $id('orgAddFailed');
        const people = n => n + (n === 1 ? ' Employee' : ' Employees');
        let saving = false, saved = false;

        select.select2(Object.assign({
            placeholder: 'Search by name, ID or email', width: '100%', closeOnSelect: false, dropdownParent: $('#orgAddModal'),
        }, window.PeopleSelect.look));

        function refresh() {
            const chosen = [...select[0].selectedOptions], moving = chosen.filter(o => o.dataset.warn).length;
            button.disabled = saving || chosen.length === 0;
            button.textContent = saving ? 'Saving…' : (chosen.length ? 'Add ' + people(chosen.length) : 'Add');
            note.classList.toggle('d-none', moving === 0);
            note.textContent = people(moving) + ' will be moved here from another ' + form.dataset.field + '.';
        }
        select.on('change', refresh);

        // Branch and company page: adds everyone, or one department, to those already chosen.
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
                    const { data } = await send(form.dataset.url, Object.assign({ action: form.dataset.field, value: Number(form.dataset.group), user_ids: ids.slice(i, i + CHUNK) }, transfer(form)));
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
                const { message } = await send(form.dataset.url, Object.assign({ field: form.dataset.field, group_id: Number(form.dataset.group), user_id: userId }, transfer(form)));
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
