<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('automations:recover')->everyMinute()->withoutOverlapping();
Schedule::command('stores:send')->everyMinute()->withoutOverlapping();
Schedule::command('stores:send --clean')->dailyAt('03:30');
Schedule::command('couriers:ask')->everyMinute()->withoutOverlapping();
Schedule::command('couriers:ask --check')->dailyAt('04:00')->withoutOverlapping();
