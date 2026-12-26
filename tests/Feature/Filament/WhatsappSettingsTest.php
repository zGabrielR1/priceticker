<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AppSettingsPage;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use App\Services\Helpers\SecretSettingsHelper;
use App\Settings\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_the_meta_token_is_encrypted_and_a_blank_field_keeps_it(): void
    {
        $page = 'notification_services.whatsapp.';
        Livewire::test(AppSettingsPage::class)
            ->set('data.'.$page.'enabled', true)->set('data.'.$page.'driver', 'cloud')
            ->set('data.'.$page.'phone_number_id', '123')->set('data.'.$page.'access_token', 'meta-token')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('meta-token', SecretSettingsHelper::decrypt($this->stored('access_token')));

        Livewire::test(AppSettingsPage::class)
            ->assertSet('data.'.$page.'access_token', null)
            ->set('data.'.$page.'template', 'alerta')->call('save')->assertHasNoFormErrors();
        $this->assertSame('meta-token', SecretSettingsHelper::decrypt($this->stored('access_token')));
        $this->assertSame('alerta', $this->stored('template'));
    }

    public function test_the_migration_keeps_services_that_are_already_saved(): void
    {
        $row = DB::table('settings')->where('group', 'app')->where('name', 'notification_services');
        $saved = ['mail' => ['enabled' => true, 'smtp_host' => 'smtp.example.com'], 'ntfy' => ['enabled' => false]];
        $row->clone()->update(['payload' => json_encode($saved)]);
        $migration = require database_path('settings/2026_12_26_000000_add_whatsapp_notification_service.php');

        $migration->up();
        $this->assertEquals(
            $saved + ['whatsapp' => ['enabled' => true, 'driver' => 'callmebot']],
            json_decode($row->clone()->value('payload'), true),
        );

        $migration->down();
        $this->assertEquals($saved, json_decode($row->clone()->value('payload'), true));
    }

    public function test_saving_a_user_keeps_their_whatsapp_number(): void
    {
        $whatsapp = ['enabled' => true, 'phone' => '5511999999999', 'api_key' => 'key'];
        $user = User::factory()->create(['settings' => ['notifications' => ['whatsapp' => $whatsapp]]]);
        Livewire::test(EditUser::class, ['record' => $user->id])->fillForm(['name' => 'Novo nome'])->call('save')->assertHasNoFormErrors();
        $this->assertEquals($whatsapp, $user->refresh()->settings['notifications']['whatsapp']);
    }

    private function stored(string $key): ?string
    {
        app()->forgetInstance(AppSettings::class);

        return data_get(AppSettings::new()->toArray(), 'notification_services.whatsapp.'.$key);
    }
}
