<?php

namespace App\Console\Commands;

use App\Models\Seller;
use Database\Seeders\FakeOrders;
use Illuminate\Console\Command;

class FakeOrdersCommand extends Command
{
    protected $signature = 'demo:orders {email : The seller\'s account} {count=1000}';

    protected $description = 'Add finished fake orders to an account, in development only, to try the screens with many orders';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Only in development.');

            return self::FAILURE;
        }
        $count = max(1, min(10_000, (int) $this->argument('count')));
        FakeOrders::create(Seller::where('email', $this->argument('email'))->firstOrFail(), $count);
        $this->info("$count fake orders added.");

        return self::SUCCESS;
    }
}
