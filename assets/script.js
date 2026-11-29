function toggleNavbar() {
    const nav = document.getElementById('mainNavLinks');
    if (nav) {
        nav.classList.toggle('open');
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
