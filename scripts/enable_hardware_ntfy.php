<?php

// Apply only to the isolated evaluation, leaving hosted accounts unchanged.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

use App\Enums\NotificationMethods;
use App\Models\User;
use App\Notifications\Channels\NtfyChannel;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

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
// Leave Resend configured but inactive until a verified sender is provided.
$settings = $user->settings ?? [];
data_set($settings, 'notifications.mail.enabled', false);
$user->update(['settings' => $settings]);
if (Artisan::call('discovery:enable-ntfy', ['email' => $user->email, '--test' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
echo Artisan::output();
$url = NtfyChannel::makeUrl(NtfyChannel::getSettings($user)['server_url'], $user->fresh()->getNotificationSettings(NotificationMethods::Ntfy, 'topic'));
file_put_contents(base_path('source-probe/ntfy-subscription.txt'), $url."\n");
chmod(base_path('source-probe/ntfy-subscription.txt'), 0600);
$code = Artisan::call('discovery:deliver-push');
echo Artisan::output();
echo json_encode(DB::table('alert_deliveries')->where('channel', 'ntfy')->select('id', 'status', 'attempts', 'provider_id', 'last_error')->get(), JSON_PRETTY_PRINT)."\n";
exit($code);
