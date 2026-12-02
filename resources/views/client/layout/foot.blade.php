<!--! ================================================================ !-->
<!--! Footer Script !-->
<!--! ================================================================ !-->
<!--! BEGIN: Vendors JS !-->
<script src="{{ asset('assets/vendors/js/vendors.min.js') }}"></script>
<!-- vendors.min.js {always must need to be top} -->
<script src="{{ asset('assets/vendors/js/daterangepicker.min.js') }}"></script>
<script src="{{ asset('assets/vendors/js/apexcharts.min.js') }}"></script>
<script src="{{ asset('assets/vendors/js/circle-progress.min.js') }}"></script>
<!--! END: Vendors JS !-->
<!--! BEGIN: Apps Init  !-->
<script src="{{ asset('assets/js/common-init.min.js') }}"></script>

<!--! END: Apps Init !-->
<!--! BEGIN: Theme Customizer  !-->
<script src="{{ asset('assets/js/theme-customizer-init.min.js') }}"></script>
<script src="{{ asset('assets/js/customers-init.min.js') }}"></script>
<!--! END: Theme Customizer !-->

<script src="{{ asset('assets/vendors/js/select2.min.js') }}"></script>
<script src="{{ asset('assets/vendors/js/select2-active.min.js') }}"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

{{-- <script src="{{ asset('assets/vendors/js/dataTables.min.js') }}"></script>
<script src="{{ asset('assets/vendors/js/dataTables.bs5.min.js') }}"></script> --}}

<script>
    $('.select2').select2({
        placeholder: "Select Option",

    });
</script>

<!-- Global Bootstrap tooltip init — any element with data-bs-toggle="tooltip" gets one for free -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        bootstrap.Tooltip.getOrCreateInstance(el);
    });
});
</script>

<!-- Custom CSS table -->
{{-- <script>
document.addEventListener('DOMContentLoaded', function () {
    const tableResponsive = document.querySelector('.table-responsive');
    const contentArea = document.querySelector('.content-area');

    // PC wheel fix — bypass PerfectScrollbar, scroll contentArea directly
    tableResponsive.addEventListener('wheel', function (e) {
        e.stopImmediatePropagation();
        contentArea.scrollTop += e.deltaY;
    }, { passive: false });

    // Mobile touch fix
    let touchStartX = 0;
    let touchStartY = 0;
    let isHorizontalScroll = null;

    tableResponsive.addEventListener('touchstart', function (e) {
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
        isHorizontalScroll = null;
    }, { passive: true });

    tableResponsive.addEventListener('touchmove', function (e) {
        const dx = Math.abs(e.touches[0].clientX - touchStartX);
        const dy = Math.abs(e.touches[0].clientY - touchStartY);

        if (isHorizontalScroll === null) {
            isHorizontalScroll = dx > dy;
        }

        if (isHorizontalScroll) {
            e.stopPropagation();
        }
    }, { passive: true });

    // Horizontal drag scroll with cursor
    let isDown = false;
    let startX;
    let scrollLeft;

    tableResponsive.addEventListener('mousedown', function (e) {
        if (e.target.closest('a, button, .audio-play-btn, .progress-container, .dropdown')) return;
        isDown = true;
        tableResponsive.style.cursor = 'grabbing';
        startX = e.pageX - tableResponsive.offsetLeft;
        scrollLeft = tableResponsive.scrollLeft;
    });

    document.addEventListener('mouseup', function () {
        isDown = false;
        tableResponsive.style.cursor = 'grab';
    });

    tableResponsive.addEventListener('mouseleave', function () {
        isDown = false;
        tableResponsive.style.cursor = 'grab';
    });

    tableResponsive.addEventListener('mousemove', function (e) {
        if (!isDown) return;
        e.preventDefault();
        const x = e.pageX - tableResponsive.offsetLeft;
        const walk = x - startX;
        tableResponsive.scrollLeft = scrollLeft - walk;
    });

});
</script> --}}
<!-- Custom Table End -->

