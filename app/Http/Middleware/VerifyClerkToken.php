<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use App\Models\User;

class VerifyClerkToken
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json(['error' => 'Unauthorized. Missing token.'], 401);
        }

        // Implement remote JWKS verification using Clerk's JWKS endpoint
        try {
            $jwksUrl = 'https://api.clerk.com/v1/jwks';
            $ch = curl_init($jwksUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . env('CLERK_SECRET_KEY')
            ]);
            $jwksJson = curl_exec($ch);
            curl_close($ch);

            if (!$jwksJson) {
                throw new \Exception("Failed to fetch JWKS");
            }

            $jwks = json_decode($jwksJson, true);
            if (!isset($jwks['keys']) || count($jwks['keys']) === 0) {
                 throw new \Exception("Invalid JWKS response");
            }

            $publicKeyPem = "-----BEGIN PUBLIC KEY-----\n" . wordwrap($jwks['keys'][0]['x5c'][0], 64, "\n", true) . "\n-----END PUBLIC KEY-----";

            $config = \Lcobucci\JWT\Configuration::forAsymmetricSigner(
                new \Lcobucci\JWT\Signer\Rsa\Sha256(),
                \Lcobucci\JWT\Signer\Key\InMemory::plainText($publicKeyPem),
                \Lcobucci\JWT\Signer\Key\InMemory::empty()
            );

            $token = $config->parser()->parse($token);

            $validator = new \Lcobucci\JWT\Validation\Validator();
            if (!$validator->validate($token, new \Lcobucci\JWT\Validation\Constraint\SignedWith($config->signer(), $config->verificationKey()))) {
                throw new \Exception("Invalid token signature");
            }

            $payload = $token->claims()->all();

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Clerk Auth Error: ' . $e->getMessage());
            return response()->json(['error' => 'Unauthorized. Invalid token.'], 401);
        }

        if (!isset($payload['sub'])) {
            return response()->json(['error' => 'Unauthorized. Invalid token payload.'], 401);
        }

        // Upsert user based on Clerk ID
        $user = User::firstOrCreate(
            ['clerk_id' => $payload['sub']],
            [
                // In a real app, you might fetch email from clerk API using the token.
                // Assuming it might be present in the token or we use a fallback for the MVP.
                'email' => $payload['email'] ?? $payload['sub'] . '@example.com',
            ]
        );

        // Ensure user has at least one account
        if ($user->accounts()->count() === 0) {
            $user->accounts()->create([
                'balance' => 0,
                'currency' => 'USD',
                'account_type' => 'checking',
            ]);
        }

        // Authenticate the user for this request statelessly
        Auth::setUser($user);

        return $next($request);
    }
}
