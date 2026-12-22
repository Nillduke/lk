<?php
namespace Tests\Feature;

use App\Services\ReportSeo;
use Tests\TestCase;

class ReportSeoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['report-seo.fixed_start_year'=>null, 'report-seo.fixed_end_year'=>null]);
    }

    public function test_site_configuration_uses_the_requested_years_for_every_report(): void
    {
        config(['report-seo.fixed_start_year'=>2027, 'report-seo.fixed_end_year'=>2035]);
        $result=app(ReportSeo::class)->generate((object)['id'=>2,'keyword'=>'Foil','title'=>'Foil Market Forecast 2022-2028']);
        $this->assertSame('Foil Market Size & Growth Report, 2027'."\u{2013}".'2035',$result['meta_title']);
        $this->assertStringContainsString('2027-2035',$result['meta_description']);
        $this->assertSame('fixed',$result['year_source']);
    }
    public function test_document_templates_use_database_keyword_and_forecast_range(): void
    {
        $report = (object)['id'=>1,'keyword'=>'Biobanking Market','title'=>'Biobanking Market Size, Share and Forecast, 2026-2035'];
        $result = app(ReportSeo::class)->generate($report);
        $this->assertSame('Biobanking Market Size, Share & Forecast 2035',$result['meta_title']);
        $this->assertSame('Biobanking market size, share and forecast to 2035. Review growth drivers, key segments, regional trends and top companies.',$result['meta_description']);
        $this->assertSame(2026,$result['start_year']);
        $this->assertSame(2035,$result['end_year']);
        $this->assertSame('title_range',$result['year_source']);
    }

    public function test_missing_keyword_is_derived_without_changing_the_report_title(): void
    {
        $report = (object)['id'=>2,'keyword'=>null,'title'=>'Custom Orthopaedic Shoes Market Size, Share, By Type, Forecast 2026-2035'];
        $result = app(ReportSeo::class)->generate($report);
        $this->assertSame('Custom Orthopaedic Shoes',$result['keyword']);
        $this->assertSame('Custom Orthopaedic Shoes Market Size & Growth Report, 2026'."\u{2013}".'2035',$result['meta_title']);
        $this->assertStringNotContainsString('By Type',$result['meta_title']);
        $this->assertSame('Custom Orthopaedic Shoes Market Size, Share, By Type, Forecast 2026-2035',$report->title);
    }

    public function test_forecast_period_comes_from_content_instead_of_historical_chart_dates(): void
    {
        $report = (object)['id'=>7,'keyword'=>'Cold Forming Foil','title'=>'Cold Forming Foil Market Forecast To 2028','content'=>'<h2>Market Size 2018-2028</h2><p>2018-2020 as historic period, 2021 as base year, and 2022-2028 as forecast period.</p>'];
        $result = app(ReportSeo::class)->generate($report);
        $this->assertSame(2022,$result['start_year']);
        $this->assertSame(2028,$result['end_year']);
        $this->assertStringContainsString('2022'."\u{2013}".'2028',$result['meta_title']);
        $this->assertSame('content_forecast',$result['year_source']);
    }

    public function test_fixed_year_override_is_explicit_and_does_not_use_old_report_years(): void
    {
        $report = (object)['id'=>2,'keyword'=>'Foil','title'=>'Foil Market Forecast 2022-2028'];
        $result = app(ReportSeo::class)->generate($report,2027,2035);
        $this->assertSame('fixed',$result['year_source']);
        $this->assertStringContainsString('2027'."\u{2013}".'2035',$result['meta_title']);
        $this->assertStringContainsString('2027-2035',$result['meta_description']);
    }

    public function test_unknown_years_use_only_supplied_undated_templates(): void
    {
        $result = app(ReportSeo::class)->generate((object)['id'=>1,'keyword'=>'Robotics','title'=>'Robotics Market']);
        $this->assertSame('Robotics Market Report: Size, Share & Trends',$result['meta_title']);
        $this->assertSame('Robotics market size, share, CAGR and outlook by type, application and region, plus top companies.',$result['meta_description']);
        $this->assertNull($result['end_year']);
        $this->assertStringNotContainsString('{',$result['meta_description']);
    }

    public function test_market_attached_to_closing_parenthesis_is_not_repeated(): void
    {
        $result=app(ReportSeo::class)->generate((object)['id'=>1,'keyword'=>'Tetraethylenepentamine (TEPA)Market','title'=>'Tetraethylenepentamine (TEPA)Market Size, Share, Forecast 2026-2035']);
        $this->assertSame('Tetraethylenepentamine (TEPA)',$result['keyword']);
        $this->assertStringContainsString('(TEPA) Market Size',$result['meta_title']);
        $this->assertStringNotContainsString('Market Market',$result['meta_title']);
    }

    public function test_all_fifteen_pairs_rotate_stably_without_placeholders_or_duplicate_market(): void
    {
        $titles=[]; $descriptions=[];
        for ($id=1;$id<=15;$id++) {
            $report=(object)['id'=>$id,'keyword'=>'Food &amp; Beverages Market','title'=>'Food & Beverages Market Forecast 2026-2035'];
            $result=app(ReportSeo::class)->generate($report);
            $this->assertSame($result,app(ReportSeo::class)->generate($report));
            $this->assertSame($id,$result['title_template']);
            $this->assertSame($id,$result['description_template']);
            $this->assertStringNotContainsString('{',$result['meta_title'].$result['meta_description']);
            $this->assertStringNotContainsString('Market Market',$result['meta_title']);
            $titles[]=$result['meta_title'];$descriptions[]=$result['meta_description'];
        }
        $this->assertCount(15,array_unique($titles));
        $this->assertCount(15,array_unique($descriptions));
    }
}
