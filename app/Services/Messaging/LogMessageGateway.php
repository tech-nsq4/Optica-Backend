<?php

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessageGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LogMessageGateway implements MessageGateway
{
    /**
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, provider_ref: string|null, error: string|null}
     */
    public function send(string $channel, string $to, string $body, array $context = []): array
    {
        $ref = 'log_'.Str::lower(Str::random(12));

        Log::info('subscriber.message.sent', [
            'channel' => $channel,
            'to' => $to,
            'body' => $body,
            'provider_ref' => $ref,
            'context' => $context,
        ]);

        return [
            'ok' => true,
            'provider_ref' => $ref,
            'error' => null,
        ];
    }
}
