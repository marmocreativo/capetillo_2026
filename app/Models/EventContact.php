<?php

namespace App\Models;

use App\Models\Concerns\HasReadStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventContact extends Model
{
    use HasFactory, HasReadStatus;

    protected $table = 'event_contacts';

    protected $fillable = [
        'event_id',
        'name',
        'email',
        'phone',
        'fecha_aproximada',
        'message',
        'status',
    ];

    protected $casts = [
        'fecha_aproximada' => 'date',
    ];

    public const STATUSES = [
        'contacto_inicial' => 'Contacto inicial',
        'procesando' => 'Procesando',
        'en_espera_cotizacion' => 'En espera de cotización',
        'venta_no_concluida' => 'Venta no concluida',
        'cotizacion_completa' => 'Cotización completa',
        'contrato_cerrado' => 'Contrato cerrado',
        'contrato_pagado' => 'Contrato pagado',
    ];

    /** Correos enviados a este contacto (con su pixel de rastreo). */
    public function emailPixels(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Models\EmailPixel::class, 'related')->latest();
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}