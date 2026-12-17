<?php

namespace Tests\Feature\Requests\Api;

use App\Enums\AssetRequestFormState;
use App\Enums\ConsumableRequestFormState;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetRequestForm;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

class RequestFormAssignmentTest extends TestCase
{
    public function test_asset_detail_allows_reviewer_but_rejects_another_applicant(): void
    {
        $form = AssetRequestForm::factory()->submitted()->create();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.asset-request-forms.show', $form))
            ->assertOk()
            ->assertJsonPath('payload.id', $form->id);

        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.asset-request-forms.show', $form))
            ->assertForbidden();
    }

    public function test_asset_assignment_rejects_a_different_category(): void
    {
        $requestedCategory = Category::factory()->forAssets()->create();
        $otherCategory = Category::factory()->forAssets()->create();
        $model = AssetModel::factory()->create(['category_id' => $otherCategory->id]);
        $asset = Asset::factory()->create(['model_id' => $model->id]);
        $form = AssetRequestForm::factory()->viewed()->create([
            'requested_category_id' => $requestedCategory->id,
            'requested_category_name' => $requestedCategory->name,
        ]);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.asset-request-forms.review', $form), [
                'action' => 'assign',
                'asset_id' => $asset->id,
            ])
            ->assertUnprocessable();

        $form->refresh();
        $this->assertSame(AssetRequestFormState::Viewed, $form->status);
        $this->assertNull($form->assigned_asset_id);
    }

    public function test_consumable_assignment_rejects_a_different_category(): void
    {
        $requestedCategory = Category::factory()->forConsumables()->create();
        $otherCategory = Category::factory()->forConsumables()->create();
        $consumable = Consumable::factory()->create(['category_id' => $otherCategory->id]);
        $applicant = User::factory()->create();

        $created = $this->actingAsForApi($applicant)
            ->postJson(route('api.consumable-request-forms.store'), [
                'department' => '行政部',
                'applicant_name' => '张三',
                'employee_number' => 'A001',
                'phone' => '13800138000',
                'office_location' => '办公楼一层',
                'requested_category_id' => $requestedCategory->id,
                'requested_quantity' => 1,
                'recycle_quantity' => 0,
            ])
            ->assertCreated();

        $form = ConsumableRequestForm::query()->findOrFail($created->json('payload.id'));
        $form->forceFill(['status' => ConsumableRequestFormState::Viewed])->save();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.consumable-request-forms.review', $form), [
                'action' => 'assign',
                'assigned_consumable_id' => $consumable->id,
                'assigned_quantity' => 1,
            ])
            ->assertUnprocessable();

        $form->refresh();
        $this->assertSame(ConsumableRequestFormState::Viewed, $form->status);
        $this->assertNull($form->assigned_consumable_id);
    }

    public function test_assignable_models_never_fall_back_to_another_category(): void
    {
        $requestedCategory = Category::factory()->forAssets()->create();
        $requestedModel = AssetModel::factory()->create(['category_id' => $requestedCategory->id]);
        $otherCategory = Category::factory()->forAssets()->create();
        $otherModel = AssetModel::factory()->create(['category_id' => $otherCategory->id]);
        Asset::factory()->create(['model_id' => $otherModel->id]);

        $response = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.asset-request-forms.assignable-models', [
                'category_id' => $requestedCategory->id,
            ]))
            ->assertOk()
            ->assertJsonPath('payload.has_available', false)
            ->assertJsonMissingPath('payload.fallback_any_category');

        $rows = collect($response->json('payload.rows'));
        $this->assertTrue($rows->contains(fn (array $row): bool => $row['id'] === $requestedModel->id));
        $this->assertFalse($rows->contains(fn (array $row): bool => $row['id'] === $otherModel->id));
    }

    public function test_asset_assignment_rejects_a_non_deployable_asset(): void
    {
        $category = Category::factory()->forAssets()->create();
        $model = AssetModel::factory()->create(['category_id' => $category->id]);
        $status = Statuslabel::factory()->pending()->create();
        $asset = Asset::factory()->create([
            'model_id' => $model->id,
            'status_id' => $status->id,
        ]);
        $form = AssetRequestForm::factory()->viewed()->create([
            'requested_category_id' => $category->id,
            'requested_category_name' => $category->name,
        ]);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.asset-request-forms.review', $form), [
                'action' => 'assign',
                'asset_id' => $asset->id,
            ])
            ->assertUnprocessable();

        $form->refresh();
        $this->assertSame(AssetRequestFormState::Viewed, $form->status);
        $this->assertNull($form->assigned_asset_id);
    }
}
