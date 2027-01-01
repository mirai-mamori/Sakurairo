<?php

namespace IROChatGPT {

    use Exception;
    use WP_Post;

    define("DEFAULT_INIT_PROMPT", "请以作者的身份，以激发好奇吸引阅读为目的，结合文章核心观点来提取的文章中最吸引人的内容，为以下文章编写一个用词精炼简短、90字以内、与文章语言一致的引言。");
    define("DEFAULT_MODEL", "gpt-4o-mini");

    require_once __DIR__ . '/annotation-response.php';

    function generate_post_summary(WP_Post $post)
    {
        $exclude_ids = iro_opt('chatgpt_exclude_ids', '');
        if (in_array($post->ID, explode(",", $exclude_ids), false)) {
            return;
        }

        try {
            $excerpt = summon_article_excerpt($post);
            return $excerpt;
        } catch (\Throwable $th) {
            error_log('ChatGPT-excerpt-err:' . $th);
            return false;
        }
    }


    function apply_chatgpt_hook()
    {
        if (iro_opt('chatgpt_auto_article_summarize')) {
            $exclude_ids = iro_opt('chatgpt_exclude_ids', '');
            add_action('save_post_post', function (int $post_id, WP_Post $post, bool $update) use ($exclude_ids) {
                // Prevent duplicate execution during autosaves
                if (wp_is_post_autosave($post_id)) {
                    return;
                }
                
                // Check if this execution is already in progress using a transient
                $transient_key = 'chatgpt_excerpt_generating_' . $post_id;
                if (get_transient($transient_key)) {
                    // Already processing this post, skip
                    return;
                }
                
                if (!has_excerpt($post_id) && !in_array($post_id, explode(",", $exclude_ids), false)) {
                    // Set transient to prevent duplicate calls (expires in 60 seconds)
                    set_transient($transient_key, true, 60);
                    
                    try {
                        $excerpt = generate_post_summary($post);
                        update_post_meta($post_id, "ai_summon_excerpt", $excerpt);
                    } catch (\Throwable $th) {
                        error_log('ChatGPT-excerpt-err:' . $th);
                    } finally {
                        // Clean up transient after execution
                        delete_transient($transient_key);
                    }
                }
            }, 10, 3);
        }

        add_filter('the_excerpt', function (string $post_excerpt) {
            global $post;
            if (has_excerpt($post)) {
                return $post_excerpt;
            } else {
                $ai_excerpt =  get_post_meta($post->ID, "ai_summon_excerpt", true);
                return $ai_excerpt ? $ai_excerpt : $post_excerpt;
            }
        });
        
    }

    function summon_article_excerpt(WP_Post $post)
    {
        $chatgpt_endpoint = iro_opt('chatgpt_endpoint');
        $chatGPT_access_token = iro_opt('chatgpt_access_token');
        $chatGPT_prompt_init = iro_opt('chatgpt_init_prompt', DEFAULT_INIT_PROMPT);
        $chatGPT_model = iro_opt('chatgpt_model', DEFAULT_MODEL);

        if (empty($chatgpt_endpoint) || empty($chatGPT_access_token) || empty($chatGPT_prompt_init) || empty($chatGPT_model)) {
            throw new Exception("Missing required ChatGPT configuration.");
        }


        // 构造请求 payload
        $payload = [
            "model"    => $chatGPT_model,
            "messages" => [
                [
                    "role"    => "system",
                    "content" => $chatGPT_prompt_init,
                ],
                [
                    "role"    => "user",
                    "content" => "Title：" . $post->post_title . "\n\n" .
                        "Content：" . mb_substr(
                            preg_replace(
                                "/(\\s)\\s{2,}/",
                                "$1",
                                wp_strip_all_tags(apply_filters('the_content', $post->post_content))
                            ),
                            0,
                            iro_opt("chatgpt_max_tokens", 7000)
                        ),
                ],
            ],
        ];

        // === 替换开始：使用 cURL 发出请求 ===
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $chatgpt_endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, iro_opt('chatgpt_api_request_timeout', 30));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: application/json",
            "Authorization: Bearer " . $chatGPT_access_token
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        $chat = curl_exec($ch);
        if ($chat === false) {
            throw new Exception("cURL error: " . curl_error($ch));
        }
        curl_close($ch);
        // === 替换结束 ===

