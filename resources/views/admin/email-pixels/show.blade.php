@extends('layouts.admin')

@section('admin-content')
@php
    $related = $pixel->related;
    $relatedUrl = match (true) {
        $related instanceof \App\Models\ContactMessage => route('admin.contact-messages.edit', $related),
        $related instanceof \App\Models\EventContact => route('admin.event-contacts.show', $related),
        default => null,
    };
    $kindLabels = ['direct' => ['Directa', 'badge-success'], 'proxy' => ['Vía proxy', 'badge-warning'], 'automated' => ['Automática', 'badge-ghost']];
    $deviceLabels = ['mobile' => 'Móvil', 'tablet' => 'Tablet', 'desktop' => 'Computadora', 'unknown' => 'Dispositivo desconocido'];

    $isInternal = fn ($o) => $o->ip && in_array($o->ip, $internalIps, true);
    $realOpens = $opens->reject($isInternal);
    $testOpens = $opens->filter($isInternal);
    $realCount = max($realOpens->count(), $pixel->opens_count - $testOpens->count());
    $firstReal = $realOpens->sortBy('opened_at')->first();
    $lastReal = $realOpens->sortByDesc('opened_at')->first();
@endphp

<div class="mb-4">
    <a href="{{ route('admin.email-pixels.index') }}" class="text-sm link link-hover">← Correos enviados</a>
    <h1 class="text-2xl font-bold mt-1">{{ $pixel->subject ?: '(sin asunto)' }}</h1>
</div>

@if (session('status'))
    <div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>
@endif

{{-- Estado en una frase --}}
<div class="card mb-4">
    <div class="card-body gap-1">
        @if ($realCount > 0)
            <p class="text-2xl font-bold text-success">✓ El correo fue abierto</p>
            <p class="text-sm">
                @if ($firstReal) Primera vez: <strong>{{ $firstReal->opened_at->format('d/m/Y H:i') }}</strong>. @endif
                @if ($realCount > 1 && $lastReal) Última vez: <strong>{{ $lastReal->opened_at->format('d/m/Y H:i') }}</strong> ({{ $realCount }} aperturas). @endif
            </p>
            <p class="text-xs opacity-60">Esto confirma que el correo llegó a la bandeja del destinatario.</p>
        @elseif ($testOpens->count() > 0)
            <p class="text-2xl font-bold text-info">Solo se ha abierto en pruebas</p>
            <p class="text-sm">Las aperturas registradas vienen de tus propias conexiones; el destinatario aún no lo abre.</p>
        @elseif ($pixel->isManual())
            <p class="text-2xl font-bold">Todavía sin abrir</p>
            <p class="text-sm opacity-70">Este correo se envía desde fuera del sistema. En cuanto el destinatario lo abra aparecerá aquí.</p>
        @elseif ($pixel->sent_at)
            <p class="text-2xl font-bold">Enviado, aún sin abrir</p>
            <p class="text-sm">El sistema lo envió el <strong>{{ $pixel->sent_at->format('d/m/Y H:i') }}</strong>. Todavía no hay registro de que se abriera.</p>
            <p class="text-xs opacity-60">Que no aparezca como abierto no significa que no llegó: algunos programas de correo bloquean las imágenes y la apertura no se registra.</p>
        @else
            <p class="text-2xl font-bold text-warning">Envío sin confirmar</p>
            <p class="text-sm">El servidor de correo no confirmó que el mensaje saliera. Conviene revisar la configuración de correo.</p>
        @endif
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    {{-- Datos del correo --}}
    <div class="card"><div class="card-body gap-2 text-sm">
        <h2 class="font-semibold mb-1">Datos del correo</h2>
        @foreach (array_filter([
            ['De', trim(($pixel->from_name ? $pixel->from_name . ' ' : '') . ($pixel->from_email ? '<' . $pixel->from_email . '>' : ''))],
            ['Para', \App\Models\EmailPixel::formatAddresses($pixel->to)],
            ['CC', \App\Models\EmailPixel::formatAddresses($pixel->cc)],
            ['Fecha', ($pixel->sent_at ?? $pixel->created_at)->format('d/m/Y H:i')],
        ], fn ($row) => $row[1] !== '') as [$label, $value])
            <div class="flex gap-3">
                <span class="opacity-60 w-16 shrink-0">{{ $label }}</span>
                <span class="break-words min-w-0">{{ $value }}</span>
            </div>
        @endforeach
        @if ($relatedUrl)
            <div class="flex gap-3">
                <span class="opacity-60 w-16 shrink-0">Contacto</span>
                <a href="{{ $relatedUrl }}" class="link link-primary">{{ $related->name ?? 'Ver contacto' }}</a>
            </div>
        @endif
        @if ($pixel->notes)
            <div class="flex gap-3"><span class="opacity-60 w-16 shrink-0">Notas</span><span class="whitespace-pre-line">{{ $pixel->notes }}</span></div>
        @endif
        @if ($pixel->bcc && count($pixel->bcc))
            <p class="text-xs text-warning mt-2">Este correo también se envió con copia oculta: no se puede saber cuál de los destinatarios lo abrió.</p>
        @endif
    </div></div>

    {{-- Aperturas, en lista simple --}}
    <div class="card"><div class="card-body gap-2 text-sm">
        <h2 class="font-semibold mb-1">Aperturas</h2>
        @forelse ($opens as $open)
            <div class="flex items-center justify-between gap-3 py-1 border-b border-white/5 last:border-0">
                <span>{{ $open->opened_at->format('d/m/Y H:i') }}</span>
                <span class="text-xs opacity-70 text-right">
                    {{ $deviceLabels[$open->device] ?? '—' }}@if ($open->browser) · {{ $open->browser }}@endif
                    @if ($isInternal($open)) <span class="badge badge-xs badge-info ml-1">prueba</span> @endif
                </span>
            </div>
        @empty
            <p class="opacity-60">Todavía no hay aperturas.</p>
        @endforelse
        @if ($pixel->opens_count > $opens->count())
            <p class="text-xs opacity-60">Se muestran {{ $opens->count() }} de {{ number_format($pixel->opens_count) }}.</p>
        @endif
    </div></div>
