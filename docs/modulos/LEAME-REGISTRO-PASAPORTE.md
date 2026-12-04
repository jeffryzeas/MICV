# Corrección del formulario con pasaporte

Versión `2026.12-registro-pasaporte.1`.

El enlace de solicitud de CV mantenía ocultos los campos de nacimiento al seleccionar pasaporte, aunque el servidor los exigía al enviar.

Ahora, al seleccionar pasaporte, muestra y solicita fecha de nacimiento, municipio y departamento/provincia. Conserva los valores escritos al cambiar de documento y al volver después de un error. Para la cédula nicaragüense, esos campos quedan fuera del envío manual y el servidor sigue obteniéndolos del número de cédula.

El registro habitual de clientes ya mostraba los campos para pasaporte y validaba sus datos; se revisó y se conserva su comportamiento. El registro inicial de cuenta solo solicita datos básicos y no contiene selector de documento.

## Aplicar

Copie los archivos del parche respetando sus carpetas o incorpórelos a su repositorio. Solo hay dos archivos funcionales modificados:

- `public/js/solicitudes-cv.js`
- `resources/views/solicitudes-cv/formulario.blade.php`

Después de actualizar:

```bash
cd /var/www/micv
sudo -u www-data php artisan view:clear
```

El JavaScript ya está listo para usarse. No se requiere instalador, migraciones ni reiniciar servicios. El parche no incluye datos ni configuración privada.

## Verificación

- 24 pruebas de solicitudes de CV e identidad, 208 comprobaciones correctas: pasaporte incompleto rechazado, datos completos conservados y cédula nicaragüense completada por el servidor.
- 3 pruebas de navegador con la vista Blade real a 390 píxeles: campos manuales y validación antes de avanzar, cambios de documento/país sin perder valores y recuperación del pasaporte con datos conservados.
- Comprobación de sintaxis y de diferencias sin incidencias.

Esta entrega contiene exclusivamente esta corrección, sus pruebas y documentación. No se instaló en el VPS durante la preparación.
