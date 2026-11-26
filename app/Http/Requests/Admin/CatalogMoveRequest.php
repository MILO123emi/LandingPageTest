<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Moves a category or product one place up or down. */
class CatalogMoveRequest extends FormRequest
{
    /** Access is checked by the site.manage middleware and the policy in the controller. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['direction' => ['required', Rule::in(['up', 'down'])]];
    }

    public function direction(): string
    {
        return $this->string('direction')->value();
    }
}
