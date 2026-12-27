<?php

namespace App\Services\Mcp\Assistant;

use App\Models\Official\Panel\ApplicationInterface;
use App\Support\Irnoti\IrnotiClientFactory;
use Irnoti\Exceptions\IrnotiApiException;

/**
 * گفتگو با مدل از راه SDK رسمی (irnoti/laravel).
 * کلید فقط از application_interface همان شعبه (type=api, service=irnoti) خوانده می‌شود و هرگز لاگ نمی‌شود؛
 * به همین دلیل facade بسته استفاده نمی‌شود (کلید سراسری از env می‌خواهد).
 */
class IrnotiChatClient implements AiChatClient
{
    public function reply(array $messages, int $branch): string
    {
        $token = ApplicationInterface::forBranch($branch, 'api')->where('service', 'irnoti')->value('password');

        if (! $token) {
            throw new AssistantException('assistant.not_configured');
        }

        try {
            $response = IrnotiClientFactory::make((string) $token, (int) config('mcp.assistant.timeout'))->ai()->chat([
                'model' => (string) config('mcp.assistant.model'),
                'messages' => $messages,
                'max_tokens' => (int) config('mcp.assistant.max_tokens'),
                'temperature' => 0.2,
            ]);
        } catch (IrnotiApiException $e) {
            // 402 = اعتبار هوش مصنوعی تمام شده؛ برای کاربر سایت همان «در دسترس نیست»
            logger()->warning('assistant: irnoti refused the request', ['branch' => $branch, 'status' => $e->statusCode()]);

            throw new AssistantException('assistant.unavailable', $e->isRateLimited() ? 429 : 503);
        } catch (\RuntimeException) {
            logger()->warning('assistant: irnoti connection failed', ['branch' => $branch]);

            throw new AssistantException('assistant.unavailable');
        }

        $text = data_get($response, 'choices.0.message.content');

        if (! is_string($text) || trim($text) === '') {
            throw new AssistantException('assistant.unavailable');
        }

        return trim($text);
    }
}
