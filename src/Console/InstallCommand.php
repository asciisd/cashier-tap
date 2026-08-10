<?php

namespace Asciisd\Cashier\Console;

use Illuminate\Console\Command;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class InstallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cashier:install';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Install all of the Cashier resources';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->comment('Publishing Cashier Service Provider...');
        $this->callSilent('vendor:publish', ['--tag' => 'cashier-provider']);

        $this->comment('Publishing Cashier Views...');
        $this->callSilent('vendor:publish', ['--tag' => 'cashier-views']);

        $this->comment('Publishing Cashier Configuration...');
        $this->callSilent('vendor:publish', ['--tag' => 'cashier-config']);

        if (! $this->registerCashierServiceProvider()) {
            return self::FAILURE;
        }

        $this->info('Cashier scaffolding installed successfully.');

        return self::SUCCESS;
    }

    /**
     * Register the Cashier service provider with the application.
     */
    protected function registerCashierServiceProvider(): bool
    {
        $path = app_path('Providers/CashierServiceProvider.php');

        if (! file_exists($path)) {
            $this->error("Unable to locate [{$path}]. Publish the 'cashier-provider' tag and try again.");

            return false;
        }

        $namespace = Str::replaceLast('\\', '', $this->laravel->getNamespace());

        $provider = $namespace.'\Providers\CashierServiceProvider';

        file_put_contents($path, str_replace(
            'namespace App\Providers;',
            "namespace {$namespace}\Providers;",
            file_get_contents($path)
        ));

        ServiceProvider::addProviderToBootstrapFile($provider);

        return true;
    }
}
