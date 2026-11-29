# IGNOTO CAFÉ

Punto de venta para cafetería en Laravel 12, Blade, Alpine.js y Tailwind CSS 3. Incluye inventario con receta y venta manual, caja, auditoría de puntos VIP y seis reportes ejecutivos con exportaciones PDF y Excel.

## Instalación local en Windows

Usa PHP 8.4 con PDO SQLite, SQLite3, MBString, XML, GD y ZIP, Composer 2 y Node 22.12 o posterior de la rama 22. Abre PowerShell en la raíz del repositorio.

```powershell
composer install --no-interaction
npm ci
npm run build

if (-not (Test-Path -LiteralPath .env)) {
    Copy-Item -LiteralPath .env.example -Destination .env
    php artisan key:generate
}
```

Respalda tu SQLite antes de actualizar. Configura la aplicación para usar una **copia de trabajo**. Sustituye la ruta de origen del ejemplo por la de tu copia local respaldada.

```powershell
$originDb = 'C:\ruta\a\tu\copia-local.sqlite'
$workingDb = Join-Path $PWD.Path 'storage\app\private\ignoto-local.sqlite'
if (-not (Test-Path -LiteralPath $workingDb)) {
    Copy-Item -LiteralPath $originDb -Destination $workingDb
}

$env:APP_URL = 'http://127.0.0.1:8000'
$env:DB_CONNECTION = 'sqlite'
$env:DB_URL = 'null'
$env:DB_DATABASE = $workingDb
$env:DB_FOREIGN_KEYS = 'true'

php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

En una instalación nueva puedes crear un archivo vacío en `$workingDb` antes de migrar. Para dar de alta el primer administrador, define `IGNOTO_ADMIN_EMAIL` y `IGNOTO_ADMIN_PASSWORD` mediante variables de entorno privadas y ejecuta `php artisan db:seed --class=AdminUserSeeder`. Una copia histórica ya configurada conserva sus cuentas.

El repositorio conserva las imágenes históricas que ya están versionadas en `public/storage`. Usa esa carpeta tal como llega en el clon. La aplicación conserva también los originales en `storage/app/public`.

## Operación

Desde Caja o el detalle del corte, abre **Cancelar** en la fila del ticket. Elige devolución de insumos si su consumo histórico es verificable o merma si fueron utilizados y perdidos. El efectivo se devuelve desde la caja abierta y se registra como salida. En tarjeta, realiza antes la devolución en la terminal externa. Los tickets pagados con puntos pueden reactivarse si cumplen las condiciones de inventario y saldo.

**Reportes** está disponible para el Administrador. Los filtros de Ventas afectan las ventas y los ingresos del medio elegido. La utilidad operativa estimada usa efectivo y tarjeta completados y gastos activos del periodo completo.

## Pruebas

PHPUnit usa SQLite en memoria y archivos desechables para los casos de concurrencia.

```powershell
php vendor/bin/phpunit
php artisan view:cache
php artisan view:clear
```
