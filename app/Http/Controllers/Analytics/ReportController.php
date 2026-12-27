<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Models\MasterData\Warehouse;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    private const PAGE_ROWS = 200;

    private const PDF_ROWS = 1000;

    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): RedirectResponse
    {
        $first = array_key_first($this->reports->availableTo($request->user()));
        abort_if($first === null, 403);

        return to_route('reports.show', $first);
    }

    public function show(ReportRequest $request, string $report): View
    {
        $available = $this->authorizeReport($request, $report);

        return view('reports.show', [
            'report' => $report,
            'available' => $available,
            'filters' => $request->validated(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'data' => $this->reports->build($report, $request->validated()),
            'pageRows' => self::PAGE_ROWS,
        ]);
    }

    public function export(ReportRequest $request, string $report, string $format): Response
    {
        $this->authorizeReport($request, $report);
        $filters = $request->validated();
        $data = $this->reports->build($report, $filters);
        $filename = "{$report}-{$filters['from']}-to-{$filters['to']}";

        if ($format === 'csv') {
            return $this->csv($data, "{$filename}.csv");
        }

        if (count($data['rows']) > self::PDF_ROWS) {
            return to_route('reports.show', ['report' => $report] + $filters)
                ->withErrors(['format' => 'This report is too long for a PDF. Choose a shorter period or export it as CSV.']);
        }

        return Pdf::loadView('reports.pdf', ['data' => $data, 'filters' => $filters])
            ->setPaper('a4', 'landscape')
            ->download("{$filename}.pdf");
    }

    /** @return array<string, string> the reports this user may open */
    private function authorizeReport(Request $request, string $report): array
    {
        $available = $this->reports->availableTo($request->user());
        abort_unless(isset($available[$report]), 403);

        return $available;
    }

    private function csv(array $data, string $filename): Response
    {
        return response()->streamDownload(function () use ($data) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF"); // Lets Excel read names in any language.
            foreach ([$data['columns'], ...$data['rows']] as $row) {
                fputcsv($file, array_map($this->safeCell(...), $row), escape: '');
            }
            fclose($file);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stop a spreadsheet from running a product or supplier name as a formula. */
    private function safeCell(mixed $value): mixed
    {
        return is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value)
            ? "'{$value}"
            : $value;
    }
}
