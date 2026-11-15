<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored media file, named by its SHA-256 so identical files are kept once.
 * `staged` files wait on the server until the device has received them.
 */
#[Fillable(['sha256', 'path', 'bytes', 'mime', 'state', 'expires_at'])]
class MediaObject extends Model
{
    public const STATES = ['staged', 'delivered', 'deleted'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bytes' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
