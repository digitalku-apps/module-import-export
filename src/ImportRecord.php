<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport;

use Digitalku\Core\Auth\Users;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One import: the uploaded file, its column mapping and the result.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $importer
 * @property string $file_name
 * @property string $path
 * @property list<string>|null $headers
 * @property array<string, int|null>|null $mapping column name → header index
 * @property string $mode
 * @property string $status
 * @property int $total
 * @property int $created
 * @property int $updated
 * @property int $skipped
 * @property int $failed
 * @property string|null $failed_path
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 */
class ImportRecord extends Model
{
    public const MODES = ['create', 'upsert'];

    protected $table = 'dk_imports';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'headers' => 'array', 'mapping' => 'array',
            'total' => 'integer', 'created' => 'integer', 'updated' => 'integer', 'skipped' => 'integer', 'failed' => 'integer',
            'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Model, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Users::model());
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'failed'], true);
    }
}
