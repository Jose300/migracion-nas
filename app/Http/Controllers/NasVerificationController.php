<?php

namespace App\Http\Controllers;

use App\Models\NasFileVerification;
use App\Models\NasFileVerificationItem;
use App\Models\NasMigrationTask;
use App\Models\NasVolumeOrbit;
use App\Services\NasVerificationService;
use App\Services\NasVolumeVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NasVerificationController extends Controller
{
    public function __construct(
        protected NasVerificationService $verificationService,
        protected NasVolumeVerificationService $volumeVerificationService
    ) {}

    /**
     * Panel principal de confirmaciÃ³n y cotejo por volÃºmenes (Synology vs Inspur).
     */
    public function index(Request $request): View
    {
        $volumes = NasVolumeVerificationService::VOLUMES;
        $selectedVolume = $request->input('volume', 'volume4');
        if (!isset($volumes[$selectedVolume])) {
            $selectedVolume = 'volume4';
        }

        $baseQuery = NasVolumeOrbit::where('volume_name', $selectedVolume);

        $subfolders = (clone $baseQuery)
            ->select('subfolder')
            ->distinct()
            ->orderBy('subfolder')
            ->pluck('subfolder');

        $orbitsQuery = clone $baseQuery;
        if ($request->filled('subfolder') && $request->subfolder !== 'all') {
            if ($request->subfolder === 'Respaldo RAWDATA/VRSS2') {
                $orbitsQuery->where('subfolder', 'like', 'Respaldo RAWDATA/VRSS2/%');
            } else {
                $orbitsQuery->where('subfolder', $request->subfolder);
            }
        }

        // Estadísticas filtradas por volumen y subcarpeta seleccionada
        $totalSynology = (clone $orbitsQuery)->count();
        $totalSynologyBytes = (int) (clone $orbitsQuery)->sum('synology_size_bytes');
        $totalIdentical = (clone $orbitsQuery)->where('status', 'identical')->count();
        $totalMismatch = (clone $orbitsQuery)->where('status', 'size_mismatch')->count();
        $totalMissing = (clone $orbitsQuery)->where('status', 'missing_in_inspur')->count();
        $lastScannedAt = (clone $baseQuery)->max('scanned_at');

        if ($request->filled('status') && $request->status !== 'all') {
            $orbitsQuery->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $orbitsQuery->where('orbit_name', 'like', '%' . trim($request->search) . '%');
        }

        $orbits = $orbitsQuery->orderBy('subfolder')->orderBy('orbit_name')->paginate(25)->withQueryString();

        return view('nas-migracion.confirmacion', compact(
            'volumes',
            'selectedVolume',
            'totalSynology',
            'totalSynologyBytes',
            'totalIdentical',
            'totalMismatch',
            'totalMissing',
            'lastScannedAt',
            'subfolders',
            'orbits'
        ));
    }

    /**
     * Escanea el volumen seleccionado en Synology y verifica contra Inspur.
     */
    public function scanVolume(Request $request): JsonResponse
    {
        $request->validate([
            'volume' => 'required|string|in:volume4,volume2',
        ]);

        $task = NasMigrationTask::first();
        if (!$task) {
            return response()->json([
                'success' => false,
                'message' => 'No hay ninguna tarea de migraciÃ³n configurada para conectarse a Synology.',
            ], 404);
        }

        $result = $this->volumeVerificationService->scanVolumeAndVerifyInspur($task, $request->input('volume'));

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Consulta dinÃ¡mica de Ã³rbitas guardadas en BD para el volumen seleccionado.
     */
    public function listVolumeOrbits(Request $request): JsonResponse
    {
        $volume = $request->input('volume', 'volume4');
        $query = NasVolumeOrbit::where('volume_name', $volume);

        if ($request->filled('subfolder') && $request->subfolder !== 'all') {
            $query->where('subfolder', $request->subfolder);
        }
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $query->where('orbit_name', 'like', '%' . trim($request->search) . '%');
        }

        $orbits = $query->orderBy('subfolder')->orderBy('orbit_name')->paginate(25);

        return response()->json([
            'data' => $orbits->items(),
            'current_page' => $orbits->currentPage(),
            'last_page' => $orbits->lastPage(),
            'total' => $orbits->total(),
        ]);
    }

    /**
     * Inicia la verificaciÃ³n asÃ­ncrona en segundo plano sin bloquear el navegador.
     */
    public function startVerification(Request $request, NasMigrationTask $task): JsonResponse
    {
        // 1. Crear el registro inicial en estado 'running'
        $verification = NasFileVerification::create([
            'nas_migration_task_id' => $task->id,
            'user_id' => auth()->id(),
            'status' => 'running',
            'started_at' => now(),
        ]);

        $latestLog = $task->logs()->latest('id')->first();
        $defaultOrbit = $latestLog?->last_migrated_orbit_in_batch ?: $task->last_migrated_orbit;
        $orbit = $request->input('orbit', $defaultOrbit);
        $orbitOpt = !empty($orbit) ? ' --orbit="' . addslashes(trim($orbit)) . '"' : '';

        // 2. Despachar comando Artisan desacoplado en segundo plano
        $php = PHP_BINARY;
        $artisan = base_path('artisan');
        $userId = auth()->id() ?? 0;

        if (PHP_OS_FAMILY === 'Windows') {
            $command = "start /B \"\" \"{$php}\" \"{$artisan}\" nas:verify {$task->id} --verification_id={$verification->id} --user_id={$userId}{$orbitOpt} > NUL 2>&1";
            pclose(popen($command, 'r'));
        } else {
            $command = "{$php} \"{$artisan}\" nas:verify {$task->id} --verification_id={$verification->id} --user_id={$userId}{$orbitOpt} > /dev/null 2>&1 &";
            exec($command);
        }

        return response()->json([
            'success' => true,
            'status' => 'running',
            'verification_id' => $verification->id,
            'message' => 'El proceso de cotejo y verificaciÃ³n se ha iniciado en segundo plano' . (!empty($orbit) ? " para la Ã³rbita {$orbit}." : '. Evaluando archivos entre Synology e Inspur.'),
        ]);
    }

    /**
     * Retorna los archivos de una Ã³rbita especÃ­fica con sus estados y diferencias.
     */
    public function getOrbitFiles(Request $request, NasFileVerification $verification, string $orbit): JsonResponse
    {
        $orbitClean = trim($orbit);
        
        // Buscar los archivos de esta Ã³rbita en la sesiÃ³n indicada o en el histÃ³rico de la tarea
        $items = NasFileVerificationItem::whereHas('verification', function ($q) use ($verification) {
                $q->where('nas_migration_task_id', $verification->nas_migration_task_id);
            })
            ->where(function ($q) use ($orbitClean) {
                $q->where('relative_path', 'like', "{$orbitClean}/%")
                  ->orWhere('relative_path', 'like', "{$orbitClean}\\%")
                  ->orWhere('file_name', 'like', "%{$orbitClean}%");
            })
            ->latest('id')
            ->get()
            ->unique('relative_path');

        $formatted = $items->map(function ($item) {
            return [
                'id' => $item->id,
                'file_name' => $item->file_name,
                'relative_path' => $item->relative_path,
                'status' => $item->status,
                'status_label' => $item->status_label,
                'status_badge_class' => $item->status_badge_class,
                'synology_size' => $item->synology_size,
                'human_synology_size' => $item->human_synology_size,
                'synology_mtime' => $item->synology_mtime ? $item->synology_mtime->format('d/m/Y H:i:s') : '-',
                'inspur_size' => $item->inspur_size,
                'human_inspur_size' => $item->human_inspur_size,
                'inspur_mtime' => $item->inspur_mtime ? $item->inspur_mtime->format('d/m/Y H:i:s') : '-',
                'phase1_status' => $item->phase1_status,
                'phase2_status' => $item->phase2_status,
                'size_match' => $item->size_match,
                'name_match' => $item->name_match,
                'is_failed' => $item->status !== 'confirmed',
            ];
        });

        $correctCount = $formatted->where('is_failed', false)->count();
        $failedCount = $formatted->where('is_failed', true)->count();

        return response()->json([
            'success' => true,
            'orbit' => $orbitClean,
            'total_files' => $formatted->count(),
            'correct_count' => $correctCount,
            'failed_count' => $failedCount,
            'files' => $formatted->values(),
        ]);
    }

    /**
     * Retorna el resumen agrupado por Ã³rbita de una verificaciÃ³n para mostrar en modal.
     */
    public function getOrbitSummary(NasFileVerification $verification): JsonResponse
    {
        $verification->load(['task', 'user']);
        $items = $verification->items()->get();

        $orbits = [];
        foreach ($items as $item) {
            $parts = explode('/', trim(str_replace('\\', '/', $item->relative_path), '/'));
            $orbitName = $parts[0] ?? 'RaÃ­z / Varios';

            if (!isset($orbits[$orbitName])) {
                $orbits[$orbitName] = [
                    'orbit' => $orbitName,
                    'total_files' => 0,
                    'confirmed_files' => 0,
                    'mismatched_size' => 0,
                    'missing_target' => 0,
                    'phase1_ok' => 0,
                    'phase2_ok' => 0,
                    'total_bytes' => 0,
                ];
            }

            $orbits[$orbitName]['total_files']++;
            $orbits[$orbitName]['total_bytes'] += ($item->synology_size ?: $item->inspur_size ?: 0);

            if ($item->phase1_status === 'confirmed') {
                $orbits[$orbitName]['phase1_ok']++;
            }
            if ($item->phase2_status === 'confirmed' || $item->status === 'confirmed') {
                $orbits[$orbitName]['phase2_ok']++;
            }

            if ($item->status === 'confirmed') {
                $orbits[$orbitName]['confirmed_files']++;
            } elseif ($item->status === 'size_mismatch') {
                $orbits[$orbitName]['mismatched_size']++;
            } elseif ($item->status === 'missing_target') {
                $orbits[$orbitName]['missing_target']++;
            }
        }

        // Calcular porcentajes y tamaÃ±os formateados
        $orbitsList = [];
        foreach ($orbits as $orb => $data) {
            $tot = $data['total_files'];
            $data['percentage'] = $tot > 0 ? round(($data['confirmed_files'] / $tot) * 100, 1) : 0;
            $data['human_size'] = $this->formatBytes($data['total_bytes']);
            $orbitsList[] = $data;
        }

        // Ordenar Ã³rbitas alfabÃ©ticamente
        usort($orbitsList, fn($a, $b) => strcmp($a['orbit'], $b['orbit']));

        return response()->json([
            'success' => true,
            'verification' => [
                'id' => $verification->id,
                'task_name' => $verification->task?->name ?? 'Tarea General',
                'executed_at' => $verification->started_at ? $verification->started_at->format('d/m/Y H:i:s') : '-',
                'duration' => $verification->duration_formatted,
                'status' => $verification->status,
                'total_files' => $verification->total_files_synology,
                'total_confirmed' => $verification->total_confirmed,
                'total_missing' => $verification->total_missing_in_target,
                'percentage' => $verification->confirmed_percentage,
                'error_message' => $verification->error_message,
            ],
            'orbits' => $orbitsList,
            'total_orbits_count' => count($orbitsList),
        ]);
    }

    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Consulta el estado de una verificaciÃ³n en tiempo real para el polling del frontend.
     */
    public function checkStatus(NasFileVerification $verification): JsonResponse
    {
        $verification->refresh();

        return response()->json([
            'id' => $verification->id,
            'status' => $verification->status,
            'duration' => $verification->duration_formatted,
            'current_orbit' => $verification->current_orbit,
            'files_scanned' => $verification->files_scanned,
            'total_files_to_scan' => $verification->total_files_to_scan,
            'total_files' => $verification->total_files_synology,
            'confirmed' => $verification->total_confirmed,
            'mismatched_size' => $verification->total_mismatched_size,
            'mismatched_date' => $verification->total_mismatched_date,
            'missing' => $verification->total_missing_in_target,
            'percentage' => $verification->confirmed_percentage,
            'error_message' => $verification->error_message,
        ]);
    }

    /**
     * Genera una verificaciÃ³n simulada/demostrativa de cotejo Synology vs Inspur.
     */
    public function simulate(NasMigrationTask $task): JsonResponse
    {
        $verification = $this->verificationService->simulateVerification($task, auth()->id());

        return response()->json([
            'success' => true,
            'verification_id' => $verification->id,
            'message' => 'SimulaciÃ³n de confirmaciÃ³n y corroboraciÃ³n de archivos completada exitosamente.',
        ]);
    }

    /**
     * Exporta el reporte comparativo en formato CSV para descarga directa.
     */
    public function export(NasFileVerification $verification): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"reporte_confirmacion_nas_{$verification->id}.csv\"",
        ];

        return response()->stream(function () use ($verification) {
            $handle = fopen('php://output', 'w');
            
            // BOM UTF-8 para Excel
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

            // Encabezados
            fputcsv($handle, [
                'ID',
                'Ruta Relativa',
                'Nombre de Archivo',
                'Synology TamaÃ±o (Bytes)',
                'Synology TamaÃ±o',
                'Synology Fecha ModificaciÃ³n',
                'Inspur TamaÃ±o (Bytes)',
                'Inspur TamaÃ±o',
                'Inspur Fecha ModificaciÃ³n',
                'Nombre Coincide',
                'TamaÃ±o Coincide',
                'Fecha Coincide',
                'Estado Veredicto',
            ]);

            $verification->items()->chunk(1000, function ($items) use ($handle) {
                foreach ($items as $item) {
                    fputcsv($handle, [
                        $item->id,
                        $item->relative_path,
                        $item->file_name,
                        $item->synology_size,
                        $item->human_synology_size,
                        $item->synology_mtime ? $item->synology_mtime->format('d/m/Y H:i:s') : '-',
                        $item->inspur_size !== null ? $item->inspur_size : 'No existe',
                        $item->human_inspur_size,
                        $item->inspur_mtime ? $item->inspur_mtime->format('d/m/Y H:i:s') : '-',
                        $item->name_match ? 'SI' : 'NO',
                        $item->size_match ? 'SI' : 'NO',
                        $item->date_match ? 'SI' : 'NO',
                        $item->status_label,
                    ]);
                }
            });

            fclose($handle);
        }, 200, $headers);
    }
}

