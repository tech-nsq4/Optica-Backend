<?php

namespace App\Contracts\Messaging;

interface MessageGateway
{
    /**
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, provider_ref: string|null, error: string|null}
     */
    public function send(string $channel, string $to, string $body, array $context = []): array;
}
