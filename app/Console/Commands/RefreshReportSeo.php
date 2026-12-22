<?php
namespace App\Console\Commands;

use App\Services\ReportSeo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RefreshReportSeo extends Command
{
    protected $signature = 'reports:refresh-seo {--apply : Write the generated metadata to active reports} {--batch=1000} {--start-year=} {--end-year=} {--output= : Private CSV audit path}';
    protected $description = 'Preview or apply the supplied report metadata templates using live report data';

    public function handle(ReportSeo $seo): int
    {
        $batch = (int)$this->option('batch');
        if ($batch < 1 || $batch > 5000) { $this->error('Batch must be between 1 and 5000.'); return self::FAILURE; }
        $start = $this->option('start-year') === null ? null : (int)$this->option('start-year');
        $end = $this->option('end-year') === null ? null : (int)$this->option('end-year');
        if (($start !== null || $end !== null) && (!$start || !$end || $start >= $end || $start < 2000 || $end > 2100)) {
            $this->error('Provide a valid start and end year together.'); return self::FAILURE;
        }
        $apply = (bool)$this->option('apply');
        $output = $this->option('output') ?: storage_path('app/private/report-seo-'.now()->format('Ymd-His').'-'.($apply ? 'applied' : 'preview').'.csv');
        if (is_file($output)) { $this->error('Audit file already exists; choose a new output path.'); return self::FAILURE; }
        if (!is_dir(dirname($output))) mkdir(dirname($output), 0700, true);
        $file = fopen($output, 'xb');
        if (!$file) throw new \RuntimeException('Cannot create audit CSV');
        chmod($output, 0600);
        fwrite($file, "\xEF\xBB\xBF");
        fputcsv($file, ['Report ID','Keyword','Start year','End year','Year source','Title template','Description template','Old meta title','Old meta description','New meta title','New meta description','Result'], ',', '"', '');
        $summary = ['mode' => $apply ? 'apply' : 'preview', 'active_at_start' => DB::table('reports')->where('status',1)->count(), 'processed' => 0, 'changed' => 0, 'unchanged' => 0, 'skipped' => 0, 'applied' => 0, 'concurrent_skipped' => 0, 'year_sources' => [], 'title_templates' => [], 'description_templates' => [], 'max_title_length' => 0, 'max_description_length' => 0, 'audit' => $output];
        $query = DB::table('reports as r')->where('r.status',1)->select(['r.id','r.title','r.slug','r.keyword','r.meta_title','r.meta_description','r.updated_at']);
        if (!$start && !config('report-seo.fixed_start_year')) $query->selectSub(DB::table('reports_meta')->selectRaw('LEFT(content, 12000)')->whereColumn('report_id','r.id')->limit(1), 'content');
        try {
            $query->chunkById($batch, function ($reports) use ($seo,$start,$end,$apply,$file,&$summary) {
                $plans = []; $audit = [];
                foreach ($reports as $report) {
                    $summary['processed']++;
                    try {
                        $generated = $seo->generate($report,$start,$end);
                        $source = $generated['year_source'];
                        $summary['year_sources'][$source] = ($summary['year_sources'][$source] ?? 0) + 1;
                        foreach (['title','description'] as $kind) {
                            $template = $generated[$kind.'_template'];
                            $summary[$kind.'_templates'][$template] = ($summary[$kind.'_templates'][$template] ?? 0) + 1;
                            $summary['max_'.$kind.'_length'] = max($summary['max_'.$kind.'_length'], mb_strlen($generated['meta_'.$kind]));
                        }
                        $changed = $report->meta_title !== $generated['meta_title'] || $report->meta_description !== $generated['meta_description'];
                        if ($changed) { $summary['changed']++; $plans[$report->id] = ['old' => $report, 'new' => $generated]; }
                        else $summary['unchanged']++;
                        $audit[$report->id] = [$report->id,$generated['keyword'],$generated['start_year'],$generated['end_year'],$source,$generated['title_template'],$generated['description_template'],$report->meta_title,$report->meta_description,$generated['meta_title'],$generated['meta_description'],$changed ? 'preview_change' : 'unchanged'];
                    } catch (\RuntimeException $e) {
                        $summary['skipped']++;
                        $audit[$report->id] = [$report->id,'','','','','','',$report->meta_title,$report->meta_description,'','','skipped: '.$e->getMessage()];
                    }
                }
                if ($apply && $plans) {
                    $applied = DB::transaction(function () use ($plans) {
                        $current = DB::table('reports')->where('status',1)->whereIn('id',array_keys($plans))->orderBy('id')->lockForUpdate()->get(['id','meta_title','meta_description','updated_at'])->keyBy('id');
                        $eligible = [];
                        foreach ($plans as $id => $plan) {
                            $row = $current[$id] ?? null; $old = $plan['old'];
                            if ($row && $row->meta_title === $old->meta_title && $row->meta_description === $old->meta_description && $row->updated_at === $old->updated_at) $eligible[$id] = $plan['new'];
                        }
                        if (!$eligible) return [];
                        $bindings = []; $sets = [];
                        foreach (['meta_title','meta_description'] as $column) {
                            $case = $column.' = CASE id';
                            foreach ($eligible as $id => $new) { $case .= ' WHEN ? THEN ?'; $bindings[] = $id; $bindings[] = $new[$column]; }
                            $sets[] = $case.' ELSE '.$column.' END';
                        }
                        $sets[] = 'updated_at = ?'; $bindings[] = now()->format('Y-m-d H:i:s');
                        $ids = array_keys($eligible);
                        $sql = 'UPDATE reports SET '.implode(', ',$sets).' WHERE status = 1 AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
                        DB::update($sql,array_merge($bindings,$ids));
                        return $ids;
                    },3);
                    $appliedSet = array_fill_keys($applied,true);
                    foreach ($plans as $id => $plan) $audit[$id][11] = isset($appliedSet[$id]) ? 'applied' : 'skipped_concurrent_edit';
                    $summary['applied'] += count($applied);
                    $summary['concurrent_skipped'] += count($plans)-count($applied);
                }
                foreach ($audit as $row) fputcsv($file,$row,',','"','');
                fflush($file);
                $this->line('Processed '.$summary['processed'].'; changes '.$summary['changed'].'; applied '.$summary['applied'].'; skipped '.$summary['skipped']);
            },'r.id','id');
        } finally { fclose($file); }
        $summary['audit_sha256'] = hash_file('sha256',$output);
        file_put_contents($output.'.json',json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
        chmod($output.'.json',0600);
        $this->line(json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
        return $summary['skipped'] || $summary['concurrent_skipped'] ? self::FAILURE : self::SUCCESS;
    }
}
