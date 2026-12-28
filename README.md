# Gestor de turnos

Aplicación web para reservar y administrar turnos de un negocio de servicios: barbería, consultorio, taller o sala de reuniones. Los datos de ejemplo son de una barbería.

Resuelve dos problemas habituales: que dos personas terminen con el mismo horario, y que nadie sepa quién cambió un turno ni por qué. Está hecha en **PHP 8 y MySQL, sin framework**, con una API JSON y una interfaz web que la consume.

**[Ver la demo en línea](https://gestor-de-turnos-pllu.onrender.com)**: entra con un clic como cliente o administración, sin registrarte. Si nadie la visitó hace poco, tarda alrededor de un minuto en despertar.

![Agenda diaria por profesional](docs/agenda.png)

| Reserva del cliente | Detalle con historial |
| --- | --- |
| ![Pantalla de reserva](docs/reservar.png) | ![Detalle de un turno con sus acciones](docs/detalle-admin.png) |

## Qué hace

**Clientes:** se registran, consultan servicios y horarios libres, reservan, ven su historial y cancelan con la anticipación mínima exigida.

**Administración:** ve la agenda diaria por profesional, filtra y pagina los turnos, cambia su estado, y gestiona servicios, profesionales, horario semanal y bloqueos (feriados, vacaciones, mantenimiento).

## Cómo probarlo

### Con Docker

```bash
docker compose up --build
```

Abre <http://localhost:8000>. La base se crea y se llena con datos de ejemplo en el primer arranque. Si el puerto 8000 está ocupado, define `APP_PORT=8080` en un archivo `.env`.

### Sin Docker

Necesitas PHP 8.2 o superior con `pdo_mysql`, Composer y MySQL 8 (o MariaDB).

```sql
CREATE DATABASE turnos CHARACTER SET utf8mb4;
CREATE DATABASE turnos_test CHARACTER SET utf8mb4;
CREATE USER 'turnos'@'localhost' IDENTIFIED BY 'turnos';
GRANT ALL ON turnos.* TO 'turnos'@'localhost';
GRANT ALL ON turnos_test.* TO 'turnos'@'localhost';
```

```bash
composer install
cp .env.example .env
composer migrate
composer seed
composer start
```

### Publicar una demo

[`render.yaml`](render.yaml) describe una demo pública para el plan gratuito de [Render](https://render.com): crea un Blueprint desde este repositorio y no hay nada más que configurar. La demo corre en un solo contenedor, con la base de datos dentro, y es desechable a propósito: vuelve a los datos de ejemplo en cada arranque y cada seis horas. Ofrece entrar con un clic como cliente o administración, y no admite cuentas nuevas, porque cualquiera con la cuenta de administración vería sus correos.

Para probarla en tu equipo:

```bash
docker build -f docker/Dockerfile -t turnos-demo .
docker run --rm -p 8000:80 turnos-demo
```

### Cuentas de demostración

| Rol | Correo | Contraseña |
| --- | --- | --- |
| Administración | `admin@demo.test` | `demo1234` |
| Cliente | `cliente@demo.test` | `demo1234` |

`php bin/seed.php --fresh` borra todo y vuelve a cargar los datos de ejemplo. Ajusta `APP_TIMEZONE` en `.env` a la zona horaria del negocio; por defecto es UTC.

## Ciclo de vida de un turno

```mermaid
stateDiagram-v2
    [*] --> pendiente: el cliente reserva
    pendiente --> confirmada
    pendiente --> cancelada
    confirmada --> completada
    confirmada --> cancelada
    confirmada --> no_asistio
    completada --> [*]
    cancelada --> [*]
    no_asistio --> [*]
```

Las transiciones se definen en un solo lugar, el enum [`AppointmentStatus`](src/Models/AppointmentStatus.php). Cualquier otra responde `409 Conflict`. Además, `completada` y `no_asistio` solo se aceptan cuando el turno ya empezó. Cada cambio guarda quién lo hizo, cuándo y el motivo.

## API

Las rutas empiezan con `/api`. La sesión viaja en una cookie, y las peticiones que modifican datos llevan la cabecera `X-CSRF-Token` con el valor que entrega `GET /api/auth/me`. En [`requests.http`](requests.http) hay un recorrido completo, listo para la extensión REST Client de VS Code.

| Método | Ruta | Rol | Descripción |
| --- | --- | --- | --- |
| GET | `/auth/me` | Público | Usuario actual y token CSRF |
| POST | `/auth/register` | Público | Crear cuenta de cliente |
| POST | `/auth/login` | Público | Iniciar sesión |
| POST | `/auth/logout` | Público | Cerrar sesión |
| GET | `/services` | Público | Servicios activos |
| GET | `/professionals` | Público | Profesionales activos |
| GET | `/availability` | Público | Horarios libres (`service_id`, `professional_id`, `date`) |
| GET | `/appointments` | Cliente | Turnos propios, paginados |
| POST | `/appointments` | Cliente | Reservar |
| POST | `/appointments/{id}/cancel` | Cliente | Cancelar un turno propio |
| GET | `/appointments/{id}` | Dueño o admin | Detalle con historial |
| GET | `/admin/appointments` | Admin | Filtros `date_from`, `date_to`, `status`, `client`, `service_id`, `professional_id`, `page`, `per_page` |
| PATCH | `/admin/appointments/{id}/status` | Admin | Cambiar estado, con motivo opcional |
| GET, POST | `/admin/services` | Admin | Listar y crear servicios |
| PUT | `/admin/services/{id}` | Admin | Editar, activar o desactivar |
| GET, POST | `/admin/professionals` | Admin | Listar y crear profesionales |
| PUT | `/admin/professionals/{id}` | Admin | Editar, activar o desactivar |
| GET, PUT | `/admin/business-hours` | Admin | Horario semanal |
| GET, POST | `/admin/blocks` | Admin | Listar y crear bloqueos |
| DELETE | `/admin/blocks/{id}` | Admin | Quitar un bloqueo |

Todos los errores tienen la misma forma. Los de validación agregan `fields`, con un mensaje por campo:

```json
{
  "error": {
    "code": "horario_ocupado",
    "message": "Ese horario ya no está disponible. Elige otro."
  }
}
```

| Código | Cuándo |
| --- | --- |
| 400 | El cuerpo no es JSON válido |
| 401 | Falta iniciar sesión, o las credenciales son incorrectas |
| 403 | El rol no alcanza, o falta el token CSRF |
| 404 | No existe, o es un turno de otro cliente |
| 409 | Horario ocupado, transición no permitida, cancelación fuera de plazo, correo en uso |
| 422 | Datos inválidos |
| 429 | Demasiados intentos de inicio de sesión |

## Estructura

```text
bin/            migrate.php y seed.php
config/         arranque y lectura de la configuración
database/       migraciones SQL y datos de ejemplo
public/         index.php (única entrada) y archivos de la interfaz
src/
  Controllers/  leen la petición, validan y arman la respuesta
  Services/     reglas de negocio: disponibilidad, reservas, sesión
  Repositories/ consultas SQL con PDO
  Models/       entidades y enums
  Middleware/   sesión, roles, CSRF y manejo de errores
  Core/         enrutador, petición, respuesta, base de datos, rutas
tests/          Unit (sin base de datos) y Feature (contra MySQL)
```

## Decisiones técnicas

**Bloqueo de fila al reservar.** Comprobar que el horario está libre y luego insertar no basta: dos peticiones simultáneas pueden pasar la comprobación a la vez. Por eso la reserva abre una transacción y toma `SELECT ... FOR UPDATE` sobre el profesional. La segunda petición espera, vuelve a comprobar y recibe un `409`. [`ConcurrencyTest`](tests/Feature/ConcurrencyTest.php) lanza ocho procesos a la vez por el mismo horario y exige que solo uno lo consiga; si se quita el bloqueo, la prueba falla. El costo es que las reservas de un mismo profesional se procesan de a una, algo irrelevante a esta escala.

**Un índice único no alcanza.** `UNIQUE (professional_id, starts_at)` solo evita inicios idénticos. No detecta que un turno de 10:00 a 11:00 choca con otro de 10:30.

**Intervalos semiabiertos.** Un turno ocupa `[inicio, fin)`, así que uno puede empezar justo cuando termina el anterior. La condición es `inicio_A < fin_B && fin_A > inicio_B`.

**PHP sin framework.** El objetivo es mostrar qué hay debajo: enrutado, middleware, inyección de dependencias y acceso a datos. En un proyecto comercial usaría Laravel o Symfony, que ya resuelven esto con más pruebas y mantenimiento.

**Sesión con cookie en vez de JWT.** El único cliente es una web en el mismo dominio. La cookie `HttpOnly` no es legible desde JavaScript y la sesión se puede cerrar desde el servidor. A cambio, hace falta protección CSRF.

**Reloj inyectable.** Las reglas dependen de la hora actual, así que los servicios la piden a una interfaz `Clock`. Las pruebas la fijan y dan el mismo resultado cualquier día.

## Seguridad

- El inicio de sesión se frena tras 5 fallos seguidos con un mismo correo, o 20 con cualquiera, desde una misma IP en 15 minutos. No se bloquea la cuenta en sí, porque eso permitiría dejar fuera a otra persona fallando a propósito.
- Todos los valores externos viajan como parámetros de consultas preparadas nativas (`ATTR_EMULATE_PREPARES` desactivado).
- Contraseñas con bcrypt, e identificador de sesión renovado al entrar y al salir.
- El inicio de sesión responde igual con un correo inexistente que con una contraseña incorrecta.
- La interfaz inserta los datos siempre como texto, nunca como HTML, y una política CSP bloquea scripts externos o incrustados.
- El rol no se acepta en el registro, y los permisos se verifican en el servidor en cada petición.

## Pruebas y calidad

```bash
composer test        # todas (necesita la base turnos_test, que se vacía en cada ejecución)
composer test:unit   # solo las unitarias, sin base de datos
composer lint        # PSR-12
composer analyse     # PHPStan, nivel 8
```

GitHub Actions ejecuta las tres comprobaciones con PHP 8.2, 8.3 y 8.4 en cada cambio, y arranca la imagen de la demo con la memoria y la CPU del plan gratuito.

## Limitaciones y mejoras futuras

- No envía correos de confirmación ni recordatorios; lo haría con una cola, fuera de la petición.
- Cada día tiene un solo tramo de atención. Una pausa al mediodía se resuelve hoy con un bloqueo.
- Trabaja con una sola zona horaria, la del negocio.
- Un mismo cliente puede reservar dos turnos simultáneos con profesionales distintos.
- Todos los profesionales ofrecen todos los servicios.

## Licencia

[MIT](LICENSE). La tipografía [Barlow](https://github.com/jpt/barlow) usa la licencia SIL Open Font License.
