<?php

namespace Asciisd\Cashier\Http\Controllers;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Events\TapChargeHandled;
use Asciisd\Cashier\Events\WebhookHandled;
use Asciisd\Cashier\Events\WebhookReceived;
use Asciisd\Cashier\Http\Middleware\VerifyWebhookSignature;
use Asciisd\Cashier\Http\Requests\TapWebhookRequest;
use Asciisd\Cashier\Payment;
use Illuminate\Notifications\Notifiable;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Tap\Charge;

class WebhookController implements HasMiddleware
{
    /**
     * Get the middleware that should be assigned to the controller.
     */
    public static function middleware(): array
    {
        return config('cashier.webhook.secret')
            ? [VerifyWebhookSignature::class]
            : [];
    }

    /**
     * Handle a Tap webhook call.
     */
    public function handleWebhook(TapWebhookRequest $request)
    {
        logger()->info('WebhookController | handleWebhook', request()->all());

        $method = 'handle'.Str::studly($request->input('object'));

        WebhookReceived::dispatch($request);

        if (method_exists($this, $method)) {
            $response = $this->{$method}($request);

            WebhookHandled::dispatch($request);

            return $response;
        }

        return $this->missingMethod();
    }

    /**
     * Handle calls to missing methods on the controller.
     */
    protected function missingMethod($parameters = [])
    {
        logger('Missing Method', $parameters);
        return new Response;
    }

    protected function handleCharge(TapWebhookRequest $request)
    {
        TapChargeHandled::dispatch($request);
        return $this->successMethod();
    }

    /**
     * Handle successful calls on the controller.
     */
    protected function successMethod($parameters = [])
    {
        return new Response('Webhook Handled', 200);
    }

    /**
     * Handle payment action required for invoice.
     */
    protected function handleInvoicePaymentActionRequired(array $payload)
    {
        if (is_null($notification = config('cashier.payment_notification'))) {
            return $this->successMethod();
        }

        if ($user = $this->getUserByTapId($payload['customer']['id'])) {
            if (in_array(Notifiable::class, class_uses_recursive($user))) {
                $payment = new Payment(
                    Charge::retrieve($payload['id'], $user->tapOptions())
                );

                $user->notify(new $notification($payment));
            }
        }

        return $this->successMethod();
    }

    /**
     * Get the billable entity instance by Tap ID.
     */
    protected function getUserByTapId($tapId)
    {
        return Cashier::findBillable($tapId);
    }
}
