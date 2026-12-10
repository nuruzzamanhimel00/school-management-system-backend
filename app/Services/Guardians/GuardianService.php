<?php

namespace App\Services\Guardians;

use App\Enums\GuardianRelation;
use App\Enums\SystemRole;
use App\Exceptions\DomainException;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\AccountProvisioner;
use App\Support\ActivityLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Guardian profiles (spec §11) and their links to students. One guardian can have several children.
 */
class GuardianService
{
    private const SORTABLE = ['name', 'phone', 'created_at'];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly AccountProvisioner $accounts,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Guardian>
     */
    public function paginate(?string $search, string $sort, int $perPage, ?int $studentId = null): LengthAwarePaginator
    {
        $query = Guardian::query()->with(['media', 'user'])->withCount('students')
            ->when($search, fn (Builder $q, string $term) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%$term%")->orWhere('name_bn', 'like', "%$term%")->orWhere('phone', 'like', "%$term%")
                ->orWhere('email', 'like', "%$term%")->orWhere('nid', 'like', "%$term%")))
            ->when($studentId, fn (Builder $q, int $id) => $q->whereHas('students', fn (Builder $s) => $s->where('students.id', $id)));

        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $query->orderBy(in_array($column, self::SORTABLE, true) ? $column : 'name', $direction);

        return $query->orderBy('id')->paginate($perPage);
    }

    public function find(int $id): Guardian
    {
        return Guardian::query()->with(['media', 'user', 'students.media', 'students.enrollments.section.schoolClass'])->withCount('students')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data  guardian fields, optional `student_links` [{student_id, relation, is_primary, can_receive_email}] and `create_account`
     */
    public function create(array $data): Guardian
    {
        $newUser = null;

        $guardian = DB::transaction(function () use ($data, &$newUser): Guardian {
            $guardian = Guardian::query()->create($this->fields($data));
            $this->syncLinks($guardian, $data['student_links'] ?? []);

            if (! empty($data['create_account'])) {
                $newUser = $this->provision($guardian);
            }

            return $guardian;
        });

        if ($newUser !== null) {
            $this->accounts->notify($newUser, SystemRole::Guardian);
        }

        $this->logger->log('guardians', 'created', $guardian, "Created guardian {$guardian->name}");

        return $this->find($guardian->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Guardian $guardian, array $data): Guardian
    {
        DB::transaction(function () use ($guardian, $data): void {
            $guardian->fill($this->fields($data))->save();

            if ($guardian->user !== null) {
                $guardian->user->forceFill(['name' => $guardian->name])->save();
            }

            if (array_key_exists('student_links', $data)) {
                $this->syncLinks($guardian, $data['student_links'] ?? []);
            }
        });

        $this->logger->log('guardians', 'updated', $guardian, "Updated guardian {$guardian->name}", ['fields' => array_keys($data)]);

        return $this->find($guardian->id);
    }

    public function delete(Guardian $guardian): void
    {
        if ($guardian->students()->exists()) {
            throw new DomainException(__('messages.guardian_has_students'), 'in_use');
        }

        DB::transaction(function () use ($guardian): void {
            if ($guardian->user !== null) {
                $guardian->user->tokens()->delete();
                $guardian->user->delete();
            }

            $guardian->delete();
        });

        $this->logger->log('guardians', 'deleted', $guardian, "Deleted guardian {$guardian->name}");
    }

    /**
     * Give a guardian who has none a login (requires an e-mail address).
     */
    public function createAccount(Guardian $guardian): Guardian
    {
        if ($guardian->user_id !== null) {
            throw new DomainException(__('messages.guardian_account_exists'), 'guardian_account_exists', 422);
        }

        $user = DB::transaction(fn (): User => $this->provision($guardian));
        $this->accounts->notify($user, SystemRole::Guardian);

        $this->logger->log('guardians', 'account_created', $guardian, "Created login for guardian {$guardian->name}");

        return $this->find($guardian->id);
    }

    public function resetPassword(Guardian $guardian, string $password): void
    {
        $user = $guardian->user ?? throw new DomainException(__('messages.guardian_profile_missing'), 'no_account', 422);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $user->tokens()->delete();

        $this->logger->log('guardians', 'password_reset', $guardian, "Reset password of guardian {$guardian->name}");
    }

    /**
     * Link (or update the link to) a student.
     */
    public function link(Guardian $guardian, Student $student, GuardianRelation $relation, bool $primary, bool $canEmail): void
    {
        DB::transaction(function () use ($guardian, $student, $relation, $primary, $canEmail): void {
            if ($primary) {
                DB::table('guardian_student')->where('student_id', $student->id)->update(['is_primary' => false]);
            }

            $student->guardians()->syncWithoutDetaching([$guardian->id => [
                'relation' => $relation->value, 'is_primary' => $primary, 'can_receive_email' => $canEmail,
            ]]);
        });

        $this->logger->log('guardians', 'linked', $guardian, "Linked {$guardian->name} to {$student->student_uid}");
    }

    public function unlink(Guardian $guardian, Student $student): void
    {
        $guardian->students()->detach($student->id);

        $this->logger->log('guardians', 'unlinked', $guardian, "Unlinked {$guardian->name} from {$student->student_uid}");
    }

    /**
     * Find the guardian an application points at (same phone, or same e-mail) or create a new one.
     * Returns `[guardian, newUser]` where `newUser` is a freshly created login that still needs its e-mail.
     *
     * @param  array<string, mixed>  $data  name, phone, email, nid, occupation, address
     * @return array{0: Guardian, 1: User|null}
     */
    public function resolve(array $data): array
    {
        $guardian = Guardian::query()
            ->where(fn (Builder $q) => $q->where('phone', $data['phone'])
                ->when(! empty($data['email']), fn (Builder $inner) => $inner->orWhere('email', $data['email'])))
            ->first();

        $guardian ??= Guardian::query()->create($this->fields($data));

        $newUser = $guardian->user_id === null && $guardian->email !== null ? $this->provision($guardian) : null;

        return [$guardian, $newUser];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(['name', 'name_bn', 'phone', 'email', 'nid', 'occupation', 'address', 'emergency_contact']));
    }

    private function provision(Guardian $guardian): User
    {
        if ($guardian->email === null || $guardian->email === '') {
            throw new DomainException(__('validation.required', ['attribute' => 'email']), 'email_required', 422);
        }

        $user = $this->accounts->create($guardian->name, $guardian->email, $guardian->phone, SystemRole::Guardian);
        $guardian->forceFill(['user_id' => $user->id])->save();
        $guardian->setRelation('user', $user);

        return $user;
    }

    /**
     * @param  list<array<string, mixed>>  $links
     */
    private function syncLinks(Guardian $guardian, array $links): void
    {
        $sync = [];

        foreach ($links as $link) {
            $sync[(int) $link['student_id']] = [
                'relation' => $link['relation'] ?? GuardianRelation::Guardian->value,
                'is_primary' => (bool) ($link['is_primary'] ?? false),
                'can_receive_email' => (bool) ($link['can_receive_email'] ?? true),
            ];
        }

        $guardian->students()->sync($sync);
    }
}
