<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Snapshot storage
    |--------------------------------------------------------------------------
    |
    | Snapshots are logical, household-scoped exports written to a private
    | disk. The "local" disk points at storage/app/private, so archives are
    | never reachable through the public web root.
    |
    */

    'disk' => env('SNAPSHOT_DISK', 'local'),

    'path' => env('SNAPSHOT_PATH', 'snapshots'),

    'format_version' => 1,

    /*
    |--------------------------------------------------------------------------
    | Scheduling defaults
    |--------------------------------------------------------------------------
    |
    | A household schedule is created with these values the first time an
    | administrator opens Settings -> Backups.
    |
    */

    'defaults' => [
        'keep_count' => 10,
        'keep_days' => null,
        'run_at' => '02:00',
    ],

    /*
    |--------------------------------------------------------------------------
    | Streaming
    |--------------------------------------------------------------------------
    |
    | Rows are streamed to JSONL so large ledgers never have to be loaded into
    | memory. Inserts are batched during a restore.
    |
    */

    'chunk_size' => 500,

    'restore_chunk_size' => 200,

];
