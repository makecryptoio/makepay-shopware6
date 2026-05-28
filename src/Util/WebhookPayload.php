<?php

declare(strict_types=1);

namespace MakePay\Shopware6\Util;

final class WebhookPayload
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function paymentLinkUid(array $payload): ?string
    {
        $paymentLink = is_array($payload['paymentLink'] ?? null) ? $payload['paymentLink'] : [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $uid = $paymentLink['uid'] ?? $paymentLink['id'] ?? $data['paymentLinkUid'] ?? $data['uid'] ?? null;

        return is_string($uid) && $uid !== '' ? $uid : null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function isPaid(array $payload): bool
    {
        $event = is_array($payload['event'] ?? null) ? $payload['event'] : [];
        $session = is_array($payload['session'] ?? null) ? $payload['session'] : [];
        $paymentLink = is_array($payload['paymentLink'] ?? null) ? $payload['paymentLink'] : [];
        $values = [
            $payload['type'] ?? null,
            $event['type'] ?? null,
            $session['status'] ?? null,
            $paymentLink['status'] ?? null,
        ];

        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }

            $normalized = strtolower($value);
            if ($normalized === 'paid' || str_contains($normalized, 'payment.paid')) {
                return true;
            }
        }

        return false;
    }
}
