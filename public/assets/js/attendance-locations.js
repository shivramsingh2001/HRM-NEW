/**
 * Attendance Location multiselect (client/user/partials/attendance-locations-select).
 *
 *   AttendanceLocationsField.init(root)        turn the selects inside root into select2 (safe to call again)
 *   AttendanceLocationsField.set($el, list)    show saved locations, primary first: [{id, name, status, geofence_enabled}]
 *   AttendanceLocationsField.reset($el)        back to "All Locations"
 *
 * A multiple <select> posts its options in list order, not in the order they were
 * clicked. The server saves the first one as primary, so chosen options are kept
 * at the top of the list in the order they were picked.
 *
 * "All Locations" (value 0) stays first in the list and never sits next to a
 * specific location: picking one clears the other, and an empty field goes back to it.
 */
window.AttendanceLocationsField = (function ($) {
    const ALL = '0';
    const all = $el => $el.find('option').filter((i, o) => o.value === ALL);
    const chosen = $el => $el.find('option:selected').filter((i, o) => o.value !== ALL);

    function hint($el) {
        const $chosen = chosen($el);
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

    function picked($el, option) {
        if (option.value === ALL) {
            chosen($el).prop('selected', false);
        } else {
            all($el).prop('selected', false);
            const $before = chosen($el).not(option).last();
            $(option).insertAfter($before.length ? $before : all($el));
        }
        $el.trigger('change');
    }

    function removed($el) {
        if (!$el.find('option:selected').length) {
            all($el).prop('selected', true);
            $el.trigger('change');
        }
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
            $el.on('select2:select', e => picked($el, e.params.data.element));
            $el.on('select2:unselect', () => removed($el));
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
            $option.prop('selected', true).insertAfter(all($el));
        });
        all($el).prop('selected', !chosen($el).length);
        $el.trigger('change');
    }

    $(() => init(document));

    return { init: init, set: set, reset: $el => set($el, []) };
})(jQuery);
