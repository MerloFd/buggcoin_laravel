<?php

use Illuminate\Support\Facades\Schedule;

// Meu Pluggy refreshes every 24 hours; every 4 hours picks a change up within the day.
Schedule::command('bank:sync')->everyFourHours()->withoutOverlapping();
