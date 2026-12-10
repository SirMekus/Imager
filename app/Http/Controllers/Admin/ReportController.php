<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReportResource;
use App\Services\AdminReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /** Longest range the page accepts (Pixelforge's /v1/usage limit). */
    private const MAX_DAYS = 92;

    /** Shown when no range is given. */
    private const DEFAULT_DAYS = 30;

    public function __invoke(Request $request, AdminReport $report): Response
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $today = CarbonImmutable::now('UTC')->startOfDay();
        $to = isset($validated['to']) ? CarbonImmutable::parse($validated['to'], 'UTC') : $today;
        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'], 'UTC')
            : $to->subDays(self::DEFAULT_DAYS - 1);

        if ($from->greaterThan($to)) {
            $from = $to;
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS - 1);
        }

        return Inertia::render('admin/Report', [
            'report' => new AdminReportResource($report->build($from, $to)),
            'maxDays' => self::MAX_DAYS,
        ]);
    }
}