        // 输出 API 原始响应调试信息
        error_log("GPT error: " . $chat);

        $decoded_chat = json_decode($chat);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("JSON decode error: " . json_last_error_msg());
        }

        if (is_null($decoded_chat) || isset($decoded_chat->error)) {
            throw new Exception("ChatGPT error: " . json_encode($decoded_chat));
        }

        return $decoded_chat->choices[0]->message->content;
    }


    add_filter('the_content', __NAMESPACE__ . '\display_term_annotations', 9);

    /**
     * 生成文章的复杂名词注释
     */
    function generate_post_annotations($post)
    {
        $content = wp_strip_all_tags($post->post_content);
        if (strlen($content) < 100) {
            error_log('IRO ChatGPT: 文章内容太短，跳过注释生成');
            return false;
        }

        $annotations = call_chatgpt_for_annotations($content);
        if (empty($annotations) || !is_string_annotation_map($annotations)) {
            error_log('IRO ChatGPT: 未生成完整注释，保留原有数据');
            return false;
        }

        return save_post_annotations($post->ID, $annotations);
    }

    function save_post_annotations($post_id, array $annotations)
    {
        // WordPress removes slashes on write and returns false for unchanged data.
        $saved = update_post_meta($post_id, 'iro_chatgpt_annotations', wp_slash($annotations));
        return $saved !== false || get_post_meta($post_id, 'iro_chatgpt_annotations', true) === $annotations;
    }

    function request_annotation_segments($segments, $api_endpoint, $api_key, $model, $prompt, $timeout, $attempt)
    {
        $attempt = $attempt === 'retry' ? 'retry' : 'initial';
        // Providers with a smaller context window can lower the output budget independently of input size.
        $limit = (int) apply_filters('sakurairo_annotation_output_token_limit', ANNOTATION_OUTPUT_TOKEN_LIMIT, $model);
        $limit = max(1, min(ANNOTATION_OUTPUT_TOKEN_LIMIT, $limit));
        $parsed_responses = [];
        $mh = curl_multi_init();
        $curl_handles = [];

        foreach ($segments as $index => $segment) {
            $data = [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => '你是一个专业的文章分析助手，擅长识别文章中专业术语、复杂概念、事件、社会热点、网络黑话烂梗热词、晦涩难懂等内容并提供简明解释。'
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt . $segment
                    ]
                ],
                'temperature' => 0.3,
                'max_tokens' => $limit
            ];
            $headers = [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $api_key
            ];
            $request_body = json_encode($data, JSON_UNESCAPED_UNICODE);
            if ($request_body === false) {
                $parsed_responses[$index] = annotation_response_failure(
                    'request_json_error',
                    'Unable to encode annotation request'
                );
                continue;
            }

            $ch = curl_init($api_endpoint);
            if ($ch === false) {
                $parsed_responses[$index] = annotation_response_failure(
                    'curl_init_error',
                    'Unable to initialize cURL'
                );
                continue;
            }

            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $request_body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);

            if (curl_multi_add_handle($mh, $ch) !== CURLM_OK) {
                $parsed_responses[$index] = annotation_response_failure(
                    'curl_multi_error',
                    'Unable to queue annotation request'
                );
                continue;
            }
            $curl_handles[$index] = $ch;
        }

        if (empty($curl_handles)) {
            curl_multi_close($mh);
            return $parsed_responses;
        }

        $running = 0;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($status !== CURLM_OK) {
                // No complete batch is available. The caller will abort on the missing responses.
                error_log('IROChatGPT: 注释批量请求失败, cURL multi=' . $status);
                curl_multi_close($mh);
                return [];
            }
            if ($running > 0 && curl_multi_select($mh, 1.0) === -1) {
                usleep(10000);
            }
        } while ($running > 0);

        // A transfer can fail after a 200 status and a partial body have arrived.
        $transfer_status = [];
        while ($info = curl_multi_info_read($mh)) {
            $transfer_status[spl_object_id($info['handle'])] = $info['result'];
        }

        foreach ($curl_handles as $index => $ch) {
            $response = curl_multi_getcontent($ch);
            $curl_errno = $transfer_status[spl_object_id($ch)] ?? -1;
            $http_status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $parsed_response = parse_annotation_response($response, $curl_errno, $http_status);
            $parsed_responses[$index] = $parsed_response;

            if ($parsed_response['error_code'] !== null) {
                error_log(sprintf(
                    'IROChatGPT: 注释响应处理失败: attempt=%s, segment=%s, error=%s, HTTP=%d, cURL=%d, finish_reason=%s, response_length=%d, detail=%s',
                    $attempt,
                    (string) $index,
                    $parsed_response['error_code'],
                    $http_status,
                    $curl_errno,
                    $parsed_response['finish_reason'] ?? 'none',
                    strlen((string) $response),
                    $parsed_response['error_message']
                ));
            }

            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);

        return $parsed_responses;
    }

    /**
     * 调用ChatGPT API生成复杂名词注释
     */
    function call_chatgpt_for_annotations($content)
    {
        $api_endpoint = iro_opt('chatgpt_endpoint', 'https://api.openai.com/v1/chat/completions');
        $api_key = iro_opt('chatgpt_access_token', '');
        $model = iro_opt('chatgpt_model', 'gpt-4o-mini');

        if (empty($api_key)) {
            error_log('IROChatGPT: No API key found');
            return [];
        }

        if (!function_exists('curl_multi_init')) {
            error_log('IROChatGPT: cURL multi is unavailable');
            return [];
        }

        $max_length = iro_opt("chatgpt_max_tokens", 7000);
        $paragraphs = preg_split('/\n\s*\n/', $content);
        $segments = [];
        $current_segment = '';

        foreach ($paragraphs as $paragraph) {
            if ($current_segment === '') {
                $current_segment = $paragraph;
            } elseif (strlen($current_segment) + 2 + strlen($paragraph) > $max_length) {
                $segments[] = $current_segment;
                $current_segment = $paragraph;
            } else {
                $current_segment .= "\n\n" . $paragraph;
            }
        }
        if (trim($current_segment) !== '') {
            $segments[] = $current_segment;
        }

        $prompt = iro_opt("chatgpt_annotations_prompt");
        if (empty($prompt)) {
            $prompt = "分析以下文章正文内容(排除标题及引语类文本)，用最认真的态度和较为严格的识别标准筛选出专业术语、复杂概念、事件、社会热点、网络黑话烂梗热词、晦涩难懂、与文章语言不同的名词，并根据文章主要语言提供对应语言的简短解释。若文章出现与“事件”，“热点”，“介绍”等具有提示上下文功能的含义的名词时，请务必用最高优先级在前后查找符合要求的名词。名词选取时需要排除日常常用的名词、非著名人物的人名。仅返回JSON格式，格式为：{\"术语1\":\"解释1\", \"术语2\":\"解释2\", ...}。注意不要出现在原文中并没有出现的名词，生成的名词越多越好：\n\n";
        }
        $timeout = max(5, min(360, (int) iro_opt('chatgpt_api_request_timeout', 30)));

        $parsed_responses = request_annotation_segments(
            $segments,
            $api_endpoint,
            $api_key,
            $model,
            $prompt,
            $timeout,
            'initial'
        );

        $retry_plan = build_annotation_retry_plan($segments, $parsed_responses);
        if ($retry_plan['error_code'] !== null) {
            error_log(sprintf(
                'IROChatGPT: 注释生成失败且不可重试: error=%s, failed_segment=%s',
                $retry_plan['error_code'],
                (string) $retry_plan['failed_segment']
            ));
            return [];
        }

        if (!empty($retry_plan['retry_segments'])) {
            $retry_segments = [];
            $retry_segment_map = [];
            $retry_index = 0;

            foreach ($retry_plan['retry_segments'] as $segment_index => $parts) {
                foreach ($parts as $part) {
                    $retry_segments[$retry_index] = $part;
                    $retry_segment_map[$segment_index][] = $retry_index;
                    $retry_index++;
                }
            }

            error_log(sprintf(
                'IROChatGPT: 重试被截断的注释响应: attempt=%d, segments=%d, requests=%d',
                ANNOTATION_MAX_RETRY_ATTEMPTS,
                count($retry_plan['retry_segments']),
                count($retry_segments)
            ));

            $flat_retry_results = request_annotation_segments(
                $retry_segments,
                $api_endpoint,
                $api_key,
                $model,
                $prompt,
                $timeout,
                'retry'
            );
            $retry_results = [];

            foreach ($retry_segment_map as $segment_index => $retry_indexes) {
                foreach ($retry_indexes as $retry_result_index) {
                    $retry_results[$segment_index][$retry_result_index] = $flat_retry_results[$retry_result_index]
                        ?? annotation_response_failure('response_missing', 'Retry response is missing');
                }
            }

            $applied_retry = apply_annotation_retry_results($parsed_responses, $retry_results);
            if ($applied_retry['error_code'] !== null) {
                error_log(sprintf(
                    'IROChatGPT: 注释重试失败，未保存部分结果: failed_segment=%s',
                    (string) $applied_retry['failed_segment']
                ));
                return [];
            }

            $parsed_responses = $applied_retry['response_results'];
        }

        $combined_response = combine_annotation_response_results($parsed_responses);
        if ($combined_response['error_code'] !== null) {
            error_log(sprintf(
                'IROChatGPT: 注释生成整体失败，未保存部分结果: failed_segment=%s',
                (string) $combined_response['failed_segment']
            ));
            return [];
        }

        return $combined_response['annotations'];
    }

    /**
     * 在前端显示文章中的复杂名词注释
     */
    function display_term_annotations($original_content)
    { // Rename param for clarity
        global $post;
        // === 修复：防止 $post 为 null ===
        if (empty($post) || !isset($post->ID)) {
            return $original_content;
        }
        $annotations = get_post_meta($post->ID, 'iro_chatgpt_annotations', true);

        if (empty($annotations) || !is_string_annotation_map($annotations)) {
            return $original_content; // Return original if no data
        }

        // Store original content in case we need to return it
        // $original_content is already the input parameter

        // Shortcode handling: Replace shortcodes with placeholders
        $shortcode_placeholders = [];
        $content_with_placeholders = preg_replace_callback('/(\\[\\/?[^\\]]+\\])/', function ($matches) use (&$shortcode_placeholders) {
            $token = '###SHORTCODE_' . count($shortcode_placeholders) . '###';
            $shortcode_placeholders[$token] = $matches[1];
            return $token;
        }, $original_content);

        $terms = array_keys($annotations);
        // Sort terms by length descending *for replacement ordering later*
        usort($terms, function ($a, $b) {
            return mb_strlen($b) - mb_strlen($a);
        });

        try {
            $dom = new \DOMDocument(); // Add leading \
            $prev = libxml_use_internal_errors(true);
            $html = '<div id="iro-chatgpt-wrapper">' . $content_with_placeholders . '</div>';
            // Ensure UTF-8 processing
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            $xpath = new \DOMXPath($dom); // Add leading \
            // Keep the original XPath query to select relevant text nodes
            $textNodes = $xpath->query('//text()[
                not(ancestor::script) and 
                not(ancestor::style) and 
                not(ancestor::a) and 
                not(ancestor::header) and 
                not(ancestor::nav) and 
                not(ancestor::meting) and 
                not(ancestor::img) and 
                not(ancestor::video) and 
                not(ancestor::audio) and 
                not(ancestor::input) and 
                not(ancestor::option) and 
                not(ancestor::select) and 
                not(ancestor::button) and 
                not(ancestor::code) and 
                not(ancestor::h1) and 
                not(ancestor::h2) and 
                not(ancestor::h3) and 
                not(ancestor::h4) and 
                not(ancestor::h5) and 
                not(ancestor::h6)
            ]');

            // === Pass 1: Find first appearance order ===
            $firstAppearanceOrder = []; // Stores terms in the order they first appear
            $annotatedTermsLookup = []; // Tracks terms found at least once globally (term => true)

            foreach ($textNodes as $textNode) {
                $text = $textNode->nodeValue;
                // Find all term occurrences within this node, sorted by position
                $matchesInNode = [];
                foreach ($terms as $term) { // Use the length-sorted terms here too
                    if (empty($term) || mb_strlen($term) < 2) continue;
                    $offset = 0;
                    while (($pos = mb_stripos($text, $term, $offset)) !== false) {
                        $matchesInNode[] = ['term' => $term, 'pos' => $pos];
                        // Move offset past this found term to avoid re-matching overlapping parts immediately
                        $offset = $pos + mb_strlen($term);
                    }
                }

                // Sort matches found in this node purely by position
                usort($matchesInNode, function ($a, $b) {
                    return $a['pos'] <=> $b['pos'];
                });

                // Check sorted matches to find the first global appearance
                foreach ($matchesInNode as $match) {
                    $term = $match['term'];
                    if (!isset($annotatedTermsLookup[$term])) {
                        $firstAppearanceOrder[] = $term;
                        $annotatedTermsLookup[$term] = true; // Mark as seen globally
                    }
                }
            }

            // === Assign Indices based on first appearance order ===
            $annotationMap = []; // term => index
            foreach ($firstAppearanceOrder as $index => $term) {
                $annotationMap[$term] = $index + 1;
            }

            // === Handle No Annotations Found ===
            if (empty($annotationMap)) {
                // No terms were found and assigned an index, return original content
                return $original_content;
            }

            // === Determine brackets based on locale ===
            $locale = get_locale();
            $opening_bracket = '('; // Default opening bracket
            $closing_bracket = ')'; // Default closing bracket
            if (strpos($locale, 'zh') === 0) { // Chinese locales (zh_CN, zh_TW, zh_HK)
                $opening_bracket = '【';
                $closing_bracket = '】';
            } elseif ($locale === 'ja') { // Japanese
                $opening_bracket = '※'; // Use ※ for Japanese
                $closing_bracket = '';  // No closing bracket needed after index for ※ style
            }

            // === Pass 2: Apply annotations ===
            $appliedTerms = []; // Tracks terms whose *first* annotation has been added globally

            foreach ($textNodes as $nodeIndex => $textNode) {
                if (!$textNode->parentNode) continue; // Node might have been replaced already

                $originalNodeText = $textNode->nodeValue;
                $modified = false;
                // Store replacements as [position => [length, html_to_insert]]
                $nodeReplacements = [];

                // Iterate through terms sorted by length desc to find potential replacements
                foreach ($terms as $term) {
                    if (isset($annotationMap[$term]) && !in_array($term, $appliedTerms)) {
                        // This term needs annotation and hasn't been applied yet.
                        // Find its first occurrence in the *original* text of this node.
                        $pos = mb_stripos($originalNodeText, $term);
                        if ($pos !== false) {
                            // Check for overlap with already planned replacements (longer terms take precedence)
                            $isOverlapped = false;
                            $termLen = mb_strlen($term);
                            foreach ($nodeReplacements as $rPos => $rData) {
                                if (max($pos, $rPos) < min($pos + $termLen, $rPos + $rData['len'])) {
                                    $isOverlapped = true;
                                    break;
                                }
                            }

                            if (!$isOverlapped) {
                                // Found the first non-overlapping occurrence in this node
                                $annotationIndex = $annotationMap[$term];
                                $termEscaped = htmlspecialchars(
                                    $term,
                                    ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE,
                                    'UTF-8'
                                );
                                // Use locale-specific brackets
                                $supHtml = '<sup class="iro-term-annotation" data-term="' . $termEscaped . '" data-id="' . $annotationIndex . '">' . $opening_bracket . $annotationIndex . $closing_bracket . '</sup>';

                                // Store replacement info, keyed by position
                                $nodeReplacements[$pos] = [
                                    'len' => $termLen,
                                    'html' => $termEscaped . $supHtml, // Store the term + sup tag
                                    'term' => $term // Keep track of the term being replaced
                                ];
                                // Mark the term as globally applied *only after* processing this node's replacements
                            }
                        }
                    }
                }

                // Apply replacements for this node, sorted by position descending
                if (!empty($nodeReplacements)) {
                    krsort($nodeReplacements); // Sort by position (key) descending
                    $currentText = $originalNodeText;
                    $appliedHtmlPlaceholders = [];

                    foreach ($nodeReplacements as $pos => $rData) {
                        $term = $rData['term'];
                        // Ensure this term wasn't globally applied by an earlier node or replacement
                        if (!in_array($term, $appliedTerms)) {
                            $placeholder = '{#HTML_REPLACEMENT_' . count($appliedHtmlPlaceholders) . '#}';
                            $appliedHtmlPlaceholders[$placeholder] = $rData['html'];

                            $currentText = mb_substr($currentText, 0, $pos) .
                                $placeholder .
                                mb_substr($currentText, $pos + $rData['len']);

                            $appliedTerms[] = $term; // Mark as globally applied now
                            $modified = true;
                        }
                    }

                    if ($modified) {
                        // Replace placeholders with actual HTML using DOM fragment
                        $fragment = $dom->createDocumentFragment();
                        $parts = preg_split('/({#HTML_REPLACEMENT_\\d+#})/u', $currentText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

                        foreach ($parts as $part) {
                            if (isset($appliedHtmlPlaceholders[$part])) {
                                // It's a placeholder, append the corresponding HTML fragment
                                @$fragment->appendXML($appliedHtmlPlaceholders[$part]);
                            } else {
                                // It's a regular text part, append as text node
                                $fragment->appendChild($dom->createTextNode($part));
                            }
                        }
                        // Replace the original text node with the fragment
                        $textNode->parentNode->replaceChild($fragment, $textNode);
                    }
                }
            } // End foreach textNodes Pass 2

            // === Extract final HTML and restore shortcodes ===
            $wrapper = $dom->getElementById('iro-chatgpt-wrapper');
            $newContent = '';
            if ($wrapper) {
                // Get inner HTML of the wrapper
                foreach ($wrapper->childNodes as $child) {
                    $newContent .= $dom->saveHTML($child);
                }
            } else {
                // Fallback: try to get content from body if wrapper is missing
                $body = $dom->getElementsByTagName('body')->item(0);
                if ($body) {
                    foreach ($body->childNodes as $child) {
                        $newContent .= $dom->saveHTML($child);
                    }
                } else {
                    // Absolute fallback: save entire document (might include unwanted tags)
                    $newContent = $dom->saveHTML();
                    // Attempt cleanup
                    $newContent = preg_replace('/^<!DOCTYPE.*?<html>.*?<body>/is', '', $newContent);
                    $newContent = preg_replace('/<\/body><\\/html>$/is', '', $newContent);
                    $newContent = preg_replace('/^<div id="iro-chatgpt-wrapper">/i', '', $newContent);
                    $newContent = preg_replace('/<\/div>$/i', '', $newContent);
                }
            }

            // Restore shortcodes
            foreach ($shortcode_placeholders as $token => $shortcode) {
                $newContent = str_replace($token, $shortcode, $newContent);
            }

            return $newContent;
        } catch (Exception $e) { // Removed leading \
            error_log("IROChatGPT 错误: " . $e->getMessage() . " in file " . $e->getFile() . " on line " . $e->getLine());
            return $original_content; // Return original on error
        }
    }
}
