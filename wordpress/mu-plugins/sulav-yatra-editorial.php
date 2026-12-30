<?php
/**
 * Plugin Name: Sulav Yatra Editorial Profiles
 * Description: Public bylines independent of WordPress login accounts.
 * Version: 1.1.0
 */
if (!defined('ABSPATH')) { exit; }

add_action('init', function () {
    register_post_type('sy_editorial_profile', [
        'labels' => [
            'name' => 'Editorial Profiles',
            'singular_name' => 'Editorial Profile',
            'add_new_item' => 'Add Editorial Profile',
            'edit_item' => 'Edit Editorial Profile',
        ],
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => true,
        'show_in_rest' => false,
        'publicly_queryable' => false,
        'rewrite' => false,
        'capability_type' => 'page',
        'map_meta_cap' => true,
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
        'menu_icon' => 'dashicons-id',
    ]);
});

// Public profiles are served by Astro, not by WordPress's non-public post type.
function sy_editorial_frontend_url($profile) {
    if (!$profile || $profile->post_type !== 'sy_editorial_profile'
        || $profile->post_status !== 'publish' || !empty($profile->post_password)
        || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $profile->post_name)
        || !trim($profile->post_title)) {
        return '';
    }
    return 'https://sulavyatra.com/contributors/' . $profile->post_name . '/';
}

function sy_editorial_profile_link_box($profile) {
    $url = sy_editorial_frontend_url($profile);
    if (!$url) {
        echo '<p>Publish a public editorial profile to get its permanent website URL.</p>';
        return;
    }

    printf('<p><strong>Permalink:</strong><br><a href="%1$s" target="_blank" rel="noopener noreferrer" style="overflow-wrap:anywhere">%2$s</a></p>',
        esc_url($url), esc_html($url));
    echo '<p class="description">The link becomes available on Sulav Yatra after the next successful frontend rebuild. No published article is required.</p>';
}

add_filter('post_row_actions', function ($actions, $profile) {
    $url = sy_editorial_frontend_url($profile);
    if ($url) {
        $actions['sy_view_public_profile'] = sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">View public profile</a>', esc_url($url));
    }
    return $actions;
}, 10, 2);

function sy_editorial_fields() {
    return [
        'author_role' => 'Editorial role',
        'location' => 'Location (optional, public)',
        'website' => 'Website',
        'instagram_link' => 'Instagram',
        'facebook_link' => 'Facebook',
        'youtube_link' => 'YouTube',
        'tiktok_link' => 'TikTok',
    ];
}

add_action('add_meta_boxes', function () {
    add_meta_box('sy_editorial_profile_link', 'Public profile URL', 'sy_editorial_profile_link_box', 'sy_editorial_profile', 'side', 'high');

    add_meta_box('sy_editorial_details', 'Public profile details', function ($profile) {
        wp_nonce_field('sy_editorial_save_details', 'sy_editorial_details_nonce');
        echo '<p>Only add information approved for public publication. Use the title for the real name, excerpt for the short bio, content for the full bio and featured image for the portrait.</p>';
        foreach (sy_editorial_fields() as $key => $label) {
            $type = in_array($key, ['author_role', 'location'], true) ? 'text' : 'url';
            printf('<p><label for="sy_%1$s">%2$s</label><br><input class="widefat" type="%3$s" id="sy_%1$s" name="sy_details[%1$s]" value="%4$s"></p>',
                esc_attr($key), esc_html($label), esc_attr($type), esc_attr(get_post_meta($profile->ID, '_sy_' . $key, true)));
        }
    }, 'sy_editorial_profile');

    add_meta_box('sy_article_byline', 'Editorial byline', function ($post) {
        wp_nonce_field('sy_editorial_save_byline', 'sy_editorial_byline_nonce');
        $current = (int) get_post_meta($post->ID, '_sy_editorial_profile_id', true);
        $profiles = get_posts([
            'post_type' => 'sy_editorial_profile', 'post_status' => 'publish',
            'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC',
        ]);
        echo '<p>Optional public credit. The WordPress author remains the account responsible for publishing.</p>';
        echo '<select name="sy_editorial_profile_id" class="widefat"><option value="0">Use WordPress author</option>';
        foreach ($profiles as $profile) {
            printf('<option value="%d" %s>%s</option>', $profile->ID, selected($current, $profile->ID, false), esc_html($profile->post_title));
        }
        echo '</select>';
        if ($current && !in_array($current, wp_list_pluck($profiles, 'ID'), true)) {
            echo '<p>Previously selected profile is unpublished. The public byline falls back to the WordPress author.</p>';
        }
    }, 'post', 'side');
});

function sy_editorial_can_save($id, $nonce_key, $action) {
    return !wp_is_post_revision($id) && !wp_is_post_autosave($id)
        && current_user_can('edit_post', $id)
        && isset($_POST[$nonce_key]) && is_string($_POST[$nonce_key])
        && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$nonce_key])), $action);
}

