function toggleNavbar() {
    const nav = document.getElementById('mainNavLinks');
    const toggle = document.querySelector('.nav-toggle');
    if (nav) {
        const isOpen = nav.classList.toggle('open');
        if (toggle) {
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }
    }
}

function openRegister(defaultRole) {
    const modal = document.getElementById('registerModal');
    if (!modal) return;
    if (defaultRole) {
        const sel = document.getElementById('registerRole');
        if (sel) sel.value = defaultRole;
    }
    modal.style.display = 'flex';
}

function closeRegister() {
    const modal = document.getElementById('registerModal');
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', function (e) {
    const modal = document.getElementById('registerModal');
    if (modal && e.target === modal) {
        modal.style.display = 'none';
    }
});
