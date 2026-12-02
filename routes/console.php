<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('attendance-imports:resume', function () {
    $queues = \Illuminate\Support\Facades\DB::connection(config('queue.connections.attendance-imports.connection'))
        ->table(config('queue.connections.attendance-imports.table', 'jobs'))
        ->where(function ($query) {
            $query->where('queue', 'attendance-imports')->orWhere('queue', 'like', 'attendance-import-%');
        })
        ->whereNull('reserved_at')
        ->where('available_at', '<=', time())
        ->distinct()->pluck('queue');

    if ($queues->isEmpty()) {
        $this->info('No waiting attendance batches are available.');

        return 0;
    }

    $this->info('Resuming existing attendance batches without uploading again.');

    return $this->call('queue:work', [
        'connection' => 'attendance-imports',
        '--queue' => $queues->implode(','),
        '--stop-when-empty' => true,
        '--timeout' => 3600,
        '--tries' => 1,
        '--memory' => PHP_INT_MAX,
    ]);
})->purpose('Resume waiting attendance batches and exit when finished');
