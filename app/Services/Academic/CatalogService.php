<?php

namespace App\Services\Academic;

use App\Exceptions\DomainException;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Shared CRUD behaviour of the academic setup lists (shifts, classes, subjects, …): whitelisted search,
 * filters and sorting, audit logging, and "in use" protection on delete.
 */
abstract class CatalogService
{
    /**
     * Columns matched by `?search=`.
     *
     * @var list<string>
     */
    protected array $searchable = ['name'];

    /**
     * Columns allowed in `?sort=`.
     *
     * @var list<string>
     */
    protected array $sortable = ['id', 'name'];

    protected string $defaultSort = 'name';

    /**
     * `?filter[key]=value` → column.
     *
     * @var array<string, string>
     */
    protected array $filterable = [];

    /** @var list<string> */
    protected array $with = [];

    /** @var list<string> */
    protected array $withCount = [];

    public function __construct(protected readonly ActivityLogger $logger) {}

    /**
     * @return class-string<Model>
     */
    abstract protected function model(): string;

    /** Audit-log module, e.g. "academic". */
    protected function module(): string
    {
        return 'academic';
    }

    /** Singular noun for audit messages. */
    abstract protected function noun(): string;

    /**
     * Names of the records that still depend on this one; a non-empty list blocks deletion.
     *
     * @return list<string>
     */
    protected function usage(Model $model): array
    {
        return [];
    }

    /**
     * Names of the tables that still reference the record, e.g. `['sections' => ['shift_id', 'sections']]`
     * (table => [column, label shown to the user]).
     *
     * @param  array<string, array{0: string, 1: string}>  $references
     * @return list<string>
     */
    protected function usedBy(Model $model, array $references): array
    {
        $used = [];

        foreach ($references as $table => [$column, $label]) {
            if (DB::table($table)->where($column, $model->getKey())->exists()) {
                $used[] = $label;
            }
        }

        return $used;
    }

    /**
     * Extra attributes applied only when a record is created (e.g. `created_by`).
     *
     * @return array<string, mixed>
     */
    protected function createDefaults(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function prepare(array $data): array
    {
        return $data;
    }

    /**
     * @param  array<string, mixed>  $data  the validated payload (before {@see prepare()})
     */
    protected function afterSave(Model $model, array $data): void {}

    /**
     * @return Builder<Model>
     */
    protected function query(): Builder
    {
        return ($this->model())::query()->with($this->with)->withCount($this->withCount);
    }

    /**
     * Filters that need more than a column match (e.g. a relation).
     *
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $filters
     */
    protected function applyExtraFilters(Builder $query, array $filters): void {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Model>
     */
    public function paginate(array $filters, ?string $search, string $sort, int $perPage): LengthAwarePaginator
    {
        return $this->listQuery($filters, $search, $sort)->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Model>
     */
    public function listQuery(array $filters, ?string $search, string $sort): Builder
    {
        $query = $this->query();

        foreach ($this->filterable as $key => $column) {
            $value = $filters[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $query->where($column, in_array($value, ['true', 'false'], true) ? $value === 'true' : $value);
        }

        $this->applyExtraFilters($query, $filters);

        if ($search !== null && $search !== '' && $this->searchable !== []) {
            $query->where(function (Builder $q) use ($search): void {
                foreach ($this->searchable as $column) {
                    $q->orWhere($column, 'like', "%$search%");
                }
            });
        }

        $sort = $sort === '' ? $this->defaultSort : $sort;
        $column = ltrim($sort, '-');

        if (! in_array($column, $this->sortable, true)) {
            $sort = $this->defaultSort;
            $column = ltrim($sort, '-');
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        return $query->orderBy($column, $direction)->orderBy('id');
    }

    public function find(int $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Model
    {
        $model = DB::transaction(function () use ($data): Model {
            $model = ($this->model())::query()->create($this->prepare($data) + $this->createDefaults());
            $this->afterSave($model, $data);

            return $model;
        });

        $this->logger->log($this->module(), 'created', $model, "Created {$this->noun()} #{$model->getKey()}");

        return $this->find((int) $model->getKey());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Model $model, array $data): Model
    {
        DB::transaction(function () use ($model, $data): void {
            $model->fill($this->prepare($data))->save();
            $this->afterSave($model, $data);
        });

        $this->logger->log($this->module(), 'updated', $model, "Updated {$this->noun()} #{$model->getKey()}", ['fields' => array_keys($data)]);

        return $this->find((int) $model->getKey());
    }

    public function delete(Model $model): void
    {
        $usedBy = $this->usage($model);

        if ($usedBy !== []) {
            throw new DomainException(__('messages.in_use', ['usage' => implode(', ', $usedBy)]), 'in_use');
        }

        $id = $model->getKey();
        $model->delete();

        $this->logger->log($this->module(), 'deleted', $model, "Deleted {$this->noun()} #$id");
    }

    /**
     * Rows for dropdowns: `[{value, label, label_bn}]` (unpaginated, capped).
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{value: int, label: string, label_bn: string|null}>
     */
    public function options(array $filters): array
    {
        $rows = $this->listQuery($filters, null, $this->defaultSort)
            ->limit(500)
            ->get()
            ->map(fn (Model $model): array => ['value' => (int) $model->getKey()] + $this->optionLabel($model))
            ->all();

        return array_values($rows);
    }

    /**
     * @return array{label: string, label_bn: string|null}
     */
    protected function optionLabel(Model $model): array
    {
        return ['label' => (string) $model->getAttribute('name'), 'label_bn' => $model->getAttribute('name_bn')];
    }
}
