<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    public function blob(): HasOne
    {
        return $this->hasOne(ApplicationDocumentBlob::class, 'document_id');
    }

    public function contents(): ?string
    {
        $blob = $this->relationLoaded('blob') ? $this->blob : $this->blob()->first();
        $encoded = $blob?->content_base64;
        if ($encoded !== null && $encoded !== '') {
            $decoded = base64_decode($encoded, true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        $disk = Storage::disk('local');
        if ($disk->exists($this->path)) {
            return $disk->get($this->path);
        }

        return null;
    }

    /** True when the bytes can still be served: a DB blob exists or the file is on disk. */
    public function isAvailable(): bool
    {
        $hasBlob = $this->relationLoaded('blob')
            ? $this->blob !== null
            : $this->blob()->exists();

        return $hasBlob || Storage::disk('local')->exists($this->path);
    }

    public function storeBlob(string $bytes): void
    {
        $this->blob()->updateOrCreate(
            ['document_id' => $this->id],
            ['content_base64' => base64_encode($bytes)],
        );
    }

    public function downloadName(): string
    {
        $name = preg_replace('/\s+/', '-', $this->original_name) ?? '';
        $name = preg_replace('/[^a-zA-Z0-9._-]/', '', $name) ?? '';
        $name = trim($name, '.-_');

        if ($name !== '') {
            return $name;
        }

        $extension = match ($this->mime) {
            'image/png' => '.png',
            'image/jpeg', 'image/jpg' => '.jpg',
            'application/pdf' => '.pdf',
            default => '',
        };

        return 'document'.$extension;
    }

    public function absolutePath(): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($this->path)) {
            $bytes = $this->contents();
            if ($bytes !== null) {
                $disk->put($this->path, $bytes);
            }
        }

        return $disk->path($this->path);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
