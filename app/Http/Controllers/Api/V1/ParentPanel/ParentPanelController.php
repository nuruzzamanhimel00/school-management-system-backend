<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Http\Request;

/**
 * Base for the parent panel: every endpoint works on the signed-in guardian and only on their own children.
 */
abstract class ParentPanelController extends Controller
{
    protected function guardian(Request $request): Guardian
    {
        $guardian = $request->user()?->guardian;

        if ($guardian === null) {
            throw new DomainException(__('messages.guardian_profile_missing'), 'guardian_profile_missing', 403);
        }

        return $guardian;
    }

    /**
     * A child of this guardian — anyone else's student is reported as not found.
     */
    protected function child(Request $request, int $studentId): Student
    {
        return $this->guardian($request)->students()->where('students.id', $studentId)->first()
            ?? throw new DomainException(__('messages.child_not_found'), 'child_not_found', 404);
    }
}
