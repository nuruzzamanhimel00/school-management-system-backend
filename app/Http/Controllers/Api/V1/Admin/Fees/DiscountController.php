<?php

namespace App\Http\Controllers\Api\V1\Admin\Fees;

use App\Http\Controllers\Api\V1\Admin\Academic\CatalogController;
use App\Http\Requests\Fees\DiscountRequest;
use App\Http\Resources\Fees\DiscountResource;
use App\Services\Fees\DiscountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscountController extends CatalogController
{
    public function __construct(private readonly DiscountService $discounts)
    {
        parent::__construct($discounts);
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->discounts->choices()]);
    }

    protected function resource(): string
    {
        return DiscountResource::class;
    }

    protected function formRequest(): string
    {
        return DiscountRequest::class;
    }
}
