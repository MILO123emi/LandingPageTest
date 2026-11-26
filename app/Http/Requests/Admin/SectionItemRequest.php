<?php

namespace App\Http\Requests\Admin;

use App\Models\Media;
use App\Support\Editor\SectionLists;
use Closure;
use Illuminate\Validation\Rule;

/** Adds an item to a section list or removes one (`index` and the `count` the editor saw). */
class SectionItemRequest extends EditorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $lists = array_keys(SectionLists::for($this->section()->type));
        $spec = SectionLists::spec($this->section()->type, (string) $this->input('list'));
        $adding = $this->isMethod('post');

        return [
            'list' => ['required', 'string', Rule::in($lists)],
            'media_id' => [Rule::requiredIf($adding && ($spec['media'] ?? false)), 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && ! Media::query()->whereKey((int) $value)->exists()) {
                    $fail('Esa foto ya no está en la biblioteca.');
                }
            }],
            'index' => [Rule::requiredIf(! $adding), 'integer', 'min:0', 'max:20'],
            'count' => [Rule::requiredIf(! $adding), 'integer', 'min:0', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'list.in' => 'Esta lista no se puede cambiar.',
            'media_id.required' => 'Elegí una foto.',
        ];
    }

    public function list(): string
    {
        return $this->string('list')->toString();
    }
}
