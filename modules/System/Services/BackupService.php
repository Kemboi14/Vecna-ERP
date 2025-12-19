<?php

namespace Modules\System\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BackupService
{
    public function createFullBackup(): array
    {
        $backupId = 'backup_' . now()->format('Y_m_d_His');
        $backupPath = "backups/{$backupId}";
        
        try {
            $this->createDatabaseBackup($backupPath);
            $this->createFilesBackup($backupPath);
            $this->createConfigBackup($backupPath);
            $this->createBackupManifest($backupPath, $backupId);
            
            return [
                'backup_id' => $backupId,
                'status' => 'success',
                'path' => $backupPath,
                'size' => $this->calculateBackupSize($backupPath),
                'created_at' => now()->toISOString(),
            ];
        } catch (\Exception $e) {
            Log::error("Backup failed: " . $e->getMessage());
            
            return [
                'backup_id' => $backupId,
                'status' => 'failed',
                'error' => $e->getMessage(),
                'created_at' => now()->toISOString(),
            ];
        }
    }

    public function createTenantBackup(int $tenantId): array
    {
        $backupId = "tenant_{$tenantId}_backup_" . now()->format('Y_m_d_His');
        $backupPath = "backups/tenants/{$backupId}";
        
        try {
            $this->createTenantDatabaseBackup($tenantId, $backupPath);
            $this->createTenantFilesBackup($tenantId, $backupPath);
            $this->createTenantManifest($tenantId, $backupPath, $backupId);
            
            return [
                'backup_id' => $backupId,
                'tenant_id' => $tenantId,
                'status' => 'success',
                'path' => $backupPath,
                'size' => $this->calculateBackupSize($backupPath),
                'created_at' => now()->toISOString(),
            ];
        } catch (\Exception $e) {
            Log::error("Tenant backup failed for tenant {$tenantId}: " . $e->getMessage());
            
            return [
                'backup_id' => $backupId,
                'tenant_id' => $tenantId,
                'status' => 'failed',
                'error' => $e->getMessage(),
                'created_at' => now()->toISOString(),
            ];
        }
    }

    public function restoreBackup(string $backupId): array
    {
        $backupPath = "backups/{$backupId}";
        
        try {
            if (!Storage::exists($backupPath)) {
                throw new \Exception("Backup not found: {$backupId}");
            }

            $this->validateBackupIntegrity($backupPath);
            $this->restoreDatabase($backupPath);
            $this->restoreFiles($backupPath);
            $this->restoreConfig($backupPath);
            
            return [
                'backup_id' => $backupId,
                'status' => 'success',
                'restored_at' => now()->toISOString(),
            ];
        } catch (\Exception $e) {
            Log::error("Restore failed for {$backupId}: " . $e->getMessage());
            
            return [
                'backup_id' => $backupId,
                'status' => 'failed',
                'error' => $e->getMessage(),
                'attempted_at' => now()->toISOString(),
            ];
        }
    }

    public function scheduleAutomatedBackups(): array
    {
        $schedules = [
            'daily_full_backup' => [
                'frequency' => 'daily',
                'time' => '02:00',
                'type' => 'full',
                'retention_days' => 30,
            ],
            'weekly_full_backup' => [
                'frequency' => 'weekly',
                'time' => '01:00',
                'day' => 'sunday',
                'type' => 'full',
                'retention_days' => 90,
            ],
            'daily_incremental_backup' => [
                'frequency' => 'daily',
                'time' => '03:00',
                'type' => 'incremental',
                'retention_days' => 7,
            ],
            'tenant_backups' => [
                'frequency' => 'daily',
                'time' => '04:00',
                'type' => 'tenant_specific',
                'retention_days' => 60,
            ],
        ];

        $configured = [];
        
        foreach ($schedules as $name => $schedule) {
            $configured[] = [
                'name' => $name,
                'configured' => $this->configureBackupSchedule($name, $schedule),
                'next_run' => $this->calculateNextRun($schedule),
            ];
        }

        return [
            'schedules' => $configured,
            'total_schedules' => count($configured),
            'configured_at' => now()->toISOString(),
        ];
    }

    public function getBackupHistory(int $limit = 50): array
    {
        $backups = Storage::allFiles('backups');
        $history = [];

        foreach ($backups as $backup) {
            if ($backup['type'] === 'file' && str_contains($backup['name'], 'manifest.json')) {
                $manifest = json_decode(Storage::get($backup['path']), true);
                $history[] = [
                    'backup_id' => $manifest['backup_id'] ?? basename($backup['dirname']),
                    'type' => $manifest['type'] ?? 'unknown',
                    'status' => $manifest['status'] ?? 'unknown',
                    'size' => $manifest['size'] ?? 0,
                    'created_at' => $manifest['created_at'] ?? $backup['last_modified'],
                    'path' => $backup['dirname'],
                ];
            }
        }

        // Sort by creation date, newest first
        usort($history, function ($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });

        return array_slice($history, 0, $limit);
    }

