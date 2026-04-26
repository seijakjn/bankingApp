<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use App\Services\StripeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function showDeposit()
    {
        return Inertia::render('Deposit');
    }

    public function deposit(Request $request, StripeService $stripeService)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $user = Auth::user();
        $account = $user->accounts()->first();

        if (!$account) {
            return back()->with('error', 'No valid account found.');
        }

        try {
            $checkoutUrl = $stripeService->createDepositSession($account, $request->amount);
            // We use Inertia location redirect to leave the SPA and go to Stripe
            return Inertia::location($checkoutUrl);
        } catch (\Exception $e) {
            return back()->withErrors(['amount' => 'Could not create deposit session: ' . $e->getMessage()]);
        }
    }

    public function showTransfer()
    {
        return Inertia::render('Transfer');
    }

    public function transfer(Request $request)
    {
        $request->validate([
            'recipient_email' => 'required|email|exists:users,email',
            'amount' => 'required|numeric|min:0.01',
        ]);

        $sender = Auth::user();
        $senderAccount = $sender->accounts()->first();

        $recipient = User::where('email', $request->recipient_email)->first();
        $recipientAccount = $recipient->accounts()->first();

        if ($sender->id === $recipient->id) {
            return back()->with('error', 'Cannot transfer to yourself.');
        }

        try {
            DB::transaction(function () use ($senderAccount, $recipientAccount, $request) {
                // Determine locking order by Account ID to prevent deadlocks
                $firstLockId = min($senderAccount->id, $recipientAccount->id);
                $secondLockId = max($senderAccount->id, $recipientAccount->id);

                \App\Models\Account::where('id', $firstLockId)->lockForUpdate()->first();
                \App\Models\Account::where('id', $secondLockId)->lockForUpdate()->first();

                // Re-fetch to ensure fresh data after lock
                $lockedSender = \App\Models\Account::find($senderAccount->id);
                $lockedRecipient = \App\Models\Account::find($recipientAccount->id);

                if (!$lockedSender || $lockedSender->balance < $request->amount) {
                    throw new \Exception('Insufficient funds.');
                }

                if (!$lockedRecipient) {
                    throw new \Exception('Recipient does not have a valid account.');
                }

                // Deduct from sender
                $lockedSender->decrement('balance', $request->amount);
                $lockedSender->transactions()->create([
                    'amount' => $request->amount,
                    'status' => 'completed',
                    'description' => 'Transfer to ' . $request->recipient_email,
                    'type' => 'transfer',
                ]);

                // Add to recipient
                $lockedRecipient->increment('balance', $request->amount);
                $lockedRecipient->transactions()->create([
                    'amount' => $request->amount,
                    'status' => 'completed',
                    'description' => 'Transfer from ' . Auth::user()->email,
                    'type' => 'transfer',
                ]);
            });

            return back()->with('success', 'Transfer completed successfully.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage() ?: 'Transfer failed. Please try again.');
        }
    }

    public function showWithdraw()
    {
        return Inertia::render('Withdraw');
    }

    public function withdraw(Request $request, StripeService $stripeService)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $user = Auth::user();
        $account = $user->accounts()->first();

        if (!$account) {
            return back()->with('error', 'No valid account found.');
        }

        try {
            DB::transaction(function () use ($account, $request, $stripeService) {
                $lockedAccount = \App\Models\Account::where('id', $account->id)->lockForUpdate()->first();

                if (!$lockedAccount || $lockedAccount->balance < $request->amount) {
                    throw new \Exception('Insufficient funds.');
                }

                // Process with Stripe first
                $stripeService->processWithdrawal($lockedAccount, $request->amount);

                // Deduct from account
                $lockedAccount->decrement('balance', $request->amount);
                $lockedAccount->transactions()->create([
                    'amount' => $request->amount,
                    'status' => 'completed',
                    'description' => 'Withdrawal via Stripe',
                    'type' => 'withdrawal',
                ]);
            });

            return back()->with('success', 'Withdrawal completed successfully.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage() ?: 'Withdrawal failed. Please try again.');
        }
    }
}
