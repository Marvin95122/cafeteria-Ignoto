# IGNOTO Café · Actualización previa a producción

Base verificada en `dd692f0`, con el descuento porcentual del PR #3. El bloqueo de Composer instala Laravel 12.71.0. La validación se hizo en Linux con PHP 8.4.28, PostgreSQL 17.12 y Vite 7.3.7. La actualización a Laravel 13 requiere una revisión de dependencias independiente.

## Comportamiento que se debe comprobar

1. Acceder como administrador o gerente, abrir un turno y agregar productos. **Descuento** permite elegir porcentaje entero de 0 a 100 o importe en pesos con hasta dos decimales. Enviar solo `discount_percent` o `discount_fixed`. Un empleado carece del botón y el servidor rechaza el descuento. Limpiar y aplicar retira el descuento. Cancelar mantiene la selección anterior.
2. Con $250.00 y $35.00 fijos se pagan $215.00. Al recibir $220.00 el cambio es $5.00. Un descuento igual al subtotal registra la venta sin movimiento de dinero ni puntos. Cambiar cantidades recalcula el porcentaje. Un importe fijo se conserva mientras quepa en el nuevo subtotal y se retira con aviso si lo supera.
3. El servidor reconstruye el subtotal con precios y extras vigentes, comprueba permisos bajo bloqueo y calcula en centavos. Mantiene el redondeo HALF_UP del porcentaje. El reparto fijo para reportes usa la diferencia entre las proporciones acumuladas redondeadas, con aritmética decimal exacta. Los precios de los productos y sus consumos se conservan.
4. `discount_percent` positivo identifica un descuento porcentual. Con porcentaje cero e importe positivo es fijo. Cero en ambos representa una venta ordinaria. `discount_amount` guarda el importe, `discount_authorized_by` guarda al responsable y `total` es el neto. El subtotal se obtiene sumando neto y descuento. La reimpresión, el corte y los reportes leen estos datos. En Excel, la hoja Tickets incluye la modalidad en N.
5. **Generar puntos por compras** se encuentra en el alta rápida del POS y en la creación y edición VIP. `customers.earn_points` comienza activo. En efectivo y tarjeta se abona la parte entera de dividir el neto entre el umbral configurado. Al desactivar la opción se omiten esos abonos futuros. El canje usa el neto y redondea hacia arriba al siguiente punto necesario. Las cancelaciones y reactivaciones siguen los puntos registrados al vender, incluso si la preferencia cambió.
6. El ticket en pantalla usa hasta 300 px. La plantilla de impresión usa hasta 72 mm útiles en papel de 80 mm con márgenes de 4 mm. El logo configurado en `config/ignoto.php` conserva su proporción. Para reproducir la prueba, reimprimir el ticket del historial y elegir 80 mm a escala real.

## Fechas y PostgreSQL

- `APP_TIMEZONE=America/Mexico_City` gobierna Carbon y PHP tras el arranque de Laravel. La conexión PostgreSQL solicita UTC. Usar UTC como valor inicial del servidor y de `date.timezone` en PHP CLI y FPM. Confirmar la sesión de aplicación con `SHOW TIME ZONE`.
- `UsesUtcTimestamps` normaliza las escrituras de los modelos y los tiempos automáticos de pivotes. Las lecturas de las columnas históricas sin zona se interpretan como UTC y se presentan en hora local. Las escrituras directas por consulta deben aportar UTC explícito. El historial VIP en JavaScript presenta el instante ISO con la zona de la aplicación.
- Los límites de fecha se construyen en hora de México y se convierten a UTC para consultar las columnas indexadas. La prueba cruza de 23:59:59 del 30 de noviembre a 00:00:00 del 1 de diciembre de 2026, equivalentes a 05:59:59 y 06:00:00 UTC del 1 de diciembre. El turno agrupa por `cash_register_id`. Las fechas de una venta cercana a medianoche pueden cambiar de día en pantalla respecto a la antigua presentación UTC.
- Las migraciones de instalación contemplan las restricciones de PostgreSQL para el historial, los tipos de movimiento, las FK BIGINT, los índices parciales y el cierre inmutable. La unicidad parcial impide dos cajas abiertas. La cantidad de ingrediente tiene ocho posiciones decimales para saldos heredados y el consumo mantiene las centésimas completas. Las búsquedas usan `whereLike` para conservar la búsqueda sin distinción de mayúsculas.
- Ocho migraciones anteriores incluyen ajustes de instalación o de protección al revertir. Laravel conserva los registros de migraciones ya aplicadas. Para una instalación al día con 37 migraciones, la nueva es `2026_12_12_000000_add_earn_points_to_customers.php`. Su reversión elimina la preferencia, por lo que se deben respaldar las selecciones antes de revertir en una base con clientes.

