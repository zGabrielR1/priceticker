<?php

// Local evaluation only. No production database or account is changed.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$email = $argv[1] ?? '';
if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new InvalidArgumentException('Pass the destination email address.');
}
$database = storage_path('hardware-eval.sqlite');
if (! file_exists($database)) {
    throw new RuntimeException('Run scripts/evaluate_hardware.php first.');
}
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $database, 'database.connections.sqlite.url' => null]);
DB::purge('sqlite');
foreach ([['--force' => true], ['--force' => true, '--path' => 'database/settings']] as $options) {
    if (Artisan::call('migrate', $options) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
}
$user = User::where('name', 'Hardware evaluation')->firstOrFail();
$user->update(['email' => $email]);
$path = base_path('source-probe/hardware-login.txt');
if (file_exists($path)) {
    $lines = file($path);
    $lines[0] = $email."\n";
    file_put_contents($path, implode('', $lines));
    chmod($path, 0600);
}
if (Artisan::call('discovery:enable-email', ['email' => $email, '--test' => true, '--test-reference' => $argv[2] ?? 'setup-v1']) !== 0) {
    throw new RuntimeException(Artisan::output());
}
echo Artisan::output();
// The same scheduled sender is used for this test and subsequent price alerts.
$code = Artisan::call('discovery:deliver-emails');
echo Artisan::output();
echo json_encode(DB::table('alert_deliveries')->select('id', 'status', 'attempts', 'provider_id', 'last_error')->get(), JSON_PRETTY_PRINT)."\n";
exit($code);
