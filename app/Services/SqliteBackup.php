<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

class SqliteBackup
{
    /**
     * @return array{path:string, size:int, manifest:array<string,mixed>}
     */
    public function create(): array
    {
        if (config('database.default') !== 'sqlite') {
            throw new RuntimeException('Backup SQLite hanya tersedia saat DB_CONNECTION=sqlite.');
        }

        $backupDirectory = storage_path('app/backups');
        File::ensureDirectoryExists($backupDirectory);
        $tempDirectory = storage_path('app/tmp-backup-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($tempDirectory);

        $databasePath = config('database.connections.sqlite.database');
        $snapshotPath = $tempDirectory.'/database.sqlite';
        $zipPath = $backupDirectory.'/monetra-'.now()->timezone('Asia/Jakarta')->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';

        try {
            if (! is_string($databasePath) || ! is_file($databasePath)) {
                throw new RuntimeException('File database SQLite tidak ditemukan.');
            }

            $pdo = DB::connection('sqlite')->getPdo();
            $pdo->exec('VACUUM INTO '.$pdo->quote($snapshotPath));

            $keyTables = [
                'users',
                'santris',
                'tagihan',
                'pembayaran',
                'uang_saku_transaksi',
                'audit_log',
            ];
            $rowCounts = [];
            foreach ($keyTables as $table) {
                $rowCounts[$table] = Schema::hasTable($table)
                    ? DB::table($table)->count()
                    : 0;
            }

            $manifest = [
                'waktu' => Carbon::now('Asia/Jakarta')->toIso8601String(),
                'versi' => (string) config('app.version', '1'),
                'sha256_database' => hash('sha256', File::get($snapshotPath)),
                'jumlah_baris_tabel_kunci' => $rowCounts,
            ];
            File::put($tempDirectory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Tidak dapat membuat arsip backup.');
            }
            $zip->addFile($snapshotPath, 'database.sqlite');
            $zip->addFile($tempDirectory.'/manifest.json', 'manifest.json');

            foreach (['perizinan/lampiran', 'pembayaran/bukti', 'private'] as $uploadDirectory) {
                $uploadRoot = storage_path('app/'.$uploadDirectory);
                if (is_dir($uploadRoot)) {
                    $this->addDirectoryToZip($zip, $uploadRoot, 'unggahan/'.$uploadDirectory.'/');
                }
            }
            $zip->close();

            $this->retainBackups();

            return [
                'path' => $zipPath,
                'size' => File::size($zipPath),
                'manifest' => $manifest,
            ];
        } catch (\Throwable $exception) {
            if (is_file($zipPath)) {
                File::delete($zipPath);
            }
            throw $exception;
        } finally {
            if (is_dir($tempDirectory)) {
                File::deleteDirectory($tempDirectory);
            }
        }
    }

    public function retainBackups(): void
    {
        $files = collect(File::files(storage_path('app/backups')))
            ->filter(fn (\SplFileInfo $file): bool => $file->getExtension() === 'zip')
            ->sortByDesc(fn (\SplFileInfo $file): int => $file->getMTime())
            ->values();

        $cutoff = now()->timezone('Asia/Jakarta')->subDays(14);
        foreach ($files as $index => $file) {
            if ($index < 3) {
                continue;
            }
            if (Carbon::createFromTimestamp($file->getMTime(), 'Asia/Jakarta')->lt($cutoff)) {
                File::delete($file->getPathname());
            }
        }
    }

    private function addDirectoryToZip(ZipArchive $zip, string $directory, string $prefix): void
    {
        foreach (File::allFiles($directory) as $file) {
            $relative = str_replace('\\', '/', mb_substr($file->getPathname(), mb_strlen($directory) + 1));
            $zip->addFile($file->getPathname(), $prefix.$relative);
        }
    }
}