## Preparar una instalación y validar

Usar un entorno privado de ensayo y un usuario PostgreSQL con permisos para crear tablas, índices, funciones y disparadores en el esquema de trabajo. Para producción separar el rol de migración del rol de operación. Instalar PHP con PDO PostgreSQL, mbstring, XML, GD y ZIP, Composer, Node y npm. La suite también requiere PDO SQLite. Conservar la clave de aplicación en instalaciones existentes.

```powershell
composer install
npm ci
npm run build
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Definir estas variables localmente, comprobando que `DB_URL` sea coherente con la base elegida. Proporcionar las credenciales por el entorno. Para una instalación nueva generar la clave una sola vez con `php artisan key:generate`.

```dotenv
APP_DEBUG=false
APP_TIMEZONE=America/Mexico_City
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=ignoto
DB_USERNAME=ignoto_app
DB_PASSWORD=
```

```powershell
php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan route:list --except-vendor
php artisan view:clear
php artisan view:cache
php artisan view:clear
php artisan serve
```

En una base vacía se puede crear el primer administrador con `php artisan db:seed` pasando `IGNOTO_ADMIN_EMAIL` e `IGNOTO_ADMIN_PASSWORD` mediante variables temporales. Para una importación, cargar primero los usuarios históricos y comprobar sus permisos.

### Repetir las pruebas

Crear **ignoto_test** exclusivamente para pruebas en PostgreSQL local, con un rol de desarrollo y sin datos que conservar. `RefreshDatabase` reconstruye esa base. El selector fija el host 127.0.0.1 y el nombre de la base. Usar el puerto, usuario y contraseña del servidor local de pruebas. Con el selector ausente, se usa SQLite aislado.

```powershell
$env:APP_DEBUG = "false"
php vendor/bin/phpunit --fail-on-warning
$env:IGNOTO_TEST_PGSQL = "ignoto_test"
try { php vendor/bin/phpunit --fail-on-warning } finally { Remove-Item Env:IGNOTO_TEST_PGSQL }
composer validate --no-check-publish
composer dump-autoload -o --strict-psr
php vendor/bin/pint --test
```

## Traslado de historia y despliegue posterior a la revisión

El cambio de motor requiere una importación separada. `artisan migrate` instala el esquema. Los datos operativos siguen en la base de origen hasta su transferencia y conciliación.

1. Congelar las escrituras para el corte acordado. Hacer un respaldo verificable y trabajar sobre una copia. Registrar SHA-256, versión del esquema, conteos, `quick_check`, `integrity_check` y `foreign_key_check`. Comprobar con tickets conocidos si todas las fechas originales representan UTC. Apartar los casos ambiguos antes de importar.
2. Migrar un PostgreSQL nuevo de ensayo. Comparar columnas con la copia, incluida la precisión real de existencias, longitudes, booleanos, FK huérfanas, turnos abiertos, JSON e identificadores. Resolver diferencias antes de importar. Conservar por separado el control de migraciones del destino.
3. Cargar en una transacción por orden de dependencias con IDs originales y FK activas. Preservar timestamps UTC a su precisión original, registros auditados, manifiestos de consumo, cierres, estados, importes y firmas VIP. Ajustar cada secuencia al máximo ID importado. Rechazar pérdidas de precisión y asociaciones ambiguas. Mantener separados los archivos de productos.
4. Contrastar conteos por tabla, sumas por fecha y medio de pago, saldos y secuencias VIP, gastos y cortes, inventario y tickets con sus consumos. Verificar `VipLedgerIntegrity::read` y su sello, cierres de muestra, los seis reportes y sus exportaciones. Probar la restauración del respaldo y documentar la vuelta al origen antes de autorizar el cambio. Ante diferencias, conservar el origen como referencia y repetir en un destino nuevo.
5. Tras la aprobación, preparar la versión en un directorio nuevo con `composer install --no-dev --optimize-autoloader` y los recursos de `npm ci` y `npm run build`. Configurar HTTPS, raíz `public/`, `APP_ENV=production`, `APP_DEBUG=false`, URL, clave, variables de conexión, correo y permisos de escritura de Laravel. Verificar el contenido de `public/storage` antes de crear un enlace de almacenamiento.
6. Aplicar las migraciones revisadas con `php artisan migrate --force` en el destino confirmado, renovar las cachés de configuración y vistas, reiniciar los procesos de cola que correspondan y verificar acceso, cobro, corte y reportes antes de habilitar tráfico. La transferencia histórica y el cambio de servidor quedan para una intervención aprobada.

## Resultados de la rama

| Ejecución | Aprobadas | Fallos / errores / omitidas | Aserciones |
|---|---:|---:|---:|
| main en SQLite | 202 | 0 / 0 / 0 | 2,531 |
| Rama en SQLite | 218 | 0 / 0 / 0 | 2,719 |
| Rama con PostgreSQL habilitado | 218 | 0 / 0 / 0 | 2,720 |

La segunda configuración de la rama ejecutó 197 pruebas con `RefreshDatabase` en PostgreSQL, con 2,326 aserciones. Las otras 21 conservan sus entornos propios de migraciones y concurrencia SQLite, Blade y ejemplos. La aserción adicional comprueba UTC en la sesión PostgreSQL.

- PostgreSQL limpio con 38 migraciones, alta inicial sintética, 41 FK validadas y cero índices inválidos. En una copia de pruebas poblada se revirtió y reaplicó la migración VIP. Los hashes de filas de ocho tablas, excluido el campo nuevo, coincidieron. El sello VIP permaneció válido. SQLite desechable también superó 38 → 37 → 38 con integridad correcta y cero violaciones de FK.
- En PostgreSQL se bloquearon dos procesos PHP independientes hasta verificar dos esperas en `pg_stat_activity`. Dos cobros con el último saldo de 10 puntos y 25 ml disponibles produjeron un ticket, un consumo y un canje. Otras dos solicitudes simultáneas de apertura produjeron una caja y un rechazo controlado.
- Chromium probó el acceso a 1280 × 720, 1366 × 768, 1024 × 768, 768 × 1024 y 390 × 844. Se comprobaron credenciales sintéticas, recuperación, roles, teclado, aplicación y cancelación del descuento, invalidación al reducir el carrito, edición VIP y reimpresión. Cero excepciones JavaScript. Se sirvieron localmente los recursos externos de prueba. Chromium generó el PDF de impresión de 80 mm. Falta validar la impresora física y Windows.
- En PostgreSQL se abrieron los seis reportes y se descargaron sus PDF y Excel. Ventas mostró el descuento fijo de $35.25 y el neto de $64.75. También pasaron las pruebas de conciliación de importes en Excel.
- Composer validó el manifiesto y el autoload estricto. Vite procesó 59 módulos. Laravel registró 93 rutas de aplicación, 86 autenticadas. Compilación y limpieza de Blade correctas, con sintaxis verificada en 91 archivos de caché.
- Pint global detectó los mismos 64 archivos con formato pendiente en la base y en la rama. Los 34 archivos PHP del cambio que estaban limpios o son nuevos pasaron la revisión específica. La revisión de logs identificó y permitió corregir fallos de SQL y un formulario VIP heredado que omitía el campo nuevo.

## Capturas de la validación

[Acceso](login.jpg) · [Móvil](login-movil.jpg) · [Porcentaje](porcentaje.jpg) · [Importe](importe.jpg) · [Ficha VIP](vip.jpg) · [Reimpresión](ticket.jpg) · [Impresión de 80 mm](impresion.jpg)
