<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Submission Grace Period
    |--------------------------------------------------------------------------
    |
    | Number of seconds after an assessment closes during which an attempt
    | that is already in progress may still be submitted. This absorbs
    | network latency when the attempt page auto-submits at the deadline,
    | so answers are not lost. New attempts can never be started late.
    |
    */
    'submission_grace_seconds' => (int) env('ASSESSMENT_SUBMISSION_GRACE_SECONDS', 30),
];
