<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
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
        $token = $request->bearerToken() ?: $request->cookie('__session') ?: ($_COOKIE['__session'] ?? null);

        if (!$token) {
            // If it's a standard browser GET request (initial page load), let it through.
            // The frontend ClerkProvider will handle showing the login UI.
            if (!$request->expectsJson() && !$request->header('X-Inertia') && $request->isMethod('GET')) {
                return $next($request);
            }
            return response()->json(['error' => 'Unauthorized. Missing token.'], 401);
        }

        try {
            $payload = $this->verifyClerkJwt($token);
        } catch (\Exception $e) {
            Log::warning('Clerk Auth Error: ' . $e->getMessage());

            // For initial browser page loads (not Inertia/AJAX), let the request through
            // so the frontend ClerkProvider can handle re-authentication (e.g. expired tokens).
            if (!$request->expectsJson() && !$request->header('X-Inertia') && $request->isMethod('GET')) {
                return $next($request);
            }

            return response()->json(['error' => 'Unauthorized. Invalid token.'], 401);
        }

        if (!isset($payload['sub'])) {
            return response()->json(['error' => 'Unauthorized. Invalid token payload.'], 401);
        }

        // Upsert user based on Clerk ID
        $user = User::firstOrCreate(
            ['clerk_id' => $payload['sub']],
            [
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

    /**
     * Verify a Clerk JWT using native PHP openssl functions.
     * No third-party JWT library needed.
     */
    private function verifyClerkJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new \Exception('Invalid JWT format');
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        // Decode header
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        if (!$header || ($header['alg'] ?? '') !== 'RS256') {
            throw new \Exception('Unsupported JWT algorithm: ' . ($header['alg'] ?? 'unknown'));
        }

        // Get the public key from Clerk's JWKS
        $publicKeyPem = $this->getClerkPublicKey($header['kid'] ?? null);

        // Verify signature
        $dataToVerify = $headerB64 . '.' . $payloadB64;
        $signature = $this->base64UrlDecode($signatureB64);

        $pubKey = openssl_pkey_get_public($publicKeyPem);
        if (!$pubKey) {
            throw new \Exception('Failed to parse public key PEM');
        }

        $valid = openssl_verify($dataToVerify, $signature, $pubKey, OPENSSL_ALGO_SHA256);

        if ($valid !== 1) {
            throw new \Exception('Invalid token signature');
        }

        // Decode and return payload
        $payload = json_decode($this->base64UrlDecode($payloadB64), true);
        if (!$payload) {
            throw new \Exception('Failed to decode JWT payload');
        }

        // Check expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            throw new \Exception('Token has expired');
        }

        return $payload;
    }

    /**
     * Fetch Clerk's public key from their JWKS endpoint.
     */
    private function getClerkPublicKey(?string $kid): string
    {
        $jwksUrl = env('CLERK_JWKS_URL', 'https://api.clerk.com/v1/jwks');

        $ch = curl_init($jwksUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // For local development
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        if (strpos($jwksUrl, 'api.clerk.com') !== false) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . env('CLERK_SECRET_KEY')
            ]);
        }

        $jwksJson = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \Exception("CURL Error fetching JWKS: " . $error);
        }

        curl_close($ch);

        if (!$jwksJson) {
            throw new \Exception("Empty JWKS response");
        }

        $jwks = json_decode($jwksJson, true);
        if (!isset($jwks['keys']) || count($jwks['keys']) === 0) {
            throw new \Exception("Invalid JWKS response: no keys found");
        }

        // Find the matching key by kid, or use the first one
        $keyData = null;
        if ($kid) {
            foreach ($jwks['keys'] as $key) {
                if (($key['kid'] ?? '') === $kid) {
                    $keyData = $key;
                    break;
                }
            }
        }
        if (!$keyData) {
            $keyData = $jwks['keys'][0];
        }

        // Build PEM from RSA components (n, e)
        if (isset($keyData['n']) && isset($keyData['e'])) {
            $n = new \phpseclib3\Math\BigInteger($this->base64UrlDecode($keyData['n']), 256);
            $e = new \phpseclib3\Math\BigInteger($this->base64UrlDecode($keyData['e']), 256);
            $rsa = \phpseclib3\Crypt\PublicKeyLoader::load(['n' => $n, 'e' => $e]);
            return $rsa->toString('PKCS8');
        }

        // Fallback: x5c certificate chain
        if (isset($keyData['x5c'][0])) {
            return "-----BEGIN CERTIFICATE-----\n"
                . wordwrap($keyData['x5c'][0], 64, "\n", true)
                . "\n-----END CERTIFICATE-----";
        }

        throw new \Exception("JWKS key format not supported");
    }

    /**
     * Base64url decode (JWT uses URL-safe base64 without padding).
     */
    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
