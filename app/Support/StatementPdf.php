<?php

namespace App\Support;

use App\Enums\DocumentLayout;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * A client statement as a PDF, in the business's invoice design: the same logo, colours, font and
 * footer details as its invoices.
 */
class StatementPdf
{
    public static function render(ClientStatement $statement): string
    {
        return Pdf::loadHTML(self::html($statement))
            ->setPaper('a4')
            ->output();
    }

    public static function html(ClientStatement $statement): string
    {
        $client = $statement->client;
        $business = $client->business;
        $design = DocumentDesign::forBusiness($business);

        $businessAddress = array_values(array_filter([
            $business->address_line_1,
            $business->address_line_2,
            $business->city,
            $business->county,
            $business->postcode,
        ]));
        $footerLines = DocumentPdf::footerLines($business, $businessAddress, $design->footerDetails);

        return view('pdf.statement', [
            'statement' => $statement,
            'business' => $business,
            'client' => $client,
            'design' => $design,
            // Layouts with a filled band or header row get a filled table header here too.
            'filledHeader' => in_array($design->layout, [DocumentLayout::Modern, DocumentLayout::Bold, DocumentLayout::Corporate], true),
            'preview' => false,
            'pdfTitle' => "Statement for {$client->name}",
            'money' => fn (int $pence) => $statement->money($pence),
            'signed' => fn (int $pence) => $pence < 0 ? '-'.$statement->money(abs($pence)) : $statement->money($pence),
            'businessAddress' => $businessAddress,
            'footerLines' => $footerLines,
            'footerHeight' => DocumentPdf::footerHeight($footerLines, $design->footer),
        ])->render();
    }
}
