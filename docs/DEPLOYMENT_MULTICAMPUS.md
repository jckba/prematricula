# Actualización multisede en hosting compartido

Esta guía prepara la actualización de una instalación existente mediante phpMyAdmin y FileZilla. No incluye una importación de datos, una clave de aplicación ni archivos persistentes. La actualización real requiere una ventana de mantenimiento y aprobación explícita del responsable del sistema.

## Validación local

El paquete se construye con PHP 8.4.1. Incluye Laravel 13.44.1 y Symfony HTTP Foundation, HTTP Kernel, Mailer y Routing 8.1.12. La distribución de producción coincide con los paquetes de producción de composer.lock. Composer verificó los requisitos de plataforma y las auditorías del lock y de la instalación local quedaron sin avisos.

El SQL incremental se comparó con las migraciones de Laravel sobre dos esquemas anteriores a multisede en MariaDB 12.3.4. Se verificaron la estructura, los triggers, las migraciones registradas y la asignación de los registros existentes a CENTRAL. Las fechas de creación de las dos sedes reflejan la hora de ejecución de cada vía.

## Antes de transferir

1. Confirmar rama, versión desplegada, archivos de producción y que existe una recuperación aprobada.
2. Comprobar que el entorno admite PHP 8.4.1 o una versión compatible superior, `pdo_mysql`, `fileinfo`, `gd`, `mbstring`, `simplexml`, `zip` y `zlib`, además de MariaDB y su versión.
3. En phpMyAdmin, seleccionar la base de producción y ejecutar `sql/preflight-multicampus.sql`. Confirmar el nombre de la base, charset/collation, tablas, índices, migraciones y los dos triggers de inmutabilidad. Comparar conteos agregados con la exportación previa, sin divulgar datos personales.
4. Exportar una copia nueva de la base y descargar una copia de los archivos privados, `.env` y almacenamiento persistente, incluidas las constancias. Mantener los archivos fuera del ZIP y del repositorio. Verificar tamaño y SHA-256 localmente.
5. Activar mantenimiento mediante FTP antes de cambiar esquema o código. Descargar y conservar el `.htaccess` actual, incluidos los archivos ocultos. Subir temporalmente un `maintenance.html` estático y el `.htaccess` temporal descrito en “Mantenimiento por FTP”. Comprobar desde navegador que tanto `/` como una ruta API responden 503 con la página estática. Si no funciona exactamente, restaurar inmediatamente el `.htaccess` original y detener el despliegue.
6. Revisar el estado parcial de las tres migraciones en el preflight. La actualización está diseñada para un esquema que todavía no tiene ninguna de estas columnas/tablas/marcas; un estado parcial requiere una reparación específica antes de continuar.

## Aplicación en phpMyAdmin

1. Mantener el sitio en mantenimiento y verificar que no haya procesos que escriban en la base.
2. Ejecutar `sql/upgrade-multicampus.sql` por fases numeradas, en orden. No ejecutar el archivo completo a ciegas: MariaDB hace commits implícitos en DDL. Confirmar el resultado de cada fase antes de continuar.
3. Después del backfill, la consulta de la Fase 3 debe informar cero estudiantes, periodos e importaciones sin sede. Si no, detenerse.
4. Ejecutar `sql/verify-multicampus.sql` antes de registrar las migraciones. Confirmar filas, IDs, timestamps, estados/fechas de periodos, triggers, claves externas e índices. CENTRAL debe contener los registros anteriores; VALLE debe seguir sin registros operativos.
5. Solo tras verificar todo el esquema y los datos, ejecutar la Fase 5 que registra las tres migraciones en `migrations`. Volver a ejecutar el preflight y el verificador. Nunca marcar una migración parcial como completada.

## Transferencia con FileZilla

El ZIP contiene `release/prematricula/`, `release/public_html/build/` y scripts/documentación. Extraer localmente y comparar `MANIFEST.md` y `CHECKSUMS.sha256`.

