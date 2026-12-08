@extends('layouts.app')

@section('title', 'Confirmación de Archivos - Synology vs Inspur')

@section('content')
<div class="page-header d-print-none mb-3">
    <div class="row align-items-center">
        <div class="col">
            <div class="page-pretitle">ALMACENAMIENTO & INFRAESTRUCTURA / AUDITORÍA DE VOLÚMENES</div>
            <h2 class="page-title">
                <i class="ti ti-folders me-2 text-primary"></i>Confirmación de Archivos por Volumen (Synology vs Inspur)
            </h2>
        </div>
        <div class="col-auto ms-auto d-print-none">
            <div class="btn-list">
                <a href="{{ route('nas-migracion.estadisticas.index') }}" class="btn btn-outline-warning">
                    <i class="ti ti-chart-bar me-1"></i> Estadísticas
                </a>
                @can('ejecutar-confirmacion-nas')
                <button type="button" id="btnScanVolume" class="btn btn-success">
                    <i class="ti ti-radar-2 me-1"></i> Escanear y Verificar con Inspur
                </button>
                @endcan
            </div>
        </div>
    </div>
</div>

{{-- Selector de Volumen --}}
<div class="card mb-3">
    <div class="card-body py-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-4">
                <label class="form-label fw-bold mb-1">Volumen de NAS Synology a Consultar / Escanear</label>
                <select id="selectVolume" class="form-select">
                    @foreach($volumes as $vKey => $vCfg)
                        <option value="{{ $vKey }}" {{ $selectedVolume === $vKey ? 'selected' : '' }}>
                            {{ $vCfg['label'] }} — {{ $vCfg['path'] }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold mb-1">Directorio / Subcarpeta</label>
                <select id="selectTopSubfolder" class="form-select">
                    <option value="all">Todas las Subcarpetas (General)</option>
                    @if($selectedVolume === 'volume2')
                        <option value="Respaldo RAWDATA/VRSS2" {{ request('subfolder') === 'Respaldo RAWDATA/VRSS2' ? 'selected' : '' }}>
                            Respaldo RAWDATA/VRSS2 (Todos 2019-2024)
                        </option>
                    @endif
                    @foreach($subfolders as $sub)
                        <option value="{{ $sub }}" {{ request('subfolder') === $sub ? 'selected' : '' }}>{{ $sub }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">
                    <div><strong>Ruta seleccionada:</strong> <code>{{ $volumes[$selectedVolume]['path'] }}</code></div>
                    <div>
                        <strong>Último escaneo guardado en BD:</strong>
                        {{ $lastScannedAt ? \Carbon\Carbon::parse($lastScannedAt)->format('d/m/Y H:i:s') : 'Sin escaneos registrados aún para este volumen' }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Tarjetas de Resumen --}}
<div class="row row-cards mb-3">
    <div class="col-sm-6 col-lg-3">
        <div class="card card-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-auto">
                        <span class="bg-primary text-white avatar"><i class="ti ti-database"></i></span>
                    </div>
                    <div class="col">
                        <div class="font-weight-medium fs-3 fw-bold">{{ number_format($totalSynology) }}</div>
                        <div class="text-muted small">ÓRBITAS EN SYNOLOGY ({{ number_format($totalSynologyBytes / (1024*1024*1024), 2) }} GB)</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card card-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-auto">
                        <span class="bg-success text-white avatar"><i class="ti ti-check"></i></span>
                    </div>
                    <div class="col">
                        <div class="font-weight-medium fs-3 fw-bold text-success">{{ number_format($totalIdentical) }}</div>
                        <div class="text-muted small">COPIADAS EN INSPUR (IDÉNTICAS)</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card card-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-auto">
                        <span class="bg-warning text-white avatar"><i class="ti ti-alert-triangle"></i></span>
                    </div>
                    <div class="col">
                        <div class="font-weight-medium fs-3 fw-bold text-warning">{{ number_format($totalMismatch) }}</div>
                        <div class="text-muted small">DISCREPANCIA DE TAMAÑO / ARCHIVOS</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card card-sm">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-auto">
                        <span class="bg-danger text-white avatar"><i class="ti ti-x"></i></span>
                    </div>
                    <div class="col">
                        <div class="font-weight-medium fs-3 fw-bold text-danger">{{ number_format($totalMissing) }}</div>
                        <div class="text-muted small">FALTANTES EN NAS INSPUR</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Tarjeta con Gráfico de Torta: Porcentaje Copiado, Discrepancia y Faltante --}}
