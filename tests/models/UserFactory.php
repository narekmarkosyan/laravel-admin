<?php

declare(strict_types=1);

namespace Tests\Models;

use Illuminate\Database\Eloquent\Factories\Factory;

class UserFactory extends Factory
{
    protected $model = User::class;

    private int $index = 0;

    public function definition(): array
    {
        $index = ++$this->index;

        return [
            'username' => $index % 5 === 0 ? "mike$index" : "user$index",
            'email' => "user$index@example.test",
            'mobile' => sprintf('130%08d', $index),
            'avatar' => "https://example.test/avatars/$index.jpg",
            'password' => bcrypt('password'),
            'data' => ['json' => ['field' => ($index * 7) % 51]],
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->profile()->save((new Profile())->forceFill([
                'first_name' => 'Alex',
                'last_name' => "Smith{$user->id}",
                'postcode' => 10000 + $user->id,
                'address' => "{$user->id} Main Street",
                'latitude' => '40.177',
                'longitude' => '44.512',
                'color' => '#125abc',
                'start_at' => '2026-01-02 09:00:00',
                'end_at' => '2026-01-03 16:00:00',
            ]));

            foreach (range(1, 5) as $index) {
                $user->tags()->save((new Tag())->forceFill(['name' => "Tag {$user->id}-$index"]));
            }
        });
    }
}
