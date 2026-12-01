<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BackupDatabaseCommand extends Command
{

    protected $signature = 'db:backup {--manual : Indica si el respaldo fue disparado manualmente por un administrador}';

    protected $description = 'Genera un respaldo SQL de PostgreSQL con pg_dump en storage/app/backups y conserva los últimos 15 archivos';

    public function handle(): int
    {
        $timezone = config('app.timezone', 'America/La_Paz');
        $ahora = Carbon::now($timezone);
        $esManual = (bool) $this->option('manual');

        $defaultConn = config('database.default', 'pgsql');
        $dbConfig = config("database.connections.{$defaultConn}", []);

        $driver = $dbConfig['driver'] ?? 'pgsql';
        if ($driver !== 'pgsql') {
            $this->error("El comando db:backup requiere driver pgsql (actual: {$driver}).");
            return self::FAILURE;
        }

        $host = (string) ($dbConfig['host'] ?? env('DB_HOST', 'postgres'));
        $port = (string) ($dbConfig['port'] ?? env('DB_PORT', '5432'));
        $database = (string) ($dbConfig['database'] ?? env('DB_DATABASE', 'escuela_idiomas'));
        $username = (string) ($dbConfig['username'] ?? env('DB_USERNAME', 'postgres'));
        $password = (string) ($dbConfig['password'] ?? env('DB_PASSWORD', ''));

        $backupDir = storage_path('app/backups');
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
            $this->error("No se pudo crear el directorio de respaldos: {$backupDir}");
            return self::FAILURE;
        }

        $filename = 'backup_eie_' . $ahora->format('Y-m-d_H-i-s') . '.sql';
        $filepath = $backupDir . DIRECTORY_SEPARATOR . $filename;

        $this->info("Iniciando respaldo PostgreSQL ({$database}@{$host}:{$port}) -> {$filename}");

        $command = [
            'pg_dump',
            '--no-owner',
            '--no-acl',
            '-F', 'p',
            '-h', $host,
            '-p', $port,
            '-U', $username,
            '-d', $database,
            '-f', $filepath,
        ];

        $process = new Process($command, base_path(), [
            'PGPASSWORD' => $password,
        ], null, 300);

        try {
            $process->run();
        } catch (\Throwable $e) {
            @unlink($filepath);
            AuditLogger::sistema(AuditLogger::LEVEL_ERROR, 'BACKUP_BD_FALLIDO', [
                'origen' => $esManual ? 'manual' : 'programado',
                'error'  => $e->getMessage(),
            ]);
            $this->error('Error al ejecutar pg_dump: ' . $e->getMessage());
            return self::FAILURE;
        }

        if (!$process->isSuccessful() || !is_file($filepath) || filesize($filepath) === 0) {
            $stderr = trim($process->getErrorOutput() ?: $process->getOutput());
            @unlink($filepath);
            AuditLogger::sistema(AuditLogger::LEVEL_ERROR, 'BACKUP_BD_FALLIDO', [
                'origen'    => $esManual ? 'manual' : 'programado',
                'exit_code' => $process->getExitCode(),
                'detalle'   => $stderr ?: 'Archivo resultante vacío o pg_dump no disponible.',
            ]);
            $this->error('pg_dump falló: ' . ($stderr ?: 'Verifique que postgresql-client esté instalado y PostgreSQL accesible.'));
            return self::FAILURE;
        }

        $sizeBytes = filesize($filepath) ?: 0;
        $retention = max(1, (int) env('BACKUP_RETENTION_COUNT', 15));
        $eliminados = $this->aplicarRetencion($backupDir, $retention);

        AuditLogger::sistema(AuditLogger::LEVEL_AUDIT, $esManual ? 'BACKUP_MANUAL_BD' : 'BACKUP_AUTOMATICO_BD', [
            'archivo'            => $filename,
            'size_bytes'         => $sizeBytes,
            'base_datos'         => $database,
            'retencion_maxima'   => $retention,
            'archivos_depurados' => $eliminados,
            'fecha_ejecucion'    => $ahora->toDateTimeString(),
        ]);

        $this->info("Respaldo completado exitosamente: {$filename} ({$sizeBytes} bytes). Depurados: {$eliminados}.");
        return self::SUCCESS;
    }

    private function aplicarRetencion(string $backupDir, int $retention): int
    {
        $files = glob($backupDir . DIRECTORY_SEPARATOR . 'backup_eie_*.sql') ?: [];
        if (count($files) <= $retention) {
            return 0;
        }

        usort($files, function (string $a, string $b) {
            $timeCmp = (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
            if ($timeCmp !== 0) {
                return $timeCmp;
            }
            return strcmp(basename($b), basename($a));
        });

        $toDelete = array_slice($files, $retention);
        $deleted = 0;
        foreach ($toDelete as $oldFile) {
            if (is_file($oldFile) && @unlink($oldFile)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
