# IGNOTO CAFÉ · Etapa 2 de inventario, POS y caja

Rama `feat/mejoras-inventario-pos-caja`. Base de revisión `62dad0526796952fe093ae46f6df3b64850c3237`. Pruebas en entornos aislados. La referencia de producción facilitada es `949c4e5`. Antes de actualizar, comprobar el commit real del servidor y revisar el cambio completo desde ese punto, incluida la migración previa de mínimos.

## Qué puede comprobar el operador

- **Productos y POS.** El disco `public` de Laravel guarda `products/<archivo>` en `storage/app/public`. El modelo normaliza las rutas anteriores y limita la lectura a imágenes de productos. Si el archivo está publicado, se utiliza su URL estática. Si falta en la carpeta pública se sirve por `GET /products/{product}/image` con sesión activa y verificación de formato. El reemplazo conserva la foto anterior y los fallos de persistencia limpian la nueva carga fallida.
- **Orden por precio.** Añadir un producto al ticket, aplicar categoría y búsqueda, alternar ascendente, descendente y predeterminado. Los empates conservan el orden de origen. El listado vuelve al comienzo al ordenar. El carrito, las existencias y los precios se mantienen durante la prueba.
- **Tarjetas.** Empleados incluye estado y roles. Categorías incluye estado. En VIP se distinguen estado y preferencia de generación de puntos, incluso en clientes inactivos. Buscar primero, abrir una tarjeta, verificar el contador y regresar al total. El cambio de filtro reinicia la página y conserva la búsqueda y el tamaño de página. Se revisaron también la bitácora, los tickets de caja y los reportes. Los indicadores de conjuntos identificables llevan a filas o detalles. Los importes agregados y las tarjetas individuales de producto conservan su función original.

## Caja y controles

La migración incremental `2026_12_24_010000_create_cash_movements.php` agrega una sola tabla. Registra turno, responsable, fecha UTC, tipo, método, importe entero en centavos, concepto, motivo, UUID único de envío y referencia única al original en caso de reverso. Las tres claves foráneas restringen el borrado de registros vinculados. Los horarios se muestran en hora operativa de México.

| Movimiento por importe X | Efectivo | Tarjeta interna |
|---|---:|---:|
| Ingreso en efectivo | +X | 0 |
| Egreso en efectivo | −X | 0 |
| Ingreso a tarjeta | 0 | +X |
| Egreso por tarjeta | 0 | −X |
| Traspaso de efectivo a tarjeta | −X | +X |
| Traspaso de tarjeta a efectivo | +X | −X |

- El traspaso es un único asiento. Su método indica el origen. Los dos efectos se derivan del mismo importe. El servicio bloquea el turno activo, verifica que coincida con el formulario, revisa al operador y valida los saldos dentro de la transacción. Un débito nuevo o un reverso que consuma más de lo disponible se rechaza. El UUID evita duplicar los efectos de un reenvío.
- **Criterio de autorización aplicado.** Administrador o gerente activo pueden registrar con su propia contraseña, concepto y motivo de 5 a 255 caracteres. Solo administración puede corregir mediante un único asiento inverso justificado en el mismo turno abierto. Para rectificar el importe, revertir y registrar el correcto. El historial conserva ambos responsables. El modelo rechaza ediciones y eliminaciones. El turno cerrado ofrece consulta.
- **Efectivo esperado** = fondo + efectivo cobrado − gastos activos + efecto neto de movimientos en efectivo. Se conserva la regla de caja para cancelaciones con salida separada. La salida ya incluida como gasto se resta una sola vez.
- **Tarjeta interna** = ventas completadas con tarjeta del turno + efecto neto de movimientos en tarjeta. Una cancelación deja de estar entre las ventas completadas. La referencia de devolución se muestra sin otro débito. Es un control del turno, sin conexión con el saldo bancario.
- El retiro de fondos se registra como egreso. Un gasto operativo se registra en Gastos. Utilizar una sola vía por operación. Los movimientos extraordinarios y traspasos quedan fuera de ventas y de gastos operativos. Esta entrega deja fuera los cambios de fórmulas de ventas netas, costos y ganancias.
- El detalle del corte, el reporte de Caja, PDF y Excel muestran los efectos con signo, el responsable y la trazabilidad del turno. Los cortes preexistentes conservan sus importes originales.

## Validación ejecutada

PHP 8.4.28, Laravel 12.77.0, PHPUnit 11.5.50 y PostgreSQL 17.12. Se compararon los identificadores de pruebas con la ejecución de referencia de SQLite. Los 223 casos originales siguen presentes. Se agregaron 24 casos, distribuidos en 13 de caja, 3 de concurrencia, 3 de imágenes y 5 de indicadores.

