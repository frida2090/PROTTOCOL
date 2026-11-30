document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-nav-toggle]');
    const nav = document.querySelector('#main-nav');
    const dropdowns = [...document.querySelectorAll('[data-nav-dropdown]')];
    const setNavOpen = (open) => {
        if (!toggle || !nav) return;
        nav.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
    };
    const closeDropdown = (dropdown) => {
        dropdown.classList.remove('is-open');
        dropdown.querySelector('.nav-dropdown-toggle')?.setAttribute('aria-expanded', 'false');
    };

    dropdowns.forEach((dropdown) => {
        const dropdownToggle = dropdown.querySelector('.nav-dropdown-toggle');
        if (!dropdownToggle) return;
        dropdownToggle.addEventListener('click', () => {
            const shouldOpen = !dropdown.classList.contains('is-open');
            dropdowns.forEach(closeDropdown);
            if (shouldOpen) {
                dropdown.classList.add('is-open');
                dropdownToggle.setAttribute('aria-expanded', 'true');
            }
        });
    });

    if (toggle && nav) {
        toggle.addEventListener('click', () => setNavOpen(!nav.classList.contains('is-open')));
        nav.addEventListener('click', (event) => {
            if (event.target.closest('a')) {
                dropdowns.forEach(closeDropdown);
                setNavOpen(false);
            }
        });
    }
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (target && !target.closest('[data-nav-dropdown]')) dropdowns.forEach(closeDropdown);
        if (target && nav?.classList.contains('is-open')
            && !nav.contains(target)
            && !target.closest('[data-nav-toggle]')) {
            setNavOpen(false);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        dropdowns.forEach(closeDropdown);
        setNavOpen(false);
    });

    // Los avisos se pueden cerrar y los de éxito desaparecen solos
    document.querySelectorAll('.page-shell > .alert').forEach((alert) => {
        if (alert.classList.contains('alert-success')) {
            setTimeout(() => { alert.hidden = true; }, 6000);
        }
    });

    // Evita el scroll de fondo mientras hay un modal abierto
    if (document.querySelector('.dashboard-modal.is-open')) {
        document.body.classList.add('modal-open');
    }
});
