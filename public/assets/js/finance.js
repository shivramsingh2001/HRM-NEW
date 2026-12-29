/* Finance pages: row selection, JSON posts and the reason dialog (#financeReasonModal). */
(function () {
    const token = () => document.querySelector('meta[name="csrf-token"]').content;
    const boxes = () => [...document.querySelectorAll('.js-fin-row')];

    /* data: plain object or FormData. onDone defaults to reloading the page. */
    window.financePost = function (url, data, button, onDone) {
        if (button) button.disabled = true;
        const isForm = data instanceof FormData;
        $.ajax({
            url: url, type: 'POST', data: data,
            processData: !isForm, contentType: isForm ? false : undefined,
            headers: { 'X-CSRF-TOKEN': token(), 'Accept': 'application/json' },
            success: r => { toastr.success(r.message); setTimeout(() => onDone ? onDone(r) : location.reload(), 900); },
            error: x => {
                const errors = x.responseJSON && x.responseJSON.errors;
                toastr.error(errors ? Object.values(errors)[0][0] : ((x.responseJSON && x.responseJSON.message) || 'Something went wrong. Please try again.'), '', { timeOut: 9000 });
                if (button) button.disabled = false;
            },
        });
    };

    window.financeSelected = () => boxes().filter(b => b.checked).map(b => b.value);

    function refresh() {
        const chosen = boxes().filter(b => b.checked);
        const all = document.querySelector('.js-fin-all');
        if (all) {
            all.checked = chosen.length > 0 && chosen.length === boxes().filter(b => !b.disabled).length;
            all.indeterminate = chosen.length > 0 && !all.checked;
        }
        document.querySelectorAll('.js-fin-count').forEach(e => { e.textContent = chosen.length; });
        const total = chosen.reduce((sum, b) => sum + Math.round(parseFloat(b.dataset.amount || 0) * 100), 0) / 100;
        document.querySelectorAll('.js-fin-total').forEach(e => { e.textContent = '₹' + total.toLocaleString('en-IN', { minimumFractionDigits: 2 }); });
        document.querySelectorAll('.js-fin-needs-rows').forEach(e => { e.disabled = chosen.length === 0; });
    }

    /* Ask for a reason, then post {reason, ...data}. */
    window.financeReason = function (title, url, data) {
        const modal = document.getElementById('financeReasonModal');
        const field = modal.querySelector('textarea');
        modal.querySelector('.modal-title').textContent = title;
        field.value = '';
        modal.querySelector('form').onsubmit = function (e) {
            e.preventDefault();
            financePost(url, Object.assign({ reason: field.value }, data), this.querySelector('[type="submit"]'));
        };
        bootstrap.Modal.getOrCreateInstance(modal).show();
    };

    document.addEventListener('DOMContentLoaded', function () {
        // Pay Expenses: the amount typed in a row is what its checkbox adds to the total.
        document.addEventListener('input', function (e) {
            if (!e.target.matches('.js-fin-amount')) return;
            e.target.closest('tr').querySelector('.js-fin-row').dataset.amount = e.target.value || 0;
            refresh();
        });
        document.addEventListener('change', function (e) {
            if (e.target.matches('.js-fin-all')) boxes().forEach(b => { if (!b.disabled) b.checked = e.target.checked; });
            if (e.target.matches('.js-fin-all, .js-fin-row')) refresh();
        });
        refresh();
    });
})();
