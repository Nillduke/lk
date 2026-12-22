# Report metadata templates

The 15 title and 15 description patterns in `config/report-seo.php` come from the supplied **Meta titles and Des.docx**. The site owner requested 2027-2035 for all report metadata, so both years are fixed in that configuration. Title ranges use an en dash, matching the document; description ranges use a hyphen.

The keyword comes from `reports.keyword`; missing names are derived from the full report title. A trailing `Market` is removed before inserting the keyword to avoid repeating it. Template pairs rotate consistently by Report ID. Manually saved metadata remains editable in the existing report editor. New reports with empty SEO fields use these templates as a frontend fallback.

Preview without writing to the database:

```sh
php artisan reports:refresh-seo
```

Apply to active reports in batches, with a private CSV showing old and new metadata:

```sh
php artisan reports:refresh-seo --apply --batch=1000
```

The command changes `reports.meta_title`, `reports.meta_description`, and their modification timestamp. It does not change report titles, slugs, content, prices, images, or keywords. Inactive reports are excluded. Concurrently edited records are skipped and reported. Repeating an unchanged run makes no updates.

CSV and JSON summaries default to `storage/app/private/`. They are not public downloads and must not be committed. No database schema change is required; apply this data refresh directly on the intended database after deploying the application files and rebuilding the configuration cache.
