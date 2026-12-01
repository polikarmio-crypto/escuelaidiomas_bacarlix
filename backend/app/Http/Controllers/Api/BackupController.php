<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    private function autorizarAdmin(Request $request): ?JsonResponse
    {
        $authUser = $request->user();
        if (!$authUser) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rol = $authUser->rol_usuario ?? $authUser->rol ?? '';
        $norm = strtoupper(str_replace([' ', '-'], '_', trim((string) $rol)));
        if (!in_array($norm, ['ADMIN', 'ADMINISTRADOR', 'JEFE_ACADEMICO', 'JEFEACADEMICO'], true)) {
            return response()->json([
                'message' => 'Acceso denegado: la gestión de respaldos de base de datos es exclusiva de Administración / Jefatura.',
            ], 403);
        }

        return null;
    }

    private function backupDirectory(): string
    {
        $dir = storage_path('app/backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }

    private function listarArchivos(): array
    {
        $dir = $this->backupDirectory();
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];

        usort($files, function (string $a, string $b) {
            $timeCmp = (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
            if ($timeCmp !== 0) {
                return $timeCmp;
            }
            return strcmp(basename($b), basename($a));
        });

        $tz = config('app.timezone', 'America/La_Paz');
        $resultado = [];
        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $name = basename($path);
            $sizeBytes = filesize($path) ?: 0;
            $mtime = @filemtime($path) ?: time();
            $resultado[] = [
                'filename'    => $name,
                'fecha'       => Carbon::createFromTimestamp($mtime, $tz)->format('Y-m-d H:i:s'),
                'fecha_iso'   => Carbon::createFromTimestamp($mtime, $tz)->toIso8601String(),
                'size_bytes'  => $sizeBytes,
                'size_kb'     => round($sizeBytes / 1024, 2),
                'size_human'  => $this->formatBytes($sizeBytes),
            ];
        }

        return $resultado;
    }

    public function index(Request $request): JsonResponse
    {
        if ($resp = $this->autorizarAdmin($request)) {
            return $resp;
        }

        $archivos = $this->listarArchivos();
        $totalBytes = array_sum(array_column($archivos, 'size_bytes'));

        return response()->json([
            'ruta_host'            => './backups/',
            'ruta_contenedor'      => '/var/www/html/storage/app/backups',
            'programacion'         => 'Diario a las 00:00 (America/La_Paz)',
            'retencion_maxima'     => max(1, (int) env('BACKUP_RETENTION_COUNT', 15)),
            'total_archivos'       => count($archivos),
            'tamano_total_human'   => $this->formatBytes((int) $totalBytes),
            'ultimo_respaldo'      => $archivos[0] ?? null,
            'archivos'             => $archivos,
        ]);
    }

    public function ejecutar(Request $request): JsonResponse
    {
        if ($resp = $this->autorizarAdmin($request)) {
            return $resp;
        }

        $exitCode = Artisan::call('db:backup', ['--manual' => true]);
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return response()->json([
                'message' => 'No se pudo generar el respaldo PostgreSQL.',
                'detalle' => $output ?: 'Error al ejecutar pg_dump. Verifique que el servicio PostgreSQL y postgresql-client estén activos.',
            ], 500);
        }

        $archivos = $this->listarArchivos();

        return response()->json([
            'message'        => 'Respaldo SQL generado y almacenado correctamente en ./backups/',
            'detalle'        => $output,
            'archivo'        => $archivos[0] ?? null,
            'total_archivos' => count($archivos),
            'archivos'       => $archivos,
        ], 201);
    }

    public function descargar(Request $request, string $filename): BinaryFileResponse|JsonResponse
    {
        if ($resp = $this->autorizarAdmin($request)) {
            return $resp;
        }

        if (!preg_match('/^[A-Za-z0-9_.-]+\.sql$/', $filename) || basename($filename) !== $filename) {
            return response()->json(['message' => 'Nombre de archivo de respaldo no válido.'], 400);
        }

        $dir = realpath($this->backupDirectory());
        if ($dir === false) {
            return response()->json(['message' => 'El directorio de respaldos no existe.'], 404);
        }

        $fullPath = realpath($dir . DIRECTORY_SEPARATOR . $filename);
        if ($fullPath === false || !str_starts_with($fullPath, $dir . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
            return response()->json(['message' => 'Archivo de respaldo no encontrado.'], 404);
        }

        return response()->download($fullPath, $filename, [
            'Content-Type' => 'application/sql; charset=utf-8',
        ]);
    }
}
