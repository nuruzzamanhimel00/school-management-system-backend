<?php

namespace App\Services\Certificates;

use App\Exceptions\DomainException;
use App\Models\CertificateTemplate;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class CertificateTemplateService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, CertificateTemplate>
     */
    public function paginate(array $filters, ?string $search, int $perPage): LengthAwarePaginator
    {
        $query = CertificateTemplate::query()->withCount('certificates');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if ($search !== null && $search !== '') {
            $query->where(fn (Builder $q) => $q->where('name', 'like', "%$search%")->orWhere('title', 'like', "%$search%"));
        }

        return $query->orderBy('type')->orderBy('name')->orderBy('id')->paginate($perPage);
    }

    public function find(int $id): CertificateTemplate
    {
        return CertificateTemplate::query()->withCount('certificates')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CertificateTemplate
    {
        $template = CertificateTemplate::query()->create($data);
        $this->logger->log('certificates', 'created', $template, "Created certificate template #{$template->id}");

        return $this->find($template->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CertificateTemplate $template, array $data): CertificateTemplate
    {
        if (isset($data['type']) && $data['type'] !== $template->type->value && $template->certificates()->exists()) {
            throw new DomainException(__('certificates.in_use'), 'in_use');
        }

        $template->fill($data)->save();
        $this->logger->log('certificates', 'updated', $template, "Updated certificate template #{$template->id}");

        return $this->find($template->id);
    }

    public function delete(CertificateTemplate $template): void
    {
        if ($template->certificates()->exists()) {
            throw new DomainException(__('certificates.in_use'), 'in_use');
        }

        $id = $template->id;
        $template->delete();
        $this->logger->log('certificates', 'deleted', $template, "Deleted certificate template #$id");
    }
}
