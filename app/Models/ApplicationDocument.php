<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property DocumentType $type
 * @property string $original_name
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property string $sha256
 * @property array|null $known_fields
 */
class ApplicationDocument extends Model
{
    protected $fillable = ['application_id', 'type', 'original_name', 'path', 'mime', 'size', 'sha256', 'known_fields'];

    protected function casts(): array
    {
        return ['type' => DocumentType::class, 'known_fields' => 'array'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function absolutePath(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
