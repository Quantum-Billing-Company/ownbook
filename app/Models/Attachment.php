<?php

namespace App\Models;

use App\Support\Uploads;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    public const KINDS = ['image', 'video', 'audio', 'file'];

    protected $fillable = ['post_id', 'kind', 'disk', 'path', 'original_name', 'mime', 'size', 'width', 'height', 'poster_path', 'duration', 'sort_order'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (Attachment $a) {
            Uploads::delete($a->disk, $a->path);
            if ($a->poster_path) {
                Uploads::delete('public', $a->poster_path);
            }
        });
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function url(): string
    {
        return $this->disk === 'private'
            ? route('file.show', ['attachment' => $this->id, 'name' => $this->safeName()])
            : asset($this->path);
    }

    /** The still picture of a video. */
    public function posterUrl(): ?string
    {
        return $this->poster_path ? asset($this->poster_path) : null;
    }

    public function safeName(): string
    {
        $name = preg_replace('/[^\pL\pN._ -]+/u', '_', (string) ($this->original_name ?: basename($this->path)));

        return trim($name, ' ._') ?: 'file';
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    public function humanSize(): string
    {
        $size = (float) $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? (int) $size : number_format($size, 1)).' '.$unit;
            }
            $size /= 1024;
        }

        return $this->size.' B';
    }

    public function toSummary(): array
    {
        return array_filter([
            'id' => $this->id,
            'kind' => $this->kind,
            'url' => $this->url(),
            'name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'poster' => $this->posterUrl(),
            'duration' => $this->duration,
        ], fn ($v) => $v !== null);
    }
}
