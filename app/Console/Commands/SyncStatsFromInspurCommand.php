<?php

namespace App\Console\Commands;

use App\Models\NasMigrationStat;
use App\Models\NasMigrationTask;
use App\Services\NasMigrationService;
use Illuminate\Console\Command;

class SyncStatsFromInspurCommand extends Command
{
    protected $signature = 'nas:sync-stats-from-inspur
                            {--task_id=1 : ID de la tarea de migración NAS}
                            {--responsable=Jose Perera : Nombre del responsable para los registros nuevos}
                            {--since=2026-10-08 : Fecha mínima (YYYY-MM-DD) de copiado en Inspur para contabilizar la órbita}';

    protected $description = 'Escanea las órbitas existentes en Inspur (/HS_IPS_PRIVATE/RDP_FTP/RAWDATA) y registra en nas_migration_stats las que aún no existen';

    public function handle(NasMigrationService $service): int
    {
        $taskId = (int) $this->option('task_id');
        $responsable = trim((string) $this->option('responsable')) ?: 'Jose Perera';
        $sinceDate = trim((string) $this->option('since')) ?: '2026-10-08';

        $task = NasMigrationTask::find($taskId);
        if (!$task) {
            $this->error("No se encontró la tarea de migración #{$taskId}.");
            return 1;
        }

        $this->info("Escaneando órbitas en Inspur para {$task->name} (#{$task->id})...");

        $pyScript = "SINCE_DATE = " . var_export($sinceDate, true) . "\n" . <<<'PYEOF'
import os, sys, datetime

def resolve_inspur_mount():
    candidates = ['/volume3/dae-RowData/INSPUR_HS_IPS', '/volume3/dae-RowData/HS_IPS_PRIVATE']
    try:
        with open('/proc/mounts', 'r') as f:
            lines = [l.split() for l in f if len(l.split()) >= 3]
        for c in candidates:
            for p in lines:
                if p[1].rstrip('/') == c and p[2].startswith('nfs'):
                    return True, p[1].rstrip('/')
        for p in lines:
            if p[2].startswith('nfs') and p[0].rstrip('/').endswith(':/HS_IPS_PRIVATE'):
                return True, p[1].rstrip('/')
    except Exception:
        pass
    return False, candidates[0]

ok, inspur_root = resolve_inspur_mount()
if not ok:
    print("ERR_MOUNT: /HS_IPS_PRIVATE no esta montado por NFS.", flush=True)
    sys.exit(4)

rawdata_dir = os.path.join(inspur_root, 'RDP_FTP', 'RAWDATA')
if not os.path.isdir(rawdata_dir):
    print(f"ERR_DIR: No existe {rawdata_dir}", flush=True)
    sys.exit(5)

for sat in sorted(os.listdir(rawdata_dir)):
    if sat.startswith(('#', '@', '.')):
        continue
    sat_path = os.path.join(rawdata_dir, sat)
    if not os.path.isdir(sat_path):
        continue
    for orb in sorted(os.listdir(sat_path)):
        if orb.startswith(('#', '@', '.')):
            continue
        orb_path = os.path.join(sat_path, orb)
        if not os.path.isdir(orb_path):
            continue
        try:
            orb_date = datetime.datetime.fromtimestamp(os.path.getmtime(orb_path)).strftime('%Y-%m-%d')
        except Exception:
            orb_date = ''
        if not orb_date or orb_date < SINCE_DATE:
            continue
        f_cnt = 0
        b_cnt = 0
        for r, _, files in os.walk(orb_path):
            for fn in files:
                if fn.startswith('.'):
                    continue
                f_cnt += 1
                try:
                    b_cnt += os.path.getsize(os.path.join(r, fn))
                except Exception:
                    pass
        print(f"ORBIT_STAT:{sat}|{orb}|{f_cnt}|{b_cnt}|{orb_date}", flush=True)
PYEOF;

        $res = $service->executeRemoteSsh($task, 'python3 -', 0, null, $pyScript);
        $output = $res['output'] ?? '';

        if (($res['exit_code'] ?? 1) !== 0) {
            $this->error('Error al escanear Inspur: ' . ($res['error'] ?: $output));
            return 1;
        }

        $existing = NasMigrationStat::pluck('archivo_id')->flip()->toArray();
        $today = now()->toDateString();
        $inserted = 0;
        $skipped = 0;
        $totalGbAdded = 0.0;

        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (!str_starts_with($line, 'ORBIT_STAT:')) {
                continue;
            }
            $parts = explode('|', substr($line, strlen('ORBIT_STAT:')));
            if (count($parts) < 4) {
                continue;
            }

            [$sat, $orb, $files, $bytes, $orbDate] = array_pad($parts, 5, $today);
            $files = (int) $files;
            $bytes = (int) $bytes;
            $orbDate = $orbDate ?: $today;

            if (isset($existing[$orb])) {
                $skipped++;
                continue;
            }

            $gb = round($bytes / (1024 * 1024 * 1024), 4);
            NasMigrationStat::create([
                'responsable' => $responsable,
                'fecha' => $orbDate,
                'satelite' => $sat,
                'archivo_id' => $orb,
                'tamano_gb' => $gb,
                'cantidad_archivos' => $files,
                'observaciones' => 'Sincronización automática de estadísticas desde Inspur (órbitas trasladadas)',
                'nas_migration_task_id' => $task->id,
            ]);

            $existing[$orb] = true;
            $inserted++;
            $totalGbAdded += $gb;
        }

        $this->info("Sincronización completada: {$inserted} órbitas registradas (" . number_format($totalGbAdded, 2) . " GB) a nombre de '{$responsable}'. Omitidas (ya existentes): {$skipped}.");
        return 0;
    }
}
