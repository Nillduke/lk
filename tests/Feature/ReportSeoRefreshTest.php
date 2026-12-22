<?php
namespace Tests\Feature;

use App\Services\ReportSeo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportSeoRefreshTest extends TestCase
{
    public function test_preview_does_not_write_and_apply_updates_only_active_metadata_and_is_repeatable(): void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('reports',function(Blueprint $t) {
            $t->id();$t->string('title');$t->string('slug');$t->string('keyword')->nullable();$t->string('description');$t->integer('status');$t->text('meta_title')->nullable();$t->text('meta_description')->nullable();$t->dateTime('updated_at')->nullable();
        });
        for($id=1;$id<=3;$id++) DB::table('reports')->insert(['id'=>$id,'title'=>'Example '.$id.' Market Forecast 2022-2028','slug'=>'example-'.$id,'keyword'=>'Example '.$id,'description'=>'Original report description','status'=>$id===3?0:1,'meta_title'=>'Old '.$id,'meta_description'=>null,'updated_at'=>'2026-01-01 00:00:00']);
        $before=DB::table('reports')->orderBy('id')->get()->keyBy('id');
        $prefix=storage_path('framework/testing/report-seo-'.bin2hex(random_bytes(6)));
        $files=[];
        try {
            $preview=$prefix.'-preview.csv';$files[]=$preview;$files[]=$preview.'.json';
            $this->artisan('reports:refresh-seo',['--output'=>$preview,'--batch'=>1])->assertExitCode(0);
            $this->assertEquals($before,DB::table('reports')->orderBy('id')->get()->keyBy('id'));
            $summary=json_decode(file_get_contents($preview.'.json'),true);
            $this->assertSame(2,$summary['changed']);$this->assertSame(0,$summary['applied']);
            $apply=$prefix.'-applied.csv';$files[]=$apply;$files[]=$apply.'.json';
            $this->artisan('reports:refresh-seo',['--apply'=>true,'--output'=>$apply,'--batch'=>2])->assertExitCode(0);
            $summary=json_decode(file_get_contents($apply.'.json'),true);
            $this->assertSame(2,$summary['applied']);
            foreach(DB::table('reports')->orderBy('id')->get() as $row) {
                $this->assertSame($before[$row->id]->title,$row->title);
                $this->assertSame($before[$row->id]->description,$row->description);
                if($row->status===1) {
                    $expected=app(ReportSeo::class)->generate($row);
                    $this->assertSame($expected['meta_title'],$row->meta_title);
                    $this->assertSame($expected['meta_description'],$row->meta_description);
                } else $this->assertEquals($before[$row->id],$row);
            }
            $repeat=$prefix.'-repeat.csv';$files[]=$repeat;$files[]=$repeat.'.json';
            $this->artisan('reports:refresh-seo',['--apply'=>true,'--output'=>$repeat])->assertExitCode(0);
            $summary=json_decode(file_get_contents($repeat.'.json'),true);
            $this->assertSame(0,$summary['changed']);$this->assertSame(0,$summary['applied']);
        } finally {
            foreach($files as $file) if(is_file($file)) unlink($file);
        }
    }
}
