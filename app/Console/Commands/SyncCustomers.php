<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\CustomerSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Registers in Banij every account that has no record there yet (D53): the
 * accounts made before 1.4.7, and any made while Banij could not be reached.
 * An account that has its record is left alone, so this is safe to run again
 * and again. A Banij that keeps refusing stops the run early; the next run
 * picks up where it stopped.
 */
#[Signature('storefront:sync-customers {--limit=500 : The most accounts to register in one run}')]
#[Description('Register in Banij the customer accounts that have no Banij customer record yet')]
class SyncCustomers extends Command
{
    private const GIVE_UP_AFTER = 3;

    public function handle(CustomerSync $sync): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $registered = 0;
        $failed = 0;
        $inARow = 0;

        $waiting = Customer::query()->whereNull('banij_customer_id')->orderBy('id')->limit($limit)->get();

        foreach ($waiting as $customer) {
            if ($sync->ensure($customer) !== null) {
                $registered++;
                $inARow = 0;

                continue;
            }

            $failed++;

            if (++$inARow >= self::GIVE_UP_AFTER) {
                $this->warn('Banij refused '.self::GIVE_UP_AFTER.' accounts in a row; stopping for now.');

                break;
            }
        }

        $this->line(str_pad('registered', 20).$registered);
        $this->line(str_pad('not registered', 20).$failed);
        $this->line(str_pad('still waiting', 20).Customer::query()->whereNull('banij_customer_id')->count());

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
