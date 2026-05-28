<?php

declare(strict_types=1);

namespace MakePay\Shopware6\Service;

use MakePay\Client;
use RuntimeException;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class MakePayClientFactory
{
    public const CONFIG_PREFIX = 'MakePayShopware6.config.';

    public function __construct(private readonly SystemConfigService $systemConfigService)
    {
    }

    public function create(?string $salesChannelId = null): Client
    {
        $keyId = $this->stringConfig('keyId', $salesChannelId);
        $keySecret = $this->stringConfig('keySecret', $salesChannelId);

        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('MakePay API credentials are not configured.');
        }

        return new Client([
            'baseUrl' => $this->stringConfig('baseUrl', $salesChannelId, Client::DEFAULT_BASE_URL),
            'checkoutBaseUrl' => $this->stringConfig(
                'checkoutBaseUrl',
                $salesChannelId,
                Client::DEFAULT_CHECKOUT_BASE_URL
            ),
            'keyId' => $keyId,
            'keySecret' => $keySecret,
        ]);
    }

    public function boolConfig(string $key, ?string $salesChannelId = null, bool $default = false): bool
    {
        $value = $this->systemConfigService->get(self::CONFIG_PREFIX . $key, $salesChannelId);
        return is_bool($value) ? $value : $default;
    }

    public function stringConfig(string $key, ?string $salesChannelId = null, string $default = ''): string
    {
        $value = $this->systemConfigService->get(self::CONFIG_PREFIX . $key, $salesChannelId);
        return is_string($value) && $value !== '' ? $value : $default;
    }
}
