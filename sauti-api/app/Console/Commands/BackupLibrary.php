<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

#[Signature('library:backup')]
#[Description('Take a dated database snapshot into the local backup disk.')]
class BackupLibrary extends Command
{
    public function handle(): int
    {
        $directory = Storage::disk('local')->path('backups');
        File::ensureDirectoryExists($directory);
        $name = 'database-'.now()->format('Y-m-d-His');
        $extension = DB::connection()->getDriverName() === 'sqlite' ? 'sqlite' : 'sql';
        $destination = $directory.'/'.$name.'.'.$extension;

        if ($extension === 'sqlite') {
            $source = (string) config('database.connections.sqlite.database');
            if (! is_file($source) || ! File::copy($source, $destination)) {
                $this->error('Could not copy the SQLite database.');

                return self::FAILURE;
            }
        } else {
            // MySQL/Postgres: a logical dump via an argument array, never a shell.
            $driver = DB::connection()->getDriverName();
            $config = config('database.connections.'.$driver);
            $args = [$driver === 'pgsql' ? 'pg_dump' : 'mysqldump'];
            if (is_array($config)) {
                $args[] = '--host='.($config['host'] ?? '127.0.0.1');
                $args[] = '--port='.($config['port'] ?? '');
                $args[] = '--username='.($config['username'] ?? '');
            }
            $args[] = (string) ($config['database'] ?? '');
            $result = Process::timeout(900)->run($args);
            if (! $result->successful() || ! File::put($destination, $result->output())) {
                $this->error('The database dump failed. Check credentials and that the client is installed.');

                return self::FAILURE;
            }
        }

        $this->info('Backup written to '.$destination);

        return self::SUCCESS;
    }
}
