<?php

declare(strict_types=1);

namespace MakePay\Shopware6\Service;

use MakePay\Webhook;

final class WebhookVerifier
{
    public function __construct(private readonly MakePayClientFactory $clientFactory)
    {
    }

    public function verify(string $rawBody, ?string $signatureHeader, ?string $salesChannelId = null): bool
    {
        $secret = $this->clientFactory->stringConfig('webhookSecret', $salesChannelId);

        if ($secret === '') {
            return false;
        }

        return Webhook::verify($rawBody, $signatureHeader, $secret);
    }
}
