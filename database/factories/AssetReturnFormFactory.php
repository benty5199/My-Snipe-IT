<?php

namespace Database\Factories;

use App\Enums\AssetReturnFormState;
use App\Models\Asset;
use App\Models\AssetReturnForm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssetReturnFormFactory extends Factory
{
    protected $model = AssetReturnForm::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'department' => '信息部',
            'applicant_name' => $this->faker->name(),
            'employee_number' => $this->faker->bothify('EMP-####'),
            'phone' => $this->faker->numerify('13#########'),
            'office_location' => '总部A座',
            'asset_id' => Asset::factory(),
            'device_model' => '笔记本电脑',
            'asset_tag' => $this->faker->unique()->bothify('TAG-####'),
            'serial' => $this->faker->unique()->bothify('SN-####'),
            'status' => AssetReturnFormState::Draft->value,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetReturnFormState::Submitted->value,
        ]);
    }

    public function viewed(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetReturnFormState::Viewed->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetReturnFormState::Approved->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'returned_at' => now(),
        ]);
    }

    public function returned(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetReturnFormState::Returned->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => '资产号与系统不符，请核对。',
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetReturnFormState::Rejected->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => '该资产不属于本人领用。',
        ]);
    }
}