</div>

{{-- Pixel manual: es la acción principal de estos registros --}}
@if ($pixel->isManual())
    <div class="card mb-4"><div class="card-body gap-2">
        <h2 class="font-semibold">Código para tu correo</h2>
        <p class="text-xs opacity-60">Pega este código dentro del HTML del correo (al final del cuerpo). Para que cuente, el destinatario debe cargar las imágenes.</p>
        <textarea id="pixel-snippet" readonly rows="3" class="textarea textarea-bordered w-full font-mono text-xs">{{ $pixel->snippet() }}</textarea>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-primary" id="copy-snippet">Copiar código</button>
            <button type="button" class="btn btn-sm" id="copy-url" data-url="{{ $pixel->url() }}">Copiar solo la dirección</button>
            <span id="copy-feedback" class="text-xs text-success self-center hidden">¡Copiado!</span>
        </div>
        <details class="text-xs opacity-80 mt-2">
            <summary class="cursor-pointer">¿Cómo lo uso en Gmail u Outlook?</summary>
            <ul class="list-disc list-inside mt-1 space-y-1">
                <li>Los editores normales no aceptan HTML: pega la dirección como <em>imagen desde web</em> (Insertar imagen → Dirección web).</li>
                <li>La forma más fiable es enviar desde un programa que acepte HTML (por ejemplo Thunderbird con “Insertar HTML”).</li>
            </ul>
        </details>
    </div></div>
@endif

{{-- Detalles técnicos (plegado) --}}
<details class="card mb-4">
    <summary class="card-body py-4 cursor-pointer font-semibold">Detalles técnicos</summary>
    <div class="card-body pt-0 gap-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1 text-xs opacity-80">
            <span>CCO: {{ \App\Models\EmailPixel::formatAddresses($pixel->bcc) ?: '—' }}</span>
            <span>Responder a: {{ \App\Models\EmailPixel::formatAddresses($pixel->reply_to) ?: '—' }}</span>
            <span>Origen: {{ $pixel->isManual() ? 'Manual' . ($pixel->creator ? ' · ' . $pixel->creator->name : '') : 'Automático' . ($pixel->mailable ? ' · ' . class_basename($pixel->mailable) : '') }}</span>
            <span>Registrado: {{ $pixel->created_at->format('d/m/Y H:i') }}</span>
            <span>Tu conexión actual: <code>{{ $currentIp }}</code> · <a href="{{ route('admin.email-pixels.index') }}#ips" class="link">administrar</a></span>
        </div>

        @unless ($pixel->isManual())
            <div>
                <p class="text-xs opacity-60 mb-1">Pixel agregado automáticamente a este correo:</p>
                <textarea readonly rows="2" class="textarea textarea-bordered w-full font-mono text-xs">{{ $pixel->snippet() }}</textarea>
            </div>
        @endunless

        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead>
                    <tr><th>Fecha y hora</th><th>IP</th><th>Dispositivo</th><th>Sistema</th><th>Navegador</th><th>Tipo</th></tr>
                </thead>
                <tbody>
                    @forelse ($opens as $open)
                        <tr title="{{ $open->user_agent }}">
                            <td class="whitespace-nowrap text-xs">{{ $open->opened_at->format('d/m/Y H:i:s') }}</td>
                            <td class="text-xs font-mono">{{ $open->ip ?: '—' }}</td>
                            <td class="text-xs">{{ $deviceLabels[$open->device] ?? '—' }}</td>
                            <td class="text-xs">{{ $open->os ?: '—' }}</td>
                            <td class="text-xs">{{ $open->browser ?: '—' }}</td>
                            <td class="text-xs">
                                @if ($isInternal($open))
                                    <span class="badge badge-xs badge-info">Prueba (IP interna)</span>
                                @else
                                    <span class="badge badge-xs {{ $kindLabels[$open->kind][1] ?? 'badge-ghost' }}">{{ $kindLabels[$open->kind][0] ?? $open->kind }}</span>
                                @endif
                                @if ($open->note) <span class="block opacity-60 max-w-xs whitespace-normal">{{ $open->note }}</span> @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center py-4 opacity-60">Sin aperturas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="text-xs opacity-50">
            «Directa»: la imagen la cargó el programa del destinatario. «Vía proxy» (Gmail, Apple Mail…): la IP y el dispositivo son del servicio, no de la persona.
            «Automática»: probable escáner o robot.
        </p>

        <form method="POST" action="{{ route('admin.email-pixels.destroy', $pixel) }}" onsubmit="return confirm('¿Eliminar este registro y todas sus aperturas?');">
            @csrf @method('DELETE')
            <button class="btn btn-sm btn-outline btn-error">Eliminar registro</button>
        </form>
    </div>
</details>

<script>
(function () {
    const snippet = document.getElementById('pixel-snippet');
    if (!snippet) return;
    const feedback = document.getElementById('copy-feedback');
    function copy(text) {
        const done = () => { feedback.classList.remove('hidden'); setTimeout(() => feedback.classList.add('hidden'), 1800); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            snippet.select(); document.execCommand('copy'); done();
        }
    }
    document.getElementById('copy-snippet').addEventListener('click', () => copy(snippet.value));
    document.getElementById('copy-url').addEventListener('click', e => copy(e.currentTarget.dataset.url));
})();
</script>
@endsection
