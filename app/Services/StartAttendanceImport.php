<?php

namespace App\Services;

use App\Jobs\ImportStudentAttendanceLogs;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class StartAttendanceImport
{
    public function start(ImportStudentAttendanceLogs $job): void
    {
        $php = config('attendance-imports.php_binary', '/usr/bin/php');
        // Verify the executable before accepting work that would otherwise sit queued.
        Process::timeout(10)->run([
            'nohup', $php, '-r', 'exit(PHP_SAPI === "cli" && extension_loaded("pcntl") ? 0 : 1);',
        ])->throw();

        $log = storage_path('logs/attendance-worker.log');
        if (! is_writable(dirname($log)) || (file_exists($log) && ! is_writable($log))) {
            throw new RuntimeException('The attendance worker log is not writable.');
        }

        Bus::dispatch($job);
        try {
            // Laravel treats --memory=0 as an immediate exit, not an unlimited limit.
            // Keep the worker alive between batches; PHP's own memory_limit still applies.
            $arguments = [
                $php, base_path('artisan'), 'queue:work', 'attendance-imports',
                '--queue='.$job->queue, '--stop-when-empty', '--sleep=1',
                '--timeout=3600', '--tries=1', '--memory='.PHP_INT_MAX,
            ];
            // All arguments are server-generated and individually quoted. Redirect every
            // stream so PHP-FPM can finish the request without waiting for the worker.
            $command = 'nohup '.implode(' ', array_map('escapeshellarg', $arguments))
                .' >> '.escapeshellarg($log)
                .' 2>&1 < /dev/null & echo $!';
            $result = Process::path(base_path())->timeout(10)->run($command)->throw();
            if (! ctype_digit(trim($result->output()))) {
                throw new RuntimeException('The attendance worker could not be started.');
            }
        } catch (Throwable $exception) {
            // Do not leave an unstarted job waiting for a later, unrelated upload.
            $connection = config('queue.connections.attendance-imports.connection');
            DB::connection($connection)->table(config('queue.connections.attendance-imports.table', 'jobs'))
                ->where('queue', $job->queue)->whereNull('reserved_at')->delete();
            throw $exception;
        }
    }
}
