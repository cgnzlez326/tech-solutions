<?php

use Dotenv\Dotenv;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $root = dirname(__DIR__);

    if (! is_file($root.'/.env') && ! copy($root.'/.env.example', $root.'/.env')) {
        throw new RuntimeException('No se pudo crear .env desde .env.example.');
    }

    $app = require $root.'/bootstrap/app.php';

    if ($app->configurationIsCached()) {
        throw new RuntimeException('Primero ejecuta php artisan config:clear para revisar la configuración local.');
    }

    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    if (! $app->environment('local')) {
        throw new RuntimeException('El setup automático solo admite APP_ENV=local.');
    }

    $connection = config('database.default');
    $database = $app->databasePath('database.sqlite');

    if ($connection === 'mysql') {
        if (config('database.connections.mysql.url') || ! config('database.connections.mysql.database')) {
            throw new RuntimeException('Define DB_DATABASE para MySQL en .env y no uses DB_URL. Revisa README.md.');
        }

        try {
            $app->make('db')->connection('mysql')->getPdo();
        } catch (PDOException $exception) {
            // 1049: la base aún no existe; migrate --force la creará.
            if ((int) $exception->getCode() !== 1049) {
                throw new RuntimeException('No se pudo conectar a MySQL. Inícialo y revisa DB_HOST, DB_PORT, DB_USERNAME y DB_PASSWORD en .env.');
            }
        }
    } elseif ($connection !== 'sqlite'
        || config('database.connections.sqlite.url')
        || config('database.connections.sqlite.database') !== $database) {
        throw new RuntimeException('El setup automático prepara MySQL o SQLite local predeterminado. Revisa README.md para otra base.');
    }

    $run = function (string $command, array $options = []) use ($kernel): void {
        $status = $kernel->call($command, ['--no-interaction' => true] + $options);
        echo $kernel->output();

        if ($status !== 0) {
            throw new RuntimeException("Falló el comando $command.");
        }
    };

    if (config('app.key') === null || config('app.key') === '') {
        $run('key:generate');
        $environment = Dotenv::parse(file_get_contents($app->environmentFilePath()));

        if (empty($environment['APP_KEY'])) {
            throw new RuntimeException('No se generó APP_KEY. Comprueba que exista una línea APP_KEY= en .env.');
        }
    }

    if ($connection === 'sqlite') {
        if (! is_file($database) && ! touch($database)) {
            throw new RuntimeException('No se pudo crear la base SQLite local.');
        }

        $run('migrate');
    } else {
        // --force permite que migrate cree la base MySQL si aún no existe; APP_ENV=local ya fue exigido.
        $run('migrate', ['--force' => true]);
    }
    echo "Backend preparado. Composer continuará con la instalación y compilación del frontend.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Setup: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
