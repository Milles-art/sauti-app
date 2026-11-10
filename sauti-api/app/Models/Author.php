<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'handle',
    'name',
    'bio',
    'stats',
    'verified',
    'avatar',
    'cover',
    'location',
    'followers',
])]
class Author extends Model
{
    /** The handle is the primary key, so Eloquent manages no `id` column. */
    public $incrementing = false;

    /** @var string */
    protected $primaryKey = 'handle';

    /** @var string */
    protected $keyType = 'string';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verified' => 'boolean',
            'followers' => 'integer',
        ];
    }

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'handle', 'handle');
    }
}
