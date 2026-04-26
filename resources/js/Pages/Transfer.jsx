import { useUser, SignedIn, SignedOut, RedirectToSignIn } from '@clerk/clerk-react';
import { Link, useForm } from '@inertiajs/react';

export default function Transfer({ flash }) {
    const { isLoaded, isSignedIn, user } = useUser();
    const { data, setData, post, processing, errors, reset } = useForm({
        recipient_email: '',
        amount: ''
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/transfer', {
            onSuccess: () => reset(),
        });
    };

    if (!isLoaded) return <div className="p-8">Loading Clerk Auth...</div>;

    return (
        <>
            <SignedIn>
                <div className="flex h-screen bg-gray-100">
                    {/* Sidebar */}
                    <div className="w-64 bg-white shadow-md">
                        <div className="p-6">
                            <h2 className="text-2xl font-bold text-gray-800">Bank MVP</h2>
                        </div>
                        <nav className="mt-6">
                            <Link href="/dashboard" className="block py-2 px-6 text-gray-600 hover:bg-gray-200 hover:text-gray-800">
                                Dashboard
                            </Link>
                            <Link href="/deposit" className="block py-2 px-6 text-gray-600 hover:bg-gray-200 hover:text-gray-800">
                                Deposit
                            </Link>
                            <Link href="/transfer" className="block py-2 px-6 bg-gray-200 text-gray-700 hover:bg-gray-300 font-medium">
                                Transfer
                            </Link>
                            <Link href="/withdraw" className="block py-2 px-6 text-gray-600 hover:bg-gray-200 hover:text-gray-800">
                                Withdraw
                            </Link>
                        </nav>
                    </div>

                    {/* Main Content */}
                    <div className="flex-1 overflow-y-auto">
                        <div className="p-8 max-w-2xl">
                            <h1 className="text-3xl font-semibold text-gray-800 mb-6">Transfer Funds</h1>

                            {flash?.success && (
                                <div className="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                                    {flash.success}
                                </div>
                            )}
                            {flash?.error && (
                                <div className="mb-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                                    {flash.error}
                                </div>
                            )}

                            <div className="bg-white rounded-lg shadow-sm p-6">
                                <form onSubmit={handleSubmit}>
                                    <div className="mb-4">
                                        <label className="block text-sm font-medium text-gray-700 mb-2">Recipient Email</label>
                                        <input
                                            type="email"
                                            value={data.recipient_email}
                                            onChange={e => setData('recipient_email', e.target.value)}
                                            className="w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                                            placeholder="Enter recipient's email"
                                        />
                                        {errors.recipient_email && <div className="text-red-500 text-sm mt-1">{errors.recipient_email}</div>}
                                    </div>
                                    <div className="mb-4">
                                        <label className="block text-sm font-medium text-gray-700 mb-2">Amount (USD)</label>
                                        <input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={data.amount}
                                            onChange={e => setData('amount', e.target.value)}
                                            className="w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                                            placeholder="Enter amount"
                                        />
                                        {errors.amount && <div className="text-red-500 text-sm mt-1">{errors.amount}</div>}
                                    </div>
                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className="w-full bg-indigo-600 text-white font-medium py-2 px-4 rounded-md hover:bg-indigo-700 disabled:opacity-50"
                                    >
                                        Send Money
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </SignedIn>
            <SignedOut>
                <RedirectToSignIn />
            </SignedOut>
        </>
    );
}
