<?php

namespace App\Http\Controllers\Api\V1\Admin\Academic;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\Holiday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Merged academic calendar: holidays and calendar events overlapping a date window.
 */
class CalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $holidays = Holiday::query()
            ->whereDate('start_date', '<=', $validated['to'])->whereDate('end_date', '>=', $validated['from'])
            ->get()
            ->map(fn (Holiday $holiday): array => [
                'source' => 'holiday', 'id' => $holiday->id, 'title' => $holiday->title, 'title_bn' => $holiday->title_bn,
                'type' => $holiday->type->value, 'start_date' => $holiday->start_date->toDateString(), 'end_date' => $holiday->end_date->toDateString(),
            ]);

        $events = CalendarEvent::query()
            ->whereDate('start_date', '<=', $validated['to'])
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $validated['from'])->orWhere(fn ($q2) => $q2->whereNull('end_date')->whereDate('start_date', '>=', $validated['from'])))
            ->get()
            ->map(fn (CalendarEvent $event): array => [
                'source' => 'event', 'id' => $event->id, 'title' => $event->title, 'title_bn' => $event->title_bn,
                'type' => $event->type->value, 'start_date' => $event->start_date->toDateString(), 'end_date' => ($event->end_date ?? $event->start_date)->toDateString(),
            ]);

        return response()->json(['data' => $holidays->concat($events)->sortBy('start_date')->values()]);
    }
}
