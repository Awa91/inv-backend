<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserSetting>
 */
class UserSettingFactory extends Factory
{
    protected $model = UserSetting::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'company_name' => fake()->company(),
            'theme' => 'system',
            'brand_color' => '#10B981',
            'currency' => 'NGN',
            'issuer_name' => fake()->name(),
            'issuer_title' => 'Director',
            'account_name' => fake()->company(),
            'account_number' => fake()->numerify('##########'),
            'invoice_footer' => 'Thank you for your business',
            'logo_path' => null,
            'signature_path' => null,
            'locale' => 'en',
        ];
    }
}