function sy_editorial_safe_url($value) {
    return is_string($value) ? esc_url_raw($value, ['http', 'https']) : '';
}

add_action('save_post_sy_editorial_profile', function ($id) {
    if (!sy_editorial_can_save($id, 'sy_editorial_details_nonce', 'sy_editorial_save_details')) { return; }
    $details = isset($_POST['sy_details']) && is_array($_POST['sy_details']) ? wp_unslash($_POST['sy_details']) : [];
    foreach (sy_editorial_fields() as $key => $label) {
        $value = isset($details[$key]) && is_string($details[$key]) ? $details[$key] : '';
        $value = in_array($key, ['author_role', 'location'], true) ? sanitize_text_field($value) : sy_editorial_safe_url($value);
        update_post_meta($id, '_sy_' . $key, $value);
    }
});

add_action('save_post_post', function ($id) {
    if (!sy_editorial_can_save($id, 'sy_editorial_byline_nonce', 'sy_editorial_save_byline')) { return; }
    $profile_id = isset($_POST['sy_editorial_profile_id']) && is_scalar($_POST['sy_editorial_profile_id']) ? absint($_POST['sy_editorial_profile_id']) : 0;
    if (!$profile_id) { delete_post_meta($id, '_sy_editorial_profile_id'); return; }
    $profile = get_post($profile_id);
    if ($profile && $profile->post_type === 'sy_editorial_profile' && $profile->post_status === 'publish') {
        update_post_meta($id, '_sy_editorial_profile_id', $profile_id);
    }
});

function sy_editorial_public_profile($profile) {
    if (!$profile || $profile->post_type !== 'sy_editorial_profile' || $profile->post_status !== 'publish' || !empty($profile->post_password)) { return null; }
    $acf = ['rich_author_bio' => wp_kses_post($profile->post_content)];
    foreach (sy_editorial_fields() as $key => $label) {
        if ($key === 'website') { continue; }
        $value = get_post_meta($profile->ID, '_sy_' . $key, true);
        $acf[$key] = in_array($key, ['author_role', 'location'], true) ? sanitize_text_field($value) : sy_editorial_safe_url($value);
    }
    if (!$acf['author_role']) { $acf['author_role'] = 'Editorial Contributor'; }
    return [
        'id' => $profile->ID,
        'name' => sanitize_text_field($profile->post_title),
        'slug' => $profile->post_name,
        'description' => sanitize_text_field(wp_strip_all_tags($profile->post_excerpt)),
        'avatar' => sy_editorial_safe_url(get_the_post_thumbnail_url($profile->ID, 'medium')),
        'website' => sy_editorial_safe_url(get_post_meta($profile->ID, '_sy_website', true)),
        'acf' => $acf,
    ];
}

add_action('rest_api_init', function () {
    register_rest_field('post', 'editorial_profile', [
        'get_callback' => function ($data) {
            $post = get_post((int) $data['id']);
            if (!$post || $post->post_status !== 'publish') { return null; }
            $id = (int) get_post_meta($post->ID, '_sy_editorial_profile_id', true);
            return $id ? sy_editorial_public_profile(get_post($id)) : null;
        },
        'schema' => ['description' => 'Optional published editorial profile', 'type' => ['object', 'null'], 'readonly' => true, 'context' => ['view', 'embed']],
    ]);
    register_rest_route('sulav-yatra/v1', '/editorial-profiles', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => function () {
            $profiles = get_posts([
                'post_type' => 'sy_editorial_profile', 'post_status' => 'publish',
                'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC',
            ]);
            return array_values(array_filter(array_map('sy_editorial_public_profile', $profiles)));
        },
    ]);
});

// The legacy public authors endpoint previously returned all ACF user fields.
// Keep its public contract but whitelist only intentionally public profile data.
add_filter('rest_post_dispatch', function ($response, $server, $request) {
    if ($request->get_route() !== '/sulav-yatra/v1/authors' || $response->get_status() !== 200) { return $response; }
    $data = $response->get_data();
    if (!is_array($data)) { return $response; }
    $public = [];
    foreach ($data as $author) {
        if (!is_array($author)) { continue; }
        $item = array_intersect_key($author, array_flip(['id', 'name', 'slug', 'description', 'website', 'avatar', 'posts_count']));
        $acf = isset($author['acf']) && is_array($author['acf']) ? $author['acf'] : [];
        $item['acf'] = [];
        foreach (sy_editorial_fields() as $key => $label) {
            if ($key === 'website' || !isset($acf[$key]) || !is_string($acf[$key])) { continue; }
            $item['acf'][$key] = in_array($key, ['author_role', 'location'], true) ? sanitize_text_field($acf[$key]) : sy_editorial_safe_url($acf[$key]);
        }
        if (isset($acf['rich_author_bio']) && is_string($acf['rich_author_bio'])) {
            $item['acf']['rich_author_bio'] = wp_kses_post($acf['rich_author_bio']);
        }
        $public[] = $item;
    }
    $response->set_data($public);
    return $response;
}, 10, 3);
