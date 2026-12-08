<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Community extends Model
{
    public const VISIBILITIES = ['approval', 'invite_only'];

    protected $fillable = ['category_id', 'name', 'description', 'visibility', 'created_by'];

    public function memberCount(): int
    {
        return $this->memberships()->where('status', 'member')->count();
    }

    public function membershipFor(?int $userId): ?CommunityMembership
    {
        if ($userId === null) {
            return null;
        }

        return $this->memberships()->where('user_id', $userId)->first();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CommunityCategory::class, 'category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CommunityMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(CommunityMembership::class);
    }

    /** @return HasMany<CommunityPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }
}
