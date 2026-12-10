<?php

namespace App\Http\Controllers\Api\V1\ParentPanel;

use App\Http\Resources\Academic\CalendarEventResource;
use App\Http\Resources\Engagement\MeetingResource;
use App\Services\Engagement\MeetingService;
use App\Services\Engagement\TeacherStudentLinks;
use App\Services\StudentPanel\SectionRoutineService;
use App\Services\StudentPanel\StudentPanelService;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/**
 * A child's routine and teachers, school events and parent–teacher meetings.
 */
class FamilyController extends ParentPanelController
{
    public function __construct(
        private readonly SectionRoutineService $routines,
        private readonly TeacherStudentLinks $links,
        private readonly StudentPanelService $panel,
        private readonly MeetingService $meetings,
    ) {}

    public function routine(Request $request, int $id): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $child = $this->child($request, $id);
        $date = $request->filled('date') ? Carbon::parse($request->string('date')->toString()) : now();

        return response()->json(['data' => $this->routines->week($child->currentEnrollment()?->section_id, $date)]);
    }

    public function teachers(Request $request, int $id): JsonResponse
    {
        $teachers = array_map(fn (array $link): array => [
            'teacher' => ['id' => $link['teacher']->id, 'name' => $link['teacher']->user->name, 'name_bn' => $link['teacher']->name_bn],
            'user_id' => $link['teacher']->user_id,
            'subjects' => array_map(fn ($s): array => ['id' => $s->id, 'name' => $s->name, 'name_bn' => $s->name_bn], $link['subjects']),
            'is_class_teacher' => $link['is_class_teacher'],
        ], $this->links->teachersOf($this->child($request, $id)));

        return response()->json(['data' => $teachers]);
    }

    public function events(Request $request): AnonymousResourceCollection
    {
        $this->guardian($request);

        return CalendarEventResource::collection($this->panel->events());
    }

    public function meetings(Request $request): AnonymousResourceCollection
    {
        $ids = array_values($this->guardian($request)->students()->pluck('students.id')->map(fn (mixed $id): int => (int) $id)->all());

        return MeetingResource::collection($this->meetings->forGuardian($ids, Pagination::perPage($request)));
    }
}
