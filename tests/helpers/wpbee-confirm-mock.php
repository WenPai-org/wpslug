<?php
/**
 * Late-loaded WPBEE_Connect_Confirm stub for testing two-phase confirmation gate linkage.
 *
 * @package WPSlug
 */

declare(strict_types=1);

class WPBEE_Connect_Confirm
{
    public static function gate(string $tool, array $input, array $impact_summary = array(), ?int $ttl = null)
    {
        unset($ttl);
        $dry_run = array_key_exists('dry_run', $input) ? $input['dry_run'] : null;
        $token = isset($input['confirm_token']) && is_string($input['confirm_token']) ? trim($input['confirm_token']) : '';
        if (false !== $dry_run || '' === $token) {
            $issued = 'tok_' . md5($tool . '|' . count($impact_summary['items'] ?? array()));
            $GLOBALS['wpslug_confirm_tokens'][$issued] = true;
            return array(
                'status'        => 'plan_required',
                'tool'          => $tool,
                'dry_run'       => true,
                'summary'       => $impact_summary,
                'confirm_token' => $issued,
            );
        }
        if (empty($GLOBALS['wpslug_confirm_tokens'][$token])) {
            return new WP_Error('wpbee_confirm_invalid_token', 'Invalid or replayed confirm token', array('status' => 403));
        }
        unset($GLOBALS['wpslug_confirm_tokens'][$token]);
        return true;
    }
}
