<?php

namespace App\Http\Controllers\Control;

use App\Http\Controllers\Controller;
use App\Models\Control\AuditLog;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeView();

        $logs = AuditLog::query()
            ->when($request->filled('user'), fn ($q) => $q->where('user_name', 'like', '%'.$request->user.'%'))
            ->when($request->filled('document'), fn ($q) => $q->where('document_ref', 'like', '%'.$request->document.'%'))
            ->when($request->filled('module'), fn ($q) => $q->where('module', $request->module))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->to))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $modules = AuditLog::query()->distinct()->orderBy('module')->pluck('module');

        return view('control.audit.index', compact('logs', 'modules'));
    }

    /**
     * Single place that decides who may view the audit log.
     * TODO: restrict to Admin and Auditor once roles exist.
     */
    private function authorizeView(): void
    {
        abort_unless(auth()->user()?->hasRole('admin', 'auditor'), 403);
    }
}