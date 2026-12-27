<?php

namespace App\Services\Messaging;

use App\Contracts\Messaging\MessageGateway;
use Illuminate\Support\Str;

class FakeMessageGateway implements MessageGateway
{
    /** @var list<array{channel: string, to: string, body: string, context: array<string, mixed>}> */
    public array $sent = [];

    /**
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, provider_ref: string|null, error: string|null}
     */
    public function send(string $channel, string $to, string $body, array $context = []): array
    {
        $this->sent[] = [
            'channel' => $channel,
            'to' => $to,
            'body' => $body,
            'context' => $context,
        ];

        return [
            'ok' => true,
            'provider_ref' => 'fake_'.Str::lower(Str::random(8)),
            'error' => null,
        ];
    }
}
