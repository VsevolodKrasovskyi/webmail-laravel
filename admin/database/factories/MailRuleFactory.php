<?php

namespace Database\Factories;

use App\Models\MailRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Same shape as WebmailSettingsController saves: conditions [{field, op, value}], actions [{type, folder?}].
 *
 * @extends Factory<MailRule>
 */
class MailRuleFactory extends Factory
{
    public function definition(): array
    {
        $folder = fake()->randomElement(['Work', 'Receipts', 'Newsletters']);

        return [
            'mailbox_email' => fake()->safeEmail(),
            'name' => $folder,
            'enabled' => true,
            'match' => 'all',
            'conditions' => [['field' => 'from', 'op' => 'contains', 'value' => '@'.fake()->domainName()]],
            'actions' => [['type' => 'move', 'folder' => $folder]],
            'position' => 0,
        ];
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => ['enabled' => false]);
    }
}
