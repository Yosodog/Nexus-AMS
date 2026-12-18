<?php

namespace App\Services\Settings;

/**
 * Administrator controls over what personal access tokens may do.
 */
class ApiAccessSettings
{
    public const MODE_ENABLED = 'enabled';

    public const MODE_READ_ONLY = 'read_only';

    public const MODE_DISABLED = 'disabled';

    public const MODES = [self::MODE_ENABLED, self::MODE_READ_ONLY, self::MODE_DISABLED];

    private const TOKEN_ACCESS_MODE = 'api_token_access_mode';

    private const DANGEROUS_ENDPOINTS_ENABLED = 'api_dangerous_endpoints_enabled';

    public function __construct(private readonly SettingValueStore $settings) {}

    public function tokenAccessMode(): string
    {
        $value = $this->settings->get(self::TOKEN_ACCESS_MODE);

        return is_string($value) && in_array($value, self::MODES, true) ? $value : self::MODE_ENABLED;
    }

    public function setTokenAccessMode(string $mode): void
    {
        $this->settings->set(self::TOKEN_ACCESS_MODE, in_array($mode, self::MODES, true) ? $mode : self::MODE_ENABLED);
    }

    /**
     * Dangerous endpoints stay off until an administrator turns them on.
     */
    public function dangerousEndpointsEnabled(): bool
    {
        return (bool) $this->settings->get(self::DANGEROUS_ENDPOINTS_ENABLED);
    }

    public function setDangerousEndpointsEnabled(bool $enabled): void
    {
        $this->settings->set(self::DANGEROUS_ENDPOINTS_ENABLED, $enabled ? 1 : 0);
    }
}
