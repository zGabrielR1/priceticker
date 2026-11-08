<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Watch;
use Illuminate\Console\Command;

class WatchHardware extends Command
{
    protected $signature = 'discovery:watch-hardware {email : Existing account email} {--ssd=1000} {--processor=3000} {--ram=1000}';

    protected $description = 'Create SSD, processor and RAM watches with BRL price ceilings and app notifications';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Account not found.');

            return self::FAILURE;
        }
        foreach (['ssd', 'processor', 'ram'] as $category) {
            if (! is_numeric($this->option($category)) || (float) $this->option($category) <= 0) {
                $this->error('Price ceilings must be positive BRL amounts.');

                return self::FAILURE;
            }
            if (! array_key_exists('ibyte-'.$category, config('discovery.sources', []))) {
                $this->error('Enable DISCOVERY_PROFILE=hardware before creating these watches.');

                return self::FAILURE;
            }
        }
        foreach (['ssd' => ['SSD'], 'processor' => ['Processador'], 'ram' => ['Memória', 'Memoria']] as $category => $keywords) {
            $watch = Watch::firstOrCreate([
                'user_id' => $user->id, 'name' => 'Hardware: '.strtoupper($category),
            ], [
                'type' => 'category',
                'config' => [
                    'keywords' => $keywords, 'keyword_mode' => 'any',
                    'exclude_keywords' => ['Computador', 'Pc Completo', 'Smart TV'],
                ],
                'rules' => [
                    'max_price' => (float) $this->option($category), 'store_allowlist' => ['ibyte-'.$category],
                    'channels' => ['app'], 'cooldown_minutes' => 60,
                ],
                'is_active' => true,
            ]);
            $this->info($watch->name.': watch '.$watch->id.' (existing preferences preserved)');
        }

        return self::SUCCESS;
    }
}
