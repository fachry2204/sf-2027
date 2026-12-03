<?php

namespace App\Models\User;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Sanctum\HasApiTokens;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Foundation\Auth\Access\Authorizable;

use Illuminate\Notifications\Notifiable;

use Illuminate\Support\Facades\DB;

use App\Models\Access\Role;
use App\Notifications\QueuedVerifyEmail;

class User extends Authenticatable implements MustVerifyEmail
{
    use Authorizable, HasApiTokens, HasFactory, Notifiable;

    protected static function newFactory()
    {
        return \Database\Factories\UserFactory::new();
    }

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function hasPermission(string $permission): bool
    {
        // permission via roles
        return $this->roles()
            ->whereHas('permissions', fn ($q) => $q->where('slug', $permission))
            ->exists();
    }

    /**
     * Staff identity: holds at least one role. The `is_admin` COLUMN was dropped
     * in 2025_08_25_172144_delete_is_admin.php and role membership replaced it,
     * which is also what Gate::define('admin') checks.
     *
     * NOTE: this answers "is staff", never "may do X". It is deliberately NOT a
     * capability check — a user with only, say, view-reporting is staff but must
     * not thereby gain the ability to reassign records or override statuses.
     * Capability decisions use hasPermission().
     *
     * Prefer this over the $user->is_admin accessor in new code: the accessor
     * reads like a column that no longer exists, which is actively misleading.
     */
    public function isAdmin(): bool
    {
        return $this->roles()->exists();
    }

    public function getFullNameAttribute(): string
    {
        if($this->profile) {
            return $this->profile->full_name;
        }

        return $this->name;
    }
    
    /** @deprecated Reads like a dropped column. Use isAdmin(). */
    public function getIsAdminAttribute(): bool
    {
        return $this->isAdmin();
    }
    
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'userid', 'id');
    }

    public function delete()
    {
        if($this->profile) {
            $this->profile->delete();
        }

        return parent::delete();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'access_user_roles', 'user_id', 'role_id');
    }

    public static function getByNotificationCategory(string $category)
    {
        return User::whereHas('roles', fn ($q) => $q->whereHas('notificationPreferences', fn ($q) => $q->where('category', $category)))->get();
    }

    // public function sendEmailVerificationNotification()
    // {
    //     $this->notify(new QueuedVerifyEmail);
    // }

}
