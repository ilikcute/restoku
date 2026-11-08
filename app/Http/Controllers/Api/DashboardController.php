<?php

namespace App\Http\Controllers\Api;

use App\Repositories\DashboardRepository;
use Illuminate\Http\Request;

class DashboardController extends BaseApiController
{
    protected DashboardRepository $dashboardRepository;

    public function __construct(DashboardRepository $dashboardRepository)
    {
        $this->dashboardRepository = $dashboardRepository;
    }

    public function stats(Request $request)
    {
        $stats = $this->dashboardRepository->getStats($request->user()->tenant_id);

        return $this->successResponse($stats);
    }
}
