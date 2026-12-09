@use('Carbon\CarbonImmutable')

<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $label('print_title') }}</title>
    <style>
        @page { margin: 14mm; }
        body { font-family: "DejaVu Sans"; font-size: 10pt; color: #111; }
        h1 { font-size: 17pt; margin: 0 0 2mm; }
        h2 { font-size: 11pt; margin: 4mm 0 2mm; }
        p { margin: 0 0 2mm; }
        header { padding-bottom: 2mm; margin-bottom: 4mm; border-bottom: 1px solid #bbb; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 1.5mm 1mm; border-bottom: 1px solid #ddd; text-align: left; }
        .shifts th, .shifts td { font-size: 9pt; padding: 0.65mm 1mm; line-height: 1.15; }
        .right { text-align: right; white-space: nowrap; }
        .detailed + .detailed { page-break-before: always; }
        .simple { page-break-inside: avoid; }
        .simple header { margin-bottom: 3mm; }
        .cut-line { border-bottom: 1px dashed #555; margin-bottom: 4mm; padding-bottom: 4mm; }
        .adjustment { margin-bottom: 2mm; overflow-wrap: break-word; }
        .summary { width: 80mm; margin: 4mm 0 0 auto; page-break-inside: avoid; }
        .summary td { border: 0; padding: 0.8mm 1mm; }
        .total td { border-top: 1px solid #777; font-weight: bold; }
        .receipt { margin-top: 5mm; padding-top: 3mm; border-top: 1px solid #bbb; page-break-inside: avoid; }
        .signature { width: 90%; height: 7mm; border-bottom: 1px solid #111; }
        .receipt td { width: 50%; border: 0; }
        .warning { font-size: 9pt; margin-top: 4mm; }
    </style>
</head>
<body>
@php
    $period = sprintf('%04d-%02d', $payroll_report['year'], $payroll_report['month']);
    $money = static fn ($value) => $value === null ? '—' : number_format((float) $value, 2, ',', ' ') . ' Kč';
    $duration = static function ($seconds) {
        if ($seconds === null) {
            return '—';
        }

        $minutes = (int) round(abs($seconds) / 60);

        return ($seconds < 0 ? '−' : '') . sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    };
@endphp
@foreach ($payroll_report['payslips'] as $payslip)
    <article @class(['simple' => $simple, 'detailed' => !$simple, 'cut-line' => $simple && !$loop->last])>
        <header>
            <h1>{{ $label('print_title') }}</h1>
            <p><strong>{{ $payslip['worker_name'] }}</strong></p>
            <p>{{ $active_store['name'] }} · {{ $period }}</p>
        </header>

        @if (!$simple)
            <table class="shifts">
                <thead>
                    <tr>
                        <th>{{ $label('date') }}</th>
                        <th>{{ $label('interval') }}</th>
                        <th class="right">{{ $label('planned') }}</th>
                        <th class="right">{{ $label('actual') }}</th>
                        <th class="right">{{ $label('rate') }}</th>
                        <th class="right">{{ $label('amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payslip['shifts'] as $shift)
                        <tr>
                            <td>{{ CarbonImmutable::parse($shift['date'])->format('j.n.Y') }}</td>
                            <td>{{ $shift['start_time'] }}–{{ $shift['end_time'] }}</td>
                            <td class="right">{{ $duration($shift['planned_minutes'] * 60) }}</td>
                            <td class="right">{{ $shift['attendance_incomplete'] ? '—' : $duration($shift['actual_seconds']) }}</td>
                            <td class="right">{{ $money($shift['hourly_rate']) }}</td>
                            <td class="right">{{ $money($shift['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($payslip['adjustments'] !== [])
            <h2>{{ $label('adjustments') }}</h2>
            @foreach ($payslip['adjustments'] as $adjustment)
                <p class="adjustment">
                    <strong>{{ $label('adjustment_types.' . $adjustment['type']) }}</strong>
                    {{ $adjustment['reason'] }}
                    {{ $adjustment['type'] === 'deduction' ? '−' : '+' }}{{ $money($adjustment['amount']) }}
                </p>
            @endforeach
        @endif

        <table class="summary">
            @if (!$simple)
                <tr><td>{{ $label('planned') }}</td><td class="right">{{ $duration($payslip['planned_minutes'] * 60) }}</td></tr>
                <tr><td>{{ $label('actual') }}</td><td class="right">{{ $duration($payslip['actual_seconds']) }}</td></tr>
            @endif
            <tr><td>{{ $label('base_amount') }}</td><td class="right">{{ $money($payslip['base_amount']) }}</td></tr>
            <tr><td>{{ $label('adjustment_types.tip') }}</td><td class="right">+{{ $money($payslip['tip_amount']) }}</td></tr>
            <tr><td>{{ $label('adjustment_types.deduction') }}</td><td class="right">−{{ $money($payslip['deduction_amount']) }}</td></tr>
            <tr class="total"><td>{{ $label('final_amount') }}</td><td class="right">{{ $money($payslip['final_amount']) }}</td></tr>
        </table>

        @if ($simple)
            <section class="receipt">
                <p>{{ $label('receipt_confirmation') }}</p>
                <table>
                    <tr>
                        <td>{{ $label('receipt_date') }}<div class="signature"></div></td>
                        <td>{{ $label('worker_signature') }}<div class="signature"></div></td>
                    </tr>
                </table>
            </section>
        @elseif ($payslip['incomplete_count'] > 0 || $payslip['unmatched_count'] > 0)
            <p class="warning">{{ strtr($label('attendance_warning'), [
                '{incomplete}' => $payslip['incomplete_count'],
                '{unmatched}' => $payslip['unmatched_count'],
            ]) }}</p>
        @endif
    </article>
@endforeach
</body>
</html>
