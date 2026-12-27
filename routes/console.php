<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('orders:no-reply')->everyFiveMinutes()->withoutOverlapping();
