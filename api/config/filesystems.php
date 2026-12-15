<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DRIVER', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Default Cloud Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Many applications store files both locally and in the cloud. For this
    | reason, you may specify a default "cloud" driver here. This driver
    | will be bound as the Cloud disk implementation in the container.
    |
    */

    'cloud' => env('FILESYSTEM_CLOUD', 's3'),

    'signed_storage_url_expires_after' => 5,

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'visibility' => env('LOCAL_FILESYSTEM_VISIBILITY', 'private'),
            'directory_visibility' => env('LOCAL_FILESYSTEM_VISIBILITY', 'private'),
            'serve' => true,
        ],

        // Keep notification snapshots outside the served local disk. The queue
        // worker and PHP-FPM can share a group even when they use different UIDs.
        'local-notifications' => [
            'driver' => 'local',
            'root' => storage_path('notifications'),
            'visibility' => 'private',
            'permissions' => [
                'file' => ['private' => 0640],
                'dir' => ['private' => 0750],
            ],
            'throw' => true,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('S3_ACCESS_KEY_ID', env('AWS_ACCESS_KEY_ID')),
            'secret' => env('S3_SECRET_ACCESS_KEY', env('AWS_SECRET_ACCESS_KEY')),
            'token' => env('S3_SESSION_TOKEN', env('S3_ACCESS_KEY_ID') ? null : env('AWS_SESSION_TOKEN')),
            'region' => env('S3_REGION', env('AWS_DEFAULT_REGION')),
            'bucket' => env('S3_BUCKET', env('AWS_BUCKET')),
            'url' => env('S3_URL', env('AWS_URL')),
            'endpoint' => env('S3_ENDPOINT', env('AWS_ENDPOINT')),
            'use_path_style_endpoint' => env('S3_USE_PATH_STYLE_ENDPOINT', env('AWS_USE_PATH_STYLE_ENDPOINT', true)),
            'temporary_url_rewrites' => json_decode(env('AWS_TEMPORARY_URL_REWRITES', '{}'), true),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