<!-- Custom CSS Table -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const contentArea = document.querySelector('.content-area');

    document.querySelectorAll('.table-responsive').forEach(function (tableResponsive) {

        // PC wheel fix — bypass PerfectScrollbar, scroll contentArea directly
        tableResponsive.addEventListener('wheel', function (e) {
            e.stopImmediatePropagation();
            contentArea.scrollTop += e.deltaY;
        }, { passive: false });

        // Mobile touch fix
        let touchStartX = 0;
        let touchStartY = 0;
        let isHorizontalScroll = null;

        tableResponsive.addEventListener('touchstart', function (e) {
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
            isHorizontalScroll = null;
        }, { passive: true });

        tableResponsive.addEventListener('touchmove', function (e) {
            const dx = Math.abs(e.touches[0].clientX - touchStartX);
            const dy = Math.abs(e.touches[0].clientY - touchStartY);
            if (isHorizontalScroll === null) {
                isHorizontalScroll = dx > dy;
            }
            if (isHorizontalScroll) {
                e.stopPropagation();
            }
        }, { passive: true });

        // Horizontal drag scroll with cursor
        let isDown = false;
        let startX;
        let scrollLeft;

        tableResponsive.addEventListener('mousedown', function (e) {
            if (e.target.closest('a, button, .audio-play-btn, .progress-container, .dropdown')) return;
            isDown = true;
            tableResponsive.style.cursor = 'grabbing';
            startX = e.pageX - tableResponsive.offsetLeft;
            scrollLeft = tableResponsive.scrollLeft;
        });

        tableResponsive.addEventListener('mouseup', function () {
            isDown = false;
            tableResponsive.style.cursor = 'grab';
        });

        tableResponsive.addEventListener('mouseleave', function () {
            isDown = false;
            tableResponsive.style.cursor = 'grab';
        });

        tableResponsive.addEventListener('mousemove', function (e) {
            if (!isDown) return;
            e.preventDefault();
            const x = e.pageX - tableResponsive.offsetLeft;
            const walk = x - startX;
            tableResponsive.scrollLeft = scrollLeft - walk;
        });

    }); // end forEach
});
</script>
<!-- Custom CSS Table End -->

<!-- Wheel scroll for every page (2026-12-02): the theme's scroll plugin hands the mouse wheel to
     any box under the pointer that has overflow:auto (report tables, filter bars, matrices) even
     when that box can only scroll sideways — so the page did not move until the scrollbar was
     dragged. Here: a box that can really scroll up/down in the wheel's direction keeps the wheel
     (own-height tables, dropdown lists); anything else scrolls the page. Sideways wheel untouched. -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const contentArea = document.querySelector('.content-area');
    if (!contentArea) return;

    function canScrollY(el, dy) {
        const oy = getComputedStyle(el).overflowY;
        if (!/(auto|scroll)/.test(oy) || el.scrollHeight <= el.clientHeight + 1) return false;
        return dy < 0 ? el.scrollTop > 0 : el.scrollTop + el.clientHeight < el.scrollHeight - 1;
    }

    contentArea.addEventListener('wheel', function (e) {
        if (e.ctrlKey || Math.abs(e.deltaX) > Math.abs(e.deltaY)) return;   // zoom / sideways scroll
        if (contentArea.scrollHeight <= contentArea.clientHeight + 1) return; // page not scrolled here
        if (e.target.closest && e.target.closest('.modal, .offcanvas, .dropdown-menu, .select2-container')) return;
        for (let el = e.target; el && el !== contentArea; el = el.parentElement) {
            if (el.nodeType === 1 && canScrollY(el, e.deltaY)) return;     // the inner box scrolls itself
        }
        const unit = e.deltaMode === 1 ? 16 : (e.deltaMode === 2 ? contentArea.clientHeight : 1);
        contentArea.scrollTop += e.deltaY * unit;
        e.stopImmediatePropagation();
        e.preventDefault();
    }, { capture: true, passive: false });
});
</script>
