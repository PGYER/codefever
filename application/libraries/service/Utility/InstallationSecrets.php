<?php
namespace service\Utility;

class InstallationSecrets
{
    public static function valid(array $env)
    {
        $key = $env['session']['key'] ?? NULL;
        $token = $env['gateway']['token'] ?? NULL;
        foreach ([$key, $token] as $value) {
            if (!is_string($value) || strlen(trim($value)) < 32 || preg_match('/^<.*>$/', trim($value))) {
                return FALSE;
            }
        }
        return $key !== $token;
    }

    public static function initialize(string $yaml)
    {
        // Only replace installation placeholders. Never rotate a configured secret on restart.
        foreach (['<session_key>', '<codefever_community_api_token>'] as $placeholder) {
            if (strpos($yaml, $placeholder) !== FALSE) {
                $yaml = str_replace($placeholder, bin2hex(random_bytes(32)), $yaml);
            }
        }
        return $yaml;
    }
}
