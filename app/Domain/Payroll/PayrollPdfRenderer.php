<?php

declare(strict_types=1);

namespace App\Domain\Payroll;

use Dompdf\Dompdf;
use Illuminate\Support\Arr;
use Thinkycz\LaravelCore\Support\Typer;

final class PayrollPdfRenderer
{
    /**
     * @param array{active_store: array{id: int, name: string}, payroll_report: array<string, mixed>, simple: bool, worker_id: int|null} $print
     */
    public function render(array $print, string $locale): string
    {
        $locale = \in_array($locale, ['cs', 'en', 'sk'], true) ? $locale : 'en';
        $messages = Typer::assertArray(\json_decode(
            Typer::assertString(\file_get_contents(\resource_path('js/i18n/' . $locale . '.json'))),
            true,
            flags: \JSON_THROW_ON_ERROR,
        ));
        $labels = Typer::assertArray($messages['payroll'] ?? null);
        $label = static fn(string $key): string => Typer::assertString(Arr::get($labels, $key));

        $pdf = new Dompdf();
        $pdf->getOptions()->setIsRemoteEnabled(false);
        $pdf->getOptions()->setDefaultFont('DejaVu Sans');
        $pdf->setPaper('A4');
        $pdf->loadHtml(\view('payroll.pdf', [...$print, 'locale' => $locale, 'label' => $label])->render(), 'UTF-8');
        $pdf->render();

        return Typer::assertString($pdf->output());
    }
}
