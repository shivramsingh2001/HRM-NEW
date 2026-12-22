{{--
    Employee ID field helper (manual employee ID plan, phase 2) — plain JS, @include it INSIDE
    a page <script>. Works on any input.js-employee-id-input (data-check-url, data-required)
    followed by small.js-employee-id-status. Same rules as EmployeeIdService::PATTERN; the
    server re-checks on save.
      EmployeeIdField.bind(getIgnoreId)  live "is it free?" check; getIgnoreId() = the user id
                                         being saved (draft / edited employee) or null
      EmployeeIdField.validate($input)   null when fine, else the message to show (for validateStep)
      EmployeeIdField.setSaved($input, id)  show the ID the server assigned after a save
--}}
const EmployeeIdField = (function () {
    const PATTERN = /^[A-Za-z0-9][A-Za-z0-9\-_\/]{0,19}$/;
    const FORMAT_MESSAGE = 'Employee ID can have up to 20 letters, numbers, - _ or /, and must start with a letter or number.';
    let timer = null;

    function statusEl($input) {
        return $input.siblings('.js-employee-id-status');
    }

    function show($input, text, cls) {
        const $s = statusEl($input);
        if (!$s.data('help')) {
            $s.data('help', $s.text());
        }
        $s.removeClass('text-muted text-success text-danger').addClass(cls).text(text || $s.data('help'));
    }

    function localProblem($input) {
        const id = ($input.val() || '').trim();
        if (id === '') {
            return $input.data('required') == 1 ? 'Employee ID is required' : null;
        }
        return PATTERN.test(id) ? null : FORMAT_MESSAGE;
    }

    function check($input, getIgnoreId) {
        const id = ($input.val() || '').trim();
        $input.removeData('taken');
        if (id === '') {
            show($input, '', 'text-muted');
            return;
        }
        const problem = localProblem($input);
        if (problem) {
            show($input, problem, 'text-danger');
            return;
        }
        $.get($input.data('check-url'), { id: id, ignore: getIgnoreId() || '' }, function (res) {
            if (($input.val() || '').trim() !== id) {
                return; // typed on meanwhile
            }
            if (res.ok) {
                show($input, 'Employee ID ' + id + ' is available', 'text-success');
            } else {
                $input.data('taken', res.message);
                show($input, res.message, 'text-danger');
            }
        });
    }

    return {
        bind: function (getIgnoreId) {
            $(document).on('input', '.js-employee-id-input', function () {
                const $input = $(this);
                $input.removeClass('is-invalid').next('.invalid-feedback').remove();
                clearTimeout(timer);
                timer = setTimeout(function () { check($input, getIgnoreId); }, 400);
            });
        },
        validate: function ($input) {
            if (!$input.length || !$input.is(':visible')) {
                return null;
            }
            return localProblem($input) || $input.data('taken') || null;
        },
        setSaved: function ($input, id) {
            if (!$input.length || !id) {
                return;
            }
            $input.val(id).removeData('taken');
            show($input, 'Employee ID: ' + id, 'text-success');
        },
        reset: function ($input) {
            $input.val('').removeData('taken').removeClass('is-invalid');
            show($input, '', 'text-muted');
        }
    };
})();
