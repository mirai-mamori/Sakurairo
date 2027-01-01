<?php
/**
 * Run with php _helper/test_annotation_generation.php (requires ext-curl).
 * All transfers and WordPress metadata writes are mocked in the theme namespace.
 */
namespace IROChatGPT;

if (PHP_SAPI !== 'cli') {
    exit;
}
if (!extension_loaded('curl')) {
    fwrite(STDERR, "PHP cURL extension required.\n");
    exit(1);
}
define('ABSPATH', __DIR__);
require dirname(__DIR__) . '/inc/chatgpt/chatgpt.php';

function add_action(...$args) {}
function add_filter(...$args) {}
function error_log($message) {}
function wp_strip_all_tags($html) { return strip_tags($html); }
function wp_slash($values) { return array_map('addslashes', $values); }
function iro_opt($name, $default = null) { return $GLOBALS['options'][$name] ?? $default; }
function apply_filters($name, $value, ...$args) { return $GLOBALS['filters'][$name] ?? $value; }
function get_post($id) { return (object) ['ID' => $id, 'post_content' => $GLOBALS['article']]; }
function get_post_meta($id, $key, $single) { return $GLOBALS['saved']; }
function update_post_meta($id, $key, $values) {
    global $saved, $writes;
    ++$writes;
    $values = array_map('stripslashes', $values);
    if ($saved === $values) {
        return false;
    }
    $saved = $values;
    return true;
}

function curl_multi_init() { return (object) ['queue' => []]; }
function curl_init($url) {
    global $responses;
    if (!$responses) {
        throw new \RuntimeException('Unexpected API request');
    }
    return (object) array_shift($responses);
}
function curl_setopt($handle, $option, $value) {
    if ($option === CURLOPT_POSTFIELDS) {
        $GLOBALS['requests'][] = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }
    return true;
}
function curl_multi_add_handle($batch, $handle) {
    $batch->queue[] = $handle;
    return CURLM_OK;
}
function curl_multi_exec($batch, &$running) {
    $running = 0;
    return CURLM_OK;
}
function curl_multi_info_read($batch) {
    // Finish in reverse order so the code must associate results by handle.
    $handle = array_pop($batch->queue);
    return $handle ? ['handle' => $handle, 'result' => $handle->errno ?? 0] : false;
}
function curl_multi_getcontent($handle) { return $handle->body; }
function curl_getinfo($handle, $option) { return $handle->status ?? 200; }
function curl_multi_remove_handle($batch, $handle) {}
function curl_multi_close($batch) {}

function reply($content, $reason = 'stop') {
    $choice = ['message' => ['content' => $content]];
    if ($reason !== null) {
        $choice['finish_reason'] = $reason;
    }
    return ['body' => json_encode(['choices' => [$choice]])];
}

function check_batch($label, $responses, $expected, $previous = ['old' => 'preserve'], $limit = 4096) {
    global $requests, $saved, $writes;
    $GLOBALS['responses'] = $responses;
    $GLOBALS['filters']['sakurairo_annotation_output_token_limit'] = $limit;
    $requests = [];
    $writes = 0;
    $saved = $previous;
    $success = generate_annotations_for_post(42);
    if ($success !== ($expected !== null) || $writes !== (int) $success ||
        $saved !== ($expected ?? $previous) || $GLOBALS['responses'] !== []) {
        throw new \RuntimeException("Failed $label");
    }
    foreach ($requests as $request) {
        if ($request['max_tokens'] !== min(4096, $limit)) {
            throw new \RuntimeException("Incorrect output budget for $label");
        }
    }
    echo ". $label\n";
}

$options = [
    'chatgpt_access_token' => 'dummy',
    'chatgpt_endpoint' => 'https://provider.invalid/',
    'chatgpt_annotations_prompt' => 'Explain ',
    'chatgpt_max_tokens' => 1200,
];
$article = str_repeat('First paragraph. ', 60) . "\n\n" . str_repeat('第二段。', 90);
$first = reply('{"first":"one"}');
$second = reply('{"second":"two"}');
$both = ['first' => 'one', 'second' => 'two'];
$cut = reply('{"partial":"output', 'length');
$invalid = reply('{"partial":"output');
$partA = reply('{"甲":"A"}');
$partB = reply('{"乙":"B"}');

check_batch('save a complete result once', [$first, $second], $both);
check_batch('an unchanged map is also success', [$first, $second], $both, $both);
check_batch('ignore malformed responses', [$first, $invalid], null);
check_batch('never save an all-empty result', [reply('{}'), reply('{}')], null);
check_batch('stop on an HTTP failure even if another request was truncated', [$cut, $second + ['status' => 429]], null);
check_batch('do not use a body from a failed transfer', [$first, $second + ['errno' => 18]], null);
check_batch('retry only the truncated segment', [$first, $cut, $partA, $partB], ['first' => 'one', '甲' => 'A', '乙' => 'B']);
check_batch('retry both and restore article order', [$cut, $cut, $first, $second, $partA, $partB], $both + ['甲' => 'A', '乙' => 'B']);
check_batch('retain previous data if the retry is truncated', [$first, $cut, $partA, $cut], null);
check_batch('retain previous data if the retry is malformed', [$first, $cut, $partA, $invalid], null);
$technical = ['pattern' => 'Match \d+ and \w+'];
$fenced = reply("```json\n" . json_encode($technical) . "\n```", null);
check_batch('handle compatible providers and preserve backslashes', [$first, $fenced], ['first' => 'one'] + $technical);
check_batch('allow a smaller provider budget', [$first, $second], $both, [], 800);
check_batch('enforce the output ceiling', [$first, $second], $both, [], 16000);
