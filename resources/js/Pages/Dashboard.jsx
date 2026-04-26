import { useUser, SignOutButton, SignedIn, SignedOut, RedirectToSignIn } from '@clerk/clerk-react';
import { Link } from '@inertiajs/react';

export default function Dashboard({ account, transactions }) {
    const { isLoaded, isSignedIn, user } = useUser();

    if (!isLoaded) return <div className="p-8">Loading Clerk Auth...</div>;

    return (
        <>
            <SignedIn>
                <div className="flex h-screen bg-gray-100">
            {/* Sidebar */}
            <div className="w-64 bg-white shadow-md">
                <div className="p-6">
                    <h2 className="text-2xl font-bold text-gray-800">Bank MVP</h2>
                    <p className="text-sm text-gray-500 mt-2">{user?.primaryEmailAddress?.emailAddress}</p>
                </div>
                <nav className="mt-6">
                    <Link href="/dashboard" className="block py-2 px-6 bg-gray-200 text-gray-700 hover:bg-gray-300 font-medium">
                        Dashboard
                    </Link>
                    <Link href="/deposit" className="block py-2 px-6 text-gray-600 hover:bg-gray-200 hover:text-gray-800">
                        Deposit
                    </Link>
                    <Link href="/transfer" className="block py-2 px-6 text-gray-600 hover:bg-gray-200 hover:text-gray-800">
                        Transfer
                    </Link>
                    <Link href="/withdraw" className="block py-2 px-6 text-gray-600 hover:bg-gray-200 hover:text-gray-800">
                        Withdraw
                    </Link>
                </nav>
                <div className="absolute bottom-0 w-64 p-6">
                    <SignOutButton>
                        <button className="w-full text-left text-red-600 hover:text-red-800">
                            Sign Out
                        </button>
                    </SignOutButton>
                </div>
            </div>

            {/* Main Content */}
            <div className="flex-1 overflow-y-auto">
                <div className="p-8">
                    <h1 className="text-3xl font-semibold text-gray-800 mb-6">Dashboard</h1>

                    <div className="bg-white rounded-lg shadow-sm p-6 mb-8">
                        <h2 className="text-sm text-gray-500 uppercase tracking-wide font-semibold mb-2">Total Balance</h2>
                        <p className="text-4xl font-bold text-gray-900">${account?.balance || '0.00'}</p>
                    </div>

                    <div className="bg-white rounded-lg shadow-sm">
                        <div className="p-6 border-b border-gray-100">
                            <h2 className="text-xl font-semibold text-gray-800">Recent Activity</h2>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left border-collapse">
                                <thead>
                                    <tr>
                                        <th className="py-4 px-6 bg-gray-50 font-semibold text-sm text-gray-600 border-b border-gray-200">Date</th>
                                        <th className="py-4 px-6 bg-gray-50 font-semibold text-sm text-gray-600 border-b border-gray-200">Description</th>
                                        <th className="py-4 px-6 bg-gray-50 font-semibold text-sm text-gray-600 border-b border-gray-200">Status</th>
                                        <th className="py-4 px-6 bg-gray-50 font-semibold text-sm text-gray-600 border-b border-gray-200 text-right">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {transactions && transactions.length > 0 ? (
                                        transactions.map((tx) => (
                                            <tr key={tx.id} className="hover:bg-gray-50">
                                                <td className="py-4 px-6 border-b border-gray-200 text-sm text-gray-700">
                                                    {new Date(tx.created_at).toLocaleDateString()}
                                                </td>
                                                <td className="py-4 px-6 border-b border-gray-200 text-sm text-gray-700">
                                                    {tx.description}
                                                </td>
                                                <td className="py-4 px-6 border-b border-gray-200 text-sm">
                                                    <span className={`px-2 py-1 rounded-full text-xs font-medium ${tx.status === 'completed' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'}`}>
                                                        {tx.status}
                                                    </span>
                                                </td>
                                                <td className={`py-4 px-6 border-b border-gray-200 text-sm font-medium text-right ${tx.type === 'deposit' ? 'text-green-600' : 'text-gray-900'}`}>
                                                    {tx.type === 'deposit' ? '+' : '-'}${tx.amount}
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan="4" className="py-4 px-6 text-center text-gray-500">No recent transactions.</td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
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
