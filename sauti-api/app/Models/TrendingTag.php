<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tag', 'count'])]
class TrendingTag extends Model
{
    /** The tag is the primary key, so Eloquent manages no `id` column. */
    public $incrementing = false;

    /** @var string */
    protected $table = 'trending_tags';

    /** @var string */
    protected $primaryKey = 'tag';

    /** @var string */
    protected $keyType = 'string';
}
