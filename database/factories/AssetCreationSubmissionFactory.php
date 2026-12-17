<?php

namespace Database\Factories;

use App\Enums\AssetCreationSubmissionState;
use App\Models\AssetCreationSubmission;
use App\Models\AssetModel;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssetCreationSubmissionFactory extends Factory
{
    protected $model = AssetCreationSubmission::class;

    public function definition(): array
    {
        return [
            'submitted_by' => User::factory(),
            'status' => AssetCreationSubmissionState::Pending->value,
            'scan_kind' => $this->faker->randomElement(['serial', 'asset_tag']),
            'scan_value' => $this->faker->unique()->bothify('???-####'),
            'asset_tag' => $this->faker->unique()->bothify('???-####'),
            'model_id' => AssetModel::factory(),
            'status_id' => Statuslabel::factory(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetCreationSubmissionState::Approved->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetCreationSubmissionState::Rejected->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => 'Duplicate of an existing asset.',
        ]);
    }
}
