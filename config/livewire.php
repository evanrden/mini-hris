<?php

/*
| Only the settings Mini HRIS changes; everything else keeps Livewire's defaults
| (vendor/livewire/livewire/config/livewire.php). Laravel merges the top-level keys.
*/

return [

    /*
    | Uploads are only attendance files (max 5 MB, the same limit the import checks), so the
    | temporary upload is capped at 5 MB too instead of Livewire's 12 MB, and limited to 20
    | uploads a minute.
    */
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:5120'],
        'directory' => null,
        'middleware' => 'throttle:20,1',
        'preview_mimes' => [],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
