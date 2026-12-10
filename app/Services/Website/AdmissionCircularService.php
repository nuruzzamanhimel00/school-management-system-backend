<?php

namespace App\Services\Website;

use App\Models\AdmissionCircular;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AdmissionCircularService
{
    private const FIELDS = ['academic_session_id', 'title', 'title_bn', 'description', 'description_bn', 'start_date', 'end_date', 'is_active'];

    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, AdmissionCircular>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        return AdmissionCircular::query()->with(['academicSession', 'classes'])
            ->when($filters['academic_session_id'] ?? null, fn (Builder $q, mixed $id) => $q->where('academic_session_id', $id))
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('title', 'like', "%$term%")->orWhere('title_bn', 'like', "%$term%")))
            ->orderByDesc('start_date')->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * What the website lists.
     *
     * @return Collection<int, AdmissionCircular>
     */
    public function current(): Collection
    {
        return AdmissionCircular::query()->current()->with(['academicSession', 'classes'])->orderBy('start_date')->orderBy('id')->get();
    }

    public function find(int $id): AdmissionCircular
    {
        return AdmissionCircular::query()->with(['academicSession', 'classes'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AdmissionCircular
    {
        $circular = DB::transaction(function () use ($data): AdmissionCircular {
            $circular = AdmissionCircular::query()->create($this->fields($data));
            $this->syncClasses($circular, $data['classes']);

            return $circular;
        });

        $this->logger->log('website', 'circular_created', $circular, "Created admission circular #{$circular->id}");

        return $this->find($circular->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AdmissionCircular $circular, array $data): AdmissionCircular
    {
        DB::transaction(function () use ($circular, $data): void {
            $circular->fill($this->fields($data))->save();
            $this->syncClasses($circular, $data['classes']);
        });

        $this->logger->log('website', 'circular_updated', $circular, "Updated admission circular #{$circular->id}");

        return $this->find($circular->id);
    }

    public function delete(AdmissionCircular $circular): void
    {
        $circular->delete();

        $this->logger->log('website', 'circular_deleted', $circular, "Deleted admission circular #{$circular->id}");
    }

    /**
     * @param  list<array{school_class_id: int|string, seats?: int|string|null}>  $classes
     */
    private function syncClasses(AdmissionCircular $circular, array $classes): void
    {
        $sync = [];

        foreach ($classes as $row) {
            $sync[(int) $row['school_class_id']] = ['seats' => isset($row['seats']) && $row['seats'] !== '' ? (int) $row['seats'] : null];
        }

        $circular->classes()->sync($sync);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(self::FIELDS));
    }
}
