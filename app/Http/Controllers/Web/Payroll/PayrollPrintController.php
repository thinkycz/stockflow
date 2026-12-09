<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Payroll;

use App\Domain\Payroll\PayrollPdfRenderer;
use App\Domain\Payroll\PayrollReportReadService;
use App\Domain\Workforce\AttendanceService;
use App\Models\Store;
use App\Models\User;
use App\Support\ActiveStoreResolver;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Typer;

class PayrollPrintController
{
    /**
     * Render printable payslips for the selected month.
     */
    public function __invoke(Request $request): HttpResponse|Response
    {
        $admin = User::mustAuth();
        $store = ActiveStoreResolver::resolveIncludingInactive($request, $admin);
        if (!$store instanceof Store || $store->isWarehouse()) {
            \abort(404);
        }
        $now = CarbonImmutable::now(AttendanceService::BUSINESS_TIMEZONE);
        $year = Typer::parseNullableInt($request->query('year')) ?? $now->year;
        $month = Typer::parseNullableInt($request->query('month')) ?? $now->month;
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            $year = $now->year;
            $month = $now->month;
        }
        $report = (new PayrollReportReadService())->build($admin, $store, $year, $month);
        $workerId = Typer::parseNullableInt($request->query('worker_id'));
        if ($workerId !== null) {
            $payslips = Typer::assertArray($report['payslips'] ?? null);
            $report['payslips'] = \array_values(\array_filter(
                $payslips,
                static fn(mixed $payslip): bool => $workerId === Typer::assertInt(
                    Typer::assertArray($payslip)['worker_id'] ?? null,
                ),
            ));
        }

        $print = [
            'active_store' => ['id' => $store->getKey(), 'name' => $store->getName()],
            'payroll_report' => $report,
            'simple' => $request->boolean('simple'),
            'worker_id' => $workerId,
        ];

        if ($request->query('format') === 'pdf') {
            if ($report['payslips'] === []) {
                return new HttpResponse('', 404, ['Cache-Control' => 'private, no-store']);
            }

            return new HttpResponse((new PayrollPdfRenderer())->render($print, $admin->getLocale()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => \sprintf('attachment; filename="payslips-%04d-%02d.pdf"', $year, $month),
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return Inertia::render('payroll/Print', $print);
    }
}
