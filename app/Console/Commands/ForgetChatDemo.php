<?php

namespace App\Console\Commands;

use App\Services\Chat\DemoAnswerCache;
use Illuminate\Console\Command;

class ForgetChatDemo extends Command
{
    protected $signature = 'chat-demo:forget';

    protected $description = 'Forget the saved demo answers and searches, so the next live run saves new ones';

    public function handle(DemoAnswerCache $demoAnswers): int
    {
        $this->info("Forgot {$demoAnswers->forget()} saved demo answers and searches.");

        return self::SUCCESS;
    }
}
