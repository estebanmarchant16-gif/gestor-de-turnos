import { api, query, session, sessionRequest } from './api.js';
import { go } from './app.js';
import {
    action, addDays, dayNumber, field, form, h, longDate, month, openAppointment, price, status, time, toast, weekday,
} from './ui.js';

// La selección sobrevive a la navegación, para no perderla al iniciar sesión a mitad de una reserva.
const choice = { service: null, professional: null, date: null, slot: null, notes: '' };

export async function bookingView() {
    const [{ data: services }, { data: professionals }] = await Promise.all([
        api('GET', '/services'),
        api('GET', '/professionals'),
    ]);
    if (!services.length || !professionals.length) {
        return h('div', { class: 'empty' }, h('h1', {}, 'Reservas en pausa'),
            h('p', {}, 'Todavía no hay servicios disponibles para reservar.'));
    }
    choice.professional ??= professionals[0];
    choice.date ??= addDays(session.today, 1);
    let weekStart = choice.date;
    let slotsRequest = 0;

    const serviceList = h('div', { class: 'options' });
    const professionalList = h('div', { class: 'picks' });
    const week = h('div', { class: 'week' });
    const times = h('div', { 'aria-live': 'polite' });
    const ticket = h('aside', { class: 'ticket' });

    const pick = (changes) => {
        Object.assign(choice, { slot: null }, changes);
        render();
    };

    function render() {
        serviceList.replaceChildren(...services.map((service) => h('button', {
            class: 'option',
            'aria-pressed': String(choice.service?.id === service.id),
            onclick: () => pick({ service }),
        }, h('strong', {}, service.name), h('span', { class: 'price' }, price(service.price)),
        h('small', {}, service.description), h('small', {}, `${service.duration_minutes} min`))));

        professionalList.replaceChildren(...professionals.map((professional) => h('button', {
            class: 'pick',
            'aria-pressed': String(choice.professional.id === professional.id),
            onclick: () => pick({ professional }),
        }, professional.name)));

        renderWeek();
        renderTimes();
        renderTicket();
    }

    function renderWeek() {
        const move = (days) => () => {
            const next = addDays(weekStart, days);
            weekStart = next < session.today ? session.today : next;
            renderWeek();
        };
        const days = Array.from({ length: 7 }, (_, i) => addDays(weekStart, i));
        week.replaceChildren(
            h('button', {
                class: 'pick step', 'aria-label': 'Días anteriores', disabled: weekStart <= session.today, onclick: move(-7),
            }, '‹'),
            ...days.map((date) => h('button', {
                class: 'pick',
                'aria-label': longDate(date),
                'aria-pressed': String(choice.date === date),
                onclick: () => pick({ date }),
            }, weekday(date), h('b', {}, dayNumber(date)), month(date))),
            h('button', { class: 'pick step', 'aria-label': 'Días siguientes', onclick: move(7) }, '›'),
        );
    }

    async function renderTimes() {
        if (!choice.service) {
            times.replaceChildren(h('p', { class: 'muted' }, 'Elige un servicio para ver los horarios libres.'));
            return;
        }
        // Si se cambia de día rápidamente, solo cuenta la última respuesta.
        const request = ++slotsRequest;
        let content;
        try {
            const { data: slots } = await api('GET', `/availability${query({
                service_id: choice.service.id, professional_id: choice.professional.id, date: choice.date,
            })}`);
            content = slots.length
                ? h('div', { class: 'times' }, slots.map((slot) => h('button', {
                    class: 'pick',
                    'data-slot': slot.starts_at,
                    'aria-pressed': String(choice.slot?.starts_at === slot.starts_at),
                    onclick: () => {
                        choice.slot = slot;
                        times.querySelectorAll('[data-slot]').forEach((button) => {
                            button.setAttribute('aria-pressed', String(button.dataset.slot === slot.starts_at));
                        });
                        renderTicket();
                    },
                }, time(slot.starts_at))))
                : h('p', {}, `No quedan horarios con ${choice.professional.name} ese día. Prueba con otra fecha o profesional.`);
        } catch (error) {
            content = h('p', { class: 'form-error' }, error.message);
        }
        if (request === slotsRequest) times.replaceChildren(content);
    }

    function renderTicket() {
        const { service, professional, date, slot } = choice;
        const notes = field('Nota para el local (opcional)', 'notes', {
            rows: 2, maxlength: 500, value: choice.notes, oninput: (event) => { choice.notes = event.target.value; },
        });
        const confirm = action(async () => {
            if (!session.user) {
                go('/ingresar');
                return;
            }
            try {
                await api('POST', '/appointments', {
                    service_id: service.id, professional_id: professional.id, starts_at: slot.starts_at, notes: choice.notes,
                });
            } catch (error) {
                // Alguien más tomó el horario: se actualiza la lista para elegir otro.
                if (error.status === 409) pick({});
                throw new Error(Object.values(error.fields ?? {})[0] ?? error.message);
            }
            Object.assign(choice, { service: null, slot: null, notes: '' });
            toast('Turno reservado. El local lo confirmará pronto.');
            go('/mis-turnos');
        });

        ticket.replaceChildren(
            h('h2', {}, 'Tu turno'),
            h('dl', {},
                h('dt', {}, 'Servicio'), h('dd', {}, service?.name ?? 'Sin elegir'),
                h('dt', {}, 'Con'), h('dd', {}, professional.name),
                h('dt', {}, 'Día'), h('dd', {}, longDate(date)),
                h('dt', {}, 'Hora'), h('dd', {}, slot ? `${time(slot.starts_at)} a ${time(slot.ends_at)}` : 'Sin elegir'),
                service && [h('dt', {}, 'Precio'), h('dd', {}, price(service.price))]),
            slot ? notes : '',
            h('button', { class: 'btn wide', disabled: !slot, onclick: confirm },
                session.user ? 'Reservar turno' : 'Ingresar para reservar'),
        );
    }

    render();
    return h('div', {},
        h('div', { class: 'head' }, h('h1', {}, 'Reserva tu turno')),
        h('div', { class: 'booking' },
            h('div', {},
                h('section', {}, h('h2', {}, 'Servicio'), serviceList),
                h('section', {}, h('h2', {}, 'Profesional'), professionalList),
                h('section', {}, h('h2', {}, 'Día'), week),
                h('section', {}, h('h2', {}, 'Hora'), times)),
            ticket));
}

