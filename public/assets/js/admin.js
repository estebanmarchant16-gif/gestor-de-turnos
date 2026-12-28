import { api, query, session } from './api.js';
import { go } from './app.js';
import { pager } from './client.js';
import {
    STATUS, action, addDays, check, dialog, field, form, h, longDate, minutes, openAppointment, price, select,
    shortDate, status, time, toast,
} from './ui.js';

const DAYS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
const PIXELS_PER_MINUTE = 1.5;

export async function agendaView(params, refresh) {
    const date = /^\d{4}-\d{2}-\d{2}$/.test(params.get('fecha') ?? '') ? params.get('fecha') : session.today;
    const [{ data: turns }, { data: staff }, { data: hours }, { data: blocks }] = await Promise.all([
        api('GET', `/admin/appointments${query({ date_from: date, date_to: date, per_page: 100 })}`),
        api('GET', '/admin/professionals'),
        api('GET', '/admin/business-hours'),
        api('GET', '/admin/blocks'),
    ]);
    const show = (day) => go(`/admin/agenda${query({ fecha: day })}`);
    const visible = turns.filter((turn) => turn.status !== 'cancelada');
    const cancelled = turns.length - visible.length;
    const lanes = staff.filter((person) => person.is_active || visible.some((turn) => turn.professional.id === person.id));

    const weekday = new Date(`${date}T00:00:00Z`).getUTCDay();
    const today = hours.find((day) => day.day_of_week === weekday);
    const open = today?.is_open ? [minutes(`${date}T${today.start_time}`), minutes(`${date}T${today.end_time}`)] : null;
    // Si cambió el horario después de reservar, la agenda se estira para no ocultar turnos.
    const starts = [...(open ? [open[0]] : []), ...visible.map((turn) => minutes(turn.starts_at))];
    const ends = [...(open ? [open[1]] : []), ...visible.map((turn) => minutes(turn.ends_at))];

    let board;
    if (!starts.length || !lanes.length) {
        board = h('div', { class: 'empty' }, h('p', {}, lanes.length ? 'El local no atiende este día.' : 'Aún no hay profesionales.'),
            h('a', { class: 'btn plain', href: lanes.length ? '/admin/horarios' : '/admin/servicios' },
                lanes.length ? 'Cambiar horarios' : 'Agregar profesional'));
    } else {
        const from = Math.floor(Math.min(...starts) / 60) * 60;
        const to = Math.ceil(Math.max(...ends) / 60) * 60;
        const place = (start, end) => ({
            top: `${(start - from) * PIXELS_PER_MINUTE}px`,
            height: `${(end - start) * PIXELS_PER_MINUTE - 2}px`,
        });
        const height = `${(to - from) * PIXELS_PER_MINUTE}px`;
        const labels = Array.from({ length: (to - from) / 60 + 1 }, (_, i) => from + i * 60);

        const blockedIn = (person) => blocks
            .filter((block) => block.professional_id === null || block.professional_id === person.id)
            .filter((block) => block.starts_at < `${date}T24:00` && block.ends_at > `${date}T00:00`)
            .map((block) => {
                const start = Math.max(from, block.starts_at.slice(0, 10) < date ? 0 : minutes(block.starts_at));
                const end = Math.min(to, block.ends_at.slice(0, 10) > date ? 1440 : minutes(block.ends_at));
                return end > start && h('div', { class: 'closed', style: place(start, end) }, block.reason);
            });

        board = h('div', { class: 'agenda-wrap' }, h('div', {
            class: 'agenda', style: { gridTemplateColumns: `4rem repeat(${lanes.length}, minmax(10rem, 1fr))` },
        },
        h('div', { class: 'who' }), lanes.map((person) => h('div', { class: 'who' }, person.name)),
        h('div', { class: 'hours', style: { height } }, labels.map((label) => h('span', {
            style: { top: `${(label - from) * PIXELS_PER_MINUTE}px` },
        }, `${String(label / 60).padStart(2, '0')}:00`))),
        lanes.map((person) => h('div', {
            class: 'lane', style: { height, backgroundSize: `100% ${60 * PIXELS_PER_MINUTE}px` },
        }, blockedIn(person), visible.filter((turn) => turn.professional.id === person.id).map((turn) => h('button', {
            class: `block s-${turn.status}`,
            style: place(minutes(turn.starts_at), minutes(turn.ends_at)),
            'aria-label': `${time(turn.starts_at)}, ${turn.client.name}, ${turn.service.name}, ${STATUS[turn.status]}`,
            onclick: action(() => openAppointment(turn.id, refresh)),
        }, h('b', {}, `${time(turn.starts_at)} ${turn.client.name}`), turn.service.name))))));
    }

    return h('div', {},
        h('div', { class: 'head' },
            h('div', {}, h('h1', {}, 'Agenda'), h('p', {}, longDate(date))),
            h('div', { class: 'daynav' },
                h('button', { class: 'btn plain small', onclick: () => show(addDays(date, -1)) }, 'Día anterior'),
                h('button', { class: 'btn plain small', disabled: date === session.today, onclick: () => show(session.today) }, 'Hoy'),
                h('button', { class: 'btn plain small', onclick: () => show(addDays(date, 1)) }, 'Día siguiente'),
                h('input', { type: 'date', 'aria-label': 'Ir a una fecha', value: date, onchange: (event) => event.target.value && show(event.target.value) }))),
        board,
        h('div', { class: 'legend' }, ['pendiente', 'confirmada', 'completada', 'no_asistio'].map(status),
            cancelled > 0 && h('a', { href: `/admin/turnos${query({ date_from: date, date_to: date, status: 'cancelada' })}` },
                cancelled === 1 ? 'Ver 1 turno cancelado' : `Ver ${cancelled} turnos cancelados`)));
}

