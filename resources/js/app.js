import { api, auth, login, logout, requireRole, homeFor } from './api';
import { $, escape, flash, showError, busy, icon, label } from './ui';
import { campusCode, saveCampusCode } from './campus-context';

function setupRegistration() {
    const form = $('#register-form');
    const select = $('#register-campus');
    const notice = $('#valle-registration-notice');
    if (!form || !select || !notice) return;
    const update = () => { notice.hidden = select.value !== 'VALLE'; };
    select.addEventListener('change', update);
    update();
}

async function startLogin() {
    setupRegistration();
    const form = $('#login-form'); if (!form) return;
    if (auth.token()) {
        try {
            const user = await requireRole(auth.user()?.rol);
            if (user) { window.location.replace(homeFor(user.rol)); return; }
        } catch (error) { if (![401, 403].includes(error.status)) showError(error); else auth.clear(); }
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        form.querySelectorAll('[data-error]').forEach(el => el.textContent = '');
        form.querySelectorAll('[aria-invalid]').forEach(el => el.removeAttribute('aria-invalid'));
        busy($('[type=submit]', form), async () => {
            try {
                const user = await login(form.elements.identifier.value.trim(), form.elements.password.value);
                form.elements.password.value = '';
                window.location.assign(homeFor(user.rol));
            } catch (error) { showError(error, form); }
        });
    });
    $('#toggle-password')?.addEventListener('click', event => {
        const input = form.elements.password;
        input.type = input.type === 'password' ? 'text' : 'password';
        const label = input.type === 'password' ? 'Mostrar' : 'Ocultar';
        event.currentTarget.querySelector('[data-password-label]').textContent = label;
        event.currentTarget.setAttribute('aria-label', label + ' contraseña');
        event.currentTarget.setAttribute('aria-pressed', input.type === 'text' ? 'true' : 'false');
    });
}
async function startApp() {
    const shell = $('#app'); if (!shell) return;
    const role = shell.dataset.role;
    const splash = $('#splash');
    let user;
    try { user = await requireRole(role); }
    catch (error) {
        splash.innerHTML = '<div class="card"><h1>No se pudo abrir la sesión</h1><p>' + escape(error.message) + '</p><div class="toolbar"><button class="btn" id="retry-session">Volver a intentar</button><button class="btn btn-secondary" id="reset-session">Volver al login</button></div></div>';
        $('#retry-session').onclick = () => window.location.reload();
        $('#reset-session').onclick = () => { auth.clear(); window.location.assign('/login'); };
        return;
    }
    if (!user) return;
    $('#user-email').textContent = user.correo_institucional;
    $('#user-role').textContent = label(user.cargo || user.rol);
    $('#user-avatar').textContent = user.correo_institucional.slice(0, 1).toUpperCase();
    $('#user-menu-email').textContent = user.correo_institucional;
    $('#user-menu-role').textContent = label(user.cargo || user.rol);
    const campusBadge = $('#campus-badge');
    if (user.rol === 'ESTUDIANTE' && user.estudiante?.sede?.nombre) {
        campusBadge.textContent = user.estudiante.sede.nombre;
        campusBadge.hidden = false;
    }
    document.querySelectorAll('[data-section][data-icon]').forEach(link => link.insertAdjacentHTML('afterbegin', icon(link.dataset.icon)));
    document.querySelectorAll('[data-shell-icon]').forEach(element => element.innerHTML = icon(element.dataset.shellIcon));
    // Menú lateral contraíble (escritorio): barra de íconos con tooltip; la preferencia se recuerda en este navegador.
    document.querySelectorAll('#sidebar nav > a').forEach(link => { link.dataset.tooltip = link.textContent.trim(); });
    const collapseButton = $('#sidebar-collapse');
    const applyCollapse = collapsed => {
        shell.classList.toggle('sidebar-collapsed', collapsed);
        const text = collapsed ? 'Expandir menú' : 'Contraer menú';
        collapseButton.setAttribute('aria-expanded', String(!collapsed));
        collapseButton.setAttribute('aria-label', text); collapseButton.title = text;
        collapseButton.innerHTML = icon(collapsed ? 'panel-open' : 'panel-close');
    };
    let startCollapsed = false;
    try { startCollapsed = localStorage.getItem('pm_sidebar_collapsed') === '1'; } catch { startCollapsed = false; }
    applyCollapse(startCollapsed);
    collapseButton.onclick = () => {
        const collapsed = !shell.classList.contains('sidebar-collapsed');
        applyCollapse(collapsed);
        try { localStorage.setItem('pm_sidebar_collapsed', collapsed ? '1' : '0'); } catch { /* preferencia opcional */ }
    };
    splash.remove(); shell.hidden = false;
    $('#logout-btn').onclick = event => busy(event.currentTarget, logout);
    // Menú del avatar (estándar: avatar → desplegable con "Cerrar sesión").
    const userToggle = $('#user-menu-toggle'); const userPanel = $('#user-menu-panel');
    function closeUserMenu(returnFocus = false) {
        if (userPanel.hidden) return;
        userPanel.hidden = true; userToggle.setAttribute('aria-expanded', 'false');
        if (returnFocus) userToggle.focus();
    }
    userToggle.onclick = () => {
        if (!userPanel.hidden) return closeUserMenu();
        userPanel.hidden = false; userToggle.setAttribute('aria-expanded', 'true');
        userPanel.querySelector('[role=menuitem]')?.focus();
    };
    document.addEventListener('click', event => { if (!event.target.closest('.user-menu')) closeUserMenu(); });
    userPanel.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); closeUserMenu(true); }
        if (event.key === 'Tab') closeUserMenu();
    });
    window.addEventListener('hashchange', () => closeUserMenu());
    const toggle = $('#menu-toggle'); const sidebar = $('#sidebar');
    const mobileMenu = window.matchMedia('(max-width: 960px)');
    function closeMenu(returnFocus = false) {
        sidebar.classList.remove('is-open'); sidebar.inert = mobileMenu.matches;
        toggle.setAttribute('aria-expanded', 'false'); $('#menu-backdrop').hidden = true;
        if (returnFocus) toggle.focus();
    }
    toggle.onclick = () => {
        const open = sidebar.classList.toggle('is-open');
        sidebar.inert = !open && mobileMenu.matches;
        toggle.setAttribute('aria-expanded', String(open)); $('#menu-backdrop').hidden = !open;
        if (open) sidebar.querySelector('button,a')?.focus();
    };
    $('#menu-backdrop').onclick = () => closeMenu(true);
    $('#menu-close').onclick = () => closeMenu(true);
    mobileMenu.addEventListener('change', () => closeMenu()); closeMenu();
    document.addEventListener('keydown', event => {
        if (!sidebar.classList.contains('is-open')) return;
        if (event.key === 'Escape') closeMenu(true);
        if (event.key === 'Tab') {
            const links = [...sidebar.querySelectorAll('a[href],button:not([disabled])')];
            const first = links[0], last = links.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    const module = role === 'ESTUDIANTE' ? await import('./student') : await import('./coordinator');
    const campusSwitcher = $('#campus-switcher');
    if (role === 'COORDINADOR') {
        try {
            const response = await api('/campuses');
            const campuses = response.data || [];
            const options = $('#campus-switcher-options');
            if (campuses.length) {
                const availableCodes = new Set(campuses.map(campus => campus.codigo));
                if (!availableCodes.has(campusCode())) saveCampusCode('CENTRAL');
                options.innerHTML = campuses.map(campus => '<button type="button" class="campus-option" role="radio" aria-checked="' + String(campus.codigo === campusCode()) + '" data-campus="' + escape(campus.codigo) + '">' + escape(campus.nombre) + '</button>').join('');
                campusSwitcher.hidden = false;
                options.addEventListener('click', async event => {
                    const button = event.target.closest('[data-campus]');
                    if (!button || button.dataset.campus === campusCode()) return;
                    const dirty = [...document.querySelectorAll('dialog[open] form,[data-import-form]')].some(form =>
                        form.dataset.dirty === 'true' || Boolean(form.elements.file?.files?.length) || Boolean(form.querySelector('[data-import-report]')?.textContent.trim()),
                    );
                    if (dirty && !window.confirm('Hay cambios o una importaci\u00f3n sin confirmar. Al cambiar de sede se descartar\u00e1n. \u00bfDeseas continuar?')) return;
                    saveCampusCode(button.dataset.campus);
                    options.querySelectorAll('[data-campus]').forEach(option => option.setAttribute('aria-checked', String(option === button)));
                    document.querySelectorAll('dialog[open]').forEach(dialog => dialog.close());
                    await navigate();
                });
                options.addEventListener('keydown', event => {
                    const buttons = [...options.querySelectorAll('[data-campus]')];
                    const index = buttons.indexOf(event.target.closest('[data-campus]'));
                    const next = event.key === 'ArrowRight' || event.key === 'ArrowDown' ? (index + 1) % buttons.length : event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? (index - 1 + buttons.length) % buttons.length : -1;
                    if (next >= 0) { event.preventDefault(); buttons[next].focus(); buttons[next].click(); }
                });
            }
        } catch (error) {
            showError(error);
        }
    }
    let generation = 0;
    async function navigate() {
        const current = ++generation;
        document.querySelectorAll('dialog').forEach(dialog => dialog.close());
        const key = window.location.hash.slice(1) || 'dashboard';
        const links = [...document.querySelectorAll('[data-section]')];
        const active = links.find(link => link.dataset.section === key);
        if (!active) { window.location.hash = 'dashboard'; return; }
        links.forEach(link => link.toggleAttribute('aria-current', link === active));
        if (active) active.setAttribute('aria-current', 'page');
        $('#breadcrumb').textContent = active.textContent.trim();
        closeMenu(); $('#flash').hidden = true;
        const previous = $('#screen');
        previous?._coordinatorController?.abort();
        const root = document.createElement('section'); root.id = 'screen'; root.setAttribute('aria-busy', 'true');
        root.innerHTML = '<div class="empty loading" role="status">Cargando información académica…</div>'; previous.replaceWith(root);
        try { await module.render(key, root, user); }
        catch (error) {
            if (current !== generation) return;
            root.innerHTML = '<div class="empty"><h1>No se pudo cargar esta sección</h1><p>' + escape(error.message) + '</p><button class="btn" id="retry-screen">Volver a intentar</button></div>';
            $('#retry-screen', root).onclick = navigate; showError(error);
        } finally {
            if (current === generation) {
                root.removeAttribute('aria-busy');
                root.querySelectorAll('h1').forEach(el => el.setAttribute('tabindex', '-1'));
                root.querySelector('h1')?.focus();
            }
        }
    }
    window.addEventListener('hashchange', navigate);
    window.addEventListener('storage', event => {
        if (event.key === 'pm_token' && !event.newValue) window.location.assign('/login');
        if (event.key === 'pm_user' && event.newValue) {
            try {
                const otherUser = JSON.parse(event.newValue);
                if (otherUser?.id !== user.id || otherUser?.rol !== user.rol) {
                    saveCampusCode('CENTRAL');
                    window.location.reload();
                }
            } catch { window.location.assign('/login'); }
        }
    });
    const expiry = auth.expiresAt();
    if (expiry) {
        const delay = new Date(expiry).getTime() - Date.now();
        if (delay > 0) setTimeout(() => { flash('Tu sesión está próxima a vencer. Guarda los cambios; el servidor puede solicitar un nuevo inicio de sesión.', 'info'); }, Math.max(0, delay - 5 * 60 * 1000));
    }
    await navigate();
}
document.addEventListener('DOMContentLoaded', () => { startLogin().catch(showError); startApp().catch(showError); });
