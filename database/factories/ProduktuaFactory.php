<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

// Produktu faltsuen fabrika, testetarako: Produktua::factory()->create().
class ProduktuaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'izena' => fake()->words(2, true),
            'erreferentzia' => fake()->unique()->bothify('PRD-####'),
            'prezioa' => fake()->randomFloat(2, 1, 100),
            'odoo_id' => fake()->unique()->numberBetween(1, 100000),
        ];
    }
}
