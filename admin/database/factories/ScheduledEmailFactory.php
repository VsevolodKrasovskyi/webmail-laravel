<?php

namespace Database\Factories;

use App\Models\ScheduledEmail;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduledEmail>
 */
class ScheduledEmailFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mailbox_email' => fake()->safeEmail(),
            'to' => fake()->safeEmail(),
            'cc' => null,
            'bcc' => null,
            'subject' => fake()->sentence(4),
            'body' => '<p>'.e(fake()->paragraph()).'</p>',
            'in_reply_to' => null,
            'attachments' => null,
            'send_at' => now()->addDay(),
            'status' => ScheduledEmail::PENDING,
            'attempts' => 0,
            'error' => null,
            'sent_at' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (array $attributes) => [
            'send_at' => now()->subHour(),
            'status' => ScheduledEmail::SENT,
            'attempts' => 1,
            'sent_at' => now()->subHour(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'send_at' => now()->subHour(),
            'status' => ScheduledEmail::FAILED,
            'attempts' => 3,
            'error' => 'Connection refused',
        ]);
    }
}
