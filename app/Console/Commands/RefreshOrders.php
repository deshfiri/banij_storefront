<?php

namespace App\Console\Commands;

use App\Services\Orders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('storefront:refresh-orders {--limit=25 : At most this many orders a run}')]
#[Description('Read again from Banij the orders a webhook said had changed without saying how')]
class RefreshOrders extends Command
{
    public function handle(Orders $orders): int
    {
        $result = $orders->refreshDue(max(1, (int) $this->option('limit')));

        $this->line('refreshed '.$result['refreshed'].', still due '.$result['left']);

        return self::SUCCESS;
    }
}
