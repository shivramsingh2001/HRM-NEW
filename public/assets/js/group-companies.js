/* Company → Group Companies: add / edit drawer, active / inactive, HR access. Markup: client/company. */
(function () {
    const form = document.getElementById('gcForm'), statusForm = document.getElementById('gcStatusForm');
    if (!form) return;
    const drawer = document.getElementById('gcDrawer'), popup = document.getElementById('gcStatusModal');
    const save = form.querySelector('[type="submit"]'), preview = form.querySelector('.js-gc-logo');
    let url = '', change = null;

    async function send(to, body) {
        const response = await fetch(to, {
            method: 'POST', credentials: 'same-origin', body: body,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        });
        const json = await response.json().catch(() => ({}));
        if (response.ok && json.status) return json;
        const error = new Error(response.status === 419 ? 'Your session has ended. Reload the page.' : json.message || 'Something went wrong. Please try again.');
        error.fields = json.errors || {};
        throw error;
    }

    function showErrors(fields) {
        form.querySelectorAll('[data-error]').forEach(box => {
            const text = (fields[box.dataset.error] || [''])[0], input = form.elements[box.dataset.error];
            box.textContent = text;
            input.classList.toggle('is-invalid', !!text);
        });
        const first = form.querySelector('.is-invalid');
        if (first) first.focus();
    }

    function open(company) {
        const main = !!(company && company.main);
        form.reset();
        showErrors({});
        url = company ? form.dataset.update.replace('__ID__', company.id) : form.dataset.store;
        if (company) Object.entries(company).forEach(([name, value]) => { if (form.elements[name] && name !== 'logo') form.elements[name].value = value ?? ''; });
        // Hidden fields of the main company are switched off, so they are not sent.
        form.querySelectorAll('.js-gc-details').forEach(box => {
            box.classList.toggle('d-none', main);
            box.querySelectorAll('input, select, textarea').forEach(input => { input.disabled = main; });
        });
        form.querySelector('.js-gc-main').classList.toggle('d-none', !main);
        preview.classList.toggle('d-none', !(company && company.logo_url));
        preview.src = (company && company.logo_url) || '';
        document.getElementById('gcDrawerLabel').textContent = company ? 'Edit ' + company.name : 'Add Company';
        bootstrap.Offcanvas.getOrCreateInstance(drawer).show();
    }

    document.getElementById('gcAdd').addEventListener('click', () => open(null));
    document.addEventListener('click', event => {
        const edit = event.target.closest('.js-gc-edit'), status = event.target.closest('.js-gc-status');
        if (edit) open(JSON.parse(edit.dataset.company));
        if (status) {
            change = status.dataset;
            document.getElementById('gcStatusText').textContent = change.status === '1'
                ? 'Make ' + change.name + ' active again?'
                : 'Make ' + change.name + ' inactive? It can no longer be chosen for employees. Its old records stay.';
            bootstrap.Modal.getOrCreateInstance(popup).show();
        }
    });

    async function submit(button, to, body) {
        if (button.disabled) return;
        button.disabled = true;
        try {
            toastr.success((await send(to, body)).message);
            setTimeout(() => location.reload(), 700); // the button stays off until then
        } catch (e) {
            button.disabled = false;
            toastr.error(e.message);
            return e.fields;
        }
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        showErrors({});
        showErrors(await submit(save, url, new FormData(form)) || {});
    });
    const accessForm = document.getElementById('gcAccessForm');
    if (accessForm) {
        $(accessForm).find('.js-gc-access').each(function () {
            $(this).select2({ placeholder: this.dataset.placeholder, width: '100%', closeOnSelect: false, dropdownParent: $('#gcAccessModal') });
        });
        accessForm.addEventListener('submit', event => {
            event.preventDefault();
            submit(accessForm.querySelector('[type="submit"]'), accessForm.dataset.url, new FormData(accessForm));
        });
    }
    statusForm.addEventListener('submit', event => {
        event.preventDefault();
        const body = new FormData();
        body.append('status', change.status);
        submit(statusForm.querySelector('[type="submit"]'), change.url, body);
    });
})();
