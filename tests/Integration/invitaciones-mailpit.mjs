import assert from 'node:assert/strict';
import { setTimeout as esperar } from 'node:timers/promises';

const aula = 'http://127.0.0.1:8570';
const mailpit = 'http://127.0.0.1:8571';
const claveOperador = 'PruebaAulaVerde!5726';
const claveNueva = 'AccesoAulaVerde!5726';
const destinatario = 'persona-invitada@example.test';

function navegador() {
    const cookies = new Map();

    return async (ruta, datos) => {
        const respuesta = await fetch(new URL(ruta, aula), {
            redirect: 'manual',
            method: datos ? 'POST' : 'GET',
            headers: {
                Cookie: [...cookies.values()].join('; '),
                ...(datos && { 'Content-Type': 'application/x-www-form-urlencoded', Origin: aula }),
            },
            body: datos ? new URLSearchParams(datos) : undefined,
        });
        for (const cookie of respuesta.headers.getSetCookie()) {
            const par = cookie.split(';')[0];
            cookies.set(par.split('=')[0], par);
        }

        return respuesta;
    };
}

async function pagina(sesion, ruta, contenido) {
    const respuesta = await sesion(ruta);
    assert.equal(respuesta.status, 200, `GET ${new URL(ruta, aula).pathname}`);
    const html = await respuesta.text();
    assert.ok(html.includes(contenido), 'La página no muestra el estado esperado.');
    const token = html.match(/name="_token" value="([a-zA-Z0-9]+)"/)?.[1];
    assert.ok(token, 'Falta el token CSRF en el formulario.');

    return token;
}

async function entrar(sesion, correo, password) {
    const _token = await pagina(sesion, '/login', 'Iniciar sesión');
    const respuesta = await sesion('/login', { _token, email: correo, password });
    assert.equal(respuesta.status, 302, 'El inicio de sesión debe redirigir.');
    assert.equal(new URL(respuesta.headers.get('location'), aula).pathname, '/mi-cuenta');
}

async function correo(anterior = null) {
    for (let i = 0; i < 35; i++) {
        const listado = await fetch(`${mailpit}/api/v1/messages`).then((r) => r.json());
        const mensaje = listado.messages.find(({ ID, To }) => ID !== anterior && To.some(({ Address }) => Address === destinatario));
        if (mensaje) {
            const recibido = await fetch(`${mailpit}/api/v1/message/${mensaje.ID}`).then((r) => r.json());
            const crudo = await fetch(`${mailpit}/api/v1/message/${mensaje.ID}/raw`).then((r) => r.text());
            for (const tipo of ['multipart/alternative', 'text/plain', 'text/html']) {
                assert.ok(crudo.toLowerCase().includes(`content-type: ${tipo}`), `Falta ${tipo}.`);
            }
            assert.equal(recibido.To.length, 1, 'Se esperaba un único destinatario.');
            const url = recibido.Text.match(/http:\/\/[^\s]+\/activar-cuenta#[a-f0-9]{64}/)?.[0];
            assert.ok(url, 'El texto debe incluir un enlace directo con fragmento.');
            assert.ok(recibido.HTML.includes(`href="${url}"`), 'El texto y HTML deben usar el mismo enlace.');
            assert.ok(recibido.HTML.includes('Aula Verde'), 'Falta la identidad del proyecto.');
            assert.ok(!/<(?:img|script|iframe|link)\b|\bsrc\s*=|\burl\s*\(/i.test(recibido.HTML), 'Hay recursos externos o de seguimiento en el correo.');
            const enlaces = [...recibido.HTML.matchAll(/\bhref="([^"]+)"/g)];
            assert.equal(enlaces.length, 1, 'El correo solo debe incluir el enlace de activación.');
            const destino = new URL(url);
            assert.ok(destino.origin === aula && destino.pathname === '/activar-cuenta' && !destino.search, 'El destino del correo no es la ruta aislada esperada.');

            return { id: mensaje.ID, codigo: destino.hash.slice(1) };
        }
        await esperar(500);
    }
    throw new Error('Mailpit no recibió la invitación esperada.');
}

const administrador = navegador();
await entrar(administrador, 'admin@example.test', claveOperador);
const csrfAlta = await pagina(administrador, '/gestion/1/usuarios/crear', '12 horas');
const alta = await administrador('/gestion/1/usuarios', {
    _token: csrfAlta, nombre: 'Personal invitado de ensayo', correo: destinatario, rol: 'coordinador', confirmacion: '1',
});
assert.equal(alta.status, 302, 'El alta debe redirigir al detalle.');
const id = new URL(alta.headers.get('location'), aula).pathname.match(/\/gestion\/1\/usuarios\/(\d+)$/)?.[1];
assert.ok(id, 'No se creó la cuenta institucional.');
const primero = await correo();

const superadmin = navegador();
await entrar(superadmin, 'super@example.test', claveOperador);
const baseGlobal = `/administracion-global/cuentas/${id}`;
const csrfReenvio = await pagina(superadmin, `${baseGlobal}/confirmar/reenviar-invitacion`, '12 horas');
const reenvio = await superadmin(`${baseGlobal}/reenviar-invitacion`, { _token: csrfReenvio, current_password: claveOperador, confirmacion: '1' });
assert.equal(reenvio.status, 302, 'El reenvío debe confirmar y redirigir.');
assert.equal(new URL(reenvio.headers.get('location'), aula).pathname, baseGlobal);
const segundo = await correo(primero.id);
assert.ok(segundo.codigo !== primero.codigo, 'El reenvío debe reemplazar el código.');

const titular = navegador();
const csrfAceptacion = await pagina(titular, '/activar-cuenta', 'Confirma la contraseña');
const datos = { _token: csrfAceptacion, password: claveNueva, password_confirmation: claveNueva };
const invalida = await titular('/activar-cuenta', { ...datos, codigo: primero.codigo });
assert.equal(invalida.status, 302, 'El código anterior debe rechazarse.');
await pagina(titular, '/activar-cuenta', 'La invitación no está disponible');
const activada = await titular('/activar-cuenta', { ...datos, codigo: segundo.codigo });
assert.equal(activada.status, 303, 'La aceptación debe activar y redirigir.');
await pagina(titular, '/login', 'Tu cuenta está activa');
await entrar(titular, destinatario, claveNueva);
assert.equal((await titular('/mi-cuenta')).status, 200);

console.log('Mailpit: alta, reenvío global, rechazo del enlace anterior, activación y sesión OK. MIME y enlace directo sin recursos de seguimiento OK.');
