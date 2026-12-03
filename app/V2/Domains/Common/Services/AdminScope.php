<?php

namespace App\V2\Domains\Common\Services;

/**
 * Whether the CURRENT REQUEST is being served by the admin surface.
 *
 * Admin behaviour must be a property of the page, not of the person. A user can
 * hold staff permissions and also be a customer with their own releases and
 * publishing requests; when that person uses the customer pages they are acting
 * as a customer and must get customer rules — no profile picker, no status
 * override, no relaxed release-date validation, no reading another account's
 * catalogue.
 *
 * Keying those decisions on permissions alone silently gave the admin view to
 * anyone holding a permission, whichever page they were on. This class is the
 * missing half of every such check: `$scope->active() && $user->hasPermission(…)`.
 *
 * Enabled by MarkAdminScope on the v2/admin route groups only. Registered as a
 * singleton, so it lives for one request and defaults to false.
 */
class AdminScope
{
    private bool $active = false;

    public function enable(): void
    {
        $this->active = true;
    }

    public function active(): bool
    {
        return $this->active;
    }

    /** Staff scope AND the permission that governs the action. */
    public function allows(?string ...$permissions): bool
    {
        if (! $this->active) {
            return false;
        }

        $user = current_user();

        if (! $user) {
            return false;
        }

        foreach ($permissions as $permission) {
            if ($permission && $user->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }
}
