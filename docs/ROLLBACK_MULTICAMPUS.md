# Recuperación de una actualización multisede

La actualización de esquema usa DDL MariaDB con commits implícitos. No hay rollback atómico. Nunca eliminar estudiantes, periodos, importaciones, historiales, solicitudes ni revisiones de VALLE para restaurar código anterior.

## A. Fallo antes de modificar producción

No hay cambios que revertir. Mantener el sistema actual y corregir el paquete fuera de producción.

## B. Fallo durante SQL

1. Detener la ejecución y mantener el sistema en mantenimiento.
2. No volver a ejecutar el archivo completo. Obtener una exportación del estado parcial y ejecutar el preflight para identificar columnas, índices, claves, tabla `campuses`, valores backfill y filas `migrations` aplicadas.
3. Si falta una operación, diseñar y revisar una instrucción específica para ese estado. Verificar claves duplicadas, nulos y colisiones antes de alterar índices.
4. Si no es posible completar de forma segura, restaurar coordinadamente el respaldo anterior de la base y los archivos mientras no haya escrituras posteriores. El propietario del hosting debe ejecutar la restauración en phpMyAdmin.

No usar `DROP`, `TRUNCATE` ni rollback Laravel sobre producción como procedimiento automático.

## C. Fallo después de SQL, antes de reabrir

Mantener el sitio cerrado. Evaluar compatibilidad del código anterior con columnas NOT NULL, claves foráneas y unicidad por sede. No asumir que volver a subir archivos antiguos es seguro. Si el código anterior no es compatible, restaurar en conjunto la base, los archivos y el almacenamiento del respaldo tomado antes del cambio. Confirmar que nadie haya escrito datos después del respaldo.

## D. Fallo después de aceptar registros de VALLE

No restaurar una copia previa sin reconciliar cada escritura posterior ni borrar datos de VALLE. Priorizar una corrección hacia adelante y conservar el esquema ampliado. Si hay que restaurar archivos, coordinar una versión compatible con el esquema multisede. El propietario de datos debe aprobar y verificar cualquier recuperación que pueda perder escrituras.

## Responsables y controles

- El responsable del hosting detiene/reabre el tráfico y opera phpMyAdmin/FileZilla.
- El responsable técnico identifica el estado de migración y prepara SQL correctivo revisado.
- El responsable de datos aprueba restauraciones y verifica que las escrituras posteriores se preserven.
- No se ejecuta rollback destructivo en producción sin un plan de recuperación aprobado y evidencia de respaldo íntegro.
