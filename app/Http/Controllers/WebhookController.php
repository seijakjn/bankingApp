<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Stripe\Webhook;
use Stripe\Exception\SignatureVerificationException;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class WebhookController extends Controller
{
    public function handleStripeWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sig_header = $request->header('Stripe-Signature');
        $endpoint_secret = env('STRIPE_WEBHOOK_SECRET');

        $event = null;

        try {
            if (!$endpoint_secret) {
                Log::error('STRIPE_WEBHOOK_SECRET is not configured.');
                return response('Webhook secret not configured', 500);
            }

            $event = Webhook::constructEvent(
                $payload, $sig_header, $endpoint_secret
            );
        } catch(\UnexpectedValueException $e) {
            // Invalid payload
            return response('Invalid payload', 400);
        } catch(SignatureVerificationException $e) {
            // Invalid signature
            return response('Invalid signature', 400);
        }

        // Handle the event
        switch ($event->type) {
            case 'payment_intent.succeeded':
                $paymentIntent = $event->data->object;

                $this->handlePaymentIntentSucceeded($paymentIntent);

                break;
            default:
                // Log unhandled events if necessary
                break;
        }

        return response('Webhook Handled', 200);
    }

    protected function handlePaymentIntentSucceeded($paymentIntent)
    {
        // Find account via metadata or customer id
        $accountId = $paymentIntent->metadata->account_id ?? null;

        if (!$accountId) {
            // Fallback to finding by customer ID
            $account = Account::where('stripe_customer_id', $paymentIntent->customer)->first();
            if ($account) {
                $accountId = $account->id;
            } else {
                Log::error('Stripe webhook received, but no account associated with payment intent or customer.');
                return;
            }
        } else {
            $account = Account::find($accountId);
            if (!$account) {
                 Log::error('Stripe webhook received, but account ID not found: ' . $accountId);
                 return;
            }
        }

        $amountInDollars = $paymentIntent->amount_received / 100;

        // Check if transaction already exists
        $existingTx = Transaction::where('stripe_payment_intent_id', $paymentIntent->id)->first();
        if ($existingTx) {
            if ($existingTx->status !== 'completed') {
                $existingTx->update(['status' => 'completed']);
                $account->increment('balance', $existingTx->amount);
            }
            return;
        }

        // Run as a transaction to ensure atomicity
        DB::transaction(function () use ($account, $paymentIntent, $amountInDollars) {
            // Create Transaction record
            $account->transactions()->create([
                'stripe_payment_intent_id' => $paymentIntent->id,
                'amount' => $amountInDollars,
                'status' => 'completed',
                'description' => 'Deposit via Stripe',
                'type' => 'deposit',
            ]);

            // Update Account Balance
            $account->increment('balance', $amountInDollars);
        });
    }
}
