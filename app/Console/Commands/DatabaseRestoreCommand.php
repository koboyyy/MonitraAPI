<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;
use ZipArchive;

#[Signature('db:restore {berkas} {--target=} {--force}')]
#[Description('Memulihkan backup SQLite')]
class DatabaseRestoreCommand extends Command
{
    public function handle(): int
    {
        $archive = (string) $this->argument('berkas');
        $target = $this->option('target')
            ? (string) $this->option('target')
            : (string) config('database.connections.sqlite.database');

        if (app()->isProduction() && ! $this->option('force')) {
            $this->components->error('Restore production memerlukan --force.');

            return self::FAILURE;
        }

        $tempDirectory = storage_path('app/restore-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($tempDirectory);
        $downCalled = false;

        try {
            if (! is_file($archive)) {
                throw new RuntimeException('Berkas backup tidak ditemukan.');
            }

            $zip = new ZipArchive;
            if ($zip->open($archive) !== true) {
                throw new RuntimeException('Arsip backup rusak.');
            }
            if ($zip->locateName('manifest.json') === false || $zip->locateName('database.sqlite') === false) {
                $zip->close();
                throw new RuntimeException('Isi backup tidak lengkap.');
            }
            $zip->extractTo($tempDirectory);
            $zip->close();

            $manifest = json_decode(File::get($tempDirectory.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            $databaseSnapshot = $tempDirectory.'/database.sqlite';
            $actualHash = hash('sha256', File::get($databaseSnapshot));
            if (! is_array($manifest) || ! hash_equals((string) ($manifest['sha256_database'] ?? ''), $actualHash)) {
                throw new RuntimeException('Manifest atau checksum database tidak valid.');
            }

            if ($target === (string) config('database.connections.sqlite.database') && is_file($target)) {
                File::ensureDirectoryExists(dirname($target));
                File::copy($target, $target.'.pengaman.'.now()->format('YmdHis'));
                Artisan::call('down');
                $downCalled = true;
                DB::disconnect();
            }

            File::ensureDirectoryExists(dirname($target));
            File::copy($databaseSnapshot, $target);

            $pdo = new \PDO('sqlite:'.$target);
            $expectedCounts = $manifest['jumlah_baris_tabel_kunci'] ?? [];
            if (is_array($expectedCounts)) {
                foreach ($expectedCounts as $table => $expected) {
                    $safeTable = str_replace(['"', "'", ';'], '', (string) $table);
                    $statement = $pdo->query('SELECT COUNT(*) FROM "'.$safeTable.'"');
                    if ($statement !== false) {
                        $actual = (int) $statement->fetchColumn();
                        if ($actual !== (int) $expected) {
                            throw new RuntimeException('Jumlah baris tabel '.$safeTable.' tidak cocok.');
                        }
                    }
                }
            }

            $this->components->info('Restore berhasil ke '.$target);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->components->error('Restore gagal: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($downCalled) {
                Artisan::call('up');
            }
            if (is_dir($tempDirectory)) {
                File::deleteDirectory($tempDirectory);
            }
        }
    }
}
