<?php

namespace App\Listeners;

use App\Services\Chat\ChatMemoryService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;

// Start a fresh chatbot conversation whenever someone logs in
class ResetChatOnLogin
{
    public function __construct(private readonly ChatMemoryService $memory)
    {
    }

    public function handle(Login $event): void
    {
        $id = request()->cookie(ChatMemoryService::COOKIE);
        if ($this->memory->isValidId($id)) {
            $this->memory->clear($id);
        }
        Cookie::queue(Cookie::forget(ChatMemoryService::COOKIE));
    }
}