| Ejecución | Pruebas | Aserciones | Fallas | Errores | Omitidas |
|---|---:|---:|---:|---:|---:|
| SQLite de partida | 223 | 2782 | 0 | 0 | 0 |
| SQLite final | 247 | 3141 | 0 | 0 | 0 |
| Perfil PostgreSQL final | 247 | 3142 | 0 | 0 | 0 |

En el perfil PostgreSQL, `tests/TestCase.php` selecciona PostgreSQL para los 223 casos con `RefreshDatabase`. Otros 18 de concurrencia y 2 de migraciones históricas gestionan su propia SQLite. Cuatro casos generales o de Blade se ejecutan sin ese trait. La aserción adicional comprueba la zona horaria de la sesión PostgreSQL.

**Reproducción.** Instalar desde los locks, en un clon aislado con PHP y las extensiones para ambos motores. Usar exclusivamente una base PostgreSQL local desechable llamada `ignoto_test`, con credenciales de pruebas y permisos para reconstruir su esquema. Comprobar host, puerto y nombre antes de ejecutar. En PowerShell, desde la raíz del clon, con el puerto y el usuario de pruebas configurados en el entorno y sin caché de configuración previa, ejecutar:

```powershell
composer install
composer dump-autoload -o --strict-psr
npm ci
npm run build
php artisan view:clear
php artisan view:cache
php artisan view:clear
php artisan route:list --except-vendor
$env:APP_DEBUG = 'false'
Remove-Item Env:IGNOTO_TEST_PGSQL -ErrorAction SilentlyContinue
php vendor/bin/phpunit --fail-on-warning
$env:IGNOTO_TEST_PGSQL = 'ignoto_test'
try {
    php vendor/bin/phpunit --fail-on-warning
} finally {
    Remove-Item Env:IGNOTO_TEST_PGSQL -ErrorAction SilentlyContinue
}
composer audit --locked
npm audit
```

### Resultados técnicos y observaciones

- SQLite y PostgreSQL desde cero con 40 migraciones. Para la actualización incremental se creó por separado un juego sintético con 39 migraciones, corte cerrado por $98.75 y movimientos VIP. Se ejecutó 39 → 40 → 39 → 40. Las huellas de datos de usuarios, órdenes, líneas, cajas, clientes, bitácora VIP, manifiestos de inventario, productos, ingredientes, movimientos de inventario y gastos coincidieron. El corte y la validación VIP se conservaron. SQLite pasó `quick_check`, `integrity_check` y `foreign_key_check`. Se comprobaron las tres referencias de la tabla nueva en PostgreSQL.
- La suite prueba ambos órdenes de ejecución entre cierre y movimiento, competencia por fondos, permisos, contraseña, importes, reversos, reenvíos y fallo durante la escritura. Se hizo además una prueba nativa en PostgreSQL fuera de PHPUnit. Dos procesos PHP independientes esperaron el bloqueo de la misma fila, comprobado en `pg_stat_activity`. Con $100 de fondo y el mismo UUID para traspasar $10.25, se aceptó uno. Con dos UUID distintos y $89.75 cada uno, se aceptó uno y se rechazó el otro por saldo. Resultado final de dos asientos, $0 en efectivo y $100 en tarjeta.
- Comprobación del navegador sobre PostgreSQL con datos ficticios. En otro turno con $100, el traspaso de $12.35 dejó $87.65 y $12.35 respectivamente. La salida PDF de cinco páginas incluyó el detalle en la quinta. Se comprobó el Excel de nueve hojas con efectos −12.35 y +12.35 (I2/J2 del detalle de movimientos) y saldos 87.65 y 12.35 (L2/W2 de cortes). El reverso autenticado restauró los saldos y ocultó la acción repetida.
- Chromium 156 en 1440×900, 1280×720, 768×1024 y 390×844. Se verificaron POS, filtros, retorno al total, caja, corte y reporte. Se repitió la navegación de reportes a 1440, 768 y 390 px. Cero errores JS en los recorridos finales. Las librerías remotas del navegador se sirvieron localmente para las pruebas. Son vistas emuladas en Chromium. La carga, edición y sustitución de fotos se verificaron a 1440 px en lista, formulario y modal POS, comparando el contenido entregado por la ruta autenticada. Se corrigió el desplazamiento del catálogo que inicialmente ocultaba los primeros precios al ordenar.
- Instalación desde locks, autoload estricto, compilación y limpieza de Blade y 96 rutas de aplicación verificadas. Pint pasó sobre los seis archivos PHP nuevos de aplicación, migración y pruebas. Vite 7.3.7 compiló 59 módulos.

### Auditorías pendientes de remediación

Ambas auditorías terminaron con código 1. Los avisos proceden de las versiones bloqueadas. El análisis de alcance en el servidor y las actualizaciones de dependencias requieren revisión antes del despliegue. Composer también advirtió sobre la versión de su ejecutable en el entorno de pruebas.

