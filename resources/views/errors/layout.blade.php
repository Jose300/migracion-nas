<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <title>@yield('code') - @yield('title') | {{ config('app.name', 'ABAE') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta17/dist/css/tabler.min.css" rel="stylesheet"/>
    <link href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.44.0/tabler-icons.min.css" rel="stylesheet"/>
    <style>
        body { background-color: #f4f6fa; }
        .error-logo, .error-logo * { overflow: visible !important; max-height: none !important; }
        .error-logo img, .error-logo svg { max-height: 110px !important; height: auto !important; width: auto !important; object-fit: contain !important; }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">
    <div class="page page-center flex-fill">
        <div class="container-tight py-4">
            <div class="card card-md shadow-sm border-0">
                <div class="card-body text-center py-5 px-4">
                    <div class="text-center mb-4 error-logo">
                        @include('components.logo', ['type' => 'navbar'])
                    </div>
                    <div class="display-3 fw-bold text-primary mb-2">@yield('code')</div>
                    <h1 class="h2 mb-2">@yield('title')</h1>
                    <p class="text-muted mb-4">@yield('message')</p>
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        @yield('actions')
                    </div>
                </div>
            </div>
            <div class="text-center text-muted small mt-3">
                &copy; {{ date('Y') }} ABAE — Agencia Bolivariana para Actividades Espaciales
            </div>
        </div>
    </div>
</body>
</html>
