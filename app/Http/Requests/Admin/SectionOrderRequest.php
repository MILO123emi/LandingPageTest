<?php

namespace App\Http\Requests\Admin;

/** New order of the movable sections, as a list of their ids. */
class SectionOrderRequest extends EditorRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'max:20'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_map('intval', (array) $this->input('ids')));
    }
}
