<?php

namespace Database\Factories;

use App\Models\Bezeroa;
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
            'egoera' => Bezeroa::BAIEZTATUA, // odoo_id badu, Odoo-k baieztatu du
        ];
    }
}
