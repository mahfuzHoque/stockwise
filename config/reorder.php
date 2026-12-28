<?php

return [
    // Average daily usage is measured over this many past days of Issue entries.
    'usage_days' => (int) env('REORDER_USAGE_DAYS', 30),
];
