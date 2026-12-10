<?php

namespace App\Http\Resources\Finance;

use App\Models\User;

class UserBrief
{
    /**
     * @return array{id: int, name: string}|null
     */
    public static function make(?User $user): ?array
    {
        return $user === null ? null : ['id' => $user->id, 'name' => $user->name];
    }
}
