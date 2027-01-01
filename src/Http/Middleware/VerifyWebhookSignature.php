<?php

namespace Asciisd\Cashier\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

class VerifyWebhookSignature
{
    /**
     * The currencies Tap formats with three decimals before signing.
     */
    protected const array THREE_DECIMAL_CURRENCIES = ['BHD', 'KWD', 'OMR', 'JOD'];

    /**
     * Handle the incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('cashier.webhook.secret');

        if (empty($secret)) {
            throw new AccessDeniedHttpException('No Tap webhook secret has been configured.');
        }

        try {
            $expected = hash_hmac('sha256', $this->signedString($request->all()), $secret);
        } catch (Throwable $exception) {
            // A malformed payload makes the hashstring impossible to compute.
            // Treat that the same as a bad signature rather than letting it
            // surface as a 500 on a publicly reachable endpoint.
            throw new AccessDeniedHttpException('The Tap webhook payload could not be verified.', $exception);
        }

        if (! hash_equals($expected, (string) $request->header('hashstring'))) {
            throw new AccessDeniedHttpException('The Tap webhook signature does not match the payload.');
        }

        return $next($request);
    }

    /**
     * Build the string Tap signs for the given payload.
     *
     * This is not delegated to Tap\WebhookSignature, which only supports
     * charges and authorizations, and of the three decimal currencies only KWD.
     *
     * @see https://developers.tap.company/docs/webhook
     */
    protected function signedString(array $payload): string
    {
        $decimals = in_array($payload['currency'], self::THREE_DECIMAL_CURRENCIES, true) ? 3 : 2;

        $signed = 'x_id'.$payload['id']
            .'x_amount'.number_format((float) $payload['amount'], $decimals, '.', '')
            .'x_currency'.$payload['currency'];

        $signed .= $payload['object'] === 'invoice'
            ? 'x_updated'.$payload['updated']
            : 'x_gateway_reference'.($payload['reference']['gateway'] ?? '')
                .'x_payment_reference'.$payload['reference']['payment'];

        // Refunds and invoices carry their creation date at the top level.
        $created = in_array($payload['object'], ['invoice', 'refund'], true)
            ? $payload['created']
            : $payload['transaction']['created'];

        return $signed.'x_status'.$payload['status'].'x_created'.$created;
    }
}
