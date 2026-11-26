<?php

namespace App\Http\Requests\Admin;

use App\Models\Media;
use App\Models\Section;
use App\Models\Site;
use App\Support\Editor\SectionFields;
use App\Support\Editor\SectionLists;
use App\Support\Icons;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One field of a section (text, photo or icon), saved from the in-place editor. The rules come from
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

    /** @return array{label: string, max: int, multiline?: bool, required?: bool, kind?: 'text'|'media'|'icon'|'choice'}|null */
    private function spec(): ?array
    {
        $field = $this->input('field');

        return is_string($field) ? SectionFields::spec($this->section()->type, $field) : null;
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('value');

        if (! is_string($value) || $this->kind() !== 'text') {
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
        $value = match ($this->kind()) {
            // Only photos of this site: the BelongsToSite scope limits the lookup.
            'media' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Media::query()->whereKey((int) $value)->exists()) {
                    $fail('Esa foto ya no está en la biblioteca.');
                }
            }],
            'icon' => ['required', 'string', Rule::in(array_keys(Icons::SET))],
            'choice' => ['required', 'string', Rule::in(array_keys(SectionLists::variants($this->section()->type)['options'] ?? []))],
            default => [($spec['required'] ?? false) ? 'required' : 'nullable', 'string', 'max:'.($spec['max'] ?? 0)],
        };

        return [
            'field' => ['required', 'string'],
            'value' => $value,
            'previous' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'value.required' => 'Este texto no puede quedar vacío.',
            'value.max' => 'Usá :max letras como máximo.',
            'value.integer' => 'Elegí una foto de la biblioteca.',
            'value.in' => 'Elegí una de las opciones de la lista.',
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

    /** The value as stored in the content JSON: photos keep a numeric id. */
    public function storedValue(): string|int
    {
        return $this->kind() === 'media' ? $this->integer('value') : $this->value();
    }

    private function kind(): string
    {
        $spec = $this->spec();

        return $spec === null ? 'text' : SectionFields::kind($spec);
    }

    public function previous(): string
    {
        return $this->string('previous')->toString();
    }
}