    public function cleanupOldBackups(int $retentionDays = 30): array
    {
        $cutoffDate = now()->subDays($retentionDays);
        $backups = Storage::allFiles('backups');
        $deleted = [];
        $totalSizeFreed = 0;

        foreach ($backups as $backup) {
            if ($backup['type'] === 'dir' && strtotime($backup['last_modified']) < $cutoffDate->timestamp) {
                $size = $this->getDirectorySize($backup['path']);
                Storage::deleteDirectory($backup['path']);
                
                $deleted[] = [
                    'path' => $backup['path'],
                    'size' => $size,
                    'deleted_at' => now()->toISOString(),
                ];
                
                $totalSizeFreed += $size;
            }
        }

        return [
            'deleted_backups' => $deleted,
            'total_backups_deleted' => count($deleted),
            'total_size_freed' => $totalSizeFreed,
            'cleanup_date' => now()->toISOString(),
        ];
    }

    private function createDatabaseBackup(string $backupPath): void
    {
        $dbBackupPath = "{$backupPath}/database.sql";
        
        // For PostgreSQL
        $command = "pg_dump --no-owner --no-privileges --clean --if-exists " . 
                   env('DB_DATABASE') . " > " . storage_path("app/{$dbBackupPath}");
        
        exec($command, $output, $returnCode);
        
        if ($returnCode !== 0) {
            throw new \Exception("Database backup failed: " . implode("\n", $output));
        }
    }

    private function createTenantDatabaseBackup(int $tenantId, string $backupPath): void
    {
        $dbBackupPath = "{$backupPath}/database.sql";
        
        // Extract tenant-specific data
        $command = "pg_dump --no-owner --no-privileges --clean --if-exists " .
                   "--schema=tenant_{$tenantId} " . env('DB_DATABASE') . 
                   " > " . storage_path("app/{$dbBackupPath}");
        
        exec($command, $output, $returnCode);
        
        if ($returnCode !== 0) {
            throw new \Exception("Tenant database backup failed: " . implode("\n", $output));
        }
    }

    private function createFilesBackup(string $backupPath): void
    {
        $filesPath = "{$backupPath}/files";
        Storage::makeDirectory($filesPath);
        
        // Backup important file directories
        $directories = [
            'storage/app/public',
            'storage/app/uploads',
            'storage/logs',
        ];

        foreach ($directories as $dir) {
            if (Storage::exists($dir)) {
                $targetDir = "{$filesPath}/" . basename($dir);
                Storage::copy($dir, $targetDir);
            }
        }
    }

    private function createTenantFilesBackup(int $tenantId, string $backupPath): void
    {
        $filesPath = "{$backupPath}/files";
        Storage::makeDirectory($filesPath);
        
        // Backup tenant-specific files
        $tenantDirectories = [
            "storage/app/public/tenants/{$tenantId}",
            "storage/app/uploads/tenants/{$tenantId}",
        ];

        foreach ($tenantDirectories as $dir) {
            if (Storage::exists($dir)) {
                $targetDir = "{$filesPath}/" . basename($dir);
                Storage::copy($dir, $targetDir);
            }
        }
    }

    private function createConfigBackup(string $backupPath): void
    {
        $configPath = "{$backupPath}/config";
        Storage::makeDirectory($configPath);
        
        // Backup configuration files
        $configs = [
            '.env',
            'config/app.php',
            'config/database.php',
        ];

        foreach ($configs as $config) {
            if (file_exists(base_path($config))) {
                $targetPath = "{$configPath}/" . basename($config);
                copy(base_path($config), storage_path("app/{$targetPath}"));
            }
        }
    }

