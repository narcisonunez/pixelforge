<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Reports\ProfitReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request, ProfitReport $report): Response
    {
        $input = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        $end = CarbonImmutable::parse($input['end'] ?? 'today', 'UTC');
        $start = CarbonImmutable::parse($input['start'] ?? $end->subDays(29)->toDateString(), 'UTC');

        if ($start->gt($end)) {
            $start = $end;
        }

        if ($start->diffInDays($end) >= ProfitReport::MAX_DAYS) {
            $start = $end->subDays(ProfitReport::MAX_DAYS - 1);
        }

        return Inertia::render('admin/Report', [
            'range' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'report' => $report->build($start, $end),
        ]);
    }
}
