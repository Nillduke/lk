<?php
namespace App\Support;

class CatalogueMeta
{
    public static function description(?object $industry, int $page = 1): string
    {
        $name = self::plain($industry->name ?? '');
        $description = self::plain($industry->meta_description ?? '');
        if ($description === '') {
            $description = $name !== ''
                ? 'Explore '.$name.' market research reports covering market size, industry trends, competitive analysis and growth forecasts from Eternity Insights.'
                : 'Explore market research reports across industries, covering market size, emerging trends, competitive analysis and growth forecasts from Eternity Insights.';
        }
        return ($page > 1 ? 'Page '.$page.': ' : '').$description;
    }

    private static function plain(string $text): string
    {
        $text = strip_tags(html_entity_decode(TextEncoding::repair($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $text));
    }
}
