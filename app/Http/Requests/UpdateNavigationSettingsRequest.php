<?php

namespace App\Http\Requests;

use App\Services\NavigationVisibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateNavigationSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     * Only a superuser may change the site-wide navigation allowlist
     * (QUICK_SPEC acceptance: "导航设置只有 Superuser 可保存").
     */
    public function authorize(): bool
    {
        return Gate::allows('superuser');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * `hidden` carries the stable menu keys the admin unchecked. When the
     * field is absent (no box checked) or an empty array, the controller
     * treats it as "show everything", which doubles as the restore
     * action; unknown keys are rejected so the stored JSON can never be
     * poisoned with arbitrary keys.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'hidden' => 'array',
            'hidden.*' => [
                'string',
                Rule::in(app(NavigationVisibility::class)->allowedKeys()),
            ],
        ];
    }
}
