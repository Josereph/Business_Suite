<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Core\Tenancy\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Catalog\Services\ProductImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importación de productos: archivo → vista previa con errores por fila →
 * confirmación. El archivo se guarda fuera de la carpeta pública, separado
 * por empresa, y solo vive mientras dura la importación.
 */
class ProductImportController extends Controller
{
    private const SESSION_KEY = 'product_import_file';

    public function __construct(private readonly ProductImportService $service) {}

    public function create(): View
    {
        return view('catalog.import', ['analysis' => null]);
    }

    public function preview(Request $request, CompanyContext $context): View|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);

        $path = $request->file('file')?->storeAs('imports/'.$context->company()->ulid, Str::ulid().'.csv', 'local');
        abort_if($path === null || $path === false, 422);

        $analysis = $this->service->analyze(Storage::disk('local')->path($path));
        $request->session()->put(self::SESSION_KEY, $path);

        return view('catalog.import', ['analysis' => $analysis]);
    }

    public function store(Request $request, CompanyContext $context): RedirectResponse
    {
        $path = (string) $request->session()->get(self::SESSION_KEY);

        // El archivo debe ser de esta empresa (la ruta lleva su ULID) y seguir existiendo.
        abort_unless($path !== '' && str_starts_with($path, 'imports/'.$context->company()->ulid.'/') && Storage::disk('local')->exists($path), 404);

        $result = $this->service->import(Storage::disk('local')->path($path), (bool) $request->user()?->can('catalog.prices'));
        Storage::disk('local')->delete($path);
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('products.index')->with('status', "Importación completa: {$result['created']} creados, {$result['updated']} actualizados.");
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ProductImportService::COLUMNS, ',', '"', '');
            fputcsv($out, ['TOR-001', 'Tornillo 1/4 x 2"', '0.15', 'producto', 'UNI', 'Tornillería', '7401234567890', 'si', '100'], ',', '"', '');
            fputcsv($out, ['SRV-INST', 'Servicio de instalación', '25.00', 'servicio', 'SRV', 'Servicios', '', 'si', ''], ',', '"', '');
            fclose($out);
        }, 'plantilla-productos.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
