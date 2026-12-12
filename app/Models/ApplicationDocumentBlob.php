<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationDocumentBlob extends Model
{
    protected $primaryKey = 'document_id';

    public $incrementing = false;

    protected $fillable = ['document_id', 'content_base64'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(ApplicationDocument::class, 'document_id');
    }
}
