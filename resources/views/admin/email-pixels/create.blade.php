@extends('layouts.admin')

@section('admin-content')
<div class="mb-4">
    <a href="{{ route('admin.email-pixels.index') }}" class="text-sm link link-hover">← Rastreo de correos</a>
    <h1 class="text-2xl font-bold mt-1">Generar pixel manual</h1>
    <p class="text-sm opacity-60">Para correos que envías desde fuera del sistema (Gmail, Outlook…). Registra los datos del correo y pega el código en su HTML.</p>
</div>

@if ($errors->any())
    <div class="alert alert-error mb-4 text-sm">
        <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ route('admin.email-pixels.store') }}" class="card max-w-3xl">
    @csrf
    <div class="card-body gap-4">

        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium">Asunto o referencia *</span>
            <input type="text" name="subject" value="{{ old('subject') }}" required maxlength="255" class="input input-bordered w-full" placeholder="Ej. Cotización boda García – Grupo Legítimo">
        </label>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">Remitente (correo)</span>
                <input type="email" name="from_email" value="{{ old('from_email') }}" class="input input-bordered w-full" placeholder="ventas@capetilloproducciones.mx">
            </label>
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">Remitente (nombre)</span>
                <input type="text" name="from_name" value="{{ old('from_name') }}" class="input input-bordered w-full">
            </label>
        </div>

        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium">Para *</span>
            <textarea name="to" rows="2" required class="textarea textarea-bordered w-full" placeholder="cliente@correo.com, Otra Persona <otra@correo.com>">{{ old('to') }}</textarea>
            <span class="text-xs opacity-60">Separa varios con coma, punto y coma o salto de línea.</span>
        </label>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">CC</span>
                <textarea name="cc" rows="2" class="textarea textarea-bordered w-full">{{ old('cc') }}</textarea>
            </label>
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">CCO</span>
                <textarea name="bcc" rows="2" class="textarea textarea-bordered w-full">{{ old('bcc') }}</textarea>
            </label>
        </div>

        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium">Notas</span>
            <textarea name="notes" rows="2" class="textarea textarea-bordered w-full" placeholder="Opcional: contexto interno">{{ old('notes') }}</textarea>
        </label>

        <div class="flex gap-2">
            <button type="submit" class="btn btn-primary">Generar pixel</button>
            <a href="{{ route('admin.email-pixels.index') }}" class="btn btn-ghost">Cancelar</a>
        </div>
    </div>
</form>
@endsection
