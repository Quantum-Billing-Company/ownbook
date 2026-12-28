<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Like extends Model
{
    protected $fillable = ['likeable_type', 'likeable_id', 'visitor_id', 'fingerprint', 'reaction'];

    public function visitor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function likeable(): MorphTo
    {
        return $this->morphTo();
    }
}
