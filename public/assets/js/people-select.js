/*
 * People in a select2 list: initials, name (ID), email and an optional note.
 * Markup: <x-ui.person-option>, or an option with data-name / empid / email / note / warn.
 *
 *   <select class="js-people">    becomes a searchable list by itself on page load
 *   PeopleSelect.init(root)       the same for a form loaded later
 *   PeopleSelect.look             select2 options, for scripts that start select2 themselves
 *
 * Search matches the option's text, so that text holds the name, ID and email.
 */
window.PeopleSelect = (function ($) {
    const initials = name => name.split(' ').filter(Boolean).map(w => w[0]).join('').toUpperCase().substring(0, 2) || 'NA';

    // Built with .text(), so a name can never be read as HTML.
    function row(item) {
        const d = item.element ? item.element.dataset : {};
        if (!item.id || !d.name) return item.text;
        const $row = $('<span class="emp-opt"><span class="emp-opt-avatar"></span><span class="emp-opt-text"><span class="emp-opt-name"></span></span></span>');
        const add = (text, warn) => { if (text) $('<span class="emp-opt-email"></span>').text(text).toggleClass('emp-opt-warn', !!warn).appendTo($row.find('.emp-opt-text')); };
        $row.find('.emp-opt-avatar').text(initials(d.name));
        $row.find('.emp-opt-name').text(d.name + (d.empid ? ' (' + d.empid + ')' : ''));
        add(d.email);
        add(d.note, d.warn);
        return $row;
    }

    const look = {
        dropdownCssClass: 'emp-opt-dropdown',
        templateResult: row,
        templateSelection: item => (item.element && item.element.dataset.name) || item.text,
    };

    function init(root) {
        $(root || document).find('select.js-people').each(function () {
            const $el = $(this), $popup = $el.closest('.modal, .offcanvas');
            if ($el.data('select2')) return;
            const options = Object.assign({ width: '100%', closeOnSelect: !this.multiple }, look);
            // Only for a multi-select: on a single one it would hide the "none" choice.
            if (this.multiple) options.placeholder = this.dataset.placeholder || 'Search by name, ID or email';
            if ($popup.length) options.dropdownParent = $popup;
            $el.select2(options);
            if (!this.multiple) $el.next('.select2-container').addClass('emp-opt-select');
        });
    }

    document.addEventListener('DOMContentLoaded', () => init());

    return { init, look };
})(jQuery);
