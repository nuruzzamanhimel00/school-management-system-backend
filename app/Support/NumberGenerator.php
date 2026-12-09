<?php

namespace App\Support;

use App\Models\NumberSequence;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free, concurrency-safe sequential numbers (employee IDs now; student IDs, invoices, receipts later).
 * Each (key, scope) pair — e.g. ("teacher", "2026") — has its own counter, locked while it is incremented.
 */
class NumberGenerator
{
    public function next(string $key, string $scope = ''): int
    {
        return DB::transaction(function () use ($key, $scope): int {
            $sequence = $this->locked($key, $scope);

            if ($sequence === null) {
                try {
                    NumberSequence::query()->create(['key' => $key, 'scope' => $scope, 'last_number' => 0]);
                } catch (UniqueConstraintViolationException) {
                    // Another request created it first.
                }

                $sequence = $this->locked($key, $scope) ?? throw new \RuntimeException('Could not lock number sequence.');
            }

            $sequence->last_number++;
            $sequence->save();

            return $sequence->last_number;
        });
    }

    /**
     * e.g. format('teacher', 'TCH', '2026') → "TCH-2026-0001".
     */
    public function format(string $key, string $prefix, string $scope = '', int $pad = 4): string
    {
        $number = $this->next($key, $scope);

        return $prefix.($scope !== '' ? "-$scope" : '').'-'.str_pad((string) $number, $pad, '0', STR_PAD_LEFT);
    }

    private function locked(string $key, string $scope): ?NumberSequence
    {
        return NumberSequence::query()->where('key', $key)->where('scope', $scope)->lockForUpdate()->first();
    }
}
