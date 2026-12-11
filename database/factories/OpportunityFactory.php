<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Opportunity>
 */
class OpportunityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'title' => 'Software Engineering Internship',
            'type' => 'internship',
            'field' => 'Software Engineering',
            'description' => 'Support the development of an internal project.',
            'requirements' => 'Introductory programming coursework.',
            'responsibilities' => 'Write tests and document changes.',
            'deadline' => today()->addMonth()->toDateString(),
            'posted_at' => now(),
        ];
    }
}
