<?php

namespace App\Models;

use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

class Media extends BaseMedia
{
    protected static function booted(): void
    {
        static::creating(function (Media $media): void {
            $media->uuid = (string) Str::uuid7();
        });
    }
}
