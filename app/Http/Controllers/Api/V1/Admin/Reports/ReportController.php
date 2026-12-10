<?php

namespace App\Http\Controllers\Api\V1\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Services\Reports\FilterOptions;
use App\Services\Reports\ReportDefinition;
use App\Services\Reports\ReportFiles;
use App\Services\Reports\ReportFilter;
use App\Services\Reports\ReportRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly FilterOptions $options,
        private readonly ReportFiles $files,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(fn (ReportDefinition $definition): array => [
            'group' => $definition->group,
            'report' => $definition->report,
            'label' => $definition->label(),
            'filters' => array_map(fn (ReportFilter $filter): array => $this->options->describe($definition, $filter), $definition->filters),
        ], $this->registry->visibleTo($request->user()))]);
    }

    public function show(ReportRequest $request): Response
    {
        $definition = $request->definition();
        $report = $this->files->build($definition, $request->filters());
        $name = "{$definition->group}-{$definition->report}";

        return match ($request->validated('format')) {
            'pdf' => $this->files->pdf($report, $name),
            'xlsx' => $this->files->excel($report, $name),
            default => response()->json(['data' => $report->toArray()]),
        };
    }
}
