<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Models\Access\Permission;
use App\Models\Access\RoleNotification;
use App\Models\User\User;

class Role extends Model
{
    protected $table = 'access_roles';

    protected $fillable = [
        'name',
        'description',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'access_user_roles', 'role_id', 'user_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'access_role_permissions', 'role_id', 'permission_id');
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(RoleNotification::class, 'role_id', 'id');
    }

    public function syncNotificationCategories(array $categories): void
    {
        $this->notificationPreferences()->delete();
        $this->notificationPreferences()->createMany(
            array_map(fn ($c) => ['category' => $c], $categories)
        );
    }

}
