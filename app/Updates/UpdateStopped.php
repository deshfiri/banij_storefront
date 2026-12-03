<?php

namespace App\Updates;

use RuntimeException;

/**
 * Why an update went no further. `state` is what Banij is told: `manual` and
 * `skipped` mean nothing is wrong with the version, only that this shop cannot
 * take it by itself; `failed` means something went wrong. The shop is as it was
 * in every case.
 */
final class UpdateStopped extends RuntimeException
{
    private function __construct(public readonly string $state, public readonly string $reason, public readonly string $detail)
    {
        parent::__construct(trim($reason.' '.$detail));
    }

    public static function manual(string $reason, string $detail = ''): self
    {
        return new self('manual', $reason, mb_substr($detail, 0, 300));
    }

    public static function skipped(string $reason, string $detail = ''): self
    {
        return new self('skipped', $reason, mb_substr($detail, 0, 300));
    }

    public static function failed(string $reason, string $detail = ''): self
    {
        return new self('failed', $reason, mb_substr($detail, 0, 300));
    }
}
