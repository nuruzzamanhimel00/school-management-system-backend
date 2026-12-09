<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Controllers\Controller;
use App\Services\Academic\CatalogService;
use App\Support\Pagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

/**
 * The common five-verb controller for the academic setup lists. Concrete controllers only name their
 * service, FormRequest and API Resource; routes come from the `catalog()` helper in routes/api.php.
 */
abstract class CatalogController extends Controller
{
    public function __construct(protected readonly CatalogService $service) {}

    /** @return class-string<JsonResource> */
    abstract protected function resource(): string;

    /** @return class-string<FormRequest> */
    abstract protected function formRequest(): string;

    public function index(Request $request): AnonymousResourceCollection
    {
        $paginator = $this->service->paginate(
            $this->filters($request),
            $request->string('search')->toString() ?: null,
            $request->string('sort')->toString(),
            Pagination::perPage($request),
        );

        return ($this->resource())::collection($paginator);
    }

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service->options($this->filters($request))]);
    }

    public function store(): JsonResponse
    {
        $data = $this->validated();
        $model = $this->service->create($data);

        return (new ($this->resource())($model))->response()->setStatusCode(201);
    }

    public function show(int $id): JsonResource
    {
        return new ($this->resource())($this->service->find($id));
    }

    public function update(int $id): JsonResource
    {
        $model = $this->service->find($id);

        return new ($this->resource())($this->service->update($model, $this->validated()));
    }

    public function destroy(int $id): Response
    {
        $this->service->delete($this->service->find($id));

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(): array
    {
        $request = app($this->formRequest());

        return $request->validated();
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        $filters = $request->input('filter', []);

        return is_array($filters) ? $filters : [];
    }
}
