<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'id',
    'handle',
    'date',
    'category',
    'body',
    'kind',
    'title',
    'tags',
    'media',
    'poster',
    'likes',
    'comments',
    'reposts',
    'source',
])]
class Post extends Model
{
    /** Post ids come from the reference dataset and are not auto-incrementing. */
    public $incrementing = false;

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
            'date' => 'datetime',
            'tags' => 'array',
            'source' => 'array',
            'likes' => 'integer',
            'comments' => 'integer',
            'reposts' => 'integer',
        ];
    }

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'handle', 'handle');
    }
}
