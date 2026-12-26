<?php

/** Local-only live evaluation. Never connects to the configured application database. */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$database = storage_path('hardware-eval.sqlite');
if (! file_exists($database)) {
    touch($database);
}
config([
    'database.default' => 'sqlite', 'database.connections.sqlite.database' => $database,
    'database.connections.sqlite.url' => null,
    'cache.default' => 'file', 'session.driver' => 'file', 'queue.default' => 'sync',
    'discovery.sources' => require config_path('discovery-hardware.php'),
]);
DB::purge('sqlite');
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$password = bin2hex(random_bytes(18));
$user = User::firstOrCreate(['name' => 'Hardware evaluation'], [
    'email' => 'hardware-eval@example.test', 'password' => Hash::make($password), 'role' => 'admin',
]);
if (! file_exists(base_path('source-probe/hardware-login.txt'))) {
    $user->update(['password' => Hash::make($password)]);
    $credentials = base_path('source-probe/hardware-login.txt');
    file_put_contents($credentials, $user->email."\n".$password."\n");
    chmod($credentials, 0600);
}
if (Artisan::call('discovery:watch-hardware', ['email' => $user->email]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
if (Artisan::call('discovery:poll', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
echo Artisan::output();
$token = $user->createToken('hardware-eval', ['watches:read', 'alerts:read']);
try {
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    $report = ['observed_at' => now()->toIso8601String(), 'mode' => 'live retailer; local evaluation account', 'checks' => []];
    foreach (['deals', 'alerts', 'discovery/sources'] as $endpoint) {
        $request = Request::create('/api/v1/'.$endpoint, 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken,
        ]);
        $response = $kernel->handle($request);
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException($endpoint.' returned '.$response->getStatusCode());
        }
        $report['checks'][$endpoint] = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $kernel->terminate($request, $response);
    }
    foreach (['ssd', 'processor', 'ram'] as $category) {
        $matches = array_filter($report['checks']['deals']['data'], fn ($row) => $row['source'] === 'ibyte-'.$category);
        if (count($matches) < 1) {
            throw new RuntimeException('No live deals for '.$category);
        }
        echo $category.': '.count($matches)." feed cards\n";
    }
    $alerts = $report['checks']['alerts']['data'];
    if (count($alerts) < 3) {
        throw new RuntimeException('Expected inbox alerts for all three watches');
    }
    echo 'Inbox: '.count($alerts)." notifications; authenticated API checks passed\n";
    file_put_contents(base_path('source-probe/hardware-evaluation.json'), json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
} finally {
    $token->accessToken->delete();
}
