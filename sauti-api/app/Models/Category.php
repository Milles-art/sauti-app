<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'image'])]
class Category extends Model
{
    /** The name is the primary key, so Eloquent manages no `id` column. */
    public $incrementing = false;

    /** @var string */
    protected $primaryKey = 'name';

    /** @var string */
    protected $keyType = 'string';

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'category', 'name');
    }
}
