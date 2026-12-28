import { session, sessionRequest } from './api.js';
import { agendaView, appointmentsView, catalogView, scheduleView } from './admin.js';
import { bookingView, loginView, myAppointmentsView, registerView } from './client.js';
import { action, h } from './ui.js';

// ruta: [vista, título, rol requerido]
const ROUTES = {
    '/': [bookingView, 'Reservar'],
    '/ingresar': [loginView, 'Ingresar'],
    '/registro': [registerView, 'Crear cuenta'],
    '/mis-turnos': [myAppointmentsView, 'Mis turnos', 'client'],
    '/admin/agenda': [agendaView, 'Agenda', 'admin'],
    '/admin/turnos': [appointmentsView, 'Turnos', 'admin'],
    '/admin/servicios': [catalogView, 'Servicios y equipo', 'admin'],
    '/admin/horarios': [scheduleView, 'Horarios', 'admin'],
};
const MENU = {
    guest: ['/', '/ingresar'],
    client: ['/', '/mis-turnos'],
    admin: ['/admin/agenda', '/admin/turnos', '/admin/servicios', '/admin/horarios'],
};

const main = document.getElementById('main');
let navigation = 0;

export function go(url) {
    history.pushState(null, '', url);
    render();
}

async function render({ keepScroll = false } = {}) {
    const current = ++navigation;
    const role = session.user?.role;
    const route = ROUTES[location.pathname];

    if (route?.[2] && route[2] !== role) {
        history.replaceState(null, '', role ? MENU[role][0] : '/ingresar');
        return render();
    }
    if (session.demo && location.pathname === '/registro') {
        history.replaceState(null, '', '/ingresar');
        return render();
    }
    // Quien administra no reserva, y con sesión iniciada sobra el formulario de ingreso.
    if (route && !route[2] && role && (role === 'admin' || location.pathname !== '/')) {
        history.replaceState(null, '', MENU[role][0]);
        return render();
    }

    renderBar(role);
    document.getElementById('demo').hidden = !session.demo;
    document.title = `${route?.[1] ?? 'Página no encontrada'} | Turnero`;

    let view;
    try {
        view = route
            ? await route[0](new URLSearchParams(location.search), () => render({ keepScroll: true }))
            : h('div', { class: 'empty' }, h('h1', {}, 'Esta página no existe'), h('a', { class: 'btn', href: '/' }, 'Ir al inicio'));
    } catch (error) {
        if (error.status === 401) {
            session.user = null;
            return go('/ingresar');
        }
        view = h('div', { class: 'empty' }, h('h1', {}, 'No se pudo cargar la página'), h('p', {}, error.message),
            h('button', { class: 'btn', onclick: () => render() }, 'Reintentar'));
    }
    // Si se navegó a otro lado mientras cargaba, esta vista ya no interesa.
    if (current !== navigation) return;
    main.replaceChildren(view);
    if (!keepScroll) {
        window.scrollTo(0, 0);
        main.focus({ preventScroll: true });
    }
}

function renderBar(role) {
    const links = MENU[role ?? 'guest'].map((path) => h('a', {
        href: path, 'aria-current': location.pathname === path ? 'page' : null,
    }, ROUTES[path][1]));
    const logout = h('button', {
        onclick: action(async () => {
            await sessionRequest('POST', '/auth/logout');
            go('/ingresar');
        }),
    }, 'Salir');
    document.getElementById('bar').replaceChildren(
        h('a', { class: 'brand', href: '/' }, 'Turnero'),
        h('nav', { 'aria-label': 'Principal' }, links, role ? logout : ''),
    );
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href^="/"]');
    if (link && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
        event.preventDefault();
        go(link.getAttribute('href'));
    }
});
window.addEventListener('popstate', () => render());

try {
    await sessionRequest('GET', '/auth/me');
    render();
} catch (error) {
    main.replaceChildren(h('div', { class: 'empty' }, h('h1', {}, 'No se pudo iniciar la aplicación'), h('p', {}, error.message)));
}
