[![Latest Version on Packagist][ico-version]][link-packagist]
[![Software License][ico-license]](LICENSE.md)
[![Total Downloads][ico-downloads]][link-downloads]
[![Total Downloads][ico-stars]]()

# Introduction

Laravel Cashier-tap provides an expressive, fluent interface to Tap's company subscription billing services. It handles
almost all of the boilerplate subscription billing code you are dreading writing. In addition to basic subscription
management, Cashier can handle coupons, swapping subscription, subscription "quantities", cancellation grace periods,
and even generate invoice PDFs.

## Requirements

- PHP 8.3+
- Laravel 11.x, 12.x, or 13.x
- `ext-intl`

## Installation

#### 1- Run composer required command:

You can install the bindings via [Composer][link-composer]. Run the following command:

```bash
composer require asciisd/cashier-tap
```

#### 2- Run install command:

this command will install `ServiceProvider`, `Configs` and `views`

```bash
php artisan cashier:install
```

#### 3- Run publish command:

this command will knet assets

```bash
php artisan cashier:publish
```

#### 4- Run migration command:

table by run the migrations:

```bash
php artisan migrate
```

#### 5- Add `.env` parameters

```dotenv
TAP_API_KEY=
TAP_WEBHOOK_SECRET= //use this key if you want tap to post the result back to your application
```

## Using this package

`not yet finished, you can use this package as following example:-`

add `Billable` trait to the User model

```php
namespace App;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Asciisd\Cashier\Billable;

class User extends Authenticatable {
   use Billable;
}
```

`use pay() method`

```php
try{
    //allowed payment methods is ['src_kw.knet', 'src_all', 'src_card']
    $payment_method = 'src_card';
    $payment = $user->charge(10, $payment_method);

    $payment->actionUrl(); // this will return payment link
} catch(\Asciisd\Cashier\Exceptions\PaymentActionRequired $exception) {
    $payment = $exception->payment;
}

return $payment->actionUrl();
```

> After finished the payment you will redirect to [/tap/receipt]()
you can change that from config file to make your own handler.

Both `tap/receipt` and `tap/webhook` must be excluded from CSRF protection. In Laravel 11 and above this is done in
`bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->validateCsrfTokens(except: [
        'tap/receipt',
        'tap/webhook',
    ]);
})
```

## AI guidelines

This package ships [Laravel Boost](https://laravel.com/docs/13.x/boost) AI guidelines plus two agent skills:

| Skill | Use for |
| --- | --- |
| `cashier-tap-development` | Using this package: billable models, charges, refunds, invoices, receipts, webhooks |
| `tap-payments-api` | The underlying [Tap REST API](https://developers.tap.company/reference/api-endpoint): endpoints, request/response fields, statuses, response codes, webhook hashstring verification, sandbox test data |

If your application uses Boost, run `php artisan boost:install` (or `php artisan boost:update --discover`) and
they will be picked up automatically.

When working on this repository, the same skills are exposed to Copilot, Claude Code, and Cursor through
`.github/skills/`, `.claude/skills/`, and `.cursor/skills/`, which symlink to `resources/boost/skills/`.
Edit the files under `resources/boost/skills/` only.

## Test cards

| Card Number | Expiry Date | PIN | Status |
| ---------------- |:------------| :---- | :------------ |
| 5111111111111118 | 01/39       | 100 | CAPTURED |
| 8888880000000002 | 05/23       | 100 | NOT CAPTURED |

## Contributing

Thank you for considering contributing to Cashier!

## License

Laravel Cashier-tap is open-sourced software licensed under the [MIT license](LICENSE.md).

[ico-version]: https://img.shields.io/packagist/v/asciisd/cashier-tap.svg?style=flat

[ico-license]: https://img.shields.io/github/license/asciisd/cashier-tap?style=flat

[ico-downloads]: https://img.shields.io/packagist/dt/asciisd/cashier-tap.svg?style=flat

[ico-issues]: https://img.shields.io/github/issues/asciisd/cashier-tap?style=flat

[ico-fork]: https://img.shields.io/github/forks/asciisd/cashier-tap?style=flat

[ico-stars]: https://img.shields.io/github/stars/asciisd/cashier-tap?style=flat

[link-packagist]: https://packagist.org/packages/asciisd/cashier-tap

[link-downloads]: https://packagist.org/packages/asciisd/cashier-tap

[link-author]: https://github.com/aemaddin

[link-contributors]: ../../contributors

[link-tap]: https://tap.company


[link-composer]: http://getcomposer.org/
