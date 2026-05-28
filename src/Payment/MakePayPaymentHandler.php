<?php

declare(strict_types=1);

namespace MakePay\Shopware6\Payment;

use MakePay\Shopware6\Service\MakePayClientFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Payment\Cart\AsyncPaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AsynchronousPaymentHandlerInterface;
use Shopware\Core\Checkout\Payment\Exception\AsyncPaymentProcessException;
use Shopware\Core\Checkout\Payment\Exception\CustomerCanceledAsyncPaymentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

final class MakePayPaymentHandler implements AsynchronousPaymentHandlerInterface
{
    public function __construct(
        private readonly MakePayClientFactory $clientFactory,
        private readonly OrderTransactionStateHandler $transactionStateHandler,
        private readonly EntityRepository $orderTransactionRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    public function pay(
        AsyncPaymentTransactionStruct $transaction,
        Request $request,
        SalesChannelContext $salesChannelContext
    ): RedirectResponse {
        $order = $transaction->getOrder();
        $orderTransaction = $transaction->getOrderTransaction();
        $salesChannelId = $salesChannelContext->getSalesChannelId();

        try {
            $client = $this->clientFactory->create($salesChannelId);
            $response = $client->createPaymentLink($this->buildPayload($transaction, $salesChannelContext), [
                'status' => 'active',
                'sendPaymentRequestEmail' => $this->clientFactory->boolConfig(
                    'sendPaymentRequestEmail',
                    $salesChannelId,
                    true
                ),
            ]);
            $paymentLink = is_array($response['paymentLink'] ?? null) ? $response['paymentLink'] : $response;
            $uid = (string) ($paymentLink['uid'] ?? $paymentLink['id'] ?? '');
            $redirectUrl = (string) ($paymentLink['checkoutUrl'] ?? $paymentLink['publicUrl'] ?? '');

            if ($uid === '' || $redirectUrl === '') {
                throw new RuntimeException('MakePay did not return a payment link URL.');
            }

            $this->storeTransactionMetadata(
                $orderTransaction,
                $uid,
                $redirectUrl,
                $salesChannelContext->getContext()
            );
            $this->transactionStateHandler->processUnconfirmed(
                $orderTransaction->getId(),
                $salesChannelContext->getContext()
            );

            return new RedirectResponse($redirectUrl);
        } catch (\Throwable $exception) {
            $this->logger->error('MakePay payment link creation failed.', [
                'orderId' => $order?->getId(),
                'exception' => $exception,
            ]);

            throw new AsyncPaymentProcessException(
                $orderTransaction->getId(),
                $exception->getMessage()
            );
        }
    }

    public function finalize(
        AsyncPaymentTransactionStruct $transaction,
        Request $request,
        SalesChannelContext $salesChannelContext
    ): void {
        $orderTransaction = $transaction->getOrderTransaction();

        if ($request->query->getBoolean('cancel')) {
            throw new CustomerCanceledAsyncPaymentException(
                $orderTransaction->getId(),
                'The customer canceled the MakePay checkout.'
            );
        }

        $status = strtolower((string) $request->query->get('status'));
        if (in_array($status, ['paid', 'completed'], true)) {
            $this->transactionStateHandler->paid(
                $orderTransaction->getId(),
                $salesChannelContext->getContext()
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(
        AsyncPaymentTransactionStruct $transaction,
        SalesChannelContext $salesChannelContext
    ): array {
        $order = $transaction->getOrder();
        $orderNumber = $order?->getOrderNumber() ?: $order?->getId() ?: $transaction->getOrderTransaction()->getId();
        $orderCustomer = $order?->getOrderCustomer();
        $amount = number_format((float) ($order?->getAmountTotal() ?? 0), 2, '.', '');

        return [
            'title' => sprintf('Shopware order %s', $orderNumber),
            'description' => sprintf('Payment for Shopware order %s', $orderNumber),
            'amount' => $amount,
            'currency' => $salesChannelContext->getCurrency()->getIsoCode(),
            'orderId' => (string) $orderNumber,
            'customerEmail' => $orderCustomer?->getEmail(),
            'returnUrl' => $transaction->getReturnUrl(),
            'successUrl' => $transaction->getReturnUrl(),
            'failureUrl' => $transaction->getReturnUrl(),
            'metadata' => [
                'platform' => 'shopware6',
                'orderId' => $order?->getId(),
                'orderTransactionId' => $transaction->getOrderTransaction()->getId(),
            ],
        ];
    }

    private function storeTransactionMetadata(
        OrderTransactionEntity $orderTransaction,
        string $uid,
        string $paymentUrl,
        Context $context
    ): void {
        $customFields = $orderTransaction->getCustomFields() ?? [];
        $customFields['makepay_payment_link_uid'] = $uid;
        $customFields['makepay_payment_url'] = $paymentUrl;

        $this->orderTransactionRepository->update([
            [
                'id' => $orderTransaction->getId(),
                'customFields' => $customFields,
            ],
        ], $context);
    }
}
