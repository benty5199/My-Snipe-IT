<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Models\Category;
use App\Models\Consumable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

class StoreConsumableRequest extends ImageUploadRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('create', Consumable::class);
    }

    public function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // 两个金额字段都允许千分位/小数点输入（如 1,234.50），统一转成纯数值。
        foreach (['purchase_cost', 'default_purchase_cost'] as $costField) {
            if ($this->filled($costField) && ! is_float($this->input($costField)) && preg_match('/^[\d.,]+$/', (string) $this->input($costField))) {
                $this->merge([$costField => Helper::ParseCurrency($this->input($costField))]);
            }
        }

        // Scalar-guard: Category::find() on an array/object arg returns
        // a Collection (whereIn semantics) which does not expose
        // ->category_type and blows up. Non-scalar inputs land the row
        // in the standard validator with the model's category_id rule
        // (integer|exists), which cleanly rejects with 422.
        if ($this->category_id && is_scalar($this->category_id)) {
            if ($category = Category::find($this->category_id)) {
                $this->merge([
                    'category_type' => $category->category_type ?? null,
                ]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // FK type rules live at the FormRequest layer so a malformed
        // payload (array/object where an int is expected) trips a
        // clean 422 before the controller reaches DB write. The
        // model's own $rules cover the ->save() path (factories,
        // seeders) but don't intercept the HTTP boundary.
        return array_merge(
            [
                'category_type' => 'in:consumable',
                'category_id' => 'integer|nullable',
                'company_id' => 'integer|nullable',
                'manufacturer_id' => 'integer|nullable',
                'location_id' => 'integer|nullable',
                'default_supplier_id' => 'integer|nullable',
                'default_purchase_cost' => 'numeric|nullable|gte:0',
                'tax_rate' => 'numeric|nullable|gte:0|lte:100',
            ],
            parent::rules(),
        );
    }

    public function messages(): array
    {
        $messages = ['category_type.in' => trans('admin/consumables/message.invalid_category_type')];

        return $messages;
    }

    public function response(array $errors)
    {
        return $this->redirector->back()->withInput()->withErrors($errors, $this->errorBag);
    }
}
