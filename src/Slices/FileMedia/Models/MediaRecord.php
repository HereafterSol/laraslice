<?php

namespace LaraSlice\Slices\FileMedia\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One media record = one stored file (FM declaration 0.1.0).
 * stored_path is GENERATED (media/<owner>/<id>.<ext>) on a
 * NON-public disk; original_filename is data only and is never
 * used as a storage path or public URL. Variants are child
 * records (parent_id + kind). The owner relation resolves the
 * configured user model — no cross-slice model import.
 */
class MediaRecord extends Model
{
    protected $table = 'media_records';

    protected $fillable = [
        'owner_id', 'context_ref', 'parent_id', 'kind',
        'original_filename', 'stored_path', 'disk', 'mime_type',
        'extension', 'size_bytes', 'width', 'height', 'checksum',
        'status', 'revision', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'revision' => 'integer',
    ];

    /** Raster image types that may be served inline (FM-R10). */
    public function isPreviewable(): bool
    {
        return in_array($this->mime_type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);
    }

    /** CSS aspect-ratio value when dimensions are known (FM-R11). */
    public function aspectRatio(): ?string
    {
        return $this->width && $this->height ? "{$this->width} / {$this->height}" : null;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo((string) config('auth.providers.users.model'), 'owner_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function isVariant(): bool
    {
        return $this->parent_id !== null;
    }
}