export async function appointmentsView(params, refresh) {
    const names = ['date_from', 'date_to', 'status', 'professional_id', 'service_id', 'client'];
    const filters = Object.fromEntries(names.map((name) => [name, params.get(name) ?? '']));
    const [{ data: turns, meta }, { data: services }, { data: staff }] = await Promise.all([
        api('GET', `/admin/appointments${query({ ...filters, page: params.get('page') })}`),
        api('GET', '/admin/services'),
        api('GET', '/admin/professionals'),
    ]);
    const options = (label, items) => [['', label], ...items.map((item) => [String(item.id), item.name])];
    const apply = (values) => go(`/admin/turnos${query(values)}`);

    const filterForm = h('form', {
        class: 'filters',
        onsubmit: (event) => {
            event.preventDefault();
            apply(Object.fromEntries(new FormData(event.currentTarget)));
        },
    },
    field('Desde', 'date_from', { type: 'date', value: filters.date_from }),
    field('Hasta', 'date_to', { type: 'date', value: filters.date_to }),
    field('Estado', 'status', {}, select('status', [['', 'Todos'], ...Object.entries(STATUS)], filters.status)),
    field('Profesional', 'professional_id', {}, select('professional_id', options('Todos', staff), filters.professional_id)),
    field('Servicio', 'service_id', {}, select('service_id', options('Todos', services), filters.service_id)),
    field('Cliente', 'client', { type: 'search', placeholder: 'Nombre o correo', value: filters.client }),
    h('div', { class: 'actions' }, h('button', { class: 'btn' }, 'Filtrar'),
        h('a', { class: 'btn plain', href: '/admin/turnos' }, 'Limpiar')));

    return h('div', {},
        h('div', { class: 'head' }, h('h1', {}, 'Turnos'), h('p', {}, meta.total === 1 ? '1 resultado' : `${meta.total} resultados`)),
        filterForm,
        turns.length
            ? h('div', { class: 'table-wrap' }, h('table', {},
                h('thead', {}, h('tr', {}, ['Fecha', 'Hora', 'Cliente', 'Servicio', 'Profesional', 'Estado', ''].map((title) => h('th', {}, title)))),
                h('tbody', {}, turns.map((turn) => h('tr', {},
                    h('td', {}, shortDate(turn.starts_at)), h('td', {}, time(turn.starts_at)), h('td', {}, turn.client.name),
                    h('td', {}, turn.service.name), h('td', {}, turn.professional.name), h('td', {}, status(turn.status)),
                    h('td', { class: 'num' }, h('button', {
                        class: 'btn plain small',
                        'aria-label': `Gestionar turno de ${turn.client.name}`,
                        onclick: action(() => openAppointment(turn.id, refresh)),
                    }, 'Gestionar')))))))
            : h('div', { class: 'empty' }, h('p', {}, 'Ningún turno coincide con estos filtros.')),
        pager(meta, (page) => apply({ ...filters, page })));
}

