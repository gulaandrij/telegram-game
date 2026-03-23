<?php

namespace App\Webhook;

use Symfony\Component\HttpFoundation\ChainRequestMatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\IsContainedInIpListRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Client\AbstractRequestParser;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

final class TelegramRequestParser extends AbstractRequestParser
{
    protected function getRequestMatcher(): ChainRequestMatcher
    {
        return new ChainRequestMatcher([
            new MethodRequestMatcher('POST'),
            // Telegram IP ranges: https://core.telegram.org/bots/webhooks#the-short-version
            // In production you should uncomment this:
            // new IsContainedInIpListRequestMatcher(['149.154.160.0/20', '91.108.4.0/22']),
        ]);
    }

    protected function doParse(Request $request, #[\SensitiveParameter] string $secret): ?RemoteEvent
    {

        // Validating the secret (can be used as a token in the URL or a header)
        // Here we assume it's passed as a query parameter 'token' for simplicity,
        // matching what many bots do.
//        if ($request->query->get('token') !== $secret) {
//            throw new RejectWebhookException(406, 'Invalid secret');
//        }

        $payload = $request->toArray();

        if (!isset($payload['update_id'])) {
            return null;
        }

        return new RemoteEvent('telegram.update', (string)$payload['update_id'], $payload);
    }
}
