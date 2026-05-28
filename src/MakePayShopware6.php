<?php

declare(strict_types=1);

namespace MakePay\Shopware6;

use MakePay\Shopware6\Payment\MakePayPaymentHandler;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\DeactivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Uuid\Uuid;

final class MakePayShopware6 extends Plugin
{
    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->upsertPaymentMethod($installContext->getContext(), true);
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->upsertPaymentMethod($activateContext->getContext(), true);
    }

    public function deactivate(DeactivateContext $deactivateContext): void
    {
        parent::deactivate($deactivateContext);
        $this->upsertPaymentMethod($deactivateContext->getContext(), false);
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if (!$uninstallContext->keepUserData()) {
            $this->upsertPaymentMethod($uninstallContext->getContext(), false);
        }
    }

    private function upsertPaymentMethod(Context $context, bool $active): void
    {
        /** @var EntityRepository $paymentMethodRepository */
        $paymentMethodRepository = $this->container->get('payment_method.repository');
        $criteria = (new Criteria())->addFilter(
            new EqualsFilter('handlerIdentifier', MakePayPaymentHandler::class)
        );
        $paymentMethodId = $paymentMethodRepository->searchIds($criteria, $context)->firstId()
            ?? Uuid::randomHex();

        $paymentMethodRepository->upsert([
            [
                'id' => $paymentMethodId,
                'handlerIdentifier' => MakePayPaymentHandler::class,
                'name' => 'MakePay',
                'description' => 'Accept hosted MakePay payment links.',
                'active' => $active,
                'afterOrderEnabled' => true,
                'translations' => [
                    Defaults::LANGUAGE_SYSTEM => [
                        'name' => 'MakePay',
                        'description' => 'Accept hosted MakePay payment links.',
                    ],
                ],
            ],
        ], $context);
    }
}
