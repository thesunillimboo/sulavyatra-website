<?php
/**
 * Plugin Name: Sulav Yatra Publishing
 * Description: Administrator-controlled static website publishing through Coolify.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

const SY_PUB_CHANGE_PREFIX = 'sy_pub_change_';
const SY_PUB_STATE = 'sy_pub_state';

// One immutable record per change. A successful deployment clears only the
// records captured before its request, never edits made during the build.
function sy_pub_record($type, $id, $label) {
    add_option(SY_PUB_CHANGE_PREFIX . wp_generate_uuid4(), [
        'type' => $type,
        'id' => (int) $id,
        'label' => wp_strip_all_tags((string) $label),
        'at' => time(),
    ], '', false);
}

function sy_pub_post_type($post) {
    return ['post' => 'Article', 'sy_editorial_profile' => 'Editorial profile'][$post->post_type ?? ''] ?? null;
}

add_action('wp_after_insert_post', function ($id, $post, $update, $before) {
    $type = sy_pub_post_type($post);
    if ($type && !wp_is_post_revision($id) && !wp_is_post_autosave($id)
        && ($post->post_status === 'publish' || ($before->post_status ?? '') === 'publish')) {
        sy_pub_record($type, $id, $post->post_title);
    }
}, 10, 4);

add_action('before_delete_post', function ($id, $post) {
    $type = sy_pub_post_type($post);
    if ($type && $post->post_status === 'publish') {
        sy_pub_record($type, $id, $post->post_title . ' (removed)');
    }
}, 10, 2);

function sy_pub_category_changed($id) {
    $term = get_term($id, 'category');
    if ($term && !is_wp_error($term)) {
        sy_pub_record('Category', $id, $term->name);
    }
}
add_action('created_category', 'sy_pub_category_changed');
add_action('edited_category', 'sy_pub_category_changed');
add_action('delete_category', function ($id, $tt_id, $term) {
    sy_pub_record('Category', $id, ($term->name ?? 'Category') . ' (removed)');
}, 10, 3);

// Cover direct ACF/Rank Math and editorial metadata changes as well as saves.
foreach (['added', 'updated', 'deleted'] as $event) {
    add_action($event . '_term_meta', function ($meta, $id, $key) {
        if (strpos($key, 'rank_math_') === 0 || $key === 'category_heading') {
            sy_pub_category_changed($id);
        }
    }, 10, 3);
    add_action($event . '_post_meta', function ($meta, $id, $key) {
        if (strpos($key, 'rank_math_') !== 0 && strpos($key, '_sy_') !== 0 && $key !== '_thumbnail_id') {
            return;
        }
        $post = get_post($id);
        $type = sy_pub_post_type($post);
        if ($type && $post->post_status === 'publish') {
            sy_pub_record($type, $id, $post->post_title);
        }
    }, 10, 3);
}

add_action('set_object_terms', function ($id, $terms, $tt_ids, $taxonomy) {
    $post = $taxonomy === 'category' ? get_post($id) : null;
    if ($post && $post->post_type === 'post' && $post->post_status === 'publish') {
        sy_pub_record('Article', $id, $post->post_title);
    }
}, 10, 4);

add_action('profile_update', function ($id) {
    if (count_user_posts($id, 'post', true)) {
        $user = get_userdata($id);
        sy_pub_record('WordPress author', $id, $user->display_name ?? 'Author');
    }
});

function sy_pub_pending() {
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like(SY_PUB_CHANGE_PREFIX) . '%'
    ), ARRAY_A);
    if ($wpdb->last_error || !is_array($rows)) {
        return new WP_Error('pending_unavailable', 'Could not read pending changes.');
    }
    $records = [];
    foreach ($rows as $row) {
        $record = maybe_unserialize($row['option_value']);
        if (is_array($record)) {
            $records[$row['option_name']] = $record;
        }
    }
    return $records;
}

function sy_pub_group_pending($records) {
    $groups = [];
    foreach ($records as $record) {
        $key = $record['type'] . ':' . $record['id'];
        if (!isset($groups[$key]) || $groups[$key]['at'] <= $record['at']) {
            $groups[$key] = $record;
        }
    }
    uasort($groups, function ($a, $b) { return $b['at'] <=> $a['at']; });
    return $groups;
}

function sy_pub_setting($name) {
    return trim((string) (defined($name) ? constant($name) : getenv($name)));
}

function sy_pub_config() {
    $url = rtrim(sy_pub_setting('SULAV_YATRA_COOLIFY_API_URL'), '/');
    $token = sy_pub_setting('SULAV_YATRA_COOLIFY_TOKEN');
    $app = sy_pub_setting('SULAV_YATRA_COOLIFY_APP_UUID');
    $parts = wp_parse_url($url);
    if (!$token || !preg_match('/^[a-zA-Z0-9-]{8,64}$/D', $app)
        || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
        || ($parts['path'] ?? '') !== '/api/v1'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        || preg_match('/[\r\n]/', $token)) {
        return new WP_Error('not_configured', 'Configure the Coolify HTTPS API URL, token and frontend application UUID on the CMS server.');
    }
    return ['url' => $url, 'token' => $token, 'app' => $app];
}

// Secrets are server-side only. Never return or persist the raw API response,
// which can contain deployment logs or configuration snapshots.
function sy_pub_api($config, $method, $path) {
    $response = wp_remote_request($config['url'] . $path, [
        'method' => $method,
        'headers' => ['Authorization' => 'Bearer ' . $config['token'], 'Accept' => 'application/json'],
        'timeout' => 10,
        'redirection' => 0,
        'sslverify' => true,
        'limit_response_size' => 4194304,
    ]);
    if (is_wp_error($response)) {
        return ['code' => 0, 'data' => null];
    }
    return [
        'code' => (int) wp_remote_retrieve_response_code($response),
        'data' => json_decode(wp_remote_retrieve_body($response), true),
    ];
}

function sy_pub_terminal($status) {
    return in_array($status, ['finished', 'failed', 'cancelled-by-user'], true);
}

function sy_pub_active($state) {
    return in_array($state['phase'] ?? '', ['submitting', 'unknown', 'running'], true);
}

function sy_pub_success_code($response) {
    return $response['code'] >= 200 && $response['code'] < 300;
}

// Preflight checks recent deployments for this app; other clients can still
// race between this check and the request. Never cancel another deployment.
function sy_pub_preflight($config) {
    $result = sy_pub_api($config, 'GET', '/deployments/applications/' . rawurlencode($config['app']) . '?take=20');
    $rows = $result['data']['deployments'] ?? null;
    if (!sy_pub_success_code($result) || !is_array($rows)) {
        return new WP_Error('unavailable', 'Unable to check Coolify deployment status. No deployment was requested.');
    }
    foreach ($rows as $row) {
        if (!sy_pub_terminal($row['status'] ?? '')) {
            return new WP_Error('busy', 'Coolify has a queued, running or unverified deployment. Check Coolify and try again later.');
        }
    }
    return true;
}

function sy_pub_start($config, $state) {
    if (sy_pub_active($state)) {
        return 'A publishing request is already active. Refresh its status first.';
    }
    $ready = sy_pub_preflight($config);
    if (is_wp_error($ready)) {
        return $ready->get_error_message();
    }
    $records = sy_pub_pending();
    if (is_wp_error($records)) {
        return $records->get_error_message();
    }
    $state = [
        'phase' => 'submitting',
        'requested_at' => time(),
        'request_id' => wp_generate_uuid4(),
        'last_success' => $state['last_success'] ?? 0,
        'app' => $config['app'],
        'api_url' => $config['url'],
        'snapshot' => array_keys($records),
    ];
    // Persist before contacting the remote server; interruptions fail closed.
    if (!update_option(SY_PUB_STATE, $state, false)) {
        return 'Could not save the request. No deployment was requested.';
    }
    $response = sy_pub_api($config, 'POST', '/deploy?uuid=' . rawurlencode($config['app']) . '&force=true');
    $deployment = $response['data']['deployments'][0] ?? [];
    $uuid = $deployment['deployment_uuid'] ?? '';
    if (sy_pub_success_code($response) && is_string($uuid)
        && preg_match('/^[a-zA-Z0-9-]{8,64}$/D', $uuid)
        && ($deployment['resource_uuid'] ?? '') === $config['app']) {
        $state['phase'] = 'running';
        $state['deployment_uuid'] = $uuid;
        $state['remote_status'] = 'queued';
        $notice = 'Fresh website build requested. Refresh status to check progress.';
    } elseif (in_array($response['code'], [400, 401, 403, 404, 405, 422], true)) {
        $state['phase'] = 'rejected';
        unset($state['snapshot']);
        $notice = 'Coolify rejected the request (HTTP ' . $response['code'] . '). Check API configuration and permissions. Changes remain pending.';
    } else {
        $state['phase'] = 'unknown';
        $notice = 'Coolify did not confirm the request. Check Coolify before retrying. Changes remain pending.';
    }
    update_option(SY_PUB_STATE, $state, false);
    return $notice;
}

function sy_pub_refresh($config, $state) {
    if (!sy_pub_active($state) || empty($state['deployment_uuid'])) {
        return 'No confirmed deployment to refresh. If a request was interrupted, check Coolify.';
    }
    if ($state['app'] !== $config['app'] || $state['api_url'] !== $config['url']) {
        return 'The Coolify target changed. Restore the original target before refreshing.';
    }
    $uuid = $state['deployment_uuid'];
    $result = sy_pub_api($config, 'GET', '/deployments/' . rawurlencode($uuid));
    $data = $result['data'];
    if (!sy_pub_success_code($result) || ($data['deployment_uuid'] ?? '') !== $uuid || !is_string($data['status'] ?? null)) {
        return 'Could not verify the deployment. Changes remain pending; try Refresh status again.';
    }
    $status = $data['status'];
    $state['remote_status'] = $status;
    if ($status === 'finished') {
        // A cached or restart-only deployment must not acknowledge content.
        if (($data['force_rebuild'] ?? false) !== true || !empty($data['restart_only']) || !empty($data['rollback'])) {
            return 'Coolify did not confirm a fresh rebuild. Check the deployment in Coolify; changes remain pending.';
        }
        foreach ($state['snapshot'] as $name) {
            if (strpos($name, SY_PUB_CHANGE_PREFIX) === 0) {
                delete_option($name);
            }
        }
        $state['last_success'] = time();
        $state['phase'] = 'finished';
        unset($state['snapshot']);
        $notice = 'Coolify confirmed a successful rebuild. Verify the public website; edits made after the request remain pending.';
    } elseif (sy_pub_terminal($status)) {
        $state['phase'] = 'failed';
        unset($state['snapshot']);
        $notice = 'Deployment failed or was cancelled. Pending changes are retained.';
    } else {
        $notice = 'Deployment is not yet confirmed complete.';
    }
    update_option(SY_PUB_STATE, $state, false);
    return $notice;
}

function sy_pub_reset($config, $state) {
    if (!sy_pub_active($state)) {
        return 'There is no active request to clear.';
    }
    if ($state['app'] !== $config['app'] || $state['api_url'] !== $config['url']) {
        return 'Restore the original Coolify target before clearing a request.';
    }
    $ready = sy_pub_preflight($config);
    if (is_wp_error($ready)) {
        return $ready->get_error_message();
    }
    $state['phase'] = 'cleared';
    unset($state['snapshot']);
    update_option(SY_PUB_STATE, $state, false);
    return 'Request cleared without marking any changes as published. You can request a fresh build.';
}

add_action('admin_menu', function () {
    add_menu_page('Sulav Yatra Publishing', 'Website Publishing', 'manage_options', 'sy-publishing', 'sy_pub_page', 'dashicons-update', 25);
});

function sy_pub_handle() {
    if (!current_user_can('manage_options')) {
        wp_die('Not authorized.', '', ['response' => 403]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('POST required.', '', ['response' => 405]);
    }
    check_admin_referer('sy_pub_action');
    $action = sanitize_key(wp_unslash($_POST['operation'] ?? ''));
    $config = sy_pub_config();
    $notice = 'Unknown publishing action.';
    if (is_wp_error($config)) {
        $notice = $config->get_error_message();
    } else {
        global $wpdb;
        // Database advisory lock serializes requests across PHP workers. It is
        // released when the connection closes even if the PHP request dies.
        $lock = 'sy_pub_' . md5(DB_NAME . ':' . $wpdb->prefix);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== '1') {
            $notice = 'Another publishing action is in progress, or the lock is unavailable. Try again later.';
        } else {
            try {
                $state = get_option(SY_PUB_STATE, []);
                if ($action === 'publish') {
                    $notice = sy_pub_start($config, $state);
                } elseif ($action === 'refresh') {
                    $notice = sy_pub_refresh($config, $state);
                } elseif ($action === 'clear' && ($_POST['checked_coolify'] ?? '') === '1') {
                    $notice = sy_pub_reset($config, $state);
                }
            } finally {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
    }
    set_transient('sy_pub_notice_' . get_current_user_id(), $notice, 120);
    wp_safe_redirect(admin_url('admin.php?page=sy-publishing'));
    exit;
}
add_action('admin_post_sy_pub_action', 'sy_pub_handle');

function sy_pub_form($operation, $label, $disabled = false) {
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0">';
    wp_nonce_field('sy_pub_action');
    echo '<input type="hidden" name="action" value="sy_pub_action"><input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
    if ($operation === 'clear') {
        echo '<p><label><input type="checkbox" name="checked_coolify" value="1" required> I checked Coolify and no deployment for this application is running or queued.</label></p>';
    }
    echo '<button type="submit" class="button ' . ($operation === 'publish' ? 'button-primary' : 'button-secondary') . '" ' . disabled($disabled, true, false) . '>' . esc_html($label) . '</button></form>';
}

function sy_pub_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    $state = get_option(SY_PUB_STATE, []);
    $config = sy_pub_config();
    $records = sy_pub_pending();
    $groups = is_wp_error($records) ? [] : sy_pub_group_pending($records);
    $active = sy_pub_active($state);
    $notice_key = 'sy_pub_notice_' . get_current_user_id();
    $notice = get_transient($notice_key);
    delete_transient($notice_key);
    echo '<div class="wrap"><h1>Sulav Yatra Publishing</h1>';
    echo '<p>Save and publish approved content in WordPress first. Then publish one fresh static website build for all pending changes.</p>';
    if ($notice) {
        echo '<div class="notice notice-info"><p>' . esc_html($notice) . '</p></div>';
    }
    if (is_wp_error($config)) {
        echo '<div class="notice notice-warning"><p>' . esc_html($config->get_error_message()) . '</p></div>';
    }
    echo '<h2>Website deployment</h2><p><strong>Last confirmed successful rebuild:</strong> ';
    echo esc_html(!empty($state['last_success']) ? wp_date('Y-m-d H:i T', $state['last_success']) : 'Not yet verified by this panel');
    echo '</p><p><strong>Request status:</strong> ' . esc_html($state['phase'] ?? 'idle');
    if (!empty($state['remote_status'])) {
        echo ' (' . esc_html($state['remote_status']) . ')';
    }
    if (!empty($state['deployment_uuid'])) {
        echo ' — ' . esc_html($state['deployment_uuid']);
    }
    echo '</p><p><a href="https://sulavyatra.com/" target="_blank" rel="noopener noreferrer">Open public website</a></p>';
    sy_pub_form('publish', 'Publish Changes to Website', $active || is_wp_error($config) || is_wp_error($records));
    if ($active) {
        sy_pub_form('refresh', 'Refresh deployment status', empty($state['deployment_uuid']) || is_wp_error($config));
        echo '<details><summary>Recover a failed or unconfirmed request</summary><p>Check the deployment in Coolify first. Clearing the request does not acknowledge any content.</p>';
        sy_pub_form('clear', 'Clear request without marking changes published', is_wp_error($config));
        echo '</details>';
    }
    echo '<h2>Pending changes</h2>';
    if (is_wp_error($records)) {
        echo '<p>Pending changes could not be loaded.</p>';
    } elseif (!$groups) {
        echo '<p>No changes tracked since the last successful panel rebuild or plugin installation. You can still rebuild manually.</p>';
    } else {
        echo '<p>' . esc_html((string) count($groups)) . ' content items to rebuild.</p>';
        echo '<table class="widefat striped"><thead><tr><th>Type</th><th>Item</th><th>Last recorded change</th></tr></thead><tbody>';
        foreach ($groups as $record) {
            echo '<tr><td>' . esc_html($record['type']) . '</td><td>' . esc_html($record['label'] ?: '#' . $record['id']) . '</td><td>' . esc_html(wp_date('Y-m-d H:i T', $record['at'])) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '<p>Tracking begins on installation. Changes may remain pending conservatively, and external deployments are not acknowledged automatically. Avoid simultaneous builds from GitHub or Coolify.</p></div>';
}
