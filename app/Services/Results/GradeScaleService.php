<?php

namespace App\Services\Results;

use App\Exceptions\DomainException;
use App\Models\ExamResult;
use App\Models\GradeRange;
use App\Models\GradeScale;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Configurable grade scales (spec §10). Exactly one active scale is the default; a scale that produced
 * results keeps its ranges and threshold so those results stay explainable.
 */
class GradeScaleService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return LengthAwarePaginator<int, GradeScale>
     */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return GradeScale::query()->with('ranges')
            ->when($search !== null && $search !== '', fn ($q) => $q->where('name', 'like', "%$search%"))
            ->orderByDesc('is_default')->orderBy('name')->paginate($perPage);
    }

    public function find(int $id): GradeScale
    {
        return GradeScale::query()->with('ranges')->findOrFail($id);
    }

    public function inUse(GradeScale $scale): bool
    {
        return ExamResult::query()->where('grade_scale_id', $scale->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): GradeScale
    {
        $scale = DB::transaction(function () use ($data): GradeScale {
            $active = (bool) ($data['is_active'] ?? true);
            $default = (bool) ($data['is_default'] ?? false) || ! GradeScale::query()->where('is_default', true)->exists();

            if ($default && ! $active) {
                throw $this->defaultRequired();
            }

            if ($default) {
                GradeScale::query()->update(['is_default' => false]);
            }

            $scale = GradeScale::query()->create([
                'name' => $data['name'],
                'is_default' => $default,
                'optional_subject_threshold_point' => $data['optional_subject_threshold_point'],
                'is_active' => $active,
            ]);
            $scale->ranges()->createMany($data['ranges']);

            return $scale;
        });

        $this->logger->log('results', 'created', $scale, "Created grade scale #{$scale->id}");

        return $this->find($scale->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(GradeScale $scale, array $data): GradeScale
    {
        DB::transaction(function () use ($scale, $data): void {
            $scale = GradeScale::query()->with('ranges')->lockForUpdate()->findOrFail($scale->id);
            $default = (bool) ($data['is_default'] ?? $scale->is_default);
            $active = (bool) ($data['is_active'] ?? $scale->is_active);

            if (($scale->is_default && ! $default) || ($default && ! $active)) {
                throw $this->defaultRequired();
            }

            $changed = $this->rangesChanged($scale, $data['ranges'])
                || GradeCalculator::hundredths($data['optional_subject_threshold_point']) !== GradeCalculator::hundredths($scale->optional_subject_threshold_point);

            if ($changed && $this->inUse($scale)) {
                throw new DomainException(__('results.grade_scale_in_use'), 'grade_scale_in_use');
            }

            if ($default && ! $scale->is_default) {
                GradeScale::query()->where('id', '!=', $scale->id)->update(['is_default' => false]);
            }

            $scale->fill([
                'name' => $data['name'],
                'is_default' => $default,
                'optional_subject_threshold_point' => $data['optional_subject_threshold_point'],
                'is_active' => $active,
            ])->save();

            if ($changed) {
                $scale->ranges()->delete();
                $scale->ranges()->createMany($data['ranges']);
            } else {
                // Remarks are labels only and stay editable on a scale in use.
                foreach ($data['ranges'] as $range) {
                    $scale->ranges()->where('grade', $range['grade'])->update(['remark' => $range['remark'] ?? null]);
                }
            }
        });

        $this->logger->log('results', 'updated', $scale, "Updated grade scale #{$scale->id}");

        return $this->find($scale->id);
    }

    public function delete(GradeScale $scale): void
    {
        if ($this->inUse($scale)) {
            throw new DomainException(__('results.grade_scale_in_use'), 'grade_scale_in_use');
        }

        if ($scale->is_default) {
            throw new DomainException(__('results.grade_scale_delete_default'), 'grade_scale_default_required', 422);
        }

        $id = $scale->id;
        $scale->delete();

        $this->logger->log('results', 'deleted', $scale, "Deleted grade scale #$id");
    }

    private function defaultRequired(): DomainException
    {
        return new DomainException(__('results.grade_scale_default_required'), 'grade_scale_default_required', 422);
    }

    /**
     * @param  array<int, array<string, mixed>>  $ranges
     */
    private function rangesChanged(GradeScale $scale, array $ranges): bool
    {
        $normalise = fn (string $grade, mixed $min, mixed $max, mixed $point): string => implode('|', [
            $grade, GradeCalculator::hundredths($min), GradeCalculator::hundredths($max), GradeCalculator::hundredths($point),
        ]);

        $before = $scale->ranges->map(fn (GradeRange $r): string => $normalise($r->grade, $r->min_percent, $r->max_percent, $r->grade_point))->sort()->values()->all();
        $after = collect($ranges)->map(fn (array $r): string => $normalise((string) $r['grade'], $r['min_percent'], $r['max_percent'], $r['grade_point']))->sort()->values()->all();

        return $before !== $after;
    }
}
