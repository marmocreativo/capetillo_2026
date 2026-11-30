{{-- Correos enviados a este contacto y si se abrieron. Uso: @include('admin.email-pixels._related', ['model' => $contactMessage]) --}}
@php($pixels = $model->emailPixels()->limit(10)->get())
@if ($pixels->isNotEmpty())
    <div class="card mt-4">
        <div class="card-body py-4 gap-2">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-sm">Correos enviados a este contacto</h3>
                <a href="{{ route('admin.email-pixels.index', ['search' => $model->email ?? '']) }}" class="text-xs link link-hover">Ver todos</a>
            </div>
            @foreach ($pixels as $pixel)
                <a href="{{ route('admin.email-pixels.show', $pixel) }}"
                   class="flex items-center justify-between gap-3 py-1.5 border-b border-white/5 last:border-0 hover:bg-primary/5 -mx-2 px-2 rounded-lg transition-colors">
                    <div class="min-w-0">
                        <p class="text-sm truncate">{{ $pixel->subject }}</p>
                        <p class="text-xs opacity-60">
                            {{ collect($pixel->to)->pluck('email')->implode(', ') }} ·
                            {{ ($pixel->sent_at ?? $pixel->created_at)->format('d/m/Y H:i') }}
                        </p>
                    </div>
                    @if ($pixel->opens_count > 0)
                        <span class="badge badge-primary badge-sm shrink-0" title="Primera apertura: {{ $pixel->first_opened_at?->format('d/m/Y H:i') }}">
                            ✓ Abierto · {{ $pixel->opens_count }}
                        </span>
                    @else
                        <span class="badge badge-ghost badge-sm shrink-0">Sin abrir</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>
@endif
