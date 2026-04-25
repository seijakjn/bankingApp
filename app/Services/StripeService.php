<?php

namespace App\Services;

use Stripe\StripeClient;
use App\Models\User;
use App\Models\Account;
use Stripe\Exception\ApiErrorException;

class StripeService
{
    protected StripeClient $stripe;

    public function __construct()
    {
        $this->stripe = new StripeClient(env('STRIPE_SECRET'));
    }

    /**
     * Create or retrieve a Stripe customer for the given user.
     *
     * @param User $user
     * @return string Stripe Customer ID
     */
    public function getOrCreateCustomer(User $user): string
    {
        $account = $user->accounts()->first();
        if ($account && $account->stripe_customer_id) {
            return $account->stripe_customer_id;
        }

        try {
            $customer = $this->stripe->customers->create([
                'email' => $user->email,
                'metadata' => [
                    'clerk_id' => $user->clerk_id,
                    'user_id' => $user->id,
                ]
            ]);

            if ($account) {
                $account->update(['stripe_customer_id' => $customer->id]);
            }

            return $customer->id;
        } catch (ApiErrorException $e) {
            // Handle error, optionally log
            throw new \Exception('Failed to create Stripe customer: ' . $e->getMessage());
        }
    }

    /**
     * Create a Stripe Checkout Session for a deposit.
     *
     * @param Account $account
     * @param float $amount Amount in dollars
     * @return string Checkout Session URL
     */
    public function createDepositSession(Account $account, float $amount): string
    {
        $customerId = $this->getOrCreateCustomer($account->user);

        try {
            $session = $this->stripe->checkout->sessions->create([
                'customer' => $customerId,
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => 'Account Deposit',
                            'description' => 'Deposit funds to your banking account.',
                        ],
                        'unit_amount' => (int)($amount * 100), // convert to cents
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => url('/dashboard?deposit=success'),
                'cancel_url' => url('/dashboard?deposit=cancelled'),
                'metadata' => [
                    'account_id' => $account->id,
                    'type' => 'deposit',
                ],
                'payment_intent_data' => [
                    'metadata' => [
                        'account_id' => $account->id,
                        'type' => 'deposit',
                    ]
                ]
            ]);

            return $session->url;
        } catch (ApiErrorException $e) {
            throw new \Exception('Failed to create Checkout Session: ' . $e->getMessage());
        }
    }
}
