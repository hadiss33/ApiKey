<?php

namespace App\Services\Mcp\Assistant;

/** مدل زبانی پشت این واسط است تا سرویس‌دهنده قابل تعویض باشد. */
interface AiChatClient
{
    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @throws AssistantException
     */
    public function reply(array $messages, int $branch): string;
}
