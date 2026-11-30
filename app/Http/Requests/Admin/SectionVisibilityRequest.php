<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Validator;

/** Shows or hides a section for customers. The cover and the footer always show. */
class SectionVisibilityRequest extends EditorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['visible' => ['required', 'boolean']];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->section()->type->isFixed() && ! $this->boolean('visible')) {
                $validator->errors()->add('visible', 'La portada y el pie de página siempre se muestran.');
            }
        }];
    }
}
