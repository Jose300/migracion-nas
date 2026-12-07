<?php

namespace App\Services;

use App\Models\NasMigrationTask;
use App\Models\NasVolumeOrbit;
use Illuminate\Support\Facades\DB;

class NasVolumeVerificationService
{
    public const VOLUMES = [
        'volume4' => [
            'label' => 'Volumen 4 (Synology)',
            'path' => '/volume4/dae-Volumen4_Respaldo_IPS/RAWDATA PRINCIPAL',
        ],
        'volume2' => [
            'label' => 'Volumen 2 (Synology)',
            'path' => '/volume2/dae-Volumen2_IPS',
        ],
    ];

    public function __construct(
        protected NasMigrationService $migrationService
    ) {}

    /**
     * Escanea el volumen seleccionado en Synology por subcarpetas y órbitas,
     * verifica su existencia y tamaño en la NAS Inspur y guarda el resultado en BD.
     */
    public function scanVolumeAndVerifyInspur(NasMigrationTask $task, string $volumeKey): array
    {
        if (!isset(self::VOLUMES[$volumeKey])) {
            throw new \InvalidArgumentException("Volumen no válido: {$volumeKey}");
        }

        $volumeCfg = self::VOLUMES[$volumeKey];
        $volumePath = $volumeCfg['path'];

        $pyHeader = "VOL_KEY = " . var_export($volumeKey, true) . "\n" .
            "VOL_PATH = " . var_export($volumePath, true) . "\n";
        $pyBody = <<<'PYEOF'
import os, sys, json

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

def dir_stats(path):
    files_cnt = 0
    bytes_cnt = 0
    for r, _, files in os.walk(path):
        for fn in files:
            if fn.startswith('.'):
                continue
            files_cnt += 1
            try:
                bytes_cnt += os.path.getsize(os.path.join(r, fn))
            except Exception:
                pass
    return files_cnt, bytes_cnt

def is_ignored(name):
    return name.startswith(('.', '@', '#')) or name in ('lost+found', 'homes', 'NetBackup')

mounted_ok, inspur_root = resolve_inspur_mount()
if not mounted_ok:
    print("ERR_JSON:" + json.dumps({"error": "El montaje NFS de Inspur (/HS_IPS_PRIVATE) no está activo en Synology."}))
    sys.exit(4)

if not os.path.isdir(VOL_PATH):
    print("ERR_JSON:" + json.dumps({"error": f"No existe la ruta del volumen en Synology: {VOL_PATH}"}))
    sys.exit(5)

# 1. Indexar órbitas existentes en Inspur (/HS_IPS_PRIVATE/RDP_FTP/RAWDATA/{SAT}/{ORB})
inspur_rawdata = os.path.join(inspur_root, 'RDP_FTP', 'RAWDATA')
inspur_index = {}
if os.path.isdir(inspur_rawdata):
    for sat in sorted(os.listdir(inspur_rawdata)):
        if is_ignored(sat):
            continue
        sat_p = os.path.join(inspur_rawdata, sat)
        if not os.path.isdir(sat_p):
            continue
        for orb in sorted(os.listdir(sat_p)):
            if is_ignored(orb):
                continue
            orb_p = os.path.join(sat_p, orb)
            if not os.path.isdir(orb_p):
                continue
            fc, bc = dir_stats(orb_p)
            inspur_index[orb] = {
                'files': fc,
                'bytes': bc,
                'path': f"{sat}/{orb}",
            }

# 2. Escanear subcarpetas y órbitas completas (incluyendo CH1 y CH2) en el volumen de Synology
orbit_items = []
if VOL_KEY == 'volume2':
    target_dirs = [
        ('Respaldo RAWDATA/VRSS1', os.path.join(VOL_PATH, 'Respaldo RAWDATA', 'VRSS1')),
        ('RAWDATA PRINCIPAL', os.path.join(VOL_PATH, 'RAWDATA PRINCIPAL')),
    ]
    for yr in ('2019', '2020', '2021', '2022', '2023', '2024'):
        target_dirs.append((f'Respaldo RAWDATA/VRSS2/{yr}', os.path.join(VOL_PATH, 'Respaldo RAWDATA', 'VRSS2', yr)))

    for sub_lbl, dir_p in target_dirs:
        if not os.path.isdir(dir_p):
            continue
        for orb in sorted(os.listdir(dir_p)):
            if is_ignored(orb):
                continue
            orb_p = os.path.join(dir_p, orb)
            if os.path.isdir(orb_p):
                orbit_items.append((sub_lbl, orb, orb_p))
else:
    for entry in sorted(os.listdir(VOL_PATH)):
        if is_ignored(entry):
            continue
        entry_p = os.path.join(VOL_PATH, entry)
        if not os.path.isdir(entry_p):
            continue
        children = [d for d in sorted(os.listdir(entry_p)) if not is_ignored(d) and os.path.isdir(os.path.join(entry_p, d))]
        is_direct_orbit = any(c.upper() in ('CH1', 'CH2') for c in children) or len(children) == 0
        if is_direct_orbit:
            orbit_items.append((os.path.basename(VOL_PATH.rstrip('/')) or 'RAIZ', entry, entry_p))
        else:
            for orb in children:
                orbit_items.append((entry, orb, os.path.join(entry_p, orb)))

results = []
for sub, orb, orb_p in orbit_items:
        syn_files, syn_bytes = dir_stats(orb_p)
        insp = inspur_index.get(orb)
        if insp is None:
            status = 'missing_in_inspur'
            insp_files = 0
            insp_bytes = 0
            insp_path = None
        else:
            insp_files = insp['files']
            insp_bytes = insp['bytes']
            insp_path = insp['path']
            if syn_bytes == insp_bytes and syn_files == insp_files:
                status = 'identical'
            else:
                status = 'size_mismatch'

        results.append({
            'sub': sub,
            'orb': orb,
            'sf': syn_files,
            'sb': syn_bytes,
            'ex': insp is not None,
            'if': insp_files,
            'ib': insp_bytes,
            'ip': insp_path,
            'st': status,
        })

print("SCAN_RESULT_JSON:" + json.dumps(results))
PYEOF;

        $res = $this->migrationService->executeRemoteSsh($task, 'python3 -', 0, null, $pyHeader . $pyBody);
        $output = $res['output'] ?? '';

        if (preg_match('/ERR_JSON:([^\r\n]+)/', $output, $mErr)) {
            $errData = json_decode($mErr[1], true);
            return [
                'success' => false,
                'message' => $errData['error'] ?? 'Error al escanear el volumen.',
            ];
        }

        if (($res['exit_code'] ?? 1) !== 0 || !preg_match('/SCAN_RESULT_JSON:([^\r\n]+)/', $output, $mJson)) {
            return [
                'success' => false,
                'message' => 'No se pudo completar el escaneo remoto: ' . ($res['error'] ?: 'Sin respuesta válida.'),
            ];
        }

        $items = json_decode($mJson[1], true) ?: [];
        $now = now();

        DB::transaction(function () use ($volumeKey, $volumePath, $items, $now) {
            NasVolumeOrbit::where('volume_name', $volumeKey)->delete();

            $chunks = array_chunk($items, 200);
            foreach ($chunks as $chunk) {
                $rows = [];
                foreach ($chunk as $it) {
                    $rows[] = [
                        'volume_name' => $volumeKey,
                        'volume_path' => $volumePath,
                        'subfolder' => $it['sub'],
                        'orbit_name' => $it['orb'],
                        'synology_files_count' => (int) $it['sf'],
                        'synology_size_bytes' => (int) $it['sb'],
                        'exists_in_inspur' => (bool) $it['ex'],
                        'inspur_files_count' => (int) $it['if'],
                        'inspur_size_bytes' => (int) $it['ib'],
                        'inspur_path' => $it['ip'],
                        'status' => $it['st'],
                        'scanned_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                NasVolumeOrbit::insert($rows);
            }
        });

        return [
            'success' => true,
            'total' => count($items),
            'volume' => $volumeKey,
        ];
    }
}