export async function catalogView(params, refresh) {
    const [{ data: services }, { data: staff }] = await Promise.all([
        api('GET', '/admin/services'),
        api('GET', '/admin/professionals'),
    ]);

    const save = (path, item, body, close, message) => (
        item ? api('PUT', `${path}/${item.id}`, body) : api('POST', path, body)
    ).then(() => { close(); toast(message); refresh(); });

    const editService = (service) => () => dialog(service ? 'Editar servicio' : 'Nuevo servicio', (close) => form([
        field('Nombre', 'name', { value: service?.name, maxlength: 100 }),
        field('Descripción', 'description', { rows: 2, value: service?.description, maxlength: 500 }),
        h('div', { class: 'row' },
            field('Duración en minutos', 'duration_minutes', { type: 'number', min: 5, max: 480, step: 5, value: service?.duration_minutes ?? 30 }),
            field('Precio', 'price', { inputmode: 'decimal', value: service?.price })),
        check('Disponible para reservar', 'is_active', service?.is_active ?? true),
    ], 'Guardar servicio', (values, target) => save('/admin/services', service, {
        ...values, price: values.price.trim().replace(',', '.'), is_active: target.elements.is_active.checked,
    }, close, 'Servicio guardado'), h('button', { type: 'button', class: 'btn plain', onclick: close }, 'Descartar')));

    const editPerson = (person) => () => dialog(person ? 'Editar profesional' : 'Nuevo profesional', (close) => form([
        field('Nombre', 'name', { value: person?.name, maxlength: 100 }),
        check('Atiende turnos', 'is_active', person?.is_active ?? true),
    ], 'Guardar profesional', (values, target) => save('/admin/professionals', person, {
        name: values.name, is_active: target.elements.is_active.checked,
    }, close, 'Profesional guardado'), h('button', { type: 'button', class: 'btn plain', onclick: close }, 'Descartar')));

    const edit = (item, open) => h('td', { class: 'num' }, h('button', {
        class: 'btn plain small', 'aria-label': `Editar ${item.name}`, onclick: open,
    }, 'Editar'));

    return h('div', {},
        h('div', { class: 'head' }, h('h1', {}, 'Servicios y equipo')),
        h('section', {},
            h('div', { class: 'split' }, h('h2', {}, 'Servicios'), h('button', { class: 'btn', onclick: editService(null) }, 'Agregar servicio')),
            h('div', { class: 'table-wrap' }, h('table', {},
                h('thead', {}, h('tr', {}, h('th', {}, 'Nombre'), h('th', { class: 'num' }, 'Duración'), h('th', { class: 'num' }, 'Precio'), h('th', {}, 'Disponible'), h('th', {}))),
                h('tbody', {}, services.map((service) => h('tr', { class: service.is_active ? '' : 'off' },
                    h('td', {}, service.name), h('td', { class: 'num' }, `${service.duration_minutes} min`),
                    h('td', { class: 'num' }, price(service.price)), h('td', {}, service.is_active ? 'Sí' : 'No'),
                    edit(service, editService(service)))))))),
        h('section', { class: 'gap' },
            h('div', { class: 'split' }, h('h2', {}, 'Profesionales'), h('button', { class: 'btn', onclick: editPerson(null) }, 'Agregar profesional')),
            h('div', { class: 'table-wrap' }, h('table', {},
                h('thead', {}, h('tr', {}, h('th', {}, 'Nombre'), h('th', {}, 'Atiende turnos'), h('th', {}))),
                h('tbody', {}, staff.map((person) => h('tr', { class: person.is_active ? '' : 'off' },
                    h('td', {}, person.name), h('td', {}, person.is_active ? 'Sí' : 'No'), edit(person, editPerson(person)))))))));
}

