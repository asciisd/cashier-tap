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
     *
     * @return void
     */
    public function handle()
    {
        $this->comment('Publishing Cashier Service Provider...');
        $this->callSilent('vendor:publish', ['--tag' => 'cashier-provider']);

        $this->comment('Publishing Cashier Views...');
        $this->callSilent('vendor:publish', ['--tag' => 'cashier-views']);

        $this->comment('Publishing Cashier Configuration...');
        $this->callSilent('vendor:publish', ['--tag' => 'cashier-config']);

        $this->registerCashierServiceProvider();

        $this->info('Cashier scaffolding installed successfully.');
    }

    /**
     * Register the Cashier service provider with the application.
     *
     * @return void
     */
    protected function registerCashierServiceProvider()
    {
        $namespace = Str::replaceLast('\\', '', $this->laravel->getNamespace());

        $provider = $namespace.'\Providers\CashierServiceProvider';

        file_put_contents(app_path('Providers/CashierServiceProvider.php'), str_replace(
            "namespace App\Providers;",
            "namespace {$namespace}\Providers;",
            file_get_contents(app_path('Providers/CashierServiceProvider.php'))
        ));

        ServiceProvider::addProviderToBootstrapFile($provider);
    }
}
