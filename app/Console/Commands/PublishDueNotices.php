<?php

namespace App\Console\Commands;

use App\Services\Notices\NoticeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Publishes scheduled notices whose publish time has arrived (and queues their e-mail). Scheduled every minute.
 */
#[Signature('notices:publish-due')]
#[Description('Publish scheduled notices whose publish time has arrived')]
class PublishDueNotices extends Command
{
    public function handle(NoticeService $notices): int
    {
        $count = $notices->publishDue();
        $this->info("Published $count notice(s).");

        return self::SUCCESS;
    }
}
