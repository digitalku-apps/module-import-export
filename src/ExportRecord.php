<?php

declare(strict_types=1);

namespace Digitalku\Modules\ImportExport;

use Digitalku\Core\Auth\Users;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A queued export (small exports download straight away and are not stored).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $table
 * @property string $title
 * @property string $format
 * @property array<string, mixed>|null $state
 * @property string $status
 * @property int $rows
 * @property string|null $path
 * @property string|null $error
 * @property Carbon|null $expires_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 */
class ExportRecord extends Model
{
    protected $table = 'dk_exports';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['state' => 'array', 'rows' => 'integer', 'expires_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<Model, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(Users::model());
    }

    public function isDownloadable(): bool
    {
        return $this->status === 'done' && $this->path !== null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
