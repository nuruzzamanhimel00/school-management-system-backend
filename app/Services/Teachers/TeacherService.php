<?php

namespace App\Services\Teachers;

use App\Enums\EmploymentStatus;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\Teacher;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\NumberGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Teacher profiles (spec §3): the teacher + login account are created together in one transaction.
 */
class TeacherService
{
    private const SORTABLE = ['employee_id', 'joining_date', 'created_at', 'designation'];

    /** Teacher columns that come straight from the validated payload. */
    private const PROFILE_FIELDS = [
        'name_bn', 'father_name', 'mother_name', 'date_of_birth', 'gender', 'blood_group', 'religion', 'phone', 'nid',
        'present_address', 'permanent_address', 'joining_date', 'designation', 'department_id', 'teacher_type', 'employment_status',
    ];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly NumberGenerator $numbers,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Teacher>
     */
    public function paginate(array $filters, ?string $search, string $sort, int $perPage): LengthAwarePaginator
    {
        $query = Teacher::query()->with(['user', 'department'])
            ->when($search, function (Builder $q, string $term): void {
                $q->where(fn (Builder $inner) => $inner
                    ->where('employee_id', 'like', "%$term%")
                    ->orWhere('phone', 'like', "%$term%")
                    ->orWhere('name_bn', 'like', "%$term%")
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%$term%")->orWhere('email', 'like', "%$term%")));
            });

        foreach (['department_id', 'employment_status', 'teacher_type', 'gender'] as $column) {
            if (! empty($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        if ($column === 'name') {
            $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'teachers.user_id'), $direction);
        } elseif (in_array($column, self::SORTABLE, true)) {
            $query->orderBy($column, $direction);
        } else {
            $query->orderBy('employee_id');
        }

        return $query->orderBy('id')->paginate($perPage);
    }

    public function find(int $id): Teacher
    {
        return Teacher::query()->with(['user', 'department', 'qualifications', 'experiences', 'documents'])->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Teacher
    {
        $teacher = DB::transaction(function () use ($data): Teacher {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'status' => UserStatus::Active,
                'locale' => 'en',
                'must_change_password' => true,
            ]);
            $user->assignRole(SystemRole::Teacher->value);

            $teacher = Teacher::query()->create($this->profile($data) + [
                'user_id' => $user->id,
                'employee_id' => ! empty($data['employee_id']) ? $data['employee_id'] : $this->nextEmployeeId(),
            ]);

            $this->syncDetails($teacher, $data);

            return $teacher;
        });

        $this->logger->log('teachers', 'created', $teacher, "Created teacher {$teacher->employee_id}");

        return $this->find($teacher->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Teacher $teacher, array $data): Teacher
    {
        DB::transaction(function () use ($teacher, $data): void {
            $teacher->fill($this->profile($data));

            if (! empty($data['employee_id'])) {
                $teacher->employee_id = $data['employee_id'];
            }

            $teacher->save();

            $user = $teacher->user;
            $user->fill(array_filter([
                'name' => $data['name'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
            ], fn ($value) => $value !== null));

            if (! empty($data['password'])) {
                $user->password = $data['password'];
                $user->must_change_password = true;
            }

            $user->save();

            if (! empty($data['password'])) {
                $user->tokens()->delete();
            }

            $this->applyEmploymentStatus($teacher);
            $this->syncDetails($teacher, $data);
        });

        $this->logger->log('teachers', 'updated', $teacher, "Updated teacher {$teacher->employee_id}", ['fields' => array_keys($data)]);

        return $this->find($teacher->id);
    }

    public function delete(Teacher $teacher): void
    {
        $used = [];

        $references = [
            'class_teacher_assignments' => 'class teacher assignments', 'teacher_subject_assignments' => 'subject assignments',
            'class_routines' => 'routines', 'salary_structures' => 'salary structures', 'salary_adjustments' => 'salary adjustments',
            'salary_sheets' => 'salary sheets', 'live_classes' => 'live classes',
        ];

        foreach ($references as $table => $label) {
            if (DB::table($table)->where('teacher_id', $teacher->id)->exists()) {
                $used[] = $label;
            }
        }

        if ($used !== []) {
            throw new DomainException(__('messages.in_use', ['usage' => implode(', ', $used)]), 'in_use');
        }

        DB::transaction(function () use ($teacher): void {
            $teacher->user->tokens()->delete();
            $teacher->user->delete();
            $teacher->delete();
        });

        $this->logger->log('teachers', 'deleted', $teacher, "Deleted teacher {$teacher->employee_id}");
    }

    public function resetPassword(Teacher $teacher, string $password): void
    {
        $user = $teacher->user;
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $user->tokens()->delete();

        $this->logger->log('teachers', 'password_reset', $teacher, "Reset password of {$teacher->employee_id}");
    }

    /**
     * What a teacher may change on their own profile (not employment details, not the employee ID).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateOwnProfile(Teacher $teacher, array $data, ?UploadedFile $photo): Teacher
    {
        DB::transaction(function () use ($teacher, $data): void {
            $teacher->fill(array_intersect_key($data, array_flip([
                'name_bn', 'father_name', 'mother_name', 'blood_group', 'religion', 'phone', 'present_address', 'permanent_address',
            ])))->save();

            if (isset($data['phone'])) {
                $teacher->user->forceFill(['phone' => $data['phone']])->save();
            }
        });

        $this->logger->log('teachers', 'self_updated', $teacher, "Teacher {$teacher->employee_id} updated own profile", ['fields' => array_keys($data)]);

        return $photo !== null ? $this->storePhoto($teacher, $photo) : $this->find($teacher->id);
    }

    public function storePhoto(Teacher $teacher, UploadedFile $photo): Teacher
    {
        $path = $photo->store('teachers', 'public');

        if ($path === false) {
            throw new DomainException(__('messages.upload_failed'), 'upload_failed', 500);
        }

        $old = $teacher->photo_path;
        $teacher->forceFill(['photo_path' => $path])->save();

        if ($old !== null) {
            Storage::disk('public')->delete($old);
        }

        $this->logger->log('teachers', 'photo_updated', $teacher, "Updated photo of {$teacher->employee_id}");

        return $this->find($teacher->id);
    }

    /**
     * Resignation / termination switches the login off; any other status keeps it on.
     */
    private function applyEmploymentStatus(Teacher $teacher): void
    {
        $user = $teacher->user;
        $leaving = in_array($teacher->employment_status, [EmploymentStatus::Resigned, EmploymentStatus::Terminated], true);

        if ($leaving && $user->status === UserStatus::Active) {
            $user->forceFill(['status' => UserStatus::Inactive])->save();
            $user->tokens()->delete();
        } elseif (! $leaving && $user->status === UserStatus::Inactive && $teacher->wasChanged('employment_status')) {
            $user->forceFill(['status' => UserStatus::Active])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function profile(array $data): array
    {
        return array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
    }

    /**
     * Qualifications and experiences are replaced as a whole when they are present in the payload.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncDetails(Teacher $teacher, array $data): void
    {
        if (array_key_exists('qualifications', $data)) {
            $teacher->qualifications()->delete();
            $teacher->qualifications()->createMany($data['qualifications'] ?? []);
        }

        if (array_key_exists('experiences', $data)) {
            $teacher->experiences()->delete();
            $teacher->experiences()->createMany($data['experiences'] ?? []);
        }
    }

    /**
     * Next generated employee ID. IDs typed in by hand (or seeded) can already occupy a number the
     * counter has not reached yet, so numbers that exist — including soft-deleted teachers — are skipped.
     */
    private function nextEmployeeId(): string
    {
        do {
            $candidate = $this->numbers->format('teacher', 'TCH', (string) now()->year);
        } while (Teacher::query()->withTrashed()->where('employee_id', $candidate)->exists());

        return $candidate;
    }
}
