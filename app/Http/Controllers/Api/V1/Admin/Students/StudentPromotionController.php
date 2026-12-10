<?php

namespace App\Http\Controllers\Api\V1\Admin\Students;

use App\Http\Controllers\Controller;
use App\Http\Requests\Students\PromotionRequest;
use App\Models\User;
use App\Services\Students\PromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentPromotionController extends Controller
{
    public function __construct(private readonly PromotionService $promotions) {}

    /**
     * The students to review: `?academic_session_id=&school_class_id=&section_id=`.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'academic_session_id' => ['required', 'integer'],
            'school_class_id' => ['required', 'integer'],
            'section_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $this->promotions->preview(
            $request->integer('academic_session_id'),
            $request->integer('school_class_id'),
            $request->integer('section_id') ?: null,
        )]);
    }

    public function promote(PromotionRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->promotions->promote($request->validated(), $actor)]);
    }
}
