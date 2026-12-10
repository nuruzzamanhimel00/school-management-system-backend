<?php

namespace App\Services\Mail;

use App\Exceptions\DomainException;
use App\Services\Notices\RecipientResolver;
use App\Support\ActivityLogger;

/**
 * Admin writes one message to guardians (all, a class/section, or chosen students) or teachers; it is queued
 * once per address and shows up in the e-mail log.
 */
class EmailComposer
{
    public function __construct(
        private readonly RecipientResolver $recipients,
        private readonly EmailService $emails,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  audience, school_class_id, section_id, student_ids, teacher_ids, subject, body
     * @return int number of e-mails queued
     */
    public function send(array $data): int
    {
        $list = $data['audience'] === 'teachers'
            ? $this->recipients->teachers($data['teacher_ids'] ?? null)
            : $this->recipients->guardians(
                isset($data['school_class_id']) ? (int) $data['school_class_id'] : null,
                isset($data['section_id']) ? (int) $data['section_id'] : null,
                $data['student_ids'] ?? null,
            );

        if ($list === []) {
            throw new DomainException(__('messages.no_recipients'), 'no_recipients', 422);
        }

        foreach ($list as $recipient) {
            $this->emails->queue('generic', $recipient['email'], $recipient['name'], $recipient['locale'], ['subject' => $data['subject'], 'body' => $data['body']], null, $recipient['user_id']);
        }

        $this->logger->log('communication', 'email_sent', null, 'Queued '.count($list)." e-mails to {$data['audience']}", ['subject' => $data['subject']]);

        return count($list);
    }
}
