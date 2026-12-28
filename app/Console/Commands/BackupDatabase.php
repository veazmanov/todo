<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Throwable;

class BackupDatabase extends Command
{
    private const KEEP = 14;

    protected $signature = 'backup:database
        {--label=nightly : Prefix for the file; each label keeps its own 14 newest copies}
        {--connection= : Database connection to copy}';

    protected $description = 'Save a consistent, checked copy of the SQLite database';

    public function handle(): int
    {
        $label = (string) $this->option('label');
        if (! preg_match('/^[a-z]+$/', $label)) {
            $this->error('The label may only contain lowercase letters.');

            return self::FAILURE;
        }

        $directory = storage_path('app/private/backups');
        File::ensureDirectoryExists($directory, 0700);
        $target = $directory.'/'.$label.'-'.now()->format('Y-m-d-His').'.sqlite';
        $partial = $target.'.partial';

        try {
            File::delete($partial);
            // Unlike copying the file, this is safe while the app is writing.
            DB::connection($this->option('connection'))->statement('VACUUM INTO ?', [$partial]);
            chmod($partial, 0600);
            if ((new PDO('sqlite:'.$partial))->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
                throw new \RuntimeException('The database backup failed its integrity check.');
            }
            File::move($partial, $target);
        } catch (Throwable $exception) {
            File::delete($partial);
            report($exception);
            $this->error('Backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        collect(File::glob($directory.'/'.$label.'-*.sqlite'))->sortDesc()->skip(self::KEEP)
            ->each(fn (string $old) => File::delete($old));
        $this->info('Saved '.$target);

        return self::SUCCESS;
    }
}
