<?php

namespace Sakura\API;

class Images
{
    private $chevereto_api_key;
    private $imgur_client_id;

    public function __construct() {
        $this->chevereto_api_key = iro_opt('chevereto_api_key');
        $this->imgur_client_id = iro_opt('imgur_client_id');
    }

    /**
     * 返回默认的错误图片SVG（支持国际化）
     */
    private function getDefaultErrorImage() {
        // 获取国际化文本
        $error_text = __('Image Failed to Load', 'sakurairo');
        return 'data:image/svg+xml;utf8,' . urlencode('<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200" viewBox="0 0 300 200"><rect x="5" y="5" width="290" height="190" rx="10" fill="#f8f9fa" stroke="#ddd"/><circle cx="150" cy="70" r="30" fill="#ff6b6b"/><text x="150" y="80" font-family="Arial" font-size="30" text-anchor="middle" fill="#fff">!</text><text x="150" y="130" font-family="Arial" font-size="16" text-anchor="middle" fill="#555">' . $error_text . '</text></svg>');
    }

    public static function uploads_enabled(): bool {
        return match (iro_opt('img_upload_api', 'off')) {
            'smms' => trim((string) iro_opt('see_api_key')) !== '',
            'lsky' => self::lskyConfig() !== null,
            'imgur', 'chevereto' => true,
            default => false,
        };
    }

    private static function lskyConfig(): ?array {
        $base = rtrim(trim((string) iro_opt('lsky_url')), '/');
        if (!self::isHttpUrl($base)) {
            return null;
        }
        // Settings saved before 3.1 have no version and must keep using V1.
        $v2 = strtoupper((string) iro_opt('lsky_api_version', 'V1')) === 'V2';
        $storage = $v2 ? trim((string) iro_opt('lsky_storage_id')) : '';
        if ($v2 && !preg_match('/^[1-9][0-9]*$/D', $storage)) {
            return null;
        }
        return [
            'url' => $base . ($v2 ? '/api/v2/upload' : '/api/v1/upload'),
            'storage_id' => $storage,
            'v2' => $v2,
        ];
    }

    private static function isHttpUrl($url): bool {
        if (!is_string($url)) {
            return false;
        }
        $parts = wp_parse_url($url);
        return !empty($parts['host']) && in_array($parts['scheme'] ?? '', ['http', 'https'], true);
    }

    public function LSKY_API($image) {
        $config = self::lskyConfig();
        if (!$config) {
            return $this->uploadResult(null);
        }

        $token = trim((string) iro_opt('lsky_api_key'));
        $reply = $this->postImage(
            $image, $config['url'], $token === '' ? '' : 'Bearer ' . $token, 'file', $config['storage_id']
        );
        if ($config['v2']) {
            $ok = ($reply['status'] ?? null) === 'success';
            return $this->uploadResult($ok ? ($reply['data']['public_url'] ?? null) : null);
        }
        $ok = ($reply['status'] ?? null) === true;
        return $this->uploadResult($ok ? ($reply['data']['links']['url'] ?? null) : null);
    }

    public function SMMS_API($image) {
        // Keep the saved "smms" selection, but never forward the old SM.MS token.
        $key = trim((string) iro_opt('see_api_key'));
        if ($key === '') {
            return $this->uploadResult(null);
        }
        $reply = $this->postImage($image, 'https://s.ee/api/v1/file/upload', $key, 'smfile');
        $ok = ($reply['success'] ?? null) === true && ($reply['code'] ?? null) === 200;
        return $this->uploadResult($ok ? ($reply['data']['url'] ?? null) : null);
    }

    private function postImage($image, $url, $authorization, $field, $storage = ''): array {
        $file = $image['cmt_img_file'] ?? [];
        $path = $file['tmp_name'] ?? '';
        $filename = sanitize_file_name($file['name'] ?? '');
        if (!empty($file['error']) || !$filename || !is_file($path) || !is_readable($path) ||
            filesize($path) > (int) iro_opt('img_upload_max_size', 5) * MB_IN_BYTES) {
            return [];
        }
        $mime = wp_get_image_mime($path);
        if (!$mime) {
            return [];
        }

        $boundary = wp_generate_password(32, false);
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
        ];
        if ($authorization !== '') {
            $headers['Authorization'] = $authorization;
        }
        $body = "--$boundary\r\nContent-Disposition: form-data; name=\"$field\"; filename=\"$filename\"\r\n"
              . "Content-Type: $mime\r\n\r\n" . file_get_contents($path) . "\r\n";
        if ($storage !== '') {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"storage_id\"\r\n\r\n$storage\r\n";
        }
        $body .= "--$boundary--\r\n";

        $response = wp_remote_post($url, [
            'headers' => $headers,
            'body' => $body,
            'timeout' => 30,
            'redirection' => 0,
        ]);
        if (is_wp_error($response)) {
            return [];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return [];
        }
        $reply = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($reply) ? $reply : [];
    }

    private function uploadResult($url): array {
        $link = self::isHttpUrl($url) ? esc_url_raw($url, ['http', 'https']) : '';
        $ok = $link !== '';
        return [
            'status' => $ok ? 200 : 400,
            'success' => $ok,
            'message' => $ok ? 'success' : __('Upload failed, please retry.', 'sakurairo'),
            'link' => $ok ? $link : $this->getDefaultErrorImage(),
            'proxy' => $ok ? iro_opt('comment_image_proxy') . $link : '',
        ];
    }

    /**
     * Chevereto upload interface
     */
    public function Chevereto_API($image) {
        $upload_url = iro_opt('cheverto_url') . '/api/1/upload';
        $args = array(
            'body' => array(
                'source' => base64_encode($image),
                'key' => $this->chevereto_api_key,
            ),
        );

        $response = wp_remote_post($upload_url, $args);
        $reply = json_decode($response['body']);

        if ($reply->status_txt == 'OK' && $reply->status_code == 200) {
            $status = 200;
            $success = true;
            $message = 'success';
            $link = $reply->image->image->url;
            $proxy = iro_opt('comment_image_proxy') . $link;
        } else {
            $status = $reply->status_code;
            $success = false;
            $message = $reply->error->message;
            $link = $this->getDefaultErrorImage();
            $proxy = iro_opt('comment_image_proxy') . $link;
        }
        $output = array(
            'status' => $status,
            'success' => $success,
            'message' => $message,
            'link' => $link,
            'proxy' => $proxy,
        );
        return $output;
    }

    /**
     * Imgur upload interface
     */
    public function Imgur_API($image) {
        $upload_url = iro_opt('imgur_upload_image_proxy');
        $args = array(
            'headers' => array(
                'Authorization' => 'Client-ID ' . $this->imgur_client_id,
            ),
            'body' => array(
                'image' => base64_encode($image),
            ),
        );

        $response = wp_remote_post($upload_url, $args);
        $reply = json_decode($response['body']);

        if ($reply->success && $reply->status == 200) {
            $status = 200;
            $success = true;
            $message = 'success';
            $link = $reply->data->link;
            $proxy = iro_opt('comment_image_proxy') . $link;
        } else {
            $status = $reply->status;
            $success = false;
            $message = $reply->data->error;
            $link = $this->getDefaultErrorImage();
            $proxy = iro_opt('comment_image_proxy') . $link;
        }
        $output = array(
            'status' => $status,
            'success' => $success,
            'message' => $message,
            'link' => $link,
            'proxy' => $proxy,
        );
        return $output;
    }
}
