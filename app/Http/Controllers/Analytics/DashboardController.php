<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 25 - Operational Dashboard. Available to every authenticated
 * role; DashboardService::buildForUser() decides which widgets that role
 * sees and whether action buttons render (Auditor is read-only).
 */
class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboardService): View
    {
        $dashboard = $dashboardService->buildForUser($request->user());

        return view('dashboard', $dashboard);
    }
}
