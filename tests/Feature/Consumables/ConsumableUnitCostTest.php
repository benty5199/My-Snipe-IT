<?php

namespace Tests\Feature\Consumables;

use App\Models\Category;
use App\Models\Consumable;
use App\Models\User;
use Tests\TestCase;

/**
 * 耗材档案的「默认采购单价（不含税）」与「税率」录入。
 *
 * 两者是耗材报表成本统计的数据源：
 *   - 编辑页保存 default_purchase_cost / tax_rate；
 *   - 创建页填写的「单价」(purchase_cost) 会同步写入 default_purchase_cost；
 *   - 税率范围 0~100。
 */
class ConsumableUnitCostTest extends TestCase
{
    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function category(): Category
    {
        return Category::factory()->create(['category_type' => 'consumable']);
    }

    public function test_edit_page_shows_unit_cost_and_tax_rate_fields(): void
    {
        $consumable = Consumable::factory()->create(['category_id' => $this->category()->id]);

        $this->actingAs($this->admin())
            ->get(route('consumables.edit', ['consumable' => $consumable->id]))
            ->assertOk()
            ->assertSee('name="default_purchase_cost"', false)
            ->assertSee('name="tax_rate"', false);
    }

    public function test_update_saves_default_purchase_cost_and_tax_rate(): void
    {
        $consumable = Consumable::factory()->create(['category_id' => $this->category()->id]);

        $this->actingAs($this->admin())
            ->put(route('consumables.update', ['consumable' => $consumable->id]), [
                'name' => $consumable->name,
                'category_id' => $consumable->category_id,
                'default_purchase_cost' => '12.50',
                'tax_rate' => '13',
            ])
            ->assertRedirect();

        $fresh = $consumable->fresh();

        $this->assertSame(12.5, (float) $fresh->default_purchase_cost);
        $this->assertSame(13.0, (float) $fresh->tax_rate);
    }

    public function test_update_rejects_tax_rate_over_100(): void
    {
        $consumable = Consumable::factory()->create(['category_id' => $this->category()->id]);

        $this->actingAs($this->admin())
            ->put(route('consumables.update', ['consumable' => $consumable->id]), [
                'name' => $consumable->name,
                'category_id' => $consumable->category_id,
                'tax_rate' => '120',
            ])
            ->assertSessionHasErrors('tax_rate');
    }

    public function test_store_syncs_purchase_cost_into_default_purchase_cost(): void
    {
        $category = $this->category();

        $this->actingAs($this->admin())
            ->post(route('consumables.store'), [
                'name' => '单价同步测试耗材',
                'category_id' => $category->id,
                'qty' => 1,
                'purchase_cost' => '9.90',
                'tax_rate' => '6',
            ])
            ->assertRedirect();

        $consumable = Consumable::where('name', '单价同步测试耗材')->firstOrFail();

        $this->assertSame(9.9, (float) $consumable->default_purchase_cost, '创建时的单价同步为档案单价');
        $this->assertSame(6.0, (float) $consumable->tax_rate);
    }

    public function test_default_purchase_cost_can_be_cleared(): void
    {
        $consumable = Consumable::factory()->create([
            'category_id' => $this->category()->id,
            'default_purchase_cost' => 20,
            'tax_rate' => 13,
        ]);

        $this->actingAs($this->admin())
            ->put(route('consumables.update', ['consumable' => $consumable->id]), [
                'name' => $consumable->name,
                'category_id' => $consumable->category_id,
                'default_purchase_cost' => '',
                'tax_rate' => '',
            ])
            ->assertRedirect();

        $fresh = $consumable->fresh();

        $this->assertNull($fresh->default_purchase_cost);
        $this->assertNull($fresh->tax_rate);
    }
}
