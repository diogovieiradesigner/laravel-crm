<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Output\ConsoleOutput;
use Webkul\Installer\Database\Seeders\DatabaseSeeder;
use Webkul\Installer\Helpers\DatabaseManager;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function connectToDatabase(): void
{
    for ($attempt = 0; $attempt < 30; $attempt++) {
        try {
            DB::connection()->getPdo();

            return;
        } catch (PDOException $error) {
            DB::purge();
            if ($attempt === 29) {
                throw $error;
            }
            sleep(2);
        }
    }
}

connectToDatabase();

$lock = DB::selectOne('SELECT GET_LOCK(?, 60) AS acquired', ['krayin-railway-bootstrap']);
if ((int) $lock->acquired !== 1) {
    throw new RuntimeException('Could not obtain the Krayin database bootstrap lock.');
}

try {
    $exit = Artisan::call('migrate', ['--force' => true], new ConsoleOutput());
    if ($exit !== 0) {
        throw new RuntimeException('Krayin migrations failed.');
    }

    $installation = app(DatabaseManager::class);
    if (! $installation->isInstallationCompleted() && ! DB::table('users')->exists()) {
        $email = getenv('KRAYIN_ADMIN_EMAIL');
        $password = getenv('KRAYIN_INITIAL_PASSWORD');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password ?: '') < 20) {
            throw new RuntimeException('Set an admin email and a random initial password before first boot.');
        }

        DB::transaction(function () use ($email, $password, $installation): void {
            app(DatabaseSeeder::class)->run([
                'locale' => config('app.locale'),
                'currency' => config('app.currency'),
            ]);

            $updated = DB::table('users')->where('id', 1)->update([
                'name' => getenv('KRAYIN_ADMIN_NAME') ?: 'Administrator',
                'email' => $email,
                'password' => Hash::make($password),
                'updated_at' => now(),
            ]);
            if ($updated !== 1) {
                throw new RuntimeException('Krayin did not create the initial administrator.');
            }

            $installation->markInstallationCompleted();
            if (! $installation->isInstallationCompleted()) {
                throw new RuntimeException('Could not mark Krayin installation complete.');
            }
        });
    }

    $default = DB::table('users')->where('email', 'admin@example.com')->value('password');
    if ($default && Hash::check('admin123', $default)) {
        throw new RuntimeException('Refusing to start with the upstream sample credentials.');
    }

    if (! $installation->isInstallationCompleted()) {
        throw new RuntimeException('Krayin installation is incomplete.');
    }

    echo "Krayin database ready.\n";
} finally {
    DB::selectOne('SELECT RELEASE_LOCK(?)', ['krayin-railway-bootstrap']);
}
