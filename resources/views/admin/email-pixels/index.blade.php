@extends('layouts.admin')

@section('admin-content')
@php
    $appUrl = (string) config('app.url');
    $badUrl = ! str_starts_with($appUrl, 'https://') || in_array(parse_url($appUrl, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);
@endphp

<div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold">Correos enviados</h1>
        <p class="text-sm opacity-60">Aquí puedes confirmar si los correos del sistema salieron y si el destinatario los abrió.</p>
    </div>
    <a href="{{ route('admin.email-pixels.create') }}" class="btn btn-sm">Rastrear un correo externo</a>
</div>

@if (session('status'))
    <div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>
@endif

@if ($badUrl)
    <div class="alert alert-warning mb-4 text-sm">
        <span>
            <strong>Falta configurar la dirección del sitio.</strong>
            Mientras no sea tu dominio con <code>https://</code> (ahora es <code>{{ $appUrl }}</code>), no se podrán registrar las aperturas.
        </span>
    </div>
@endif

{{-- Resumen --}}
<div class="grid grid-cols-3 gap-3 mb-4">
    @foreach ([
        ['Correos enviados', number_format($stats['total'])],
        ['Abiertos', number_format($stats['opened'])],
        ['Sin abrir', number_format($stats['unopened'])],
    ] as [$label, $value])
        <div class="card"><div class="card-body py-4">
            <p class="text-xs uppercase tracking-widest opacity-60">{{ $label }}</p>
            <p class="text-3xl font-bold text-primary leading-tight">{{ $value }}</p>
        </div></div>
    @endforeach
</div>

{{-- Filtros --}}
<form method="GET" class="flex flex-col sm:flex-row gap-2 mb-4">
    <input type="text" name="search" value="{{ request('search') }}" placeholder="Buscar por correo, nombre o asunto…" class="input input-bordered w-full sm:max-w-xs">
    <select name="status" class="select select-bordered">
        <option value="">Todos</option>
        <option value="opened" @selected(request('status') === 'opened')>Abiertos</option>
        <option value="unopened" @selected(request('status') === 'unopened')>Sin abrir</option>
        <option value="unsent" @selected(request('status') === 'unsent')>Envío sin confirmar</option>
    </select>
    <button type="submit" class="btn btn-primary">Buscar</button>
    @if (request()->hasAny(['search', 'source', 'status']))
        <a href="{{ route('admin.email-pixels.index') }}" class="btn btn-ghost">Limpiar</a>
    @endif
</form>

<div class="overflow-x-auto card">
    <table class="table">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Asunto</th>
                <th>Para</th>
                <th>Estado</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($pixels as $pixel)
                @php
                    $internal = (int) $pixel->internal_opens_count;
                    $real = max(0, $pixel->opens_count - $internal);
                @endphp
                <tr class="hover cursor-pointer" onclick="window.location='{{ route('admin.email-pixels.show', $pixel) }}'">
                    <td class="text-xs whitespace-nowrap">{{ $pixel->created_at->format('d/m/Y H:i') }}</td>
                    <td class="max-w-xs"><p class="font-medium truncate">{{ $pixel->subject ?: '(sin asunto)' }}</p></td>
                    <td class="text-xs max-w-[14rem] truncate" title="{{ \App\Models\EmailPixel::formatAddresses($pixel->to) }}">
                        {{ collect($pixel->to)->pluck('email')->take(2)->implode(', ') }}
                        @if (count($pixel->to ?? []) > 2) <span class="opacity-60">+{{ count($pixel->to) - 2 }}</span> @endif
                    </td>
                    <td class="whitespace-nowrap">
                        @if ($real > 0)
                            <span class="badge badge-success badge-sm">✓ Abierto</span>
                            <span class="block text-[10px] opacity-60">{{ $pixel->last_opened_at?->diffForHumans() }}</span>
                        @elseif ($internal > 0)
                            <span class="badge badge-info badge-sm">Abierto en pruebas</span>
                        @elseif ($pixel->isManual())
                            <span class="badge badge-ghost badge-sm">Sin abrir</span>
                        @elseif ($pixel->sent_at)
                            <span class="badge badge-ghost badge-sm">Enviado · sin abrir</span>
                        @else
                            <span class="badge badge-warning badge-sm" title="El servidor de correo no confirmó el envío">Envío sin confirmar</span>
                        @endif
                    </td>
                    <td class="text-right"><a href="{{ route('admin.email-pixels.show', $pixel) }}" class="btn btn-xs" onclick="event.stopPropagation()">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center py-8 opacity-60">Aún no hay correos registrados.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $pixels->links() }}</div>

<p class="text-xs opacity-50 mt-4">
    «Abierto» confirma que el correo llegó y se leyó. Si aparece «sin abrir» no siempre significa que no llegó: algunos programas de correo bloquean las imágenes y la apertura no se registra.
</p>

{{-- Ajustes avanzados (plegado) --}}
<details id="ajustes" class="card mt-6" {{ $errors->has('internal_ips') ? 'open' : '' }}>
    <summary class="card-body py-4 cursor-pointer font-semibold">Ajustes avanzados</summary>
    <div class="card-body pt-0 gap-4">
        <form method="POST" action="{{ route('admin.email-pixels.settings') }}" class="flex flex-col gap-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="enabled" value="1" class="toggle toggle-primary mt-0.5" {{ $enabled ? 'checked' : '' }}>
                    <span>
                        <span class="font-semibold block">Rastrear los correos nuevos</span>
                        <span class="text-xs opacity-60">Si lo apagas, los correos que se envíen desde ahora no se registrarán aquí.</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="recording" value="1" class="toggle toggle-primary mt-0.5" {{ $recording ? 'checked' : '' }}>
                    <span>
                        <span class="font-semibold block">Registrar aperturas</span>
                        <span class="text-xs opacity-60">Interruptor de emergencia: si lo apagas, dejan de guardarse las aperturas de todos los correos.</span>
                    </span>
                </label>
            </div>
            <div><button type="submit" class="btn btn-sm btn-primary">Guardar ajustes</button></div>
        </form>

        <div class="divider my-0"></div>

        {{-- IPs internas: tus pruebas --}}
        <form id="ips" method="POST" action="{{ route('admin.email-pixels.internal-ips') }}" class="flex flex-col gap-2 scroll-mt-24">
            @csrf
            <div>
                <span class="font-semibold block">Mis pruebas (IPs internas)</span>
                <span class="text-xs opacity-60">
                    Las aperturas desde estas conexiones se marcan como «prueba» para no confundirlas con las de tus clientes.
                    Tu conexión actual es <code class="text-primary">{{ $currentIp }}</code>
                    @if (in_array($currentIp, $savedIps, true)) <span class="text-success">(ya está en la lista)</span> @endif.
                </span>
            </div>
            <textarea name="internal_ips" rows="2" class="textarea textarea-bordered w-full font-mono text-xs" placeholder="Una IP por línea">{{ old('internal_ips', implode("\n", $savedIps)) }}</textarea>
            @error('internal_ips') <p class="text-error text-xs">{{ $message }}</p> @enderror
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn btn-sm btn-primary">Guardar lista</button>
                <button type="submit" name="add_current" value="1" class="btn btn-sm">Agregar mi conexión actual</button>
            </div>
        </form>

        <div class="divider my-0"></div>

        {{-- Privacidad --}}
        <div>
            <span class="font-semibold block">Privacidad</span>
            <p class="text-xs opacity-70">
                Cada apertura guarda la IP y el navegador de quien abre el correo (datos personales). Conviene mencionarlo en el Aviso de privacidad
                y borrar el detalle antiguo; los totales se conservan.
            </p>
            <form method="POST" action="{{ route('admin.email-pixels.prune') }}" class="flex items-end gap-2 mt-2"
                  onsubmit="return confirm('Se borrará el detalle (IP y navegador) de las aperturas más antiguas. ¿Continuar?');">
                @csrf
                <label class="flex flex-col gap-1 text-xs">
                    Borrar detalle con más de (días)
                    <input type="number" name="days" value="365" min="7" max="3650" class="input input-bordered input-sm w-32">
                </label>
                <button type="submit" class="btn btn-sm btn-outline btn-error">Borrar detalle antiguo</button>
            </form>
        </div>
    </div>
</details>

<script>
    // Abre «Ajustes avanzados» si llegas con el enlace #ips
    if (location.hash === '#ips') { document.getElementById('ajustes').open = true; }
</script>
@endsection
