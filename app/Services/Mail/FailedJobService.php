<?php

namespace App\Services\Mail;

use App\Exceptions\DomainException;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Read and manage the framework's `failed_jobs` table (spec §14 "Failed Email Job Management").
 */
class FailedJobService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function list(int $limit = 100): array
    {
        $rows = DB::table('failed_jobs')->orderByDesc('id')->limit($limit)->get();

        return [
            'data' => array_values($rows->map(function (object $row): array {
                $payload = json_decode((string) $row->payload, true);

                return [
                    'id' => (int) $row->id,
                    'uuid' => (string) $row->uuid,
                    'queue' => (string) $row->queue,
                    'job' => is_array($payload) ? (string) ($payload['displayName'] ?? '') : '',
                    'error' => mb_substr(strtok((string) $row->exception, "\n") ?: '', 0, 400),
                    'failed_at' => (string) $row->failed_at,
                ];
            })->all()),
            'total' => DB::table('failed_jobs')->count(),
        ];
    }

    public function retry(string $uuid): void
    {
        $this->assertExists($uuid);
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        $this->logger->log('communication', 'failed_job_retried', null, "Retried failed job $uuid");
    }

    public function delete(string $uuid): void
    {
        $this->assertExists($uuid);
        DB::table('failed_jobs')->where('uuid', $uuid)->delete();

        $this->logger->log('communication', 'failed_job_deleted', null, "Deleted failed job $uuid");
    }

    private function assertExists(string $uuid): void
    {
        if (! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            throw new DomainException(__('messages.failed_job_missing'), 'failed_job_missing', 404);
        }
    }
}
