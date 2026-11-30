<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailPixelOpen extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'email_pixel_id', 'opened_at', 'ip', 'user_agent', 'device', 'os', 'browser', 'kind', 'note',
    ];

    protected $casts = ['opened_at' => 'datetime'];

    /** Elimina el detalle (IP, navegador) de aperturas anteriores a N días. Devuelve cuántas borró. */
    public static function prune(int $days): int
    {
        return static::where('opened_at', '<', now()->subDays($days))->delete();
    }

    public function pixel(): BelongsTo
    {
        return $this->belongsTo(EmailPixel::class, 'email_pixel_id');
    }
}
