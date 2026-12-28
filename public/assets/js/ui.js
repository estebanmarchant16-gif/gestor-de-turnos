import { api, session } from './api.js';

/**
 * Crea un elemento. El texto se inserta siempre como texto, nunca como HTML,
 * así que los datos escritos por usuarios no pueden inyectar código.
 */
export function h(tag, props = {}, ...children) {
    const element = document.createElement(tag);
    for (const [name, value] of Object.entries(props)) {
        if (value === null || value === undefined || value === false) continue;
        if (name.startsWith('on')) element.addEventListener(name.slice(2), value);
        else if (name === 'style') Object.assign(element.style, value);
        else if (name === 'value') element.value = value;
        else element.setAttribute(name, value === true ? '' : value);
    }
    element.append(...children.flat().filter((child) => child !== null && child !== undefined && child !== false));
    if (tag === 'select' && props.value !== undefined) element.value = props.value;
    return element;
}

let toastTimer;
export function toast(message) {
    const box = document.getElementById('toast');
    box.textContent = message;
    box.classList.add('on');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => box.classList.remove('on'), 5000);
}

/** Envuelve una acción de botón: evita el doble clic y muestra el error si falla. */
export function action(run) {
    return async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            await run();
        } catch (error) {
            toast(error.message);
        } finally {
            button.disabled = false;
        }
    };
}

export function field(label, name, props = {}, control = null) {
    const errorId = `error-${name}`;
    const input = control ?? h(props.rows ? 'textarea' : 'input', { name, ...props });
    return h('label', { class: 'field', 'data-field': name }, h('span', {}, label), input, h('span', { class: 'error', id: errorId }));
}

export function check(label, name, checked) {
    return h('label', { class: 'check' }, h('input', { type: 'checkbox', name, checked }), label);
}

export function select(name, options, value = '') {
    return h('select', { name, value }, options.map(([key, text]) => h('option', { value: key }, text)));
}

/** Formulario que muestra junto a cada campo los errores 422 de la API. */
export function form(children, submitLabel, onSubmit, extra = []) {
    const general = h('p', { class: 'form-error', role: 'alert' });
    const button = h('button', { class: 'btn' }, submitLabel);
    return h('form', {
        class: 'stack',
        novalidate: true,
        async onsubmit(event) {
            event.preventDefault();
            const target = event.currentTarget;
            general.textContent = '';
            target.querySelectorAll('[data-field]').forEach((label) => setError(label, ''));
            button.disabled = true;
            try {
                await onSubmit(Object.fromEntries(new FormData(target)), target);
            } catch (error) {
                const fields = error.fields ?? {};
                let first = null;
                for (const [name, message] of Object.entries(fields)) {
                    const label = target.querySelector(`[data-field="${name}"]`);
                    if (label) {
                        setError(label, message);
                        first ??= label.querySelector('input, select, textarea');
                    } else {
                        general.textContent = message;
                    }
                }
                if (!Object.keys(fields).length) general.textContent = error.message;
                first?.focus();
            } finally {
                button.disabled = false;
            }
        },
    }, children, general, h('div', { class: 'actions' }, button, extra));
}

function setError(label, message) {
    const input = label.querySelector('input, select, textarea');
    label.querySelector('.error').textContent = message;
    input.setAttribute('aria-invalid', String(message !== ''));
    if (message) input.setAttribute('aria-describedby', label.querySelector('.error').id);
    else input.removeAttribute('aria-describedby');
}

/** Abre un diálogo modal. `build` recibe la función que lo cierra. */
export function dialog(title, build) {
    const element = h('dialog', { 'aria-label': title, onclose: () => element.remove() });
    element.append(h('div', { class: 'dialog stack' }, h('h2', {}, title), build(() => element.close())));
    document.body.append(element);
    element.showModal();
}

// Fechas. La API entrega la hora local del negocio, sin zona, y así se muestra:
// se opera en UTC para que la zona horaria del navegador no la altere.