@php
    $pctCopied = $totalSynology > 0 ? round(($totalIdentical / $totalSynology) * 100, 2) : 0;
    $pctMismatch = $totalSynology > 0 ? round(($totalMismatch / $totalSynology) * 100, 2) : 0;
    $pctMissing = $totalSynology > 0 ? round(($totalMissing / $totalSynology) * 100, 2) : 0;
@endphp
<div class="card mb-3">
    <div class="card-header">
        <h3 class="card-title"><i class="ti ti-chart-pie me-2 text-primary"></i>Progreso General de Migración ({{ $volumes[$selectedVolume]['label'] }})</h3>
    </div>
    <div class="card-body">
        <div class="row align-items-center">
            <div class="col-md-5 d-flex justify-content-center">
                <div id="chartVolumePie" style="min-height: 250px; width: 100%; max-width: 340px;"></div>
            </div>
            <div class="col-md-7">
                <div class="row g-3">
                    <div class="col-sm-4">
                        <div class="p-3 border rounded bg-success-lt">
                            <div class="text-muted small fw-bold">COPIADAS EN INSPUR</div>
                            <div class="fs-2 fw-bold text-success">{{ $pctCopied }}%</div>
                            <div class="small text-muted">{{ number_format($totalIdentical) }} de {{ number_format($totalSynology) }} órbitas</div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="p-3 border rounded bg-warning-lt">
                            <div class="text-muted small fw-bold">CON DISCREPANCIA</div>
                            <div class="fs-2 fw-bold text-warning">{{ $pctMismatch }}%</div>
                            <div class="small text-muted">{{ number_format($totalMismatch) }} de {{ number_format($totalSynology) }} órbitas</div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="p-3 border rounded bg-danger-lt">
                            <div class="text-muted small fw-bold">FALTANTES EN INSPUR</div>
                            <div class="fs-2 fw-bold text-danger">{{ $pctMissing }}%</div>
                            <div class="small text-muted">{{ number_format($totalMissing) }} de {{ number_format($totalSynology) }} órbitas</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Tabla Comparativa: NAS SYNOLOGY vs NAS INSPUR --}}
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="ti ti-list-check me-2"></i>Listado Comparativo de Órbitas por Subcarpeta</h3>
    </div>
    <div class="card-body border-bottom py-3">
        <form method="GET" action="{{ route('nas-migracion.confirmacion.index') }}" id="filterForm" class="row g-2 align-items-center">
            <input type="hidden" name="volume" value="{{ $selectedVolume }}">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Buscar por nombre de órbita..." value="{{ request('search') }}">
            </div>
            <div class="col-md-3">
                <select name="subfolder" class="form-select" onchange="this.form.submit()">
                    <option value="all">Todas las Subcarpetas</option>
                    @if($selectedVolume === 'volume2')
                        <option value="Respaldo RAWDATA/VRSS2" {{ request('subfolder') === 'Respaldo RAWDATA/VRSS2' ? 'selected' : '' }}>
                            Respaldo RAWDATA/VRSS2 (Todos 2019-2024)
                        </option>
                    @endif
                    @foreach($subfolders as $sub)
                        <option value="{{ $sub }}" {{ request('subfolder') === $sub ? 'selected' : '' }}>{{ $sub }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="all">Todos los Estados</option>
                    <option value="identical" {{ request('status') === 'identical' ? 'selected' : '' }}>Copiada OK (Idéntica)</option>
                    <option value="size_mismatch" {{ request('status') === 'size_mismatch' ? 'selected' : '' }}>Discrepancia de Tamaño</option>
                    <option value="missing_in_inspur" {{ request('status') === 'missing_in_inspur' ? 'selected' : '' }}>Faltante en Inspur</option>
                </select>
            </div>
            <div class="col-md-2 text-end">
                @if(request()->anyFilled(['search', 'subfolder', 'status']))
                    <a href="{{ route('nas-migracion.confirmacion.index', ['volume' => $selectedVolume]) }}" class="btn btn-danger w-100">
                        <i class="ti ti-x me-1"></i> Limpiar
                    </a>
                @endif
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Subcarpeta</th>
                    <th>NAS SYNOLOGY (Origen)</th>
                    <th>NAS INSPUR (Destino)</th>
                    <th>Estado de Cotejo</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orbits as $item)
                <tr>
                    <td><span class="badge bg-azure-lt">{{ $item->subfolder }}</span></td>
                    <td>
                        <div class="fw-bold text-primary">{{ $item->orbit_name }}</div>
                        <div class="text-muted small">
                            {{ number_format($item->synology_files_count) }} archivos •
                            <strong>{{ number_format($item->synology_size_bytes / (1024*1024*1024), 4) }} GB</strong>
                        </div>
                    </td>
                    <td>
                        @if($item->exists_in_inspur)
                            <div class="fw-bold text-success">{{ $item->inspur_path }}</div>
                            <div class="text-muted small">
                                {{ number_format($item->inspur_files_count) }} archivos •
                                <strong>{{ number_format($item->inspur_size_bytes / (1024*1024*1024), 4) }} GB</strong>
                            </div>
                        @else
                            <span class="text-danger fw-bold"><i class="ti ti-alert-circle me-1"></i>No encontrada en Inspur</span>
                        @endif
                    </td>
                    <td>
                        @if($item->status === 'identical')
                            <span class="badge bg-success text-white"><i class="ti ti-check me-1"></i>Copiada OK</span>
                        @elseif($item->status === 'size_mismatch')
                            <span class="badge bg-warning text-white"><i class="ti ti-alert-triangle me-1"></i>Tamaño distinto</span>
                        @else
                            <span class="badge bg-danger text-white"><i class="ti ti-x me-1"></i>Faltante en Inspur</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="text-center py-4 text-muted">
                        No hay órbitas registradas para este volumen. Haz clic en <strong>"Escanear y Verificar con Inspur"</strong> para consultar Synology e Inspur.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($orbits->hasPages())
    <div class="card-footer d-flex align-items-center justify-content-between">
        <p class="m-0 text-muted small">
            Mostrando <strong>{{ $orbits->firstItem() }}</strong> a <strong>{{ $orbits->lastItem() }}</strong> de <strong>{{ $orbits->total() }}</strong> registros
        </p>
        <div class="m-0">
            {{ $orbits->onEachSide(1)->links('pagination::bootstrap-5') }}
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pieEl = document.getElementById('chartVolumePie');
    if (pieEl && typeof ApexCharts !== 'undefined') {
        const totalSyn = {{ (int) $totalSynology }};
        const copiedVal = {{ (int) $totalIdentical }};
        const mismatchVal = {{ (int) $totalMismatch }};
        const missingVal = {{ (int) $totalMissing }};
        if (totalSyn > 0) {
            new ApexCharts(pieEl, {
                chart: { type: 'pie', height: 250 },
                series: [copiedVal, mismatchVal, missingVal],
                labels: ['Copiadas en Inspur', 'Con Discrepancia', 'Faltantes en Inspur'],
                colors: ['#05A1F5', '#f59f00', '#F52605'],
                legend: { position: 'bottom' },
                dataLabels: {
                    enabled: true,
                    formatter: function (val) { return val.toFixed(1) + '%'; }
                }
            }).render();
        } else {
            pieEl.innerHTML = '<div class="text-muted text-center py-5">Sin datos escaneados aún</div>';
        }
    }

    const selectVolume = document.getElementById('selectVolume');
    const selectTopSubfolder = document.getElementById('selectTopSubfolder');
    const btnScan = document.getElementById('btnScanVolume');

    selectVolume?.addEventListener('change', function () {
        window.location.href = "{{ route('nas-migracion.confirmacion.index') }}?volume=" + encodeURIComponent(this.value);
    });

    selectTopSubfolder?.addEventListener('change', function () {
        const vol = selectVolume ? selectVolume.value : '{{ $selectedVolume }}';
        window.location.href = "{{ route('nas-migracion.confirmacion.index') }}?volume=" + encodeURIComponent(vol) + "&subfolder=" + encodeURIComponent(this.value);
    });

    btnScan?.addEventListener('click', function () {
        const volume = selectVolume.value;
        Swal.fire({
            title: '¿Escanear volumen y verificar con Inspur?',
            text: 'Se escanearán las subcarpetas y órbitas del volumen seleccionado en Synology y se cotejarán por nombre y tamaño con la NAS Inspur.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Sí, escanear ahora',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#2fb344',
            cancelButtonColor: '#d63939',
        }).then((result) => {
            if (!result.isConfirmed) return;

            Swal.fire({
                title: 'Escaneando Synology e Inspur...',
                text: 'Esto puede tardar unos momentos dependiendo de la cantidad de órbitas. Por favor espera.',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            fetch("{{ route('nas-migracion.confirmacion.scan-volume') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ volume })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Escaneo completado',
                        text: `Se registraron y verificaron ${data.total} órbitas en base de datos.`,
                        confirmButtonColor: '#2fb344'
                    }).then(() => window.location.reload());
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error en el escaneo',
                        text: data.message || 'No se pudo completar el escaneo.',
                        confirmButtonColor: '#2fb344'
                    });
                }
            })
            .catch(() => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error de red',
                    text: 'Ocurrió un error al comunicarse con el servidor.',
                    confirmButtonColor: '#2fb344'
                });
            });
        });
    });
});
</script>
@endpush
