<?php
namespace App\Services;

use App\Support\TextEncoding;

class ReportSeo
{
    private function text(string $value): string
    {
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', strip_tags(html_entity_decode(TextEncoding::repair($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    public function keyword(object $report): string
    {
        $title = $this->text($report->title ?? '');
        $fromTitle = trim(preg_split('/\s+Market\b|(?<=\))Market\b/i', $title, 2)[0]);
        $keyword = $this->text($report->keyword ?? '');
        // Legacy keyword columns were limited to 100 characters; retain a full market name.
        if ($keyword === '' || (mb_strlen($keyword) >= 100 && mb_strlen($fromTitle) > mb_strlen($keyword))) $keyword = $fromTitle;
        $keyword = trim(preg_replace('/\bMarket(?:\s+Market)*$/i', '', $keyword));
        if ($keyword === '' || preg_match('/\[(?:KEYWORD|Market Name)\]|^XX(?:\.XX)?$/i', $keyword)) throw new \RuntimeException('Missing market keyword');
        return $keyword;
    }

    public function years(object $report, ?int $fixedStart = null, ?int $fixedEnd = null): array
    {
        $fixedStart ??= config('report-seo.fixed_start_year');
        $fixedEnd ??= config('report-seo.fixed_end_year');
        if ($fixedStart !== null || $fixedEnd !== null) {
            if (!$fixedStart || !$fixedEnd || $fixedStart >= $fixedEnd || $fixedStart < 2000 || $fixedEnd > 2100) throw new \InvalidArgumentException('Invalid fixed forecast years');
            return [$fixedStart, $fixedEnd, 'fixed'];
        }
        $title = $this->text($report->title ?? '');
        // Prefer the explicit forecast range in the report title, rather than historical chart dates.
        if (preg_match_all('/\b(20\d{2})\s*(?:-|\x{2013}|\x{2014}|to)\s*(20\d{2})\b/iu', $title, $matches, PREG_SET_ORDER)) {
            foreach (array_reverse($matches) as $match) if ($match[1] < $match[2]) return [(int)$match[1], (int)$match[2], 'title_range'];
        }
        $content = $this->text($report->content ?? '');
        if (preg_match('/\b(20\d{2})\s*(?:-|\x{2013}|\x{2014}|to)\s*(20\d{2})\s+(?:as\s+)?(?:the\s+)?forecast period\b/iu', $content, $match) && $match[1] < $match[2]) return [(int)$match[1], (int)$match[2], 'content_forecast'];
        if (preg_match('/\bforecast(?:s)?\b[^.!?]{0,80}?\b(20\d{2})\b/i', $title, $match)) return [null, (int)$match[1], 'title_end_year'];
        return [null, null, 'undated'];
    }

    private function select(array $templates, int $index, ?int $start, ?int $end): array
    {
        for ($offset = 0; $offset < count($templates); $offset++) {
            $selected = ($index + $offset) % count($templates);
            $template = $templates[$selected];
            if (str_contains($template, '{PERIOD}') && (!$start || !$end)) continue;
            if (str_contains($template, '{END_YEAR}') && !$end) continue;
            return [$template, $selected + 1];
        }
        throw new \RuntimeException('No usable metadata template');
    }

    public function generate(object $report, ?int $fixedStart = null, ?int $fixedEnd = null): array
    {
        $keyword = $this->keyword($report);
        [$start, $end, $source] = $this->years($report, $fixedStart, $fixedEnd);
        $index = max(0, (int)($report->id ?? 1) - 1) % 15;
        [$title, $titleTemplate] = $this->select(config('report-seo.titles'), $index, $start, $end);
        [$description, $descriptionTemplate] = $this->select(config('report-seo.descriptions'), $index, $start, $end);
        $replace = ['{KEYWORD}' => $keyword, '{PERIOD}' => $start.'-'.$end, '{END_YEAR}' => (string)$end];
        $title = strtr($title, array_replace($replace, ['{PERIOD}' => $start."\u{2013}".$end]));
        $description = strtr($description, $replace);
        if (mb_strlen($title) > 500 || mb_strlen($description) > 500) throw new \RuntimeException('Metadata exceeds database field limit');
        return ['meta_title' => $title, 'meta_description' => $description, 'keyword' => $keyword, 'start_year' => $start, 'end_year' => $end, 'year_source' => $source, 'title_template' => $titleTemplate, 'description_template' => $descriptionTemplate];
    }
}