| Dependencia Composer | Versión | Alta | Media | Baja |
|---|---|---:|---:|---:|
| guzzlehttp/guzzle | 7.18.0 | 1 | 0 | 0 |
| league/commonmark | 2.10.12 | 0 | 1 | 0 |
| masterminds/html5 | 2.10.0 | 0 | 2 | 0 |
| symfony/error-handler | v7.4.26 | 0 | 1 | 0 |
| symfony/http-foundation | v7.4.26 | 3 | 4 | 1 |
| symfony/http-kernel | v7.4.26 | 1 | 5 | 0 |
| symfony/mailer | v7.4.26 | 0 | 1 | 1 |
| symfony/mime | v7.4.26 | 3 | 1 | 1 |
| symfony/routing | v7.4.26 | 0 | 2 | 1 |

Composer informó 29 avisos en 9 paquetes. npm informó 3 vulnerabilidades, una crítica en Vite 7.3.7 (GHSA-p4f5-76q4-ffq7, servidor de desarrollo expuesto), una alta en axios 1.20.0 y una moderada en postcss-selector-parser 6.1.5. Priorizar la corrección del servidor de desarrollo y servir únicamente los recursos compilados en el entorno operativo. Revisar versiones compatibles y repetir ambas auditorías, las suites y la compilación tras corregirlas.

## Almacenamiento y actualización de producción tras autorización

El repositorio trae un directorio físico `public/storage`. Se cotejaron 13 imágenes iguales por SHA-256 con `storage/app/public/products`. Una subida al disco puede existir en el segundo directorio y faltar en el primero. En una ubicación temporal se verificaron `php artisan storage:link`, lectura, escritura y los 13 hashes. Tanto `database.sqlite` como `database-anterior.sqlite` referencian 13 imágenes presentes. El respaldo anterior al pago contiene seis referencias sin archivo en el catálogo disponible. Para recuperarlas harían falta sus originales. Queda por verificar la situación real de la VM, incluidos permisos y rutas, en la ventana autorizada.

1. **Preparar una versión en un directorio separado.** Verificar el commit de origen y el aprobado. Revisar avisos de seguridad. Construir con `composer install --no-dev --optimize-autoloader`, `npm ci` y `npm run build`. Conservar configuración, clave y almacenamiento persistente. Verificar `APP_URL` HTTPS y disco `public`. Probar primero en un entorno de ensayo.
2. **Identificar ambas rutas antes de mover archivos.** Desde la raíz de cada versión inspeccionar `ls -ld public/storage storage/app/public`, `test -L public/storage`, `readlink -f public/storage`, `namei -l storage/app/public/products`. Comprobar usuarios efectivos de Nginx y PHP-FPM. Con el usuario real del servicio, por ejemplo `sudo -u www-data test -w storage/app/public/products`, comprobar escritura para PHP, lectura de los archivos y acceso a cada directorio para el servidor web. Utilizar permisos mínimos por grupo.
3. **Asegurar un punto de retorno.** Coordinar cierre del turno y detener escrituras y trabajadores tras autorización. Respaldar PostgreSQL con `pg_dump -Fc` y probar restauración en una base aislada. Respaldar por separado los dos árboles, destinos reales de enlaces, configuración y permisos fuera de la raíz web. Comparar inventarios con rutas relativas y SHA-256, incluidas las imágenes referenciadas en `products.image`. Repetir el inventario una vez detenidas las cargas.
4. **Consolidar sin sobrescribir.** Revisar enlaces, archivos extraños y nombres repetidos. Ante el mismo nombre con bytes distintos, detener el cambio y resolver cada referencia con su dueño. Tras esa comprobación copiar únicamente faltantes de ambos árboles verificados con `rsync -a --ignore-existing` hacia un almacenamiento compartido persistente. Recalcular los hashes de cada archivo copiado. Conservar las copias originales. Impedir ejecución de scripts en el área pública de cargas.
5. **Publicar el enlace solo con la ruta libre.** Conectar `storage/app/public` de la versión nueva al almacenamiento consolidado. En esa versión, después de verificar su contenido y respaldo, guardar cualquier `public/storage` físico completo fuera del directorio público. Si ya es enlace, comprobar su destino. Con la ruta libre ejecutar `php artisan storage:link` y verificar `readlink -f`, permisos y respuesta HTTP de imágenes antiguas y recientes. Evitar sustituciones forzadas. Revisar el paso en cada instalación porque el checkout incluye esa carpeta.
6. **Migrar después de verificar la conexión.** Revisar `php artisan migrate:status` y `php artisan migrate --pretend` en el ensayo. Si se parte del commit productivo indicado, incluir también el cambio de mínimos de la etapa anterior. Aplicar solo pendientes con `php artisan migrate --force` en la ventana aprobada. Comparar conteos y saldos anteriores, revisar la migración 40 y sus claves. Actualizar cachés y reiniciar los trabajadores y PHP-FPM según la configuración del servidor. Activar la versión aprobada, comprobar lectura de imágenes desde POS y Productos, listado y reportes. Reabrir el acceso con `php artisan up` si se usó mantenimiento. Las pruebas de carga, traspaso, reverso y cierre se hacen con datos ficticios en ensayo.
7. **Contingencia.** Mantener disponible la versión anterior. Antes de permitir movimientos puede retirarse la versión nueva comprobando la compatibilidad del esquema. El método `down()` impide borrar una tabla con movimientos. Una vez registrados, suspender escrituras ante incidentes, conciliar y corregir hacia delante. Un código antiguo que ignore esos asientos produciría un cálculo de caja incompleto.