export async function scheduleView(params, refresh) {
    const [{ data: hours }, { data: blocks }, { data: staff }] = await Promise.all([
        api('GET', '/admin/business-hours'),
        api('GET', '/admin/blocks'),
        api('GET', '/admin/professionals'),
    ]);

    // La semana se muestra de lunes a domingo; la API cuenta desde el domingo.
    const rows = [1, 2, 3, 4, 5, 6, 0].map((number) => {
        const day = hours.find((item) => item.day_of_week === number)
            ?? { start_time: '09:00', end_time: '18:00', is_open: false };
        const start = h('input', { type: 'time', 'aria-label': `Apertura del ${DAYS[number]}`, value: day.start_time, disabled: !day.is_open });
        const end = h('input', { type: 'time', 'aria-label': `Cierre del ${DAYS[number]}`, value: day.end_time, disabled: !day.is_open });
        const open = h('input', {
            type: 'checkbox', checked: day.is_open, onchange: () => { start.disabled = end.disabled = !open.checked; },
        });
        return {
            element: h('div', { class: 'dayrow' }, h('label', { class: 'check' }, open, DAYS[number]), start, end),
            read: () => ({ day_of_week: number, start_time: start.value, end_time: end.value, is_open: open.checked }),
        };
    });

    const tomorrow = addDays(session.today, 1);
    return h('div', {},
        h('div', { class: 'head' }, h('h1', {}, 'Horarios')),
        h('div', { class: 'two' },
            h('section', { class: 'panel' }, h('h2', {}, 'Horario semanal'),
                form(rows.map((row) => row.element), 'Guardar horario', async () => {
                    await api('PUT', '/admin/business-hours', { days: rows.map((row) => row.read()) });
                    toast('Horario guardado. Los turnos ya reservados se mantienen.');
                })),
            h('div', { class: 'stack' },
                h('section', { class: 'panel' }, h('h2', {}, 'Bloquear un período'),
                    form([
                        field('A quién afecta', 'professional_id', {}, select('professional_id',
                            [['', 'A todo el local'], ...staff.map((person) => [String(person.id), person.name])])),
                        h('div', { class: 'row' },
                            field('Desde', 'starts_at', { type: 'datetime-local', value: `${tomorrow}T09:00` }),
                            field('Hasta', 'ends_at', { type: 'datetime-local', value: `${tomorrow}T13:00` })),
                        field('Motivo', 'reason', { maxlength: 255, placeholder: 'Feriado, mantenimiento…' }),
                    ], 'Bloquear período', async (values) => {
                        await api('POST', '/admin/blocks', values);
                        toast('Período bloqueado');
                        refresh();
                    })),
                h('section', { class: 'panel' }, h('h2', {}, 'Bloqueos vigentes y próximos'),
                    blocks.length
                        ? h('ul', { class: 'blocks' }, blocks.map((block) => h('li', {},
                            h('div', {}, h('strong', {}, block.reason), h('div', {}, block.professional_name ?? 'Todo el local'),
                                h('div', { class: 'muted' }, `${shortDate(block.starts_at)} ${time(block.starts_at)} a ${shortDate(block.ends_at)} ${time(block.ends_at)}`)),
                            h('button', {
                                class: 'btn plain small',
                                'aria-label': `Quitar bloqueo: ${block.reason}`,
                                onclick: action(async () => {
                                    await api('DELETE', `/admin/blocks/${block.id}`);
                                    toast('Bloqueo quitado');
                                    refresh();
                                }),
                            }, 'Quitar'))))
                        : h('p', { class: 'muted' }, 'No hay bloqueos programados.')))));
}
