<?php
/**
 * Ecosystem service governance wrapper for WPSlug backed by WenPai Plugin Core.
 *
 * Declares only canonical service IDs from EcosystemCatalog and exposes a
 * zero-HTTP, zero-DB-write status snapshot for runtime guards and Abilities.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

if (class_exists('WPSlug_Eco_Services', false)) {
    return;
}

final class WPSlug_Eco_Services
{
    const PLUGIN_SLUG = 'wpslug';
    const ENV_PREFIX = 'WPSLUG';

    /**
     * Canonical ecosystem service IDs used by WPSlug.
     *
     * @var array<int, string>
     */
    const DECLARED_SERVICES = array(
        'wpbridge_updates',
        'wpmind_ai_gateway',
    );

    /**
     * Cached EcoServiceGuard singleton for default runtime options.
     *
     * @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
     */
    private static $guard = null;

    /**
     * Return declared canonical service IDs validated against EcosystemCatalog when loaded.
     *
     * @return array<int, string>
     */
    public static function declared_service_ids(): array
    {
        if (class_exists('\\WenPai\\PluginCore\\Registry\\EcosystemCatalog', false)) {
            $catalog_ids = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
            return array_values(array_intersect(self::DECLARED_SERVICES, $catalog_ids));
        }

        return self::DECLARED_SERVICES;
    }

    /**
     * Return the EcoServiceGuard instance when wenpai-plugin-core is booted.
     *
     * @param array<string, mixed> $options Optional override options (returns a fresh non-cached instance).
     * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
     */
    public static function guard(array $options = array())
    {
        if (!class_exists('\\WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard', false)) {
            return null;
        }

        if (!empty($options)) {
            $merged = array_merge(array('env_prefix' => self::ENV_PREFIX), $options);
            return new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
                self::PLUGIN_SLUG,
                self::declared_service_ids(),
                $merged
            );
        }

        if (null === self::$guard) {
            self::$guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
                self::PLUGIN_SLUG,
                self::declared_service_ids(),
                array('env_prefix' => self::ENV_PREFIX)
            );
        }

        return self::$guard;
    }

    /**
     * Check whether a declared ecosystem service is currently enabled.
     *
     * @param string $service_id Canonical service ID.
     * @return bool
     */
    public static function is_enabled(string $service_id): bool
    {
        $guard = self::guard();
        if (null !== $guard) {
            return $guard->is_service_enabled($service_id);
        }

        return in_array($service_id, self::DECLARED_SERVICES, true);
    }

    /**
     * Build a zero-HTTP, zero-DB-write read-only snapshot for diagnostics and `wpslug/status`.
     *
     * @return array<string, mixed>
     */
    public static function status_snapshot(): array
    {
        $declared = self::declared_service_ids();
        $guard    = self::guard();

        if (null !== $guard) {
            $services = array();
            foreach ($guard->get_manifest_view() as $row) {
                $sid = isset($row['id']) ? (string) $row['id'] : '';
                if ('' === $sid) {
                    continue;
                }
                $services[$sid] = array(
                    'enabled'     => !empty($row['enabled']),
                    'tier'        => isset($row['tier']) ? (int) $row['tier'] : 0,
                    'mode'        => isset($row['mode']) ? (string) $row['mode'] : '',
                    'locked'      => !empty($row['locked']),
                    'lock_reason' => isset($row['lock_reason']) ? (string) $row['lock_reason'] : '',
                );
            }

            return array(
                'via_plugincore' => true,
                'offline_mode'   => \WenPai\PluginCore\Ecosystem\EcoServiceGuard::is_offline_mode(self::ENV_PREFIX),
                'declared_ids'   => $declared,
                'services'       => $services,
            );
        }

        return array(
            'via_plugincore' => false,
            'offline_mode'   => false,
            'declared_ids'   => $declared,
            'services'       => array(
                'wpbridge_updates'  => array(
                    'enabled'     => true,
                    'tier'        => 0,
                    'mode'        => 'required',
                    'locked'      => true,
                    'lock_reason' => '',
                ),
                'wpmind_ai_gateway' => array(
                    'enabled'     => true,
                    'tier'        => 2,
                    'mode'        => 'cloud_byo',
                    'locked'      => false,
                    'lock_reason' => '',
                ),
            ),
        );
    }

    /**
     * Reset cached guard instance for isolated unit tests.
     *
     * @return void
     */
    public static function reset_for_tests(): void
    {
        self::$guard = null;
    }
}
