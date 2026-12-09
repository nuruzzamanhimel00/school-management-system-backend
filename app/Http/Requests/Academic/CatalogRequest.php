<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the academic setup forms. Create and update (PUT/PATCH) both take the full payload; the
 * record being edited comes from the `{id}` route parameter so unique rules can ignore it.
 */
abstract class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function routeId(): ?int
    {
        $id = $this->route('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
