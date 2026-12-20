<?php

namespace App\Models;

use App\Enums\License;
use App\Models\Part\Part;
use App\Models\Part\PartEvent;
use App\Models\Part\PartHistory;
use App\Models\Part\UnknownPartNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use App\Models\Traits\HasParts;
use App\Observers\UserObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[ObservedBy([UserObserver::class])]
#[Fillable(['name', 'email', 'realname', 'password', 'license', 'forum_user_id', 'forum_username', 'forum_last_seen_at', 'is_legacy', 'is_ptadmin', 'is_synthetic','mail_daily_digest', 'timezone', 'relative_time', 'records_per_page'])]
class User extends Authenticatable
{
    use HasFactory;
    use HasParts;
    use HasRoles;
    use Notifiable;

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
    * @return array{
    *     'license': 'App\\Enums\\License',
    *     'email_verified_at': 'datetime',
    *     'forum_last_seen_at': 'datetime',
    *     'profile_settings': 'array',
    *     'is_legacy': 'boolean',
    *     'is_synthetic': 'boolean',
    *     'is_ptadmin': 'boolean',
    *     'ca_confirm': 'boolean',
    *     'relative_time': 'boolean'
    * }
    */
    protected function casts(): array
    {
        return [
            'license' => License::class,
            'email_verified_at' => 'datetime',
            'forum_last_seen_at' => 'datetime',
            'profile_settings' => 'array',
            'is_legacy' => 'boolean',
            'is_synthetic' => 'boolean',
            'is_ptadmin' => 'boolean',
            'ca_confirm' => 'boolean',
            'relative_time' => 'boolean'
        ];
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function part_events(): HasMany
    {
        return $this->hasMany(PartEvent::class);
    }

    public function part_history(): HasMany
    {
        return $this->hasMany(PartHistory::class);
    }

    public function unknown_part_numbers(): HasMany
    {
        return $this->hasMany(UnknownPartNumber::class);
    }

    public function notification_parts(): BelongsToMany
    {
        return $this->belongsToMany(Part::class, 'user_part_notifications');
    }

    /**
     * Matches the user named on an Author: line: by username when the line has one, otherwise by real name
     * (legacy authors have no username). An Author: line with neither matches nobody.
     */
    #[Scope]
    protected function fromAuthor(Builder $query, ?string $username, ?string $realname = null): void
    {
        if (! is_null($username)) {
            $query->where('name', $username);
        } elseif (! is_null($realname)) {
            $query->where('realname', $realname);
        } else {
            $query->whereKey([]);
        }
    }

    /**
     * Whether the PROTECTED_USERS env value names this user, so that only they may modify their account.
     * Compares the stored name, ignoring case as the database does.
     */
    public function isProtected(): bool
    {
        return in_array(
            mb_strtolower((string) $this->getOriginal('name')),
            array_map(mb_strtolower(...), config('ldraw.protected_users')),
            true,
        );
    }

    public function historyString(): string
    {
        if ($this->is_synthetic === true) {
            return "{{$this->realname}}";
        }
        if ($this->is_legacy === true) {
            return "{{$this->name}}";
        }

        return "[{$this->name}]";
    }

    public function toString(): string
    {
        return "0 Author: " . $this->author_string;
    }

}
