<?php
namespace service\AccessControl;

class AccountAccess
{
    public static function active($user)
    {
        return !empty($user['u_key']) && (int) ($user['u_status'] ?? 0) === COMMON_STATUS_NORMAL;
    }

    public static function identity(array $user)
    {
        return ['u_key' => $user['u_key'], 'u_auth_version' => $user['u_auth_version']];
    }

    public static function matches($user, $identity)
    {
        return self::active($user) && isset($user['u_auth_version'], $identity['u_auth_version'])
            && $user['u_key'] === ($identity['u_key'] ?? NULL)
            && $user['u_auth_version'] === $identity['u_auth_version'];
    }
}
