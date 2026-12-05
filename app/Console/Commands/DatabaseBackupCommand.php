<?php

namespace App\Console\Commands;

use App\Services\SqliteBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('db:backup')]
#[Description('Membuat backup SQLite harian')]
class DatabaseBackupCommand extends Command
{
    public function __construct(private SqliteBackup $backup)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $result = $this->backup->create();
            $this->components->info('Backup berhasil dibuat: '.basename($result['path']));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->components->error('Backup gagal: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
