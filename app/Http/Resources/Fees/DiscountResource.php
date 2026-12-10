<?php

namespace App\Http\Resources\Fees;

use App\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Discount
 */
class DiscountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_bn' => $this->name_bn,
            'kind' => $this->kind->value,
            'calc' => $this->calc->value,
            'value' => $this->value,
            'is_active' => $this->is_active,
        ];
    }
}
