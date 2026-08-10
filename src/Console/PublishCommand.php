<?php

namespace Asciisd\Cashier\Console;

use Illuminate\Console\Command;

class PublishCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cashier:publish';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Publish all of the Cashier resources';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->call('vendor:publish', [
            '--tag' => 'cashier-assets',
            '--force' => true,
        ]);

        return self::SUCCESS;
    }
}
