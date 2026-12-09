<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

/**
 * A routine entry clashes with another one (same section, teacher or room) or breaks a scheduling rule.
 */
class RoutineConflictException extends DomainException
{
    /**
     * @param  list<array{code: string, message: string, routine_id: int|null}>  $conflicts
     */
    public function __construct(public readonly array $conflicts)
    {
        parent::__construct($conflicts[0]['message'] ?? 'Routine conflict.', 'routine_conflict', 409);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'conflicts' => $this->conflicts,
        ], $this->status);
    }
}
