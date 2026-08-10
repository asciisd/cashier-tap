<?php

namespace Asciisd\Cashier\Traits;

use Asciisd\Cashier\Cashier;
use Dompdf\Dompdf;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

trait Downloadable
{
    /**
     * Create an invoice download response.
     */
    public function download(array $data): Response
    {
        $product = $data['product'] ?? 'invoice';

        $filename = $product.'_'.$this->date()->month.'_'.$this->date()->year;

        return $this->downloadAs($filename, $data);
    }

    /**
     * Create an invoice download response with a specific filename.
     */
    public function downloadAs(string $filename, array $data): Response
    {
        // The filename ends up in a response header, so anything that could
        // terminate or escape the header value has to go.
        $filename = Str::limit(preg_replace('/[^\w\-. ]+/u', '_', $filename), 100, '');

        $filename = trim($filename) !== '' ? $filename : 'invoice';

        return new Response($this->pdf($data), 200, [
            'Content-Description' => 'File Transfer',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            'Content-Transfer-Encoding' => 'binary',
            'Content-Type' => 'application/pdf',
            'X-Vapor-Base64-Encode' => 'True',
        ]);
    }

    /**
     * Capture the invoice as a PDF and return the raw bytes.
     */
    public function pdf(array $data): string
    {
        if (! defined('DOMPDF_ENABLE_AUTOLOAD')) {
            define('DOMPDF_ENABLE_AUTOLOAD', false);
        }

        $dompdf = new Dompdf;
        $dompdf->setPaper(config('cashier.paper') ?: 'letter');
        $dompdf->loadHtml($this->view($data)->render());
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Get the View instance for the invoice.
     */
    public function view(array $data): ViewContract
    {
        $owner = $this->owner();

        // The bundled PDF view reads the application details, so make sure they
        // are always present even when the caller only passes its own data.
        return View::make('cashier::pdf_receipt', array_merge(
            Cashier::invoiceDataFor($owner),
            $data,
            ['invoice' => $this, 'owner' => $owner]
        ));
    }
}
