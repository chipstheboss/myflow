<?php

namespace App\Automations;

use Carbon\CarbonInterface;

class QuietHours
{
    /** When a customer may next receive a message, or null if it is now. */
    public static function until(CarbonInterface $now): ?CarbonInterface
    {
        [$from, $to] = config('myflow.quiet_hours');
        $local = $now->toImmutable()->setTimezone(config('myflow.timezone'));

        return match (true) {
            $local->hour >= $from => $local->addDay()->setTime($to, 0)->utc(),
            $local->hour < $to => $local->setTime($to, 0)->utc(),
            default => null,
        };
    }
}
