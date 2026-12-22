<?php
namespace App\Support;

class ReportHeading
{
    public static function for(object $report): array
    {
        $title = trim(preg_replace('/[\s\p{Z}]+/u', ' ', strip_tags(html_entity_decode(TextEncoding::repair($report->title ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $parts = preg_split('/\s+Market\b|(?<=\))Market\b/iu', $title, 2);
        $name = trim($parts[0]);
        if (count($parts) < 2) {
            $name = app(\App\Services\ReportSeo::class)->keyword($report);
        }
        $subtitle = trim($parts[1] ?? '', " ,:;-\t\n\r");
        // The forecast period lives in the heading; retain the original segmentation details below it.
        $subtitle = preg_replace('/[,;:\s]*(?:\(?20\d{2}\s*[-\x{2013}\x{2014}]\s*20\d{2}\)?)\s*$/u', '', $subtitle);
        $subtitle = trim($subtitle, " ,:;-");
        $start = config('report-seo.fixed_start_year', 2027);
        $end = config('report-seo.fixed_end_year', 2035);
        return ['title' => $name.' Market ('.$start.' - '.$end.')', 'subtitle' => $subtitle];
    }
}
