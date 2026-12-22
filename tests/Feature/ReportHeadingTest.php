<?php
namespace Tests\Feature;

use App\Support\ReportHeading;
use Tests\TestCase;

class ReportHeadingTest extends TestCase
{
    public function test_heading_preserves_geography_and_moves_scope_to_subtitle(): void
    {
        config(['report-seo.fixed_start_year'=>2027,'report-seo.fixed_end_year'=>2035]);
        $report=(object)['keyword'=>'Sodium-Ion Battery','title'=>'Global And United States Sodium-Ion Battery Market Size, Share & Growth Analysis By Type (Prismatic, Pouch), And Regional Forecast, 2026-2035'];
        $original=$report->title;
        $result=ReportHeading::for($report);
        $this->assertSame('Global And United States Sodium-Ion Battery Market (2027 - 2035)',$result['title']);
        $this->assertSame('Size, Share & Growth Analysis By Type (Prismatic, Pouch), And Regional Forecast',$result['subtitle']);
        $this->assertSame($original,$report->title);
    }
    public function test_attached_market_suffix_and_unicode_year_range(): void
    {
        $result=ReportHeading::for((object)['title'=>'Tetraethylenepentamine (TEPA)Market Size & Share, 2026'."\u{2013}".'2035']);
        $this->assertSame('Tetraethylenepentamine (TEPA) Market (2027 - 2035)',$result['title']);
        $this->assertSame('Size & Share',$result['subtitle']);
    }
    public function test_short_title_does_not_invent_scope(): void
    {
        $result=ReportHeading::for((object)['title'=>'Biobanking Market','keyword'=>'Biobanking']);
        $this->assertSame('Biobanking Market (2027 - 2035)',$result['title']);
        $this->assertSame('',$result['subtitle']);
    }
}
