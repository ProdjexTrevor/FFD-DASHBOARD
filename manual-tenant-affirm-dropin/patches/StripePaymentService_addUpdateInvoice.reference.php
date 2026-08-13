<?php

/**
 * REFERENCE PATCH for StripePaymentService::addUpdateInvoice
 * Do not replace the whole class blindly — merge the manual_capture branch.
 *
 * Full method body you can paste over addUpdateInvoice if preferred:
 */

namespace App\Services;

use Stripe\StripeClient;
use Stripe\Exception\ApiErrorException;

class StripePaymentService_AffirmHoldPatch_Reference
{
    protected StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(env('STRIPE_SECRET_KEY'));
    }

    public function addUpdateInvoice($payload)
    {
        try {
            $amountInCents = (int) round($payload['totals']['total'] * 100);
            $successUrl = $payload['success_url'] . '&session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl  = $payload['cancel_url'];

            $stripePaymentMethod = match ($payload['payment_method'] ?? 'ach') {
                'ach'    => ['us_bank_account'],
                'affirm' => ['affirm'],
                default  => ['card'],
            };

            $metadata = [
                'external_id'    => (string) $payload['external_id'],
                'invoice_number' => $payload['invoice_number'] ?? null,
            ];

            $sessionParams = [
                'mode'                 => 'payment',
                'payment_method_types' => $stripePaymentMethod,
                'success_url'          => $successUrl,
                'cancel_url'           => $cancelUrl,
                'client_reference_id'  => (string) $payload['external_id'],
                'customer_email'       => $payload['customer']['email'] ?? null,
                'payment_intent_data'  => [
                    'metadata' => $metadata,
                ],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => $amountInCents,
                        'product_data' => [
                            'name' => $payload['description'] ?? 'One-time payment',
                        ],
                    ],
                ]],
                'metadata' => $metadata,
            ];

            // CR-08-13: Affirm authorize now, capture later (Direct tenant)
            if (! empty($payload['manual_capture'])) {
                $sessionParams = array_replace_recursive(
                    $sessionParams,
                    app(AffirmHoldStripeService::class)->checkoutSessionManualCaptureParams($metadata)
                );
            }

            $session = $this->stripe->checkout->sessions->create($sessionParams);

            return [
                'success'    => true,
                'link'       => $session->url,
                'id'         => $session->payment_intent,
                'session_id' => $session->id,
                'raw'        => $session->toArray(),
            ];
        } catch (ApiErrorException $e) {
            \Log::error('Stripe API Error (Invoice):', ['message' => $e->getMessage()]);

            return ['error' => true, 'message' => $e->getMessage()];
        }
    }
}
