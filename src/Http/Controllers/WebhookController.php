<?php

namespace Asciisd\Cashier\Http\Controllers;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Contracts\Billable;
use Asciisd\Cashier\Events\TapChargeHandled;
use Asciisd\Cashier\Events\WebhookHandled;
use Asciisd\Cashier\Events\WebhookReceived;
use Asciisd\Cashier\Http\Middleware\VerifyWebhookSignature;
use Asciisd\Cashier\Http\Requests\TapWebhookRequest;
use Asciisd\Cashier\Payment;
use Illuminate\Database\Eloquent\Model;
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
    public function handleWebhook(TapWebhookRequest $request): Response
    {
        $method = 'handle'.Str::studly((string) $request->input('object'));

        WebhookReceived::dispatch($request);

        if (method_exists($this, $method)) {
            $response = $this->{$method}($request);

            WebhookHandled::dispatch($request);

            return $response;
        }

        return $this->missingMethod($request);
    }

    /**
     * Handle a charge notification.
     */
    protected function handleCharge(TapWebhookRequest $request): Response
    {
        TapChargeHandled::dispatch($request);

        $this->notifyIfActionRequired($request);

        return $this->successMethod();
    }

    /**
     * Handle an invoice notification.
     */
    protected function handleInvoice(TapWebhookRequest $request): Response
    {
        return $this->successMethod();
    }

    /**
     * Notify the customer when their payment still requires an extra action.
     */
    protected function notifyIfActionRequired(TapWebhookRequest $request): void
    {
        if (! in_array($request->input('status'), Payment::NEED_MORE_ACTION, true)) {
            return;
        }

        if (is_null($notification = config('cashier.payment_notification'))) {
            return;
        }

        $user = $this->getUserByTapId($request->input('customer.id'));

        if (is_null($user) || ! method_exists($user, 'notify')) {
            return;
        }

        $options = $user instanceof Billable ? $user->tapOptions() : Cashier::tapOptions();

        $user->notify(new $notification(new Payment(
            Charge::retrieve($request->input('id'), $options)
        )));
    }

    /**
     * Handle calls to missing methods on the controller.
     *
     * Tap retries anything it does not get a success for, so unknown object
     * types are still acknowledged.
     */
    protected function missingMethod(TapWebhookRequest $request): Response
    {
        return new Response('Webhook Ignored', 200);
    }

    /**
     * Handle successful calls on the controller.
     */
    protected function successMethod(): Response
    {
        return new Response('Webhook Handled', 200);
    }

    /**
     * Get the billable entity instance by Tap ID.
     */
    protected function getUserByTapId(?string $tapId): ?Model
    {
        return Cashier::findBillable($tapId);
    }
}
