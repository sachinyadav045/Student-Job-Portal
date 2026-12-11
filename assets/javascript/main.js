/**
 * JobPortal — Shared Client-Side Interactions
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Sticky public navbar shadow on scroll
    const publicNav = document.querySelector('.public-navbar');
    if (publicNav) {
        const toggleShadow = () => {
            publicNav.classList.toggle('scrolled', window.scrollY > 12);
        };
        toggleShadow();
        window.addEventListener('scroll', toggleShadow, { passive: true });
    }

    // 2. Mobile sidebar toggle for authenticated dashboards
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const closeBtn = document.getElementById('sidebarCloseBtn');

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('show');
        document.body.style.overflow = '';
    }

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.add('open');
            if (backdrop) backdrop.classList.add('show');
            document.body.style.overflow = 'hidden';
        });
    }

    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (backdrop) backdrop.addEventListener('click', closeSidebar);

    // 3. Password visibility toggle buttons
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = document.getElementById(targetId);
            if (!input) return;

            const isPassword = input.getAttribute('type') === 'password';
            input.setAttribute('type', isPassword ? 'text' : 'password');

            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    });

    // 4. Live skill tag preview on Post Job page
    const skillsInput = document.getElementById('skillsInput');
    const skillsPreview = document.getElementById('skillsPreview');
    if (skillsInput && skillsPreview) {
        const renderPreview = () => {
            const items = skillsInput.value
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean);

            if (items.length === 0) {
                skillsPreview.innerHTML = '<span class="text-muted small fst-italic">Skill badges preview will appear here...</span>';
                return;
            }

            skillsPreview.innerHTML = '';
            items.forEach((skill) => {
                const span = document.createElement('span');
                span.className = 'skill-pill skill-pill-teal';
                span.textContent = skill;
                skillsPreview.appendChild(span);
            });
        };
        skillsInput.addEventListener('input', renderPreview);
        renderPreview();
    }
});

/**
 * Role toggle helper for registration page
 */
function toggleRegisterRole(role) {
    const studentFields = document.getElementById('studentFields');
    const companyFields = document.getElementById('companyFields');
    const studentCard = document.getElementById('roleCardStudent');
    const companyCard = document.getElementById('roleCardCompany');
    const studentRadio = document.getElementById('roleStudent');
    const companyRadio = document.getElementById('roleCompany');

    if (!studentFields || !companyFields) return;

    const isStudent = role === 'student';
    studentFields.classList.toggle('hidden', !isStudent);
    companyFields.classList.toggle('hidden', isStudent);

    if (studentCard) studentCard.classList.toggle('active', isStudent);
    if (companyCard) companyCard.classList.toggle('active', !isStudent);
    if (studentRadio) studentRadio.checked = isStudent;
    if (companyRadio) companyRadio.checked = !isStudent;
}
