<?php
/**
 * Run on a disposable site with Sakurairo active and a user who can upload files.
 * wp --user=1 eval-file wp-content/themes/Sakurairo/_helper/test_image_uploads.php
 * No external HTTP calls or saved theme settings are needed.
 */
if (!defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('upload_files')) {
    WP_CLI::error('Run with --user=<administrator ID>.');
}

$original_options = $GLOBALS['iro_options'];
$proxy = 'https://proxy.example.test/?url=';
$image_url = 'https://images.example.test/photo.gif';
$file = [
    'name' => 'photo.gif',
    'tmp_name' => ABSPATH . WPINC . '/images/blank.gif',
    'error' => UPLOAD_ERR_OK,
];
$calls = [];
$reply = [];
$mock = static function ($pre, $args, $url) use (&$calls, &$reply) {
    $calls[] = [$url, $args];
    return $reply;
};
$upload = static function ($options, $response, $http = 200) use (&$calls, &$reply, $file, $proxy) {
    $calls = [];
    $reply = is_wp_error($response) ? $response : [
        'response' => ['code' => $http, 'message' => 'Fixture'],
        'body' => is_string($response) ? $response : wp_json_encode($response),
    ];
    $GLOBALS['iro_options'] = $options + ['comment_image_proxy' => $proxy];
    $request = new WP_REST_Request('POST', '/sakura/v1/image/upload');
    $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $request->set_file_params(['cmt_img_file' => $file]);
    $result = rest_do_request($request);
    return [$result->get_status(), $result->get_data()];
};
$count = 0;
$failures = [];
$check = static function ($ok, $description) use (&$count, &$failures) {
    ++$count;
    if (!$ok) {
        $failures[] = $description;
    }
};

add_filter('pre_http_request', $mock, PHP_INT_MAX, 3);
try {
    $see = ['img_upload_api' => 'smms', 'see_api_key' => 'fixture-see'];
    $see_reply = ['code' => 200, 'success' => true, 'data' => ['url' => $image_url]];
    $legacy = ['img_upload_api' => 'smms', 'smms_client_id' => 'legacy-only'];
    foreach ([$legacy, ['img_upload_api' => 'off'], []] as $options) {
        [$status, $result] = $upload($options, $see_reply);
        $check(!$calls && $status === 400 && $result['success'] === false &&
            !\Sakura\API\Images::uploads_enabled(), 'Unconfigured uploads must stay offline');
    }
    [$status, $result] = $upload($see + $legacy, $see_reply);
    $check($status === 200 && $result['success'] && $result['link'] === $image_url &&
        $result['proxy'] === $proxy . $image_url && \Sakura\API\Images::uploads_enabled(),
        'S.EE must accept numeric code 200 and retain the proxy');
    [$url, $args] = $calls[0];
    $check(count($calls) === 1 && $url === 'https://s.ee/api/v1/file/upload' &&
        $args['headers']['Authorization'] === 'fixture-see', 'S.EE must use only the new key');
    $boundary = explode('boundary=', $args['headers']['Content-Type'])[1];
    $bytes = file_get_contents($file['tmp_name']);
    $check($args['body'] === "--$boundary\r\nContent-Disposition: form-data; name=\"smfile\"; filename=\"photo.gif\"\r\n"
        . "Content-Type: image/gif\r\n\r\n$bytes\r\n--$boundary--\r\n", 'S.EE image bytes and multipart framing');

    $lsky = ['img_upload_api' => 'lsky', 'lsky_url' => 'https://lsky.example.test/sub/'];
    $v1_reply = ['status' => true, 'data' => ['links' => ['url' => $image_url]]];
    foreach ([[], ['lsky_api_version' => 'V1'], ['lsky_api_version' => 'v1']] as $options) {
        [$status, $result] = $upload($options + $lsky + ['lsky_api_key' => 'fixture-v1', 'lsky_storage_id' => '9'], $v1_reply);
        [$url, $args] = $calls[0];
        $check($status === 200 && $result['link'] === $image_url &&
            $url === 'https://lsky.example.test/sub/api/v1/upload' &&
            $args['headers']['Authorization'] === 'Bearer fixture-v1' &&
            !str_contains($args['body'], 'storage_id'), 'Existing Lsky sites must remain on V1');
    }
    $v2 = $lsky + ['lsky_api_version' => 'V2', 'lsky_api_key' => 'fixture-v2', 'lsky_storage_id' => '7'];
    $v2_reply = ['status' => 'success', 'data' => ['public_url' => $image_url]];
    [$status, $result] = $upload($v2, $v2_reply);
    [$url, $args] = $calls[0];
    $check(count($calls) === 1 && $status === 200 && $result['link'] === $image_url &&
        $result['proxy'] === $proxy . $image_url && $url === 'https://lsky.example.test/sub/api/v2/upload' &&
        $args['headers']['Authorization'] === 'Bearer fixture-v2', 'V2 endpoint, token and public URL');
    $check(str_contains($args['body'], 'name="file"; filename="photo.gif"') &&
        str_contains($args['body'], "name=\"storage_id\"\r\n\r\n7\r\n"), 'V2 file and storage ID');
    [$status] = $upload(['lsky_api_key' => '', 'lsky_api_version' => 'v2'] + $v2, $v2_reply);
    $check($status === 200 && !isset($calls[0][1]['headers']['Authorization']), 'Lsky guest upload');
    foreach (['', '0', 'wrong'] as $id) {
        [$status] = $upload(['lsky_storage_id' => $id] + $v2, $v2_reply);
        $check(!$calls && $status === 400 && !\Sakura\API\Images::uploads_enabled(),
            'A V2 storage ID is required before uploading');
    }
    foreach ([
        [$see, new WP_Error('offline', 'Offline'), 200],
        [$see, $see_reply, 429],
        [$see, ['code' => 200, 'success' => false] + $see_reply, 200],
        [$lsky, 'invalid JSON', 200],
        [$lsky, ['status' => false] + $v1_reply, 200],
        [$v2, ['status' => 'error'] + $v2_reply, 200],
        [$v2, ['status' => 'success'], 200],
        [$v2, ['data' => ['public_url' => 'invalid']] + $v2_reply, 200],
    ] as [$options, $response, $http]) {
        [$status, $result] = $upload($options, $response, $http);
        $check(count($calls) === 1 && $status >= 400 && $result['status'] === $status &&
            $result['success'] === false && !$result['proxy'], 'Reject failed or incomplete provider replies');
    }
} finally {
    remove_filter('pre_http_request', $mock, PHP_INT_MAX);
    $GLOBALS['iro_options'] = $original_options;
}

if ($failures) {
    WP_CLI::error(implode("\n", $failures));
}
WP_CLI::success("$count comment upload checks passed.");
