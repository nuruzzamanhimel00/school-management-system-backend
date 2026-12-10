<?php

namespace App\Services\Engagement;

use App\Exceptions\DomainException;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Parent–teacher messaging (spec §11): only between a guardian and a teacher of that child.
 *
 * Teacher methods take the Teacher, parent methods the Guardian; both are the signed-in person.
 */
class MessageService
{
    private const WITH = ['sender', 'recipient', 'student', 'replies'];

    public function __construct(private readonly TeacherStudentLinks $links) {}

    /**
     * The guardians (with a login) of the students the teacher teaches.
     *
     * @return list<array<string, mixed>>
     */
    public function teacherContacts(Teacher $teacher): array
    {
        $contacts = [];

        foreach ($this->links->studentsOf($teacher) as $student) {
            foreach ($student->guardians as $guardian) {
                if ($guardian->user_id === null) {
                    continue;
                }

                $contacts[] = [
                    'user_id' => $guardian->user_id,
                    'name' => $guardian->name,
                    'name_bn' => $guardian->name_bn,
                    'student' => $this->person($student),
                    'relation' => $guardian->pivot->relation,
                ];
            }
        }

        return $contacts;
    }

    /**
     * The teachers of the guardian's children.
     *
     * @return list<array<string, mixed>>
     */
    public function guardianContacts(Guardian $guardian): array
    {
        $contacts = [];

        foreach ($guardian->students()->orderBy('students.id')->get() as $student) {
            foreach ($this->links->teachersOf($student) as $link) {
                $contacts[] = [
                    'user_id' => $link['teacher']->user_id,
                    'name' => $link['teacher']->user->name,
                    'name_bn' => $link['teacher']->name_bn,
                    'student' => $this->person($student),
                    'subjects' => array_map(fn ($s): array => ['id' => $s->id, 'name' => $s->name, 'name_bn' => $s->name_bn], $link['subjects']),
                    'is_class_teacher' => $link['is_class_teacher'],
                ];
            }
        }

        return $contacts;
    }

    /**
     * Threads the user takes part in, newest activity first. `$studentIds` limits a guardian to linked children.
     *
     * @param  list<int>|null  $studentIds
     * @return LengthAwarePaginator<int, Message>
     */
    public function threads(User $user, ?array $studentIds, int $perPage): LengthAwarePaginator
    {
        return $this->threadQuery($user, $studentIds)
            ->orderByRaw('(select coalesce(max(r.id), messages.id) from messages r where r.parent_message_id = messages.id) desc')
            ->paginate($perPage);
    }

    /**
     * Opens a thread and marks what was sent to the user as read.
     *
     * @param  list<int>|null  $studentIds
     */
    public function open(User $user, ?array $studentIds, int $id): Message
    {
        $thread = $this->thread($user, $studentIds, $id);

        Message::query()
            ->where(fn (Builder $q) => $q->whereKey($thread->id)->orWhere('parent_message_id', $thread->id))
            ->where('recipient_user_id', $user->id)->whereNull('read_at')
            ->update(['read_at' => now()]);

        return $this->thread($user, $studentIds, $id);
    }

    /**
     * @param  array<string, mixed>  $data  recipient_user_id, student_id, subject, body
     */
    public function startByTeacher(Teacher $teacher, User $user, array $data): Message
    {
        $recipientId = (int) $data['recipient_user_id'];
        $studentId = (int) $data['student_id'];
        $student = $this->links->studentsOf($teacher)->firstWhere('id', $studentId);

        if ($student === null || ! $student->guardians->contains('user_id', $recipientId)) {
            $this->refuse();
        }

        return $this->start($user, $recipientId, $studentId, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function startByGuardian(Guardian $guardian, User $user, array $data): Message
    {
        $recipientId = (int) $data['recipient_user_id'];
        $studentId = (int) $data['student_id'];
        $student = $guardian->students()->where('students.id', $studentId)->first();

        if ($student === null || ! $this->teachesAs($student, $recipientId)) {
            $this->refuse();
        }

        return $this->start($user, $recipientId, $studentId, $data);
    }

    public function replyAsTeacher(Teacher $teacher, User $user, int $id, string $body): Message
    {
        $thread = $this->thread($user, null, $id);
        $recipient = $thread->counterpart($user->id);
        $student = $this->links->studentsOf($teacher)->firstWhere('id', $thread->student_id);

        if ($student === null || ! $student->guardians->contains('user_id', $recipient->id)) {
            $this->refuse();
        }

        return $this->reply($thread, $user, $recipient->id, $body);
    }

    /**
     * @param  list<int>  $studentIds
     */
    public function replyAsGuardian(User $user, array $studentIds, int $id, string $body): Message
    {
        $thread = $this->thread($user, $studentIds, $id);
        $recipient = $thread->counterpart($user->id);

        if ($thread->student === null || ! $this->teachesAs($thread->student, $recipient->id)) {
            $this->refuse();
        }

        return $this->reply($thread, $user, $recipient->id, $body);
    }

    /**
     * @param  list<int>|null  $studentIds
     */
    private function thread(User $user, ?array $studentIds, int $id): Message
    {
        return $this->threadQuery($user, $studentIds)->findOrFail($id);
    }

    /**
     * @param  list<int>|null  $studentIds
     * @return Builder<Message>
     */
    private function threadQuery(User $user, ?array $studentIds): Builder
    {
        return Message::query()->with(self::WITH)->whereNull('parent_message_id')
            ->where(fn (Builder $q) => $q->where('sender_user_id', $user->id)->orWhere('recipient_user_id', $user->id))
            ->when($studentIds !== null, fn (Builder $q) => $q->whereIn('student_id', $studentIds ?? []));
    }

    private function teachesAs(Student $student, int $teacherUserId): bool
    {
        foreach ($this->links->teachersOf($student) as $link) {
            if ($link['teacher']->user_id === $teacherUserId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function start(User $sender, int $recipientId, int $studentId, array $data): Message
    {
        $message = Message::query()->create([
            'sender_user_id' => $sender->id,
            'recipient_user_id' => $recipientId,
            'student_id' => $studentId,
            'subject' => $data['subject'],
            'body' => $data['body'],
        ]);

        return $this->thread($sender, null, $message->id);
    }

    private function reply(Message $thread, User $sender, int $recipientId, string $body): Message
    {
        Message::query()->create([
            'sender_user_id' => $sender->id,
            'recipient_user_id' => $recipientId,
            'student_id' => $thread->student_id,
            'parent_message_id' => $thread->id,
            'body' => $body,
        ]);

        return $this->open($sender, null, $thread->id);
    }

    /**
     * @return array{id: int, name: string, name_bn: string|null}
     */
    private function person(Student $student): array
    {
        return ['id' => $student->id, 'name' => $student->name, 'name_bn' => $student->name_bn];
    }

    private function refuse(): never
    {
        throw new DomainException(__('engagement.not_a_contact'), 'not_a_contact', 403);
    }
}
