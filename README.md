# Logistika WMS

Logistika is a warehouse management web application for receiving cargo, tracking stock by product and batch, fulfilling store orders, and recording dispatches. It also provides receiving and pre-departure inspections, warehouse QR labels and scanning, and temperature and humidity monitoring through a Python sensor client.

The application uses Laravel with server-rendered Blade views and a Vite-built frontend. **MariaDB is the primary database for application data and integration tests.** Sessions, cache entries, and queued jobs also use MariaDB with the supplied application environment settings.

## Contents

- [Features and workflow](#features-and-workflow)
- [Technology stack and dependencies](#technology-stack-and-dependencies)
- [System requirements](#system-requirements)
- [Installation](#installation)
- [Environment and configuration](#environment-and-configuration)
- [Running locally](#running-locally)
- [Database migrations and initialization](#database-migrations-and-initialization)
- [Sensor integration](#sensor-integration)
- [Testing](#testing)
- [Production build and deployment](#production-build-and-deployment)
- [Project structure](#project-structure)
- [Troubleshooting](#troubleshooting)
- [License and attribution](#license-and-attribution)

## Features and workflow

- **Accounts:** administrator and employee roles, active account checks, administrator-managed accounts, profile updates, and password changes. Public registration is disabled.
- **Products and receiving:** product catalog, storage locations, cargo registration, and batch receiving. Product management and location creation require administrator access.
- **Inventory:** physical, reserved, and available stock, with receiving, reservation, release, and dispatch movement history.
- **Orders:** `Pending` → `Picking` → `Ready` → `Dispatched`. Reservations allocate stock from specific batches. Cancellation releases active reservations; dispatched and cancelled orders cannot be cancelled again.
- **Dispatch:** fully reserved orders must be marked ready before dispatch. Dispatch creates a shipment and deducts physical stock within a database transaction.
- **Inspections:** receiving checklists for received cargo and pre-departure checklists for shipments. Drafts can be edited; submission requires complete answers, remarks for every “No”, and a signature name. Submitted results are `Approved` or `Failed`. Revisions and soft deletion retain audit history. Employees access their own inspections; administrators can access all inspections.
- **QR codes:** stable identifiers and downloadable SVG labels for cargo, orders, and shipments. Authenticated users can scan with a browser camera or enter a code manually.
- **Sensors and dashboard:** authenticated sensor charts, device filtering, latest readings, stale-reading indicators, and warehouse totals. The ingestion API uses a separate bearer token.

Quantities are stored as decimal kilograms with three decimal places. Stock arithmetic uses integer grams, and stock mutations use transactions and row locks. Pallet and drum counts in the active receiving workflow are descriptive metadata rather than individually tracked stock units. Inspection submission records results independently of the stock and dispatch workflow; it does not automatically approve or block dispatch.

## Technology stack and dependencies

Versions below come from `composer.lock`, installed Composer metadata, and `package-lock.json`. Version constraints are defined in [composer.json](composer.json) and [package.json](package.json); the lockfiles contain the complete resolved dependency trees, including transitive and platform-specific packages. Use the lockfiles when installing rather than updating dependencies during setup.

### Backend

| Technology or package | Required constraint | Locked version | Purpose |
| --- | --- | --- | --- |
| PHP | `^8.5` | Runtime supplied separately | Application runtime |
| `laravel/framework` | `^13.17` | 13.42.0 | Routing, Blade, Eloquent, authentication, validation, queues, and other framework services |
| `bacon/bacon-qr-code` | `^3.0` | 3.1.1 | Server-side SVG QR generation |
| `laravel/tinker` | `^3.0` | 3.1.0 | Interactive application console |
| MariaDB | Not pinned in the repository | Server supplied separately | Primary relational database |

### PHP development dependencies

| Package | Required constraint | Locked version | Purpose |
| --- | --- | --- | --- |
| `fakerphp/faker` | `^1.23` | 1.24.1 | Factory and test data |
| `laravel/boost` | `^2.10` | 2.10.4 | Development integration |
| `laravel/pail` | `^1.2.5` | 1.3.0 | Local log viewer |
| `laravel/pao` | `^1.0.6` | 1.1.5 | Test output formatting |
| `laravel/pint` | `^1.27` | 1.32.3 | PHP formatting |
| `mockery/mockery` | `^1.6` | 1.6.15 | Test doubles |
| `nunomaduro/collision` | `^8.6` | 8.9.6 | Console error reporting |
| `phpunit/phpunit` | `^12.5.12` | 12.5.44 | Unit and feature tests |

### Frontend and build tools

| Package | Required constraint | Locked version | Purpose |
| --- | --- | --- | --- |
| `@zxing/browser` | `^0.2.1` | 0.2.1 | Browser QR scanning |
| `chart.js` | `^4.6.1` | 4.6.1 | Sensor charts |
| `qrcode` | `^1.5.4` | 1.5.4 | Declared JavaScript QR dependency; the current UI generates SVGs through PHP |
| `tailwindcss` | `^4.0.0` | 4.3.5 | Utility CSS |
| `@tailwindcss/vite` | `^4.0.0` | 4.3.5 | Tailwind build integration |
| `vite` | `^8.0.0` | 8.3.8 | Development asset server and production bundling |
| `laravel-vite-plugin` | `^3.1` | 3.2.1 | Blade/Vite integration and font assets |
| `concurrently` | `^10.0.3` | 10.0.7 | Development process runner, used by the framework on Windows |
| `@laravel/multiplex` | `^0.4.1` | 0.4.5 | Optional development process runner, used on non-Windows systems |

The UI uses Blade, plain JavaScript modules, inline Lucide SVG icons, and Instrument Sans at weights 400, 500, and 600. Vite's font integration downloads the configured Bunny Fonts assets for local serving; a first build needs access to the font provider. Icon and font versions are not pinned as application packages.

### Sensor client

The optional `raspberry-pi/` client uses Python 3.10+ and its standard library. `requirements.txt` contains no third-party dependencies. Physical sensor mode requires a separately supplied adapter and any libraries needed by that hardware.

## System requirements

| Component | Requirement |
| --- | --- |
| PHP | 64-bit PHP 8.5.x CLI; PHP-FPM for the production example below |
| Composer | Composer 2.2+; installed framework requires Composer runtime API `^2.2` |
| Node.js | Node.js 22.13+ compatible with the locked tools; Vite requires `^20.19.0` or `>=22.12.0`, while the combined development tools raise the lower bound to 22.13.0 |
| npm | An npm release compatible with the selected Node.js version and the version 3 lockfile |
| MariaDB | A supported release with InnoDB, foreign keys, enforced `CHECK` constraints, and `utf8mb4`; no server version is pinned |
| Web browser | Modern JavaScript support; camera permission and a secure context for QR camera scanning |
| Python | Python 3.10+ only if running the sensor client |
| Production server | A web server such as Nginx, PHP-FPM, HTTPS, and writable Laravel runtime directories |

Enable PHP extensions required by the application and locked packages: `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `PDO`, `pdo_mysql`, `Phar`, `session`, `tokenizer`, `xml`, and `xmlwriter`. Some are bundled with PHP. `pdo_mysql` connects to MariaDB; `xmlwriter` is required by the SVG QR backend. `pcntl` is needed for Pail on supported Unix systems. A coverage engine is only needed when collecting test coverage.

Install PHP 8.5 and its extensions using packages or a runtime appropriate to your operating system; distribution package names vary. Ensure CLI and PHP-FPM use compatible PHP versions and extensions. Check the environment before proceeding:

```bash
php -v
php -m
composer --version
node --version
npm --version
```

## Installation

Run application commands from the project root unless stated otherwise. The MariaDB service example uses Debian/Ubuntu with systemd; use the [official MariaDB installation guide](https://mariadb.com/docs/server/mariadb-quickstart-guides/installing-mariadb-server-guide) for other systems.

### 1. Obtain the project

Clone your repository or extract the project, then enter its root directory:

```bash
cd /path/to/logistika
```

### 2. Install and start MariaDB

```bash
sudo apt update
sudo apt install mariadb-server mariadb-client
sudo systemctl enable --now mariadb
sudo systemctl status mariadb
sudo mariadb-secure-installation
```

Review the security prompts for your installation. Keep database administration separate from the application's database account.

### 3. Create the application database and account

Open an administrative MariaDB session:

```bash
sudo mariadb
```

Execute the following SQL, replacing the password placeholder with a unique private value before running it:

```sql
CREATE DATABASE warehouse
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'logistika'@'127.0.0.1'
    IDENTIFIED BY '<choose-a-private-application-password>';
GRANT ALL PRIVILEGES ON warehouse.* TO 'logistika'@'127.0.0.1';
EXIT;
```

The account is restricted to this database and the local TCP host used below. On a remote database server, adjust the account's host, network access, and TLS configuration for your deployment. Do not use the administrative database account in `.env`.

Verify the account using a password prompt:

```bash
mariadb --host=127.0.0.1 --port=3306 --user=logistika --password warehouse
```

### 4. Configure the application environment

For a new installation, copy the supplied template:

```bash
cp .env.example .env
```

Skip the copy if `.env` already exists. Edit `.env` and set at least:

```dotenv
APP_NAME="Logistika WMS"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=warehouse
DB_USERNAME=logistika
DB_PASSWORD="<the-private-application-password>"

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=log
```

Use the password created in step 3. The placeholders shown here are not usable credentials. Leave `APP_KEY` for the key-generation command. Keep `.env` private and outside version control.

### 5. Install dependencies

```bash
composer install --no-interaction
composer check-platform-reqs
npm ci --ignore-scripts
```

The Composer install uses `composer.lock` and runs the project's package-discovery hook. npm uses `package-lock.json`. Keep frontend development dependencies installed on any machine that builds assets.

### 6. Generate the application key and migrate

```bash
php artisan key:generate --no-interaction
php artisan config:clear --no-interaction
php artisan migrate --no-interaction
php artisan migrate:status --no-interaction
```

Generate the key only for a new installation. Preserve an existing application's `APP_KEY`, including across deployments and restores.

### 7. Create the first administrator

```bash
php artisan admin:create
```

This command must run interactively: it prompts for a name, email, password, and confirmation. Passwords require at least 12 characters, upper- and lowercase letters, and a number. The command creates an active administrator and hashes the password. There are no default login credentials; the default database seeder creates no users.

### 8. Build assets or start development servers

For a local server using compiled assets:

```bash
npm run build
php artisan serve --no-interaction
```

Use the application address printed by Artisan. For live asset updates, follow [Running locally](#running-locally).

The repository also defines `composer run setup`, but it installs packages, generates a key, migrates, and builds assets in one sequence. Use the explicit steps above to configure MariaDB first and avoid regenerating an existing key.

## Environment and configuration

The main templates are [.env.example](.env.example), [.env.testing.example](.env.testing.example), and [raspberry-pi/.env.example](raspberry-pi/.env.example). Configuration is read through the files in `config/`.

| Variables | Default or example | Purpose |
| --- | --- | --- |
| `APP_NAME`, `APP_URL` | `Logistika WMS`, local port 8000 | Application identity and generated links, including QR lookup URLs |
| `APP_ENV`, `APP_DEBUG` | `local`, `true` | Environment and debug output; use `production` and `false` in production |
| `APP_KEY` | Generated during installation | Encryption key; retain it for the lifetime of the installation |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `en`, `en`, `en_US` | Application and test-data locales; the interface is written in English |
| `APP_MAINTENANCE_DRIVER`, `APP_MAINTENANCE_STORE` | `file`, optional database store | Maintenance mode storage |
| `DB_CONNECTION` | `mariadb` | Primary connection |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Local TCP connection | MariaDB connection details |
| `DB_SOCKET` | Empty unless configured | Optional Unix socket |
| `DB_CHARSET`, `DB_COLLATION` | `utf8mb4`, `utf8mb4_unicode_ci` | MariaDB text encoding and collation |
| `DB_URL` | Unset in the template | Optional connection URL; remove stale values when configuring individual database fields |
| `MYSQL_ATTR_SSL_CA` | Unset | Optional CA certificate for a TLS database connection |
| `SESSION_DRIVER`, `SESSION_LIFETIME` | `database`, `120` | Session storage and lifetime in minutes |
| `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN` | `false`, `/`, `null` | Session payload and cookie scope |
| `SESSION_SECURE_COOKIE` | Set to `true` for HTTPS production | HTTPS-only session cookie |
| `CACHE_STORE`, `CACHE_PREFIX` | `database`, optional prefix | Cache backend and namespace |
| `QUEUE_CONNECTION` | `database` | Queue backend |
| `FILESYSTEM_DISK` | `local` | Default storage under `storage/app/private` |
| `BCRYPT_ROUNDS` | `12` | Password hashing cost |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL`, `LOG_DEPRECATIONS_CHANNEL` | `stack`, `single`, `debug`, `null` | Logging; the single channel writes to `storage/logs/laravel.log` |
| `MAIL_MAILER` | `log` | Development mail logging |
| `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Template mail settings | Transport settings if configuring an external mail server |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Example address and application name | Sender identity |
| `VITE_APP_NAME` | `${APP_NAME}` | Build-time application name; never place secrets in `VITE_*` variables |
| `SENSOR_API_TOKEN` | Empty | Shared private token for sensor ingestion; an empty value rejects all ingestion requests |
| `SENSOR_STALE_SECONDS` | `300` | Age threshold for stale readings |

Redis, Memcached, cloud storage, and external mail services are optional configuration options, not prerequisites for the supplied database-backed setup. The template includes `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `MEMCACHED_HOST`, and `AWS_*` fields. Configuring another backend may require its PHP extension or an additional adapter package; credentials alone do not install that backend. Consult the corresponding configuration file before enabling one.

After editing environment variables, clear configuration for local development:

```bash
php artisan config:clear --no-interaction
```

In production, rebuild cached configuration after applying changes. Changes to Vite configuration or build-time variables require rebuilding frontend assets.

## Running locally

With dependencies installed and MariaDB running, the project provides a combined development command:

```bash
composer run dev
```

The installed framework starts the application server, queue listener, and Vite. It includes Pail log streaming when `pcntl` and Pail are available. The process runner uses the optional `@laravel/multiplex` package on non-Windows systems and `concurrently` on Windows. Do not omit optional npm packages when using the combined command on non-Windows systems.

Alternatively, run these in separate terminals:

```bash
php artisan serve --no-interaction
```

```bash
npm run dev
```

The configured queue backend can be processed in another terminal when needed:

```bash
php artisan queue:work --no-interaction
```

Sign in using the administrator created during installation. Administrators create employee accounts through user management. Backend requests are handled by Laravel; Vite serves frontend assets during development.

Browser camera scanning requires a secure context, typically HTTPS or localhost. For a phone accessing a development machine, use a reachable HTTPS hostname and set `APP_URL` accordingly before generating QR labels. Manual QR entry is available when camera access fails.

## Database migrations and initialization

Active migrations in `database/migrations/` create:

- Users, password-reset tokens, and sessions, plus administrator/employee roles and account activation status.
- Cache, cache locks, jobs, job batches, and failed jobs.
- Products, locations, stores, cargo, batches, orders, order items, stock allocations, shipments, and inventory movements.
- Inspections and revision history, record QR codes, and sensor measurements.

Use `php artisan migrate --no-interaction` for pending migrations. The files under `database/deferred/` belong to an older schema and are not part of the active migration path. Do not run that directory against the current schema.

### Optional demonstration data

Run demo seeders only on a development or demonstration database. They create persistent warehouse records; they are not required for normal installation.

| Seeder | Behavior |
| --- | --- |
| `WarehouseDemoSeeder` | Receives 15,000 kg and reserves three orders for 5,000, 4,000, and 3,000 kg; physical stock remains 15,000 kg and available stock becomes 3,000 kg |
| `WarehouseDispatchedDemoSeeder` | Includes the receiving demo, marks eligible demo orders ready, and dispatches them, leaving 3,000 kg physical stock on a fresh demo database |
| `FinalDemoSeeder` | Includes the receiving demo and creates QR identifiers and a simulated sensor reading; it does not sign inspections |

For example:

```bash
php artisan db:seed --class=WarehouseDemoSeeder --no-interaction
```

Choose the seeder matching the demonstration you need. The seeders recognize existing demo records; they do not reset later workflow changes. If no active user exists, the receiving demo creates an employee with a random password. Create an administrator separately for interactive access.

## Sensor integration

Laravel accepts `POST /api/sensors/measurements` with JSON and `Authorization: Bearer <private-token>`. Set `SENSOR_API_TOKEN` in Laravel and the same value in the sensor client's private environment file.

| Field | Validation |
| --- | --- |
| `device_id` | Required string, at most 100 characters; letters, digits, `.`, `_`, and `-` |
| `temperature` | Numeric, −100 to 150 °C |
| `humidity` | Numeric, 0 to 100 % relative humidity |
| `recorded_at` | Parseable timestamp, no more than five minutes in the future; stored in UTC |
| `source` | `simulated` or `physical` |

Successful ingestion returns HTTP 201. Invalid credentials return 401; validation failures return 422. The route has a limit of 120 requests per minute per IP. The web sensor dashboard requires an active authenticated account.

### Run the Python client

```bash
cd raspberry-pi
cp .env.example .env
```

Edit the client environment:

| Variable | Default | Purpose |
| --- | --- | --- |
| `SENSOR_API_URL` | Local application sensor endpoint | Full ingestion URL; use HTTPS outside local development |
| `SENSOR_API_TOKEN` | Empty | Token matching the Laravel setting |
| `SENSOR_DEVICE_ID` | `rpi-01` | Distinct device identifier |
| `SENSOR_MODE` | `simulation` | `simulation` or `physical` |
| `SENSOR_INTERVAL` | `60` | Seconds between readings; at least 1 |
| `SENSOR_TIMEOUT` | `10` | HTTP timeout in seconds; greater than 0 |
| `SENSOR_ADAPTER` | Empty | Physical mode only: importable `module:function` |

Send one reading or run continuously:

```bash
python3 sensor_client.py --once
python3 sensor_client.py
```

Run either command as needed; stop continuous operation with Ctrl+C. Simulation uses only the standard library and labels readings `simulated`. Physical mode calls the configured adapter, which must return `(temperature_celsius, relative_humidity_percent)`. The repository does not select a sensor model or provide its wiring or driver. See [the sensor client documentation](raspberry-pi/README.md).

## Testing

Tests use a dedicated MariaDB connection named `wms_testing`. They require a separate database whose name ends in `_test` and a database user different from the application's user. The test bootstrap rejects cached configuration and unsafe connection settings. Feature tests refresh or migrate database tables, so do not point this connection at a database containing data you need to retain.

### 1. Provision a separate database and user

In an administrative MariaDB session, choose a different private password:

```sql
CREATE DATABASE warehouse_test
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'logistika_test'@'127.0.0.1'
    IDENTIFIED BY '<choose-a-different-private-test-password>';
GRANT ALL PRIVILEGES ON warehouse_test.* TO 'logistika_test'@'127.0.0.1';
```

### 2. Configure the test environment

From the project root:

```bash
cp .env.testing.example .env.testing
```

Skip the copy if the file already exists. Set `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_DATABASE`, `TEST_DB_USERNAME`, and `TEST_DB_PASSWORD` to the separate test database. `TEST_DB_SOCKET` optionally selects a socket. Keep `DB_CONNECTION=wms_testing`.

```bash
php artisan key:generate --env=testing --no-interaction
php artisan config:clear --no-interaction
php artisan test --compact
```

Generate the testing key only when setting up the test environment. PHPUnit forces the test connection and uses in-memory session/cache drivers and synchronous queues. Database tables are prepared by the test traits. The concurrency test launches a separate PHP process against the test database.

Run a focused test file when appropriate:

```bash
php artisan test --compact tests/Feature/WarehouseTest.php
```

The suite covers authentication, account administration, profile changes, stock workflows and concurrency, inspections, QR lookup, sensors, and the demonstration flow. Feature tests disable Vite asset loading, so a separate `npm run build` is needed to validate frontend compilation. This documentation does not assert a test result for a particular machine.

## Production build and deployment

Deploy the application with PHP 8.5, PHP-FPM, MariaDB, and an HTTPS web server. The web root must be the project's `public/` directory. The repository does not include a deployment pipeline or a complete server provisioning configuration.

### 1. Prepare the release and environment

Back up the database, private environment configuration, encryption key, and persistent storage before updating an existing installation. Install production PHP dependencies and build assets in the release directory or build environment:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
npm ci --include=dev --ignore-scripts
npm run build
```

The build writes assets and manifests under `public/build/`. Deploy that output with the application. Node.js is needed to build assets, but the web server serves the compiled output without a running Vite process. Ensure a development `public/hot` file is absent from the release.

Supply the production environment through a private `.env` or your hosting platform's secret configuration:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://warehouse.example.com
DB_CONNECTION=mariadb
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_LEVEL=warning
```

Also provide the actual MariaDB connection settings, the persistent `APP_KEY`, and `SENSOR_API_TOKEN` if sensor ingestion is enabled. On a first deployment only, generate the application key before caching configuration. Build output and secret files must not be served from the repository root.

### 2. Apply migrations and cache configuration

With the production environment in place, run:

```bash
php artisan config:clear --no-interaction
php artisan migrate --force --no-interaction
php artisan optimize --no-interaction
```

Run `php artisan admin:create` interactively on the first installation. Do not load demo seeders into production. Preserve `storage/` across releases and give the PHP-FPM service user write access to `storage/` and `bootstrap/cache/`; keep application source read-only to that service user.

The default local disk is private. Run `php artisan storage:link --no-interaction` only if you intend to expose files from the configured public disk. SVG QR images are generated by authenticated application routes and do not require this link.

### 3. Configure the web server

The following Nginx example assumes `/var/www/logistika`, an existing TLS certificate, and a PHP 8.5 FPM socket. Replace the hostname, certificate paths, and socket with values from your server:

```nginx
server {
    listen 80;
    server_name warehouse.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    server_name warehouse.example.com;
    root /var/www/logistika/public;
    index index.php;
    charset utf-8;

    ssl_certificate /etc/letsencrypt/live/warehouse.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/warehouse.example.com/privkey.pem;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param HTTPS $https if_not_empty;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
```

Validate the configuration with `sudo nginx -t` before reloading the service. Provision TLS and PHP-FPM separately; the example does not install them. See the [Laravel deployment documentation](https://laravel.com/framework/docs/deployment) for framework deployment requirements.

### 4. Run background processes and verify

If using queued work, run `php artisan queue:work --no-interaction` under your process manager and restart workers after deployment with `php artisan queue:restart --no-interaction`. The current application routes perform their core warehouse operations synchronously. No application schedules are registered in `routes/console.php`.

Verify the configured `/up` health endpoint, login, asset loading, database-backed pages, QR generation, and sensor ingestion if enabled. The health endpoint alone does not establish that all database workflows work. Monitor application logs and maintain regular MariaDB and persistent-storage backups.

## Project structure

```text
app/Http/Controllers/   Routed application workflows
app/Http/Requests/      Account, cargo, and order validation
app/Models/             Eloquent models
app/Services/           Warehouse operations and exact quantity arithmetic
app/Console/Commands/   Interactive administrator creation
bootstrap/              Application, route, and middleware setup
config/                 Framework and application configuration
database/migrations/    Active database schema
database/deferred/      Earlier schema, excluded from normal migrations
database/factories/     Test factories
database/seeders/       Optional demonstration data
public/                 Web entry point and compiled assets
resources/              Blade templates, JavaScript, and Tailwind source
routes/                 Web, API, and console routes
storage/                Runtime files, logs, and local storage
raspberry-pi/           Optional Python sensor client
tests/                  PHPUnit feature, unit, and concurrency tests
```

## Troubleshooting

| Symptom | Checks |
| --- | --- |
| Database connection fails | Confirm MariaDB is running; compare `.env` host, port, account host, password, and database name; test the same TCP connection with the MariaDB client; check for an overriding `DB_URL`; clear cached configuration |
| `could not find driver` | Enable `pdo_mysql` in the PHP runtime executing the command and in PHP-FPM |
| Missing application key | On a new installation, run `php artisan key:generate --no-interaction`; restore the original key for an existing installation |
| Missing Vite manifest or unstyled pages | Run `npm ci --ignore-scripts` and `npm run build`, or keep `npm run dev` running for development; check for a stale `public/hot` file |
| SVG QR generation fails | Enable PHP `libxml` and `xmlwriter` |
| QR camera unavailable | Grant camera access and use HTTPS or localhost; use manual entry as a fallback |
| Sensor endpoint returns 401 | Set a nonempty `SENSOR_API_TOKEN` on both sides, send the bearer header, and clear or rebuild cached configuration |
| Sensor data is stale | Check the device connection, timestamps, client process, interval, and `SENSOR_STALE_SECONDS` |
| Tests reject configuration | Use the separate MariaDB account/database, a name ending in `_test`, and uncached configuration; verify `TEST_DB_*` rather than the application credentials |
| Runtime write errors | Check ownership and write permissions for `storage/` and `bootstrap/cache/` |

## License and attribution

`composer.json` declares the project license as MIT. Dependencies retain their own licenses. The inline SVG icon component credits [Lucide](https://github.com/lucide-icons/lucide/blob/main/LICENSE) under the ISC license; preserve that attribution. Instrument Sans is configured through the Bunny Fonts integration. Retain the applicable font and third-party license notices when distributing assets.
