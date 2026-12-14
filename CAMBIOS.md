# Cambios v2 (fases 1 y 2: seguridad + base de datos)

## Orden de despliegue (IMPORTANTE)
1. Copia de seguridad de la BD remota.
2. Ejecutar `Back/sql/migracion_v2.sql` UNA vez (opcional: `datos_demo_v2.sql` si tus coches id 1-5 son los del dump original).
3. `php Back/tools/hash_admin_passwords.php` (con las variables DB_* del entorno o un .env local)
   y después `php Back/tools/hash_admin_passwords.php admin` para poner una contraseña nueva.
4. Desplegar el código (Render reconstruye con el Dockerfile).

## Seguridad
- `.env` fuera de Git (`git rm --cached .env`), `.env.example`, `.dockerignore`. Rotar DB_PASS y JWT_SECRET.
- Los scripts de `Back/inc/*` ya no son accesibles por web; todo pasa por `admin/escritorio.php`
  (accion = crear | actualizar | eliminar) y exige sesión de administrador (`inc/auth.php`).
- Consultas preparadas en crear/actualizar (había inyección SQL en `fecha_ingreso`).
- Contraseñas de admin con hash; `session_regenerate_id`; límite de 5 intentos / 15 min (admin, cliente y API).
- CSRF en login, registro, perfil y agendar prueba. Logout destruye la cookie.
- JS del admin movido a `Back/js/escritorio.js` (la CSP bloqueaba los scripts/onclick inline).
- API: puerto de BD respetado, sin CORS `*`, JWT en base64url con comprobación de algoritmo.
- PHP/Apache endurecidos (`docker/php-hardening.ini`, ServerTokens Prod).

## Base de datos
Ver cabecera de `migracion_v2.sql`. `Back/sql/bbd.sql` es el esquema completo v2 para instalaciones nuevas
(contraseñas iniciales admin123 / baac123 YA hasheadas: cámbialas).

## Fase 0 · Higiene y pruebas
- Se añadió `bash tests/run.sh`: lint de PHP, verificación de hashes bcrypt coste 12 y humo HTTP con esquema `bbd.sql` en MySQL 8.
- GitHub Actions ejecuta la suite con servicio MySQL 8. Las pruebas verifican páginas públicas, acceso al panel, denegación de directorios internos y filtros con entradas de inyección.
- Los hash nuevos y los hash de coste inferior se normalizan a bcrypt con coste fijo 12 en login/admin, registro/edición de clientes y herramienta CLI.
- Los campos VIN de crear/editar desactivan autocompletado y se muestran en mayúsculas.
- Se añadió `Back/tools/migrar.php` para ordenar y aplicar migraciones pendientes tras confirmación explícita. Requiere copia de seguridad.
- `.gitignore` ya cubría `*:Zone.Identifier`; no había archivos de ese tipo en el repositorio.
- No se añadieron migraciones ni se regeneró `bbd.sql`: esta fase no modifica el esquema. Tampoco existen aún `Back/inc/ventas/servicio.php` ni pruebas de reglas de ventas.

## Fase 1 · Control de acceso

- La migración `Back/sql/migracion_v2_1.sql` lleva instalaciones desde 2.0.0 a 2.1.0 y añade almacenamiento de sesiones, auditoría, tokens de cliente, límite del API, verificación de email y cambio obligatorio de contraseña. El dump `Back/sql/bbd.sql` incluye el esquema 2.1.0 para instalaciones nuevas.
- Los roles son `superadmin` (gestión completa), `gestor` (consulta/alta/edición de vehículos) y `vendedor` (solo lectura). Solo un superadmin puede eliminar vehículos o administrar cuentas y auditoría. No se puede desactivar la última cuenta superadmin activa.
- Las sesiones del panel y del cliente se almacenan en MySQL, expiran tras 30 minutos de inactividad y usan cookies `HttpOnly` y `SameSite=Lax`; en `APP_ENV=production` también usan `Secure`.
- El cliente debe verificar su email antes de iniciar sesión. La verificación y recuperación usan tokens aleatorios de un solo uso, con caducidad; los correos requieren la configuración SMTP indicada en `.env.example`.
- Se conservan las rutas del API. `admin_login` exige POST y emite JWT de 15 minutos. El API limita las solicitudes por IP.
- La imagen Docker instala PHPMailer mediante Composer en una etapa de dependencias. CI valida Composer y ejecuta pruebas HTTP para sesión, RBAC y cambio obligatorio de contraseña.
- Para despliegues existentes, respalda la base de datos y ejecuta primero `Back/sql/migracion_v2_1.sql` o el runner `php Back/tools/migrar.php` en el entorno apropiado. La migración no se ha aplicado a producción en este trabajo. Configura HTTPS con `APP_ENV=production`, `APP_URL`, SMTP y secretos fuertes; rota `DB_PASS` y `JWT_SECRET` si pudieron exponerse.
