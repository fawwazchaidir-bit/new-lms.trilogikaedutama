<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Http\Request;
use Spipu\Html2Pdf\Html2Pdf;

class CertificatePdfController extends Controller
{
    public function download(Certificate $certificate)
    {
        // Ensure certificate is published
        if ($certificate->status !== 'published') {
            abort(404);
        }

        // Increase memory limit for PDF generation if needed
        ini_set('memory_limit', '256M');
        ini_set('max_execution_time', 300);

        try {
            $content = view('livewire.certificate.show', [
                'certificate' => $certificate,
                'isValid' => true,
                'isPdf' => true
            ])->render();

            $html2pdf = new Html2Pdf('L', 'A4', 'en');
            $html2pdf->pdf->SetDisplayMode('fullpage');
            $html2pdf->writeHTML($content);

            $pdfContent = $html2pdf->output('', 'S');
            $filename = 'certificate-' . $certificate->certificate_code . '.pdf';

            return response($pdfContent, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        } catch (\Exception $e) {
            // Log error
            \Log::error('PDF Generation Error: ' . $e->getMessage());
            abort(500, 'Could not generate PDF.');
        }
    }
}