const parse = (iso) => new Date(`${iso.slice(0, 10)}T00:00:00Z`);
const format = (options) => {
    const formatter = new Intl.DateTimeFormat('es', { ...options, timeZone: 'UTC' });
    return (iso) => formatter.format(parse(iso));
};
export const longDate = format({ weekday: 'long', day: 'numeric', month: 'long' });
export const shortDate = format({ day: 'numeric', month: 'short', year: 'numeric' });
export const weekday = format({ weekday: 'short' });
export const month = format({ month: 'short' });
export const dayNumber = (iso) => String(Number(iso.slice(8, 10)));
export const time = (iso) => iso.slice(11, 16);
export const minutes = (iso) => Number(iso.slice(11, 13)) * 60 + Number(iso.slice(14, 16));

export function addDays(iso, days) {
    const date = parse(iso);
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

/** Muestra los decimales solo cuando los hay: $ 12, $ 6,50. */
export function price(value) {
    const digits = Number.isInteger(Number(value)) ? 0 : 2;
    const options = { minimumFractionDigits: digits, maximumFractionDigits: digits };
    return `$ ${new Intl.NumberFormat('es', options).format(Number(value))}`;
}

// Estados del turno

export const STATUS = {
    pendiente: 'Pendiente',
    confirmada: 'Confirmada',
    completada: 'Completada',
    cancelada: 'Cancelada',
    no_asistio: 'No asistió',
};
const VERBS = {
    confirmada: ['Confirmar', 'Turno confirmado'],
    completada: ['Completar', 'Turno completado'],
    cancelada: ['Cancelar turno', 'Turno cancelado'],
    no_asistio: ['Marcar que no asistió', 'Ausencia registrada'],
};
export const status = (value) => h('span', { class: `status s-${value}` }, STATUS[value]);

/** Detalle de un turno con su historial y las acciones que permite su estado. */
export async function openAppointment(id, onChange) {
    const { data: turn, history } = await api('GET', `/appointments/${id}`);
    const isAdmin = session.user.role === 'admin';
    const transitions = isAdmin ? turn.allowed_transitions : turn.allowed_transitions.filter((to) => to === 'cancelada');

    dialog(turn.service.name, (close) => {
        const reason = field('Motivo (opcional)', 'reason', { maxlength: 255 });
        const change = (to) => action(async () => {
            const body = { reason: reason.querySelector('input').value };
            if (isAdmin) await api('PATCH', `/admin/appointments/${id}/status`, { ...body, status: to });
            else await api('POST', `/appointments/${id}/cancel`, body);
            close();
            toast(VERBS[to][1]);
            onChange();
        });

        return h('div', { class: 'detail stack' },
            h('p', {}, status(turn.status)),
            h('dl', {},
                h('dt', {}, 'Fecha'), h('dd', {}, longDate(turn.starts_at)),
                h('dt', {}, 'Hora'), h('dd', {}, `${time(turn.starts_at)} a ${time(turn.ends_at)}`),
                h('dt', {}, 'Profesional'), h('dd', {}, turn.professional.name),
                isAdmin && [h('dt', {}, 'Cliente'), h('dd', {}, turn.client.name),
                    h('dt', {}, 'Correo'), h('dd', {}, turn.client.email)],
                turn.notes && [h('dt', {}, 'Nota'), h('dd', {}, turn.notes)]),
            h('h3', {}, 'Historial'),
            h('ol', { class: 'history' }, history.map((entry) => h('li', {},
                h('strong', {}, entry.from_status ? STATUS[entry.to_status] : 'Reserva creada'),
                ` por ${entry.changed_by}`,
                h('div', { class: 'muted' }, `${shortDate(entry.created_at)}, ${time(entry.created_at)}`),
                entry.reason && h('div', {}, `Motivo: ${entry.reason}`)))),
            transitions.length > 0 && reason,
            h('div', { class: 'actions' },
                transitions.map((to) => h('button', {
                    class: `btn ${['cancelada', 'no_asistio'].includes(to) ? 'danger' : ''}`,
                    onclick: change(to),
                }, VERBS[to][0])),
                h('button', { class: 'btn plain', onclick: close }, 'Cerrar')));
    });
}
