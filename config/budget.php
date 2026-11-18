<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Block purchase orders that have no budget
    |--------------------------------------------------------------------------
    |
    | true  : Budget::check() returns "blocked" when no ACTIVE budget covers the
    |         scope on the PO date.
    | false : the PO is not blocked; only the approval thresholds are applied.
    |
    */
    'block_when_no_budget' => env('BUDGET_BLOCK_WHEN_MISSING', true),

    /*
    |--------------------------------------------------------------------------
    | Default escalation role
    |--------------------------------------------------------------------------
    |
    | Role named in an "escalate" result caused by exceeding the remaining budget
    | when no approval thresholds have been configured yet.
    |
    */
    'default_escalation_role' => 'approver',

];