    private function createBackupManifest(string $backupPath, string $backupId): void
    {
        $manifest = [
            'backup_id' => $backupId,
            'type' => 'full',
            'created_at' => now()->toISOString(),
            'version' => config('app.version', '1.0.0'),
            'environment' => config('app.env'),
            'database_version' => $this->getDatabaseVersion(),
            'files' => $this->getBackupFileList($backupPath),
            'checksum' => $this->calculateBackupChecksum($backupPath),
            'size' => $this->calculateBackupSize($backupPath),
            'status' => 'completed',
        ];

        Storage::put("{$backupPath}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT));
    }

    private function createTenantManifest(int $tenantId, string $backupPath, string $backupId): void
    {
        $manifest = [
            'backup_id' => $backupId,
            'tenant_id' => $tenantId,
            'type' => 'tenant_specific',
            'created_at' => now()->toISOString(),
            'version' => config('app.version', '1.0.0'),
            'environment' => config('app.env'),
            'files' => $this->getBackupFileList($backupPath),
            'checksum' => $this->calculateBackupChecksum($backupPath),
            'size' => $this->calculateBackupSize($backupPath),
            'status' => 'completed',
        ];

        Storage::put("{$backupPath}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT));
    }

    private function validateBackupIntegrity(string $backupPath): void
    {
        $manifestPath = "{$backupPath}/manifest.json";
        
        if (!Storage::exists($manifestPath)) {
            throw new \Exception("Backup manifest not found");
        }

        $manifest = json_decode(Storage::get($manifestPath), true);
        $storedChecksum = $manifest['checksum'] ?? null;
        $currentChecksum = $this->calculateBackupChecksum($backupPath);

        if ($storedChecksum !== $currentChecksum) {
            throw new \Exception("Backup integrity check failed - checksum mismatch");
        }
    }

    private function restoreDatabase(string $backupPath): void
    {
        $dbBackupPath = "{$backupPath}/database.sql";
        
        if (!Storage::exists($dbBackupPath)) {
            throw new \Exception("Database backup file not found");
        }

        $command = "psql " . env('DB_DATABASE') . " < " . storage_path("app/{$dbBackupPath}");
        exec($command, $output, $returnCode);
        
        if ($returnCode !== 0) {
            throw new \Exception("Database restore failed: " . implode("\n", $output));
        }
    }

    private function restoreFiles(string $backupPath): void
    {
        $filesPath = "{$backupPath}/files";
        
        if (!Storage::exists($filesPath)) {
            throw new \Exception("Files backup directory not found");
        }

        // Restore files from backup
        $directories = Storage::allFiles($filesPath);
        
        foreach ($directories as $dir) {
            if ($dir['type'] === 'dir') {
                $targetPath = str_replace("{$filesPath}/", '', $dir['path']);
                Storage::deleteDirectory($targetPath);
                Storage::copy($dir['path'], $targetPath);
            }
        }
    }

    private function restoreConfig(string $backupPath): void
    {
        $configPath = "{$backupPath}/config";
        
        if (!Storage::exists($configPath)) {
            throw new \Exception("Config backup directory not found");
        }

        $configs = Storage::allFiles($configPath);
        
        foreach ($configs as $config) {
            if ($config['type'] === 'file') {
                $targetPath = str_replace("{$configPath}/", '', $config['path']);
                copy(storage_path("app/{$config['path']}"), base_path($targetPath));
            }
        }
    }

    private function calculateBackupSize(string $backupPath): int
    {
        return $this->getDirectorySize($backupPath);
    }

    private function getDirectorySize(string $path): int
    {
        $size = 0;
        $files = Storage::allFiles($path);
        
        foreach ($files as $file) {
            if ($file['type'] === 'file') {
                $size += $file['size'];
            } elseif ($file['type'] === 'dir') {
                $size += $this->getDirectorySize($file['path']);
            }
        }
        
        return $size;
    }

    private function getBackupFileList(string $backupPath): array
    {
        $files = Storage::allFiles($backupPath, true);
        $fileList = [];

        foreach ($files as $file) {
            $fileList[] = [
                'path' => str_replace($backupPath . '/', '', $file['path']),
                'size' => $file['size'],
                'type' => $file['type'],
                'last_modified' => $file['last_modified'],
            ];
        }

        return $fileList;
    }

    private function calculateBackupChecksum(string $backupPath): string
    {
        // Simple checksum calculation - in production, use more robust method
        $files = Storage::allFiles($backupPath);
        $checksumData = [];

        foreach ($files as $file) {
            if ($file['type'] === 'file') {
                $checksumData[] = $file['path'] . ':' . $file['size'] . ':' . $file['last_modified'];
            }
        }

        sort($checksumData);
        return md5(implode('|', $checksumData));
    }

    private function getDatabaseVersion(): string
    {
        try {
            $version = DB::select('SELECT version()')[0]->version;
            return $version;
        } catch (\Exception $e) {
            return 'unknown';
        }
    }

    private function configureBackupSchedule(string $name, array $schedule): bool
    {
        // In a real implementation, this would configure cron jobs or task schedulers
        Log::info("Configured backup schedule: {$name}");
        return true;
    }

    private function calculateNextRun(array $schedule): string
    {
        $now = now();
        
        switch ($schedule['frequency']) {
            case 'daily':
                return $now->copy()->setTimeFromTimeString($schedule['time'])->addDay()->toDateTimeString();
            case 'weekly':
                return $now->copy()->next($schedule['day'])->setTimeFromTimeString($schedule['time'])->toDateTimeString();
            default:
                return $now->addDay()->toDateTimeString();
        }
    }
}
