<?php
// Lightweight test of the permalink helper and admin hooks, without a CMS.
define('ABSPATH', __DIR__);
$hooks = [];
function add_action($hook, $callback, ...$args) {}
function add_filter($hook, $callback, ...$args) { $GLOBALS['hooks'][$hook] = $callback; }
function esc_url($url) { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
function esc_html($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }

require __DIR__ . '/../wordpress/mu-plugins/sulav-yatra-editorial.php';

function expect($condition, $message) {
    if (!$condition) { fwrite(STDERR, $message . PHP_EOL); exit(1); }
}
$profile = (object) [
    'post_type' => 'sy_editorial_profile',
    'post_status' => 'publish',
    'post_password' => '',
    'post_name' => 'fixture-new-contributor',
    'post_title' => 'Fixture New Contributor',
];
$url = 'https://sulavyatra.com/contributors/fixture-new-contributor/';
expect(sy_editorial_frontend_url($profile) === $url, 'Published profile URL incorrect');
ob_start();
sy_editorial_profile_link_box($profile);
$html = ob_get_clean();
expect(strpos($html, $url) !== false && strpos($html, 'rebuild') !== false, 'Editor link or rebuild guidance missing');
$actions = ['edit' => 'Edit'];
$actionsWithLink = $hooks['post_row_actions']($actions, $profile);
expect(isset($actionsWithLink['sy_view_public_profile']) && strpos($actionsWithLink['sy_view_public_profile'], $url) !== false, 'List view link missing');
foreach ([
    ['post_status', 'draft'],
    ['post_status', 'private'],
    ['post_password', 'protected'],
    ['post_name', ''],
    ['post_name', '../unsafe'],
    ['post_type', 'post'],
    ['post_title', ''],
] as [$field, $value]) {
    $unpublished = clone $profile;
    $unpublished->$field = $value;
    expect(sy_editorial_frontend_url($unpublished) === '', "Unexpected URL for $field=$value");
    expect($hooks['post_row_actions']($actions, $unpublished) === $actions, "Unexpected list link for $field=$value");
    ob_start();
    sy_editorial_profile_link_box($unpublished);
    $html = ob_get_clean();
    expect(strpos($html, 'href=') === false, "Unexpected editor link for $field=$value");
}
echo "Editorial profile permalink tests passed." . PHP_EOL;
