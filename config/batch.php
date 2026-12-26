<?php

return [

    // A batch is flagged "near expiry" when it expires within this many days.
    // Set BATCH_NEAR_EXPIRY_DAYS in .env to change it without editing code.
    'near_expiry_days' => (int) env('BATCH_NEAR_EXPIRY_DAYS', 30),

];