export async function myAppointmentsView(params, refresh) {
    const page = Number(params.get('pagina')) || 1;
    const { data: turns, meta } = await api('GET', `/appointments${query({ page })}`);
    if (!meta.total) {
        return h('div', { class: 'empty' }, h('h1', {}, 'Mis turnos'),
            h('p', {}, 'Aún no tienes turnos. Cuando reserves uno, lo verás aquí.'),
            h('a', { class: 'btn', href: '/' }, 'Reservar turno'));
    }
    return h('div', {},
        h('div', { class: 'head' }, h('h1', {}, 'Mis turnos'), h('a', { class: 'btn', href: '/' }, 'Reservar turno')),
        h('ul', { class: 'turns' }, turns.map((turn) => h('li', { class: 'turn' },
            h('div', { class: 'day' }, h('b', {}, dayNumber(turn.starts_at)), `${month(turn.starts_at)} ${turn.starts_at.slice(0, 4)}`),
            h('div', {}, h('h3', {}, turn.service.name),
                h('p', { class: 'muted' }, `${time(turn.starts_at)} a ${time(turn.ends_at)}, con ${turn.professional.name}`)),
            status(turn.status),
            h('button', { class: 'btn plain small', onclick: action(() => openAppointment(turn.id, refresh)) }, 'Ver detalle')))),
        pager(meta, (next) => go(`/mis-turnos${query({ pagina: next })}`)));
}

export function pager(meta, onPage) {
    if (meta.pages <= 1) return null;
    return h('nav', { class: 'pager', 'aria-label': 'Páginas' },
        h('button', { class: 'btn plain small', disabled: meta.page <= 1, onclick: () => onPage(meta.page - 1) }, 'Anterior'),
        `Página ${meta.page} de ${meta.pages}`,
        h('button', { class: 'btn plain small', disabled: meta.page >= meta.pages, onclick: () => onPage(meta.page + 1) }, 'Siguiente'));
}

/** Tras entrar, vuelve a la reserva si había una a medias. */
// Cuentas del seeder. Sus botones solo aparecen en modo demo.
const DEMO_ACCOUNTS = [
    ['Entrar como cliente', 'cliente@demo.test'],
    ['Entrar como administración', 'admin@demo.test'],
];
const DEMO_PASSWORD = 'demo1234';

function demoAccess() {
    return h('div', { class: 'stack' },
        h('p', {}, 'Esto es una demostración con datos ficticios. Elige con qué cuenta quieres recorrerla:'),
        h('div', { class: 'actions' }, DEMO_ACCOUNTS.map(([label, email]) => h('button', {
            class: 'btn',
            onclick: action(async () => {
                await sessionRequest('POST', '/auth/login', { email, password: DEMO_PASSWORD });
                afterLogin();
            }),
        }, label))));
}

function afterLogin() {
    if (session.user.role === 'admin') go('/admin/agenda');
    else go(choice.slot ? '/' : '/mis-turnos');
}

export function loginView() {
    return h('div', { class: 'auth panel stack' },
        h('h1', {}, 'Ingresar'),
        session.demo && demoAccess(),
        form([
            field('Correo', 'email', { type: 'email', autocomplete: 'email' }),
            field('Contraseña', 'password', { type: 'password', autocomplete: 'current-password' }),
        ], 'Ingresar', async (values) => {
            await sessionRequest('POST', '/auth/login', values);
            afterLogin();
        }),
        !session.demo && h('p', {}, '¿Primera vez? ', h('a', { href: '/registro' }, 'Crea tu cuenta')));
}

export function registerView() {
    return h('div', { class: 'auth panel stack' },
        h('h1', {}, 'Crear cuenta'),
        form([
            field('Nombre', 'name', { autocomplete: 'name' }),
            field('Correo', 'email', { type: 'email', autocomplete: 'email' }),
            field('Contraseña (mínimo 8 caracteres)', 'password', { type: 'password', autocomplete: 'new-password' }),
        ], 'Crear cuenta', async (values) => {
            await sessionRequest('POST', '/auth/register', values);
            afterLogin();
        }),
        h('p', {}, '¿Ya tienes cuenta? ', h('a', { href: '/ingresar' }, 'Ingresa')));
}
