(function () {
    var toggle = document.getElementById('sidebarToggle');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (!toggle || !backdrop) {
        return;
    }

    function closeMenu() {
        document.body.classList.remove('sidebar-open');
        toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function () {
        if (window.innerWidth <= 900) {
            var open = document.body.classList.toggle('sidebar-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        } else {
            document.body.classList.toggle('sidebar-collapsed');
        }
    });

    backdrop.addEventListener('click', closeMenu);
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeMenu();
        }
    });
})();
