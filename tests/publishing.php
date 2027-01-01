<?php
// Exercise the publishing state machine without WordPress or a real Coolify token.
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');
$GLOBALS['options'] = [];
$GLOBALS['requests'] = [];
$GLOBALS['responses'] = [];
$GLOBALS['events'] = [];
function add_action($hook, $callback, ...$args) { $GLOBALS['events'][$hook][] = $callback; }
function wp_generate_uuid4() { static $id = 0; return sprintf('fixture-%08d', ++$id); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function add_option($name, $value, ...$args) {
    if (isset($GLOBALS['options'][$name])) return false;
    $GLOBALS['options'][$name] = $value;
    return true;
}
function update_option($name, $value, ...$args) {
    if (($GLOBALS['options'][$name] ?? null) === $value) return false;
    $GLOBALS['options'][$name] = $value;
    return true;
}
function delete_option($name) { unset($GLOBALS['options'][$name]); }
function maybe_unserialize($value) { return $value; }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
class FixtureWpdb {
    public $options = 'wp_options';
    public $last_error = '';
    function prepare($query, $value) { return $query; }
    function esc_like($value) { return $value; }
    function get_results($query, $format) {
        $rows = [];
        foreach ($GLOBALS['options'] as $name => $value) {
            if (strpos($name, 'sy_pub_change_') === 0) $rows[] = ['option_name' => $name, 'option_value' => $value];
        }
        return $rows;
    }
}
$GLOBALS['wpdb'] = new FixtureWpdb();
class WP_Error {
    private $message;
    function __construct($code, $message) { $this->message = $message; }
    function get_error_message() { return $this->message; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_remote_request($url, $args) {
    $GLOBALS['requests'][] = [$url, $args];
    if (!$GLOBALS['responses']) throw new Exception('Unexpected HTTP request');
    return array_shift($GLOBALS['responses']);
}
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_body($response) { return json_encode($response['data']); }
function expect($condition, $message) {
    if (!$condition) { fwrite(STDERR, $message . PHP_EOL); exit(1); }
}
function respond($data, $code = 200) { $GLOBALS['responses'][] = ['code' => $code, 'data' => $data]; }
function state() { return $GLOBALS['options'][SY_PUB_STATE] ?? []; }
function ready() { respond(['deployments' => []]); }
function accepted($uuid) { respond(['deployments' => [['resource_uuid' => 'fixture-app', 'deployment_uuid' => $uuid]]]); }
function status($uuid, $status, $force = true) {
    respond(['deployment_uuid' => $uuid, 'status' => $status, 'force_rebuild' => $force]);
}

require __DIR__ . '/../wordpress/mu-plugins/sulav-yatra-publishing.php';
$config = ['url' => 'https://coolify.example/api/v1', 'token' => 'fixture-secret', 'app' => 'fixture-app'];
expect(isset($GLOBALS['events']['admin_post_sy_pub_action']), 'Missing authenticated admin handler');
expect(!isset($GLOBALS['events']['admin_post_nopriv_sy_pub_action']), 'Unexpected public handler');
$save = $GLOBALS['events']['wp_after_insert_post'][0];
$save(1, (object) ['post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Draft'], false, null);
expect(count(sy_pub_pending()) === 0, 'Drafts must not trigger a pending change');
$save(1, (object) ['post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Guide'], true, null);
sy_pub_record('Article', 1, 'Guide updated');
sy_pub_record('Editorial profile', 2, 'Contributor');
expect(count(sy_pub_group_pending(sy_pub_pending())) === 2, 'Pending changes must group by content item');
respond(['deployments' => [['status' => 'in_progress']]]);
sy_pub_start($config, state());
expect(!sy_pub_active(state()) && count($GLOBALS['requests']) === 1, 'External active deployment must block a new request');
ready();
accepted('fixture-deploy-1');
sy_pub_start($config, state());
expect(sy_pub_active(state()), 'Accepted request must be active');
$request = end($GLOBALS['requests']);
expect($request[0] === $config['url'] . '/deploy?uuid=fixture-app&force=true', 'Must force a fresh app build');
expect($request[1]['method'] === 'POST' && $request[1]['redirection'] === 0 && $request[1]['sslverify'], 'Unsafe deployment request');
expect(strpos(json_encode(state()), 'fixture-secret') === false, 'Token must not be persisted');
$count = count($GLOBALS['requests']);
sy_pub_start($config, state());
expect(count($GLOBALS['requests']) === $count, 'Duplicate request was not blocked');
sy_pub_record('Article', 1, 'Edit during build');
status('fixture-deploy-1', 'in_progress');
sy_pub_refresh($config, state());
expect(count(sy_pub_pending()) === 4, 'Active build must not acknowledge any changes');
status('fixture-deploy-1', 'finished');
sy_pub_refresh($config, state());
expect(state()['phase'] === 'finished' && state()['last_success'] > 0, 'Success not recorded');
expect(count(sy_pub_pending()) === 1, 'A later edit must survive successful deployment');
ready();
accepted('fixture-deploy-2');
sy_pub_start($config, state());
status('fixture-deploy-2', 'failed');
sy_pub_refresh($config, state());
expect(count(sy_pub_pending()) === 1 && !sy_pub_active(state()), 'Failure must retain changes and permit retry');
ready();
accepted('fixture-deploy-3');
sy_pub_start($config, state());
status('fixture-deploy-3', 'finished', false);
sy_pub_refresh($config, state());
expect(count(sy_pub_pending()) === 1 && sy_pub_active(state()), 'Cached build must not acknowledge changes');
ready();
sy_pub_reset($config, state());
expect(count(sy_pub_pending()) === 1 && !sy_pub_active(state()), 'Reset must retain changes');
ready();
$GLOBALS['responses'][] = new WP_Error('timeout', 'Request timed out');
sy_pub_start($config, state());
expect(state()['phase'] === 'unknown', 'Ambiguous API result must block retry');
$count = count($GLOBALS['requests']);
sy_pub_start($config, state());
expect(count($GLOBALS['requests']) === $count, 'Uncertain request must not be retried blindly');
ready();
sy_pub_reset($config, state());
expect(count(sy_pub_pending()) === 1 && !sy_pub_active(state()), 'Recovery must keep every pending edit');
echo "Publishing state-machine tests passed." . PHP_EOL;
