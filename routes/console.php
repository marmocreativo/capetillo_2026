<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Borra IP/navegador de aperturas de correo con más de un año (requiere el cron de Laravel o el botón del admin).
\Illuminate\Support\Facades\Schedule::command('email-pixels:prune')->daily();
