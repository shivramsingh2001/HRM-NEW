/**
 * Attendance Location multiselect (client/user/partials/attendance-locations-select).
 *
 *   AttendanceLocationsField.init(root)        turn the selects inside root into select2 (safe to call again)
 *   AttendanceLocationsField.set($el, list)    show saved locations, primary first: [{id, name, status, geofence_enabled}]
 *   AttendanceLocationsField.reset($el)        nothing selected
 *
 * A multiple <select> posts its options in list order, not in the order they were
 * clicked. The server saves the first one as primary, so chosen options are kept
 * at the top of the list in the order they were picked.
 */
window.AttendanceLocationsField = (function ($) {
    function hint($el) {
        const $chosen = $el.find('option:selected');
        const names = $chosen.map((i, o) => o.text.trim()).get();
        const open = $chosen.filter('[data-geofence="0"]').map((i, o) => o.text.trim()).get();
        const lines = [];
        if (names.length > 1) {
            lines.push('Can clock in / out at any of these. Primary (used in reports): ' + names[0] + '.');
        }
        if (open.length) {
            lines.push('Location check is off for ' + open.join(', ') + ', so this employee can clock in / out from anywhere.');
        }
        $el.siblings('.js-attendance-locations-hint').text(lines.join(' ')).toggleClass('text-warning', open.length > 0).toggleClass('text-muted', !open.length);
    }

    function keepPickOrder($el, option) {
        const $before = $el.find('option:selected').not(option).last();
        if ($before.length) {
            $(option).insertAfter($before);
        } else {
            $(option).prependTo($el);
        }
        $el.trigger('change');
    }

    function init(root) {
        $(root || document).find('.js-attendance-locations').each(function () {
            const $el = $(this);
            if ($el.data('attendanceLocationsReady')) return;
            $el.data('attendanceLocationsReady', true);
            const $popup = $el.closest('.modal, .offcanvas');
            const options = { placeholder: $el.data('placeholder'), width: '100%' };
            if ($popup.length) options.dropdownParent = $popup;
            $el.on('change', () => hint($el));
            $el.on('select2:select', e => keepPickOrder($el, e.params.data.element));
            $el.select2(options);
            hint($el);
        });
    }

    function set($el, list) {
        $el.find('option[data-extra]').remove();
        $el.find('option').prop('selected', false);
        (list || []).slice().reverse().forEach(function (location) {
            let $option = $el.find('option').filter((i, o) => o.value === String(location.id));
            if (!$option.length) { // assigned, but no longer active: keep it so saving does not drop it
                $option = $('<option>').val(location.id).attr({ 'data-extra': 1, 'data-geofence': location.geofence_enabled ? 1 : 0 })
                    .text(location.name + (location.status ? '' : ' (inactive)'));
            }
            $option.prop('selected', true).prependTo($el);
        });
        $el.trigger('change');
    }

    $(() => init(document));

    return { init: init, set: set, reset: $el => set($el, []) };
})(jQuery);
