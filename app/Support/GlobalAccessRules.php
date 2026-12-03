<?php

namespace App\Support;

use App\Models\Setting;

final class GlobalAccessRules
{
    private const SETTING = 'access_rules';

    public static function get(): AccessRules
    {
        return AccessRules::fromArray(Setting::read(self::SETTING) ?? []);
    }

    public static function put(AccessRules $rules): void
    {
        Setting::write(self::SETTING, $rules->toArray());
    }
}
