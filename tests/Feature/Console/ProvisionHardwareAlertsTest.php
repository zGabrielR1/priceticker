<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Models\Watch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProvisionHardwareAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function configureSubscriber(): void
    {
        config([
            'discovery.sources' => require config_path('discovery-hardware.php'),
            'discovery.subscriber.email' => 'subscriber@example.test',
            'discovery.subscriber.password' => 'test-strong-password-123',
            'discovery.subscriber.ntfy_topic' => 'priceticker-test-unguessable-topic',
        ]);
    }

    public function test_provisioning_creates_a_subscriber_with_hardware_only_and_preserves_later_changes(): void
    {
        $this->configureSubscriber();
        $this->artisan('discovery:provision-hardware')->assertSuccessful();
        $user = User::where('email', 'subscriber@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('test-strong-password-123', $user->password));
        $this->assertFalse($user->isAdmin());
        $this->assertSame(3, Watch::where('user_id', $user->id)->count());
        $this->assertFalse(data_get($user->settings, 'notifications.mail.enabled'));
        $watch = Watch::where('user_id', $user->id)->firstOrFail();
        $watch->update(['is_active' => false]);
        Watch::where('user_id', $user->id)->where('id', '!=', $watch->id)->firstOrFail()->delete();
        $settings = $user->settings;
        data_set($settings, 'notifications.ntfy.enabled', false);
        $user->update(['settings' => $settings]);
        $this->artisan('discovery:provision-hardware')->assertSuccessful();
        $this->assertSame(2, Watch::where('user_id', $user->id)->count());
        $this->assertFalse($watch->fresh()->is_active);
        $this->assertFalse(data_get($user->fresh()->settings, 'notifications.ntfy.enabled'));
    }

    public function test_existing_account_password_and_other_accounts_are_unchanged(): void
    {
        $this->configureSubscriber();
        $user = User::factory()->create(['email' => 'subscriber@example.test']);
        $password = $user->password;
        $other = User::factory()->create();
        $this->artisan('discovery:provision-hardware')->assertSuccessful();
        $this->assertSame($password, $user->fresh()->password);
        $this->assertSame(0, Watch::where('user_id', $other->id)->count());
    }
}
