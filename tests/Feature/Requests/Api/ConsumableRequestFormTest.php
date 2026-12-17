<?php

namespace Tests\Feature\Requests\Api;

use App\Enums\ConsumableRequestFormState;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\ConsumableRequestForm;
use App\Models\User;
use Tests\TestCase;

class ConsumableRequestFormTest extends TestCase
{
    public function test_form_options_use_consumable_categories_and_names(): void
    {
        $consumableCategory = Category::factory()->forConsumables()->create(['name' => '办公纸品']);
        $assetCategory = Category::factory()->forAssets()->create(['name' => '笔记本电脑']);
        $consumable = Consumable::factory()->create([
            'category_id' => $consumableCategory->id,
            'name' => 'A4 复印纸',
        ]);

        $response = $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.consumable-request-forms.form-options'))
            ->assertOk();

        $categories = collect($response->json('payload.categories'));
        $this->assertTrue($categories->contains(fn (array $category): bool => $category['id'] === $consumableCategory->id));
        $this->assertFalse($categories->contains(fn (array $category): bool => $category['id'] === $assetCategory->id));

        $response->assertJsonMissingPath('payload.models');
        $this->assertTrue(collect($response->json('payload.consumables'))->contains(
            fn (array $item): bool => $item['id'] === $consumable->id
                && $item['name'] === 'A4 复印纸'
                && $item['category_id'] === $consumableCategory->id
        ));
    }

    public function test_store_does_not_accept_an_applicant_model(): void
    {
        $category = Category::factory()->forConsumables()->create();
        $applicant = User::factory()->create();

        $response = $this->actingAsForApi($applicant)
            ->postJson(route('api.consumable-request-forms.store'), [
                'department' => '行政部',
                'applicant_name' => '张三',
                'employee_number' => 'A001',
                'phone' => '13800138000',
                'office_location' => '办公楼一层',
                'requested_category_id' => $category->id,
                'requested_category_name' => $category->name,
                'requested_model_id' => 123,
                'requested_model_name' => '不应保存的型号',
                'requested_quantity' => 2,
                'recycle_quantity' => 1,
            ])
            ->assertCreated()
            ->assertJsonMissingPath('payload.requested_model');

        $form = ConsumableRequestForm::query()->findOrFail($response->json('payload.id'));
        $this->assertSame(2, $form->requested_quantity);
        $this->assertSame(1, $form->recycle_quantity);
        $this->assertArrayNotHasKey('requested_model_id', $form->getAttributes());
        $this->assertArrayNotHasKey('requested_model_name', $form->getAttributes());
    }

    public function test_store_rejects_an_asset_category(): void
    {
        $assetCategory = Category::factory()->forAssets()->create();

        $this->actingAsForApi(User::factory()->create())
            ->postJson(route('api.consumable-request-forms.store'), [
                'department' => '行政部',
                'applicant_name' => '张三',
                'employee_number' => 'A001',
                'phone' => '13800138000',
                'office_location' => '办公楼一层',
                'requested_category_id' => $assetCategory->id,
                'requested_quantity' => 1,
                'recycle_quantity' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('requested_category_id');
    }

    public function test_assignment_stores_the_selected_consumable(): void
    {
        $category = Category::factory()->forConsumables()->create();
        $consumable = Consumable::factory()->create([
            'category_id' => $category->id,
            'name' => '黑色签字笔',
        ]);
        $applicant = User::factory()->create();
        $reviewer = User::factory()->superuser()->create();

        $created = $this->actingAsForApi($applicant)
            ->postJson(route('api.consumable-request-forms.store'), [
                'department' => '行政部',
                'applicant_name' => '张三',
                'employee_number' => 'A001',
                'phone' => '13800138000',
                'office_location' => '办公楼一层',
                'requested_category_id' => $category->id,
                'requested_quantity' => 2,
                'recycle_quantity' => 0,
            ])
            ->assertCreated();

        $form = ConsumableRequestForm::query()->findOrFail($created->json('payload.id'));
        $form->forceFill(['status' => ConsumableRequestFormState::Viewed])->save();

        $this->actingAsForApi($reviewer)
            ->postJson(route('api.consumable-request-forms.review', $form), [
                'action' => 'assign',
                'assigned_consumable_id' => $consumable->id,
                'assigned_quantity' => 2,
                'extra_note' => '按需分配',
            ])
            ->assertOk()
            ->assertJsonPath('payload.assigned.consumable_id', $consumable->id)
            ->assertJsonPath('payload.assigned.consumable_name', '黑色签字笔')
            ->assertJsonPath('payload.assigned.quantity', 2)
            ->assertJsonMissingPath('payload.requested_model');

        $form->refresh();
        $this->assertSame($consumable->id, $form->assigned_consumable_id);
        $this->assertSame('黑色签字笔', $form->assigned_consumable_name);
        $this->assertSame(ConsumableRequestFormState::Assigned, $form->status);
    }
}
