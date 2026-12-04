<?php

return [
    // Exports with more rows than this run in the queue; the user gets a notification with a download link.
    'queue_threshold' => (int) env('DK_EXPORT_QUEUE_THRESHOLD', 2000),

    // Download links of queued exports stay valid this long (hours); the files are deleted afterwards.
    'download_hours' => 24,

    // PDF is meant for printing; bigger tables should use Excel/CSV.
    'pdf_max_rows' => 2000,

    // Imports with at most this many rows run right away; bigger ones run in the queue.
    'import_sync_rows' => (int) env('DK_IMPORT_SYNC_ROWS', 300),

    // Upper limits for one import file.
    'max_rows' => 50000,
    'max_upload_kb' => 10240,

    // Rows shown in the preview (all rows are still validated).
    'preview_rows' => 100,

    // Uploaded import files and failed-row reports are kept this many days.
    'keep_days' => 7,
];
