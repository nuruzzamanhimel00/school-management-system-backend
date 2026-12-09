<?php

namespace App\Http\Requests\Academic;

use App\Support\TimeValue;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PeriodRequest extends CatalogRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'shift_id' => ['required', 'integer', Rule::exists('shifts', 'id')],
            'name' => ['required', 'string', 'max:50'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:100', Rule::unique('periods', 'sort_order')->where('shift_id', $this->input('shift_id'))->ignore($this->routeId())],
            'is_break' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Periods of one shift must not overlap in clock time.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = TimeValue::normalize((string) $this->input('start_time'));
            $end = TimeValue::normalize((string) $this->input('end_time'));

            $overlaps = DB::table('periods')
                ->where('shift_id', $this->input('shift_id'))
                ->when($this->routeId(), fn ($query, int $id) => $query->where('id', '!=', $id))
                ->where('start_time', '<', $end)
                ->where('end_time', '>', $start)
                ->exists();

            if ($overlaps) {
                $validator->errors()->add('start_time', __('messages.period_overlap'));
            }
        }];
    }
}
