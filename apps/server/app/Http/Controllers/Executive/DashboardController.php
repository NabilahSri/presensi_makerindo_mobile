<?php

namespace App\Http\Controllers\Executive;

use App\Http\Controllers\Controller;
use App\Services\DashboardAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(protected DashboardAnalyticsService $analyticsService) {}

    public function index(Request $request): View
    {
        $perPage = in_array((int) $request->input('per_page'), [5, 10, 15, 25, 50])
            ? (int) $request->input('per_page')
            : 10;

        $data = $this->analyticsService->buildOverview(
            perPage: $perPage,
            taskScope: (string) $request->input('task_scope', 'daily'),
            taskDate: $request->input('task_date'),
            taskMonth: $request->input('task_month')
        );

        return view('executive.dashboard', $data);
    }
}
