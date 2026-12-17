<?php

namespace Database\Factories;

use App\Enums\AssetRequestFormState;
use App\Models\AssetRequestForm;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssetRequestFormFactory extends Factory
{
    protected $model = AssetRequestForm::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'department' => '信息部',
            'applicant_name' => $this->faker->name(),
            'employee_number' => $this->faker->bothify('EMP-####'),
            'phone' => $this->faker->numerify('13#########'),
            'office_location' => '总部A座',
            'requested_category_id' => Category::factory(),
            'requested_category_name' => '笔记本电脑',
            'status' => AssetRequestFormState::Draft->value,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetRequestFormState::Submitted->value,
        ]);
    }

    public function viewed(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetRequestFormState::Viewed->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function signed(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetRequestFormState::Signed->value,
            'signature_data' => base64_encode('fakesignature'),
            'signed_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetRequestFormState::Approved->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'signature_data' => base64_encode('fakesignature'),
            'signed_at' => now(),
        ]);
    }

    public function returned(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetRequestFormState::Returned->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => '手机号有误，请修正后重新提交。',
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => [
            'status' => AssetRequestFormState::Rejected->value,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'review_note' => '不符合领取条件。',
        ]);
    }
}