- Subir únicamente los archivos enumerados en `release/prematricula/` a la carpeta privada `prematricula/`, conservando `.env`, `storage/`, logs y contenido persistente.
- Subir el contenido de `release/public_html/build/` a `public_html/build/`. Mantener coherentes el manifest y todos sus assets.
- No sobrescribir `public_html/index.php`, `.htaccess`, `.env`, `APP_KEY`, `storage/`, PDFs, sesiones, cachés del servidor ni archivos no incluidos en el manifiesto.
- No transferir `node_modules`, `.git`, tests, SQL con datos ni archivos de configuración de PHPUnit.
- Durante la ventana de mantenimiento, guardar el directorio `vendor/` anterior junto con sus archivos Composer y sustituirlo como unidad por el `vendor/` del ZIP y sus archivos `composer.json` y `composer.lock`. Verificar los archivos transferidos con `CHECKSUMS.sha256`.
- La distribución existente separa `prematricula` y `public_html`; conservar su `public/index.php` ajustado y la llamada `usePublicPath`. Vite debe leer el manifest bajo `public_html/build/manifest.json`.

## Mantenimiento y cachés usando solo FTP

FileZilla no ejecuta Artisan. El mantenimiento temporal puede bloquear el sitio en Apache sin exponer un ejecutor PHP. Preparar fuera del servidor un `maintenance.html` estático y un `.htaccess` temporal en la raíz de `public_html`:

```apache
ErrorDocument 503 /maintenance.html
RewriteEngine On
RewriteCond %{REQUEST_URI} !^/maintenance\.html$
RewriteRule ^ - [R=503,L]
```

La regla devuelve 503 para las demás rutas y permite servir la página estática. Esta técnica requiere que el hosting permita `mod_rewrite`, `ErrorDocument` y reemplazar `.htaccess`; verificarla antes de tocar la base. Apache documenta el uso de códigos 4xx/5xx con el error document configurado ([mod_rewrite flags](https://httpd.apache.org/docs/current/en/rewrite/flags.html)). Mantener el sitio en 503 mientras se exporta producción, se modifica el esquema y se transfieren los archivos.

Después de subir el código, usar FTP para eliminar únicamente los artefactos de caché existentes: `bootstrap/cache/config.php`, `bootstrap/cache/routes-*.php`, `bootstrap/cache/events.php`, `bootstrap/cache/packages.php`, `bootstrap/cache/services.php` y los PHP compilados dentro de `storage/framework/views/`. Conservar sesiones, logs, caché de datos, `.env`, `vendor/` y archivos persistentes. Si el hosting no permite borrar esos archivos, detener el despliegue. No subir un script PHP para limpiar cachés.

FTP no puede invalidar OPcache. Antes de reabrir, comprobar por el mecanismo disponible del hosting que OPcache valida timestamps o que su caché expiró/reinició. Si no puede demostrarse, mantener el sitio en mantenimiento: código PHP viejo en OPcache junto con un esquema nuevo no es una condición segura. Al terminar las verificaciones, restaurar exactamente el `.htaccess` descargado y borrar el `maintenance.html` temporal; después comprobar las rutas públicas y API.

## Comprobaciones antes de reabrir

El responsable técnico limpia por FTP los artefactos concretos indicados arriba y comprueba permisos de `storage/` y `bootstrap/cache/`. OPcache debe estar invalidado o validando timestamps; de lo contrario, el despliegue permanece bloqueado. No exponer endpoints web para ejecutar Artisan.

Con el tráfico aún detenido, comprobar inicio de sesión, selector de sede, listados históricos de CENTRAL, malla curricular, estadísticas, periodos/ventanas, registro público y constancias históricas. Probar la separación de sedes y errores 403/404/422 con cuentas ficticias antes de habilitar VALLE. Revisar los logs y confirmar que no hay errores 500. No crear automáticamente estudiantes ni periodos de VALLE.

La malla curricular y sus prerrequisitos son compartidos: cualquier modificación afecta a ambas sedes.
