# Tech Solutions

Gestión de proyectos con Laravel 13.39.0, Blade y API JSON. Los usuarios y proyectos se guardan en MySQL (base `desarrollo_software_1`) mediante Eloquent.

Autores: Camilo González Moraga y Jeremías Roa Jerez.

## Requisitos

Para Windows, Linux o macOS:

- PHP 8.5.12 probado (mínimo 8.4.1), con las extensiones requeridas por Composer, `pdo_mysql` para la aplicación y `pdo_sqlite` para la suite de pruebas.
- MySQL 8.4 probado (el incluido en Laragon), escuchando en `127.0.0.1:3306`.
- Composer 2 y Git.
- Node.js 24.20.0 y npm 11.19.0 probados. La versión de Node está en `.nvmrc`; debe seleccionarse con un gestor compatible o instalarse desde [Node.js](https://nodejs.org/dist/v24.20.0/).
- Internet para instalar dependencias y descargar las fuentes del frontend.

## Instalación

Inicia MySQL y, con los requisitos disponibles en la terminal:

```sh
git clone https://github.com/cgnzlez326/tech-solutions.git
cd tech-solutions
composer run setup
```

El setup instala dependencias, copia `.env.example` como `.env` si no existe, genera `APP_KEY`, ejecuta las migraciones sobre MySQL (crea `desarrollo_software_1` si aún no existe) y compila el frontend. Se puede repetir conservando configuración y datos; solo admite el entorno `local`.

`.env.example` ya declara la conexión pedida por la pauta:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=desarrollo_software_1
DB_USERNAME=root
DB_PASSWORD=
```

Si tu usuario `root` tiene contraseña, complétala solo en tu `.env` local antes del setup. Si ya tenías un `.env` con `DB_CONNECTION=sqlite`, reemplaza ese bloque por el anterior y ejecuta `php artisan config:clear`. El setup todavía acepta SQLite local (`DB_CONNECTION=sqlite` sin `DB_DATABASE`) como alternativa sin servidor.

Ejecuta `php artisan jwt:secret` una vez para generar la clave de firma de la API en `.env`. Si la instalación ya existía, instala las dependencias con `composer install` y aplica la migración con `php artisan migrate`.

Para cargar los dos proyectos de ejemplo en una instalación nueva:

```sh
php artisan db:seed --class=ProyectoSeeder
```

El seeder asigna los ejemplos a un usuario de demostración. Al actualizar una instalación, la migración importa los registros de `storage/app/private/proyectos.json` si existe. Conserva sus IDs y el archivo original. Los proyectos con un autor desconocido quedan con `created_by` nulo. Ejecuta la migración con la misma base de usuarios para conservar la autoría.

Si ya tienes un `.env` con `SESSION_DRIVER=database`, cámbialo a `SESSION_DRIVER=file` para guardar en archivos las sesiones que usan los formularios y la protección CSRF. Si usabas configuración en caché, ejecuta `php artisan config:clear`.

En Linux/macOS, PHP necesita permiso de escritura en `storage`, `bootstrap/cache` y `database`. El setup se probó en Windows; Linux/macOS aún no se ejecutaron.

## Desarrollo

Abrir dos terminales en la carpeta del proyecto.

**Backend:**

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

**Frontend:**

```sh
npm run dev -- --host=127.0.0.1
```

Abrir [el inicio de sesión](http://127.0.0.1:8000/login) o [crear una cuenta](http://127.0.0.1:8000/registro). Las pantallas de proyectos requieren una sesión activa. Detener cada proceso con `Ctrl+C`.

Vite sirve CSS y JavaScript. Las vistas de proyectos actuales tienen estilos integrados, por lo que funcionan con el backend y todavía no utilizan Vite.

## Con Laragon

1. Clonar en `C:\laragon\www\tech-solutions`.
2. Seleccionar PHP 8.5.12 **Thread Safe x64** para Apache y Node 24.20.0. Abrir una terminal nueva y comprobar `php -v`, `node -v` y `npm -v`.
3. Iniciar MySQL desde Laragon y ejecutar `composer run setup`.
4. Configurar el sitio con **DocumentRoot en `tech-solutions/public`**, permitir `.htaccess`, habilitar `mod_rewrite` y recargar Apache. Ajustar `APP_URL` en `.env` al dominio local.

Si Node 24.20.0 no aparece, añadir esta entrada en **Tools → Quick add → Configuration**, instalarla desde Quick add y seleccionarla en **Node.js → Version**:

```ini
node-24.20=https://nodejs.org/dist/v24.20.0/node-v24.20.0-win-x64.zip
```

Apache ejecuta el backend; mantener solo la terminal de `npm run dev -- --host=127.0.0.1` para Vite. También está disponible [la URL de la carpeta local](http://localhost/tech-solutions/public/proyectos). Las reglas Apache incluidas permiten únicamente acceso local y protegen la raíz del proyecto.

### Verificar la base MySQL

Con MySQL iniciado, comprobar las migraciones y cargar los datos de demostración en una instalación nueva:

```sh
php artisan migrate:status
php artisan db:seed
```

`migrate:status` debe mostrar todas las migraciones como `Ran` sobre la conexión `mysql`. Abrir `/registro` para crear una cuenta y luego `/login` para ingresar a los proyectos.

## Autenticación: sesión web y JWT de la API

La aplicación tiene dos puertas de entrada con el mismo modelo `User` y la misma tabla de proyectos, pero cada una usa un mecanismo de autenticación distinto (guards de `config/auth.php`).

| | Sesión web (`guard web`) | JWT de la API (`guard api`) |
| --- | --- | --- |
| Rutas | `routes/web.php`: `/login`, `/registro`, `/proyectos/...` (Blade) | `routes/api.php`: `/api/login`, `/api/registro`, `/api/proyectos/...` (JSON) |
| Cliente | Navegador | Postman, `curl` u otro cliente HTTP |
| Inicio de sesión | Formulario `POST /login`; Laravel regenera la sesión y redirige a `/proyectos` | `POST /api/login` responde `access_token`, `token_type` y `expires_in` |
| Qué viaja en cada solicitud | Cookie de sesión cifrada (`laravel-session`, derivada de `APP_NAME`); los datos quedan en el servidor (`SESSION_DRIVER=file`, `storage/framework/sessions`) | Cabecera `Authorization: Bearer <access_token>`; el token firmado con `JWT_SECRET` contiene la identidad y no se guarda en el servidor |
| Protección CSRF | Sí: los formularios envían `@csrf` | No aplica: la API no usa cookies |
| Duración | `SESSION_LIFETIME` (120 minutos de inactividad) | `JWT_TTL` (60 minutos por defecto, informado en `expires_in`) |
| Cierre | `POST /logout` invalida la sesión y el token CSRF | No hay logout: el cliente descarta el token y este vence |
| Sin autenticación | Redirección a `/login` | HTTP 401 en JSON |

Una sesión web no autoriza llamadas a `/api/proyectos`, y un JWT no abre las pantallas Blade: hay que autenticarse en cada canal. Tanto `APP_KEY` (cifra la cookie de sesión) como `JWT_SECRET` (firma los tokens) son secretos que viven solo en `.env`.

## API JSON

| Método | Ruta | Éxito | Resultado |
| --- | --- | --- | --- |
| POST | `/api/registro` | 201 | Usuario registrado (`name`, `email`, `password`) |
| POST | `/api/login` | 200 | JWT de acceso (`email`, `password`) |
| GET | `/api/proyectos` | 200 | Arreglo con todos los proyectos; `[]` si no hay ninguno |
| GET | `/api/proyectos/{id}` | 200 | Proyecto con todos sus campos |
| POST | `/api/proyectos` | 201 | Proyecto creado, con su `Id` asignado |
| PUT | `/api/proyectos/{id}` | 200 | Proyecto con los campos actualizados |
| DELETE | `/api/proyectos/{id}` | 204 | Sin cuerpo |

POST y PUT requieren `Nombre`, `Fecha_Inicio`, `Estado`, `Responsable` y `Monto` (numérico, mayor o igual a cero); un campo ausente, vacío o con solo espacios responde 422. Envía JSON con `Content-Type: application/json`.

Registro responde `201` con `message` y `user`. La contraseña debe tener al menos 8 caracteres y como máximo 72 bytes. Inicio de sesión responde `200` con `access_token`, `token_type` y `expires_in` (segundos), o `401` si las credenciales son incorrectas.

La API y las pantallas usan la misma tabla de proyectos. Envía `Authorization: Bearer <access_token>` en todas las solicitudes a `/api/proyectos`. Un token ausente, inválido o vencido recibe un 401.

`created_by` identifica al usuario que creó el proyecto. El servidor asigna este campo al crear un proyecto con autenticación y conserva el valor en las ediciones. Los registros sin autor conocido devuelven `null`.

GET, POST y PUT devuelven el proyecto directamente: `Id`, `Nombre`, `Fecha_Inicio`, `Estado`, `Responsable`, `Monto` y `created_by`. Un ID inexistente responde 404 en GET, PUT y DELETE. La API devuelve JSON aunque no se envíe la cabecera `Accept`.

## Pruebas y documentación

Ejecutar `php artisan test`. La suite usa SQLite en memoria (`phpunit.xml`) y no modifica la base MySQL.

## Entrega en ZIP

Generar el ZIP desde Git, después de hacer commit de los cambios:

```sh
composer run entrega
```

El comando usa `git archive` sobre `HEAD` y crea `tech-solutions.zip` en la raíz (ignorado por Git). Solo incluye archivos versionados: quedan fuera `.env`, `vendor/`, `node_modules/`, bases SQLite, sesiones, logs y cualquier otro archivo ignorado. No comprimas la carpeta del proyecto a mano: arrastraría `.env` con `APP_KEY`, `JWT_SECRET` y la contraseña de la base. Quien reciba el ZIP ejecuta `composer run setup`, que crea su propio `.env` desde `.env.example`, y luego `php artisan jwt:secret`.

- [Auditoría histórica](docs/AUDITORIA.md).
- [Convenciones para agentes](AGENTS.md).
- [Informe de la evaluación](docs/INFORME_U1.md).
