/*
 * Department and Designation pages: search, filters, sorting and the Table / Cards switch.
 * Every record is on the page twice (.js-org-item, one table row and one card) and both
 * follow the same filters. Markup: client/partials/org-list-toolbar.
 */
(function () {
    const list = document.getElementById('orgList');
    const bar = document.getElementById('orgToolbar');
    if (!list || !bar) return;

    const KEY = 'orgListView';
    const boxes = [...bar.querySelectorAll('[data-org-filter]')];
    const groups = [...list.querySelectorAll('[data-org-pane]')].map(pane => ({
        pane, holder: pane.querySelector('.js-org-items') || pane, items: [...pane.querySelectorAll('.js-org-item')],
    }));
    const heads = [...list.querySelectorAll('th[data-org-sort]')];
    const total = groups[0].items.length;
    if (!total) return; // nothing yet: the page shows its own empty message
    let sort = { by: 'name', down: false };

    function matches(item, wanted) {
        const d = item.dataset;
        return wanted.words.every(word => d.search.includes(word))
            && (!wanted.status || d.status === wanted.status)
            && (!wanted.head || d.head === wanted.head)
            && (!wanted.staffed || (Number(d.employees) > 0 ? '1' : '0') === wanted.staffed);
    }

    function filter() {
        const wanted = {};
        boxes.forEach(box => { wanted[box.dataset.orgFilter] = box.value; });
        wanted.words = wanted.search.toLowerCase().split(/\s+/).filter(Boolean);
        let shown = 0;
        groups.forEach(group => {
            shown = 0;
            group.items.forEach(item => {
                const on = matches(item, wanted);
                item.classList.toggle('d-none', !on);
                if (on) shown++;
                const number = item.querySelector('.js-org-number');
                if (number && on) number.textContent = shown;
            });
        });
        document.getElementById('orgCount').textContent = shown + ' of ' + total;
        document.getElementById('orgNone').classList.toggle('d-none', shown > 0 || total === 0);
    }

    function order(by) {
        sort = { by, down: sort.by === by && !sort.down };
        const text = by === 'name' || by === 'headname';
        const value = item => (text ? item.dataset[by] : Number(item.dataset[by]));
        groups.forEach(group => {
            group.items.sort((a, b) => {
                const x = value(a), y = value(b);
                if (text && (!x || !y) && x !== y) return x ? -1 : 1; // no head: always last
                const result = text ? x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' }) : x - y;
                return (sort.down ? -result : result) || a.dataset.name.localeCompare(b.dataset.name);
            });
            group.items.forEach(item => group.holder.append(item));
        });
        heads.forEach(th => th.setAttribute('aria-sort', th.dataset.orgSort === by ? (sort.down ? 'descending' : 'ascending') : 'none'));
        filter();
    }

    function view(name) {
        groups.forEach(group => group.pane.classList.toggle('d-none', group.pane.dataset.orgPane !== name));
        bar.querySelectorAll('[data-org-view]').forEach(button => {
            const on = button.dataset.orgView === name;
            button.classList.toggle('active', on);
            button.setAttribute('aria-pressed', on);
        });
    }

    boxes.forEach(box => $(box).on('input change', filter));
    heads.forEach(th => th.querySelector('button').addEventListener('click', () => order(th.dataset.orgSort)));
    document.getElementById('orgReset').addEventListener('click', () => {
        boxes.forEach(box => { box.value = ''; });
        sort = { by: '', down: false };
        order('name');
    });
    bar.querySelectorAll('[data-org-view]').forEach(button => button.addEventListener('click', () => {
        view(button.dataset.orgView);
        try { localStorage.setItem(KEY, button.dataset.orgView); } catch (e) { /* no storage */ }
    }));

    let saved = null;
    try { saved = localStorage.getItem(KEY); } catch (e) { /* no storage */ }
    view(saved === 'cards' && groups.some(group => group.pane.dataset.orgPane === 'cards') ? 'cards' : 'table');
    sort = { by: '', down: false };
    order('name'); // natural order (2 before 10), and applies filters the browser restored after going back
})();
