<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

// Bezero faltsuen fabrika, testetarako: Bezeroa::factory()->create().
class BezeroaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'izena' => fake()->name(),
            'emaila' => fake()->unique()->safeEmail(),
            'telefonoa' => fake()->phoneNumber(),
            'odoo_id' => fake()->unique()->numberBetween(1, 100000),
        ];
    }
}
