<?php

declare(strict_types=1);

namespace MakePay\Shopware6\Controller;

use MakePay\Shopware6\Service\WebhookVerifier;
use MakePay\Shopware6\Util\WebhookPayload;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class WebhookController extends AbstractController
{
    public function __construct(
        private readonly WebhookVerifier $webhookVerifier,
        private readonly EntityRepository $orderTransactionRepository,
        private readonly OrderTransactionStateHandler $transactionStateHandler
    ) {
    }

    public function webhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->headers->get('X-MakePay-Signature');

        if (!$this->webhookVerifier->verify($rawBody, $signature)) {
            return new JsonResponse(['error' => 'Invalid MakePay signature.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        $paymentLinkUid = WebhookPayload::paymentLinkUid($payload);

        if ($paymentLinkUid === null || !WebhookPayload::isPaid($payload)) {
            return new JsonResponse(['ok' => true, 'ignored' => true], JsonResponse::HTTP_ACCEPTED);
        }

        $context = Context::createDefaultContext();
        $criteria = (new Criteria())->addFilter(
            new EqualsFilter('customFields.makepay_payment_link_uid', $paymentLinkUid)
        );
        $criteria->setLimit(1);

        /** @var OrderTransactionEntity|null $transaction */
        $transaction = $this->orderTransactionRepository->search($criteria, $context)->first();

        if ($transaction === null) {
            return new JsonResponse(['ok' => true, 'reconciled' => false], JsonResponse::HTTP_ACCEPTED);
        }

        $this->transactionStateHandler->paid($transaction->getId(), $context);

        return new JsonResponse(['ok' => true, 'reconciled' => true]);
    }
}
