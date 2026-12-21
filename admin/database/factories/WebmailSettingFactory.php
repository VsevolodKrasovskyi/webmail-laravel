<?php

namespace Database\Factories;

use App\Models\WebmailSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebmailSetting>
 */
class WebmailSettingFactory extends Factory
{
    /** Null swipe actions mean the defaults (WebmailSetting::SWIPE_DEFAULTS). */
    public function definition(): array
    {
        return [
            'mailbox_email' => fake()->unique()->safeEmail(),
            'signature' => '<p>'.e(fake()->name()).'<br>'.e(fake()->jobTitle()).'</p>',
            'swipe_right' => null,
            'swipe_left' => null,
        ];
    }

    public function swipes(string $right, string $left): static
    {
        return $this->state(fn (array $attributes) => ['swipe_right' => $right, 'swipe_left' => $left]);
    }
}