### SHA-256 comprobados antes y después

```text
f7283e497d79d196b48128dd7c814d3e05447070cae17d86416249f807eb8843  database/database-anterior.sqlite
f4646cd3599e9d64617f29c72169a690a4bacb93f997a93ae0f14894cf3d6978  database/database.sqlite
dbf9256f1d736fbd7fca8ab28a1936b3e910192e68400183d2f4b1d5d558a6e0  database/database_backup_antes_pago.sqlite
```

## Evidencias visuales

- [Caja en escritorio](caja-1440.jpg)
- [Caja en móvil](caja-390.jpg)
- [Caja en tableta](caja-768.jpg)
- [Detalle de movimientos en PDF](caja-pdf.jpg)
- [Categorías en móvil](categorias-movil.jpg)
- [Empleados por rol](empleados.jpg)
- [Foto sustituida en POS](foto-pos.jpg)
- [Orden de precios en escritorio](pos-1440.jpg)
- [POS móvil](pos-390.jpg)
- [Filtro del reporte de Productos](reporte-productos.jpg)
- [Reverso de traspaso](reverso.jpg)
- [Clientes VIP en tableta](vip-tableta.jpg)

## Archivos respecto a la base

### Nuevos (22)

- `app/Models/CashMovement.php`
- `app/Services/RecordCashMovement.php`
- `database/migrations/2026_12_24_010000_create_cash_movements.php`
- `docs/etapa-2/README.md`
- `docs/etapa-2/caja-1440.jpg`
- `docs/etapa-2/caja-390.jpg`
- `docs/etapa-2/caja-768.jpg`
- `docs/etapa-2/caja-pdf.jpg`
- `docs/etapa-2/categorias-movil.jpg`
- `docs/etapa-2/empleados.jpg`
- `docs/etapa-2/foto-pos.jpg`
- `docs/etapa-2/pos-1440.jpg`
- `docs/etapa-2/pos-390.jpg`
- `docs/etapa-2/reporte-productos.jpg`
- `docs/etapa-2/reverso.jpg`
- `docs/etapa-2/vip-tableta.jpg`
- `resources/views/cash_registers/movements.blade.php`
- `resources/views/components/summary-filter.blade.php`
- `resources/views/reports/movement-rows.blade.php`
- `tests/Feature/CashMovementsTest.php`
- `tests/Feature/ProductMediaTest.php`
- `tests/Feature/SummaryFiltersTest.php`

### Modificados (29)

- `app/Exports/CashReportExport.php`
- `app/Http/Controllers/CashRegisterController.php`
- `app/Http/Controllers/CategoryController.php`
- `app/Http/Controllers/EmployeeController.php`
- `app/Http/Controllers/InventoryMovementController.php`
- `app/Http/Controllers/ProductController.php`
- `app/Http/Controllers/ReportController.php`
- `app/Http/Controllers/VipManagementController.php`
- `app/Models/CashRegister.php`
- `app/Models/Product.php`
- `app/Services/CashRegisterTotals.php`
- `app/Services/ExecutiveOperations.php`
- `resources/views/cash_registers/index.blade.php`
- `resources/views/cash_registers/show.blade.php`
- `resources/views/categories/index.blade.php`
- `resources/views/employees/index.blade.php`
- `resources/views/inventory_movements/index.blade.php`
- `resources/views/pos/index.blade.php`
- `resources/views/products/edit.blade.php`
- `resources/views/products/index.blade.php`
- `resources/views/reports/cash.blade.php`
- `resources/views/reports/cash_pdf.blade.php`
- `resources/views/reports/operational.blade.php`
- `resources/views/reports/partials/filters.blade.php`
- `resources/views/reports/partials/metrics.blade.php`
- `resources/views/reports/sales.blade.php`
- `resources/views/vip/index.blade.php`
- `routes/web.php`
- `tests/Feature/CashRegisterConcurrencyTest.php`
