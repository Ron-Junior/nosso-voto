<?php

namespace App\Listeners\Octane;

use App\Support\RequestTiming;
use Laravel\Octane\Events\RequestReceived;

class StartRequestTiming
{
    public function handle(RequestReceived $event): void
    {
        $event->sandbox->make(RequestTiming::class)->markStarted(microtime(true));
    }
}
