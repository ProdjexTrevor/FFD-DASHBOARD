<?php

namespace App\Services;

use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Affirm authorize/capture helpers.
 * Call from StripePaymentService or merge these methods into it.
 */
class AffirmHoldStripeService
{
    protected StripeClient $stripe;

    public function __construct(?StripeClient $stripe = null)
    {
        $this->stripe = $stripe ?? new StripeClient(env('STRIPE_SECRET_KEY'));
    }

    /**
     * Extra Checkout Session params for Affirm manual capture (authorize now, charge later).
     */
    public function checkoutSessionManualCaptureParams(array $metadata = []): array
    {
        return [
            'payment_method_types' => ['affirm'],
            'payment_intent_data' => [
                'capture_method' => 'manual',
                'metadata' => $metadata,
            ],
            'payment_method_options' => [
                'affirm' => [
                    'capture_method' => 'manual',
                ],
            ],
        ];
    }

    public function capturePaymentIntent(string $paymentIntentId): array
    {
        try {
            $intent = $this->stripe->paymentIntents->capture($paymentIntentId);

            return [
                'success' => true,
                'id' => $intent->id,
                'status' => $intent->status,
                'raw' => $intent->toArray(),
            ];
        } catch (ApiErrorException $e) {
            \Log::error('Stripe Affirm capture failed', [
                'payment_intent_id' => $paymentIntentId,
                'message' => $e->getMessage(),
            ]);

            return [
                'error' => true,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function cancelPaymentIntent(string $paymentIntentId): array
    {
        try {
            $intent = $this->stripe->paymentIntents->cancel($paymentIntentId);

            return [
                'success' => true,
                'id' => $intent->id,
                'status' => $intent->status,
                'raw' => $intent->toArray(),
            ];
        } catch (ApiErrorException $e) {
            \Log::error('Stripe Affirm void/cancel failed', [
                'payment_intent_id' => $paymentIntentId,
                'message' => $e->getMessage(),
            ]);

            return [
                'error' => true,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function retrievePaymentIntent(string $paymentIntentId): array
    {
        try {
            $intent = $this->stripe->paymentIntents->retrieve($paymentIntentId);

            return [
                'success' => true,
                'status' => $intent->status,
                'raw' => $intent->toArray(),
            ];
        } catch (ApiErrorException $e) {
            return [
                'error' => true,
                'message' => $e->getMessage(),
            ];
        }
    }
}
