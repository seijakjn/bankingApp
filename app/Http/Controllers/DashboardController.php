<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $account = $user->accounts()->first();

        $transactions = $account
            ? $account->transactions()->orderBy('created_at', 'desc')->take(10)->get()
            : collect([]);

        return Inertia::render('Dashboard', [
            'account' => $account,
            'transactions' => $transactions,
        ]);
    }
}
