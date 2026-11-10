<?php

return [

    /*
    | Office hours. Clocking in after work_start counts as late.
    | Change these to match the company's working hours.
    */
    'work_start' => env('HRIS_WORK_START', '08:00'),
    'work_end' => env('HRIS_WORK_END', '17:00'),

];
