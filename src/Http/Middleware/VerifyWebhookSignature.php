<?php

namespace Asciisd\Cashier\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tap\Exception\SignatureVerificationException;
use Tap\WebhookSignature;
use Throwable;

class VerifyWebhookSignature
{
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
            WebhookSignature::verifyHeader($request->all(), $request->header(), $secret);
        } catch (SignatureVerificationException $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        } catch (Throwable $exception) {
            // A malformed payload makes the hashstring impossible to compute.
            // Treat that the same as a bad signature rather than letting it
            // surface as a 500 on a publicly reachable endpoint.
            throw new AccessDeniedHttpException('The Tap webhook payload could not be verified.', $exception);
        }

        return $next($request);
    }
}
