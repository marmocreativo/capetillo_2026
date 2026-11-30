<?php

namespace App\Console\Commands;

use App\Models\EmailPixelOpen;
use Illuminate\Console\Command;

class PruneEmailPixelOpens extends Command
{
    protected $signature = 'email-pixels:prune {--days=365 : Elimina el detalle de aperturas con más de N días}';

    protected $description = 'Borra IP y navegador de aperturas de correo antiguas (los contadores se conservan).';

    public function handle(): int
    {
        $days = max(7, (int) $this->option('days'));
        $deleted = EmailPixelOpen::prune($days);

        $this->info("Aperturas eliminadas (> {$days} días): {$deleted}");

        return self::SUCCESS;
    }
}
