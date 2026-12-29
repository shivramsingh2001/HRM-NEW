/* Paid-salary fields (monthly payroll list + details page).
   Shown and sent only when the form's status is "paid"; the reference is optional for cash. */
(function () {
    function refresh(form) {
        var box = form.querySelector('.js-payment-fields');
        if (!box) return;
        var status = form.querySelector('[name="payment_status"]');
        var paid = status.value === 'paid';
        var mode = box.querySelector('.js-payment-mode').value;
        var needsReference = JSON.parse(box.dataset.noReference).indexOf(mode) === -1;

        box.style.display = paid ? '' : 'none';
        // Disabled fields are neither validated by the browser nor sent.
        box.querySelectorAll('input, select').forEach(function (el) { el.disabled = !paid; });
        box.querySelector('.js-payment-reference').required = needsReference;
        box.querySelector('.js-reference-star').style.display = needsReference ? '' : 'none';
    }

    window.refreshSalaryPaymentFields = refresh;

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-payment-fields').forEach(function (box) {
            var form = box.closest('form');
            form.addEventListener('change', function () { refresh(form); });
            refresh(form);
        });
    });
})();
