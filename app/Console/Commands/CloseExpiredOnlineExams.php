<?php

namespace App\Console\Commands;

use App\Services\OnlineExams\AttemptService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Submits the attempts of students who left an exam open past its deadline. Scheduled every minute.
 */
#[Signature('online-exams:close-expired')]
#[Description('Submit online exam attempts whose time is over')]
class CloseExpiredOnlineExams extends Command
{
    public function handle(AttemptService $attempts): int
    {
        $closed = $attempts->closeExpired();

        $this->info("Submitted $closed expired attempt(s).");

        return self::SUCCESS;
    }
}
