<?php

declare(strict_types=1);

namespace LaVolta\Wp;

/** The one capability of the plugin's admin: given to the administrator role, removed on uninstall. */
final class Capability
{
    public const MANAGE = 'lavolta_manage';

    public static function install(): void
    {
        $role = get_role('administrator');
        if ($role !== null && !$role->has_cap(self::MANAGE)) {
            $role->add_cap(self::MANAGE);
        }
    }

    public static function uninstall(): void
    {
        foreach (array_keys(wp_roles()->roles) as $name) {
            get_role($name)?->remove_cap(self::MANAGE);
        }
    }
}
