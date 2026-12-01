<?php

declare(strict_types=1);

namespace Juggernaut\Module\ClaimBatcher\Util;

use OpenEMR\Core\OEGlobalsBag;

/**
 * OpenEMR 8.x-friendly access to globals / site context.
 * Falls back to $GLOBALS when OEGlobalsBag is unavailable (7.0.x).
 */
final class OeContext
{
    public static function get(string $key, mixed $default = null): mixed
    {
        if (class_exists(OEGlobalsBag::class)) {
            try {
                $bag = OEGlobalsBag::getInstance();
                if ($bag !== null && method_exists($bag, 'get')) {
                    $value = $bag->get($key, $default);
                    // Some bag implementations return null for missing keys even with default.
                    return $value ?? $default;
                }
            } catch (\Throwable) {
                // fall through
            }
        }

        return $GLOBALS[$key] ?? $default;
    }

    public static function siteDir(): string
    {
        return rtrim((string) self::get('OE_SITE_DIR', ''), DIRECTORY_SEPARATOR);
    }

    public static function siteId(): string
    {
        $fromSession = self::sessionGet('site_id');
        if (is_string($fromSession) && $fromSession !== '') {
            return $fromSession;
        }
        $siteDir = self::siteDir();
        if ($siteDir !== '') {
            return basename($siteDir);
        }
        return 'unknown';
    }

    public static function sessionGet(string $key, mixed $default = null): mixed
    {
        if (class_exists(\OpenEMR\Common\Session\SessionWrapperFactory::class)) {
            try {
                $session = \OpenEMR\Common\Session\SessionWrapperFactory::getInstance()->getActiveSession();
                if ($session !== null && method_exists($session, 'get')) {
                    $value = $session->get($key);
                    return $value ?? $default;
                }
            } catch (\Throwable) {
                // fall through
            }
        }

        return $_SESSION[$key] ?? $default;
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function sessionSet(array $values): void
    {
        if (class_exists(\OpenEMR\Common\Session\SessionUtil::class)) {
            try {
                \OpenEMR\Common\Session\SessionUtil::setSession($values);
                return;
            } catch (\Throwable) {
                // fall through for environments without writable session bootstrap
            }
        }

        foreach ($values as $k => $v) {
            $_SESSION[$k] = $v;
        }
    }
}
