<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Team;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            ['slug' => 'product', 'name' => ['uk' => 'Команда продукту', 'ru' => 'Команда продукта', 'en' => 'Product team', 'tr' => 'Ürün ekibi'], 'description' => ['uk' => 'Розробка продукту та керування CRM.', 'ru' => 'Разработка продукта и управление CRM.', 'en' => 'Product development and CRM oversight.', 'tr' => 'Ürün geliştirme ve CRM yönetimi.'], 'role' => 'root'],
            ['slug' => 'store-administration', 'name' => ['uk' => 'Адміністрація магазину', 'ru' => 'Администрация магазина', 'en' => 'Store administration', 'tr' => 'Mağaza yönetimi'], 'description' => ['uk' => 'Щоденна робота магазину та адміністрування клієнта.', 'ru' => 'Ежедневная работа магазина и администрирование клиента.', 'en' => 'Daily store operations and client administration.', 'tr' => 'Günlük mağaza işlemleri ve müşteri yönetimi.'], 'role' => 'administrator'],
        ];
        foreach ($definitions as $definition) {
            $team = Team::firstOrCreate(['slug' => $definition['slug']], [
                'name' => $definition['name'], 'description' => $definition['description'],
            ]);
            // Existing team roles and memberships are never reset by a repeat seed.
            if ($team->wasRecentlyCreated) {
                $team->roles()->attach(Role::where('name', $definition['role'])->firstOrFail());
            }
        }
    }
}
