{{-- Aviso de la licencia (App\Support\Licencia): por vencer, gracia, restringido o solo lectura. No se puede cerrar. --}}
@php $avisoLicencia = \App\Support\Licencia::aviso(auth()->user()); @endphp
@if ($avisoLicencia)
    <div class="alert alert-soft-{{ $avisoLicencia['color'] }} d-flex align-items-start gap-3 py-3 mb-3" role="alert" id="aviso-licencia">
        <span class="fas {{ $avisoLicencia['color'] === 'danger' ? 'fa-lock' : 'fa-exclamation-triangle' }} fs-1 mt-1"></span>
        <div class="flex-1">
            <h5 class="mb-1 text-{{ $avisoLicencia['color'] }}">{{ $avisoLicencia['titulo'] }}</h5>
            <p class="mb-0 fs--1">{{ $avisoLicencia['texto'] }}</p>
            @if ($avisoLicencia['contacto'])
                <p class="mb-0 fs--1 mt-1"><strong>Para pagar o aclarar:</strong> {{ $avisoLicencia['contacto'] }}</p>
            @endif
        </div>
        @if ($avisoLicencia['enlace'])
            <a class="btn btn-{{ $avisoLicencia['color'] }} btn-sm text-nowrap" href="{{ $avisoLicencia['enlace'] }}" target="_blank" rel="noopener noreferrer">
                <span class="fas fa-credit-card me-1"></span>Pagar ahora
            </a>
        @endif
    </div>
@endif
