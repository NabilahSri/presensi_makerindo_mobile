<?php

namespace App\Http\Controllers\Supervisor;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Services\DashboardAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(protected DashboardAnalyticsService $analyticsService) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user || (! $user->can_approve_leaves && ! $user->hasRole('super_admin') && ! $user->hasRole('ceo'))) {
            abort(403, 'Anda tidak memiliki wewenang mengakses Dasbor Atasan.');
        }

        $perPage = in_array((int) $request->input('per_page'), [5, 10, 15, 25, 50])
            ? (int) $request->input('per_page')
            : 10;

        $data = $this->analyticsService->buildOverview(
            perPage: $perPage,
            taskScope: (string) $request->input('task_scope', 'daily'),
            taskDate: $request->input('task_date'),
            taskMonth: $request->input('task_month')
        );
        $data['pendingApprovals'] = LeaveRequest::with('user')
            ->where('status', 'PENDING')
            ->where('user_id', '!=', $user->id)
            ->latest()
            ->take(5)
            ->get();

        return view('supervisor.dashboard', $data);
    }
}
