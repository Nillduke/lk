<?php
namespace Tests\Feature;

use App\Http\Controllers\SiteController;
use App\Support\CatalogueMeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class CatalogueMetaTest extends TestCase
{
    public function test_saved_description_is_plain_text_and_pagination_is_distinct(): void
    {
        $industry = (object) ['name' => 'Healthcare', 'meta_description' => '<p>Healthcare &amp; life sciences&nbsp; research.</p>'];
        $this->assertSame('Healthcare & life sciences research.', CatalogueMeta::description($industry));
        $this->assertSame('Page 2: Healthcare & life sciences research.', CatalogueMeta::description($industry, 2));
        $this->assertSame('Page 10: Healthcare & life sciences research.', CatalogueMeta::description($industry, 10));
        $this->assertStringNotContainsString('Page 1:', CatalogueMeta::description($industry, 1));
    }

    public function test_empty_and_future_category_descriptions_have_relevant_fallbacks(): void
    {
        foreach (['Chemicals &amp; Advanced Materials', 'Industrial Robotics'] as $name) {
            $industry = (object) ['name' => $name, 'meta_description' => ' <p>&nbsp;</p> '];
            $description = CatalogueMeta::description($industry);
            $this->assertStringContainsString(html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $description);
            $this->assertStringContainsString('market research reports', $description);
            $this->assertSame('Page 3: '.$description, CatalogueMeta::description($industry, 3));
        }
        $this->assertStringContainsString('across industries', CatalogueMeta::description(null));
    }

    public function test_controller_supplies_meta_description_for_category_and_all_report_pagination(): void
    {
        // Isolated test database; the application and production databases are never written.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // Adapt the existing MySQL report-preview function for this SQLite fixture.
        DB::connection()->setQueryGrammar(new class(DB::connection()) extends \Illuminate\Database\Query\Grammars\SQLiteGrammar {
            public function compileSelect(\Illuminate\Database\Query\Builder $query)
            {
                return str_replace('LEFT(content, 850)', 'SUBSTR(content, 1, 850)', parent::compileSelect($query));
            }
        });
        Schema::create('categories', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('slug'); $t->string('meta_title')->nullable(); $t->text('meta_description')->nullable();
        });
        Schema::create('reports', function (Blueprint $t) {
            $t->id(); $t->string('title'); $t->string('slug'); $t->integer('category_id'); $t->integer('status'); $t->date('pub_date');
        });
        Schema::create('reports_meta', function (Blueprint $t) { $t->integer('report_id'); $t->text('content')->nullable(); });
        Schema::create('reports_licenses', function (Blueprint $t) { $t->integer('report_id'); $t->integer('lic_price'); });
        DB::table('categories')->insert(['id' => 1, 'name' => 'Healthcare', 'slug' => 'healthcare', 'meta_description' => 'Healthcare market research and analysis.']);
        for ($id = 1; $id <= 25; $id++) DB::table('reports')->insert(['id' => $id, 'title' => 'Report '.$id, 'slug' => 'report-'.$id, 'category_id' => 1, 'status' => 1, 'pub_date' => '2026-12-01']);
        foreach ([['healthcare',1], ['healthcare',2], [null,1], [null,3]] as [$slug,$page]) {
            $request = Request::create('https://www.eternityinsights.com/'.($slug ? 'industry/'.$slug : 'all-reports').'?page='.$page);
            $this->app->instance('request', $request);
            $view = app(SiteController::class)->listing($request, $slug);
            $data = $view->getData();
            $this->assertSame($page, $data['cataloguePagination']->currentPage());
            $this->assertSame(CatalogueMeta::description($data['industry'], $page), $data['meta_description']);
            $this->assertNotEmpty($data['meta_description']);
        }
    }
}
