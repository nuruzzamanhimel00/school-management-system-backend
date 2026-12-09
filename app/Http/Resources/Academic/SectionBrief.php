<?php

namespace App\Http\Resources\Academic;

use App\Models\Section;

/**
 * Compact section description reused by assignments, routines and teacher views.
 */
class SectionBrief
{
    /**
     * @return array{id: int, name: string, class: array{id: int, name: string, name_bn: string|null}|null, shift: array{id: int, name: string, name_bn: string|null}|null, label: string, label_bn: string}
     */
    public static function make(Section $section): array
    {
        $class = $section->relationLoaded('schoolClass') ? $section->schoolClass : null;
        $shift = $section->relationLoaded('shift') ? $section->shift : null;

        return [
            'id' => $section->id,
            'name' => $section->name,
            'class' => $class ? ['id' => $class->id, 'name' => $class->name, 'name_bn' => $class->name_bn] : null,
            'shift' => $shift ? ['id' => $shift->id, 'name' => $shift->name, 'name_bn' => $shift->name_bn] : null,
            'label' => ($class->name ?? '').' – '.$section->name.($shift ? " ({$shift->name})" : ''),
            'label_bn' => ($class->name_bn ?? $class->name ?? '').' – '.$section->name.($shift ? ' ('.($shift->name_bn ?? $shift->name).')' : ''),
        ];
    }
}
