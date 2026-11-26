<?php

namespace App\Http\Requests\Admin;

use App\Models\Section;
use App\Models\Site;
use App\Support\Editor\SectionFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * One plain-text field of a section, saved from the in-place editor. The rules come from
 * the section type's schema (SectionFields), so every type is validated by its own spec.
 */
class SectionFieldRequest extends FormRequest
{
    private ?Section $section = null;

    public function authorize(): bool
    {
        $site = $this->route('site');

        return $site instanceof Site && ($this->user()?->can('manage', $site) ?? false);
    }

    /** Runs after site.manage, so the BelongsToSite scope keeps the lookup inside this site. */
    public function section(): Section
    {
        return $this->section ??= Section::query()->findOrFail((int) $this->route('section'));
    }

    /** @return array{label: string, max: int, multiline?: bool, required?: bool}|null */
    private function spec(): ?array
    {
        $field = $this->input('field');

        return is_string($field) ? SectionFields::spec($this->section()->type, $field) : null;
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('value');

        if (! is_string($value)) {
            return;
        }

        // Plain text only: no control characters, and single-line fields stay on one line.
        $value = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $value);
        $value = (string) preg_replace('/(?!\n)[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $value);

        if (! ($this->spec()['multiline'] ?? false)) {
            $value = (string) preg_replace('/\s*\n\s*/', ' ', $value);
        }

        $this->merge([
            'value' => trim((string) preg_replace('/\n{3,}/', "\n\n", $value)),
            'previous' => is_string($this->input('previous')) ? $this->input('previous') : '',
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $spec = $this->spec();

        return [
            'field' => ['required', 'string'],
            'value' => [($spec['required'] ?? false) ? 'required' : 'nullable', 'string', 'max:'.($spec['max'] ?? 0)],
            'previous' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'value.required' => 'Este texto no puede quedar vacío.',
            'value.max' => 'Usá :max letras como máximo.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $field = (string) $this->input('field');
            $section = $this->section();

            if ($this->spec() === null || ! SectionFields::targetExists($section->draft_content ?? $section->content, $field)) {
                $validator->errors()->add('field', 'Este texto no se puede editar.');
            }
        }];
    }

    public function field(): string
    {
        return $this->string('field')->toString();
    }

    public function value(): string
    {
        return $this->string('value')->toString();
    }

    public function previous(): string
    {
        return $this->string('previous')->toString();
    }
}
