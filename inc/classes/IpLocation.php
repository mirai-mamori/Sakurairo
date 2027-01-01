<?php

namespace Sakura\API;

/**
 * 获取IP地理位置
 */
class IpLocation 
{
    //要查询的IP地址
    private $ip;
    //国家
    private $country;
    //地区
    private $region;
    //城市
    private $city;

    public function __construct(string $ip)
    {
        $this->ip = $ip;
    }
    /**
     * 通过IP-API接口获取IP地理位置
     * 接口文档：https://ip-api.com/docs/api:json
     *
     * @return boolean 成功返回true，失败返回false
     */
    private function getIpLocationByIpApi ()
    {
        if (empty($this->ip)) {
            return false;
        }

        // 检查速率限制
        $isLimit = get_transient('ip_location_rate_limit');
        if ($isLimit) {
            trigger_error('通过IP-API获取IP地理位置：获取失败，超过接口速率限制', E_USER_WARNING);
            return false;
        }

        // IP-API支持的语言
        $languages = array(
            'fr' => 'fr',
            'en' => 'en',
            'zh_CN' => 'zh-CN',
            'de' => 'de',
            'es' => 'es',
            'pt_BR' => 'pt-BR',
            'ja' => 'ja',
            'ru' => 'ru'
        );

        // 获取WordPress语言用于本地化
        $lang = get_locale();
        $lang = isset($languages[$lang])? $languages[$lang] : 'en';
        // 定义需要获取哪些信息，用法见接口文档
        $fields = '49177';
        $url = "http://ip-api.com/json/$this->ip?fields=$fields&lang=$lang";
        $response = wp_remote_get($url);
        // 检查响应
        if (is_wp_error($response)) {
            $errorMessage = $response->get_error_message();
            trigger_error('通过IP-API获取IP地理位置失败：' . $errorMessage, E_USER_WARNING);
            return false;
        } else {
            $headers = wp_remote_retrieve_headers($response);
            // 请求剩余次数
            $remainingAmount = $headers['X-Rl'];
            // 次数重置剩余时间
            $resetTime = $headers['X-Ttl'];
            // 防止超过速率限制
            if ($remainingAmount <= 2) {
                set_transient('ip_location_rate_limit', 'is_limit', $resetTime);
            }
            // 处理响应数据
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (!empty($data)) {
                if ($data['status'] == 'success') {
                    $this->country = $data['country'] ? $data['country'] : '';
                    $this->region = $data['regionName'] ? $data['regionName'] : '';
                    $this->city = $data['city'] ? $data['city'] : '';
                    return true;
                } else {
                    $message = $data['message'];
                    trigger_error("通过IP-API获取IP地理位置失败：$message", E_USER_WARNING);
                    return false;
                }
            } else {
                trigger_error('通过IP-API获取IP地理位置失败：返回的数据不是json格式', E_USER_WARNING);
                return false;
            }
        }
    }

    /**
     * 通过IP2Location.io接口获取IP地理位置
     * 接口文档：https://www.ip2location.io/ip2location-documentation
     * 免费方案需要署名，见设置项说明；未填入密钥时不会走到这里
     *
     * @return boolean 成功返回true，失败返回false
     */
    private function getIpLocationByIp2Location()
    {
        if (empty($this->ip)) {
            return false;
        }

        // 检查速率限制，与IP-API的退避分开记录，避免两套接口互相影响
        $isLimit = get_transient('ip_location_ip2location_rate_limit');
        if ($isLimit) {
            trigger_error('通过IP2Location.io获取IP地理位置：获取失败，超过接口速率限制', E_USER_WARNING);
            return false;
        }

        $apiKey = trim((string) iro_opt('ip2location_api_key', ''));
        if ($apiKey === '') {
            trigger_error('通过IP2Location.io获取IP地理位置失败：未填写密钥', E_USER_WARNING);
            return false;
        }

        $url = 'https://api.ip2location.io/?'
            . http_build_query(array(
                'key' => $apiKey,
                'ip' => $this->ip,
                'format' => 'json',
            ));
        $response = wp_remote_get($url, array('timeout' => 10));
        // 检查响应
        if (is_wp_error($response)) {
            $errorMessage = $response->get_error_message();
            trigger_error('通过IP2Location.io获取IP地理位置失败：' . $errorMessage, E_USER_WARNING);
            return false;
        }

        $statusCode = (int) wp_remote_retrieve_response_code($response);
        if ($statusCode === 429) {
            // 次数用尽，有Retry-After就按它退避，没有就等十分钟
            $retryAfter = (int) wp_remote_retrieve_header($response, 'retry-after');
            set_transient('ip_location_ip2location_rate_limit', 'is_limit', $retryAfter > 0 ? $retryAfter : 10 * MINUTE_IN_SECONDS);
            trigger_error('通过IP2Location.io获取IP地理位置失败：请求次数已用尽', E_USER_WARNING);
            return false;
        }

        // 处理响应数据
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            trigger_error('通过IP2Location.io获取IP地理位置失败：返回的数据不是json格式', E_USER_WARNING);
            return false;
        }
        if ($statusCode !== 200 || !empty($data['error'])) {
            $message = $statusCode;
            if (!empty($data['error']) && is_array($data['error'])) {
                $message = isset($data['error']['error_message']) ? $data['error']['error_message'] : (isset($data['error']['error_code']) ? $data['error']['error_code'] : $statusCode);
            }
            trigger_error("通过IP2Location.io获取IP地理位置失败：$message", E_USER_WARNING);
            return false;
        }

        $this->country = isset($data['country_name']) ? (string) $data['country_name'] : '';
        $this->region = isset($data['region_name']) ? (string) $data['region_name'] : '';
        $this->city = isset($data['city_name']) ? (string) $data['city_name'] : '';
        return true;
    }

    /**
     * 决定这次查询实际使用的接口
     * 默认ip-api；只有站点开启IP2Location.io并且填入了密钥时才切换
     *
     * @return string ip-api 或 ip2location
     */
    private function getLocationProvider()
    {
        if (iro_opt('location_provider', 'ip-api') !== 'ip2location') {
            return 'ip-api';
        }
        if (trim((string) iro_opt('ip2location_api_key', '')) === '') {
            return 'ip-api';
        }
        return 'ip2location';
    }

    /**
     * 输出地理位置信息
     *
     * @return array 地理位置信息数组
     */
    private function outputLocation()
    {
        $location = array(
            'country' => $this->country,
           'region' => $this->region,
            'city' => $this->city
        );
        return $location;
    }

    /**
     * 检查IP地理位置信息的字段是否都是完整的
     *
     * @param array $data 地理位置信息数组
     * @return boolean true，完整；false，不完整
     */
    private function checkCompleteness(array $data)
    {
        $dataFilter = array_filter($data);
        if (count($dataFilter) === count($data)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * 检查IP地址的合法性（排除空地址、非法地址以及私有地址和保留地址）
     *
     * @param string $ip 待检查的IP地址
     * @return boolean true，合法；false，非法
     */
    public static function checkIpValid(string $ip)
    {
        if (empty($ip)) {
            return false;
        }
        // 检查是否是合法的 IPv4 或 IPv6 地址
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        // 检查是否是保留地址
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * 获取IP地址的地理位置信息
     *
     * @return mixed 成功时返回地理位置信息数组array('country' => '国家','region' => '地区（省份）','city' => '城市')；失败时返回false
     */
    public function getLocation()
    {
        // 检查IP地址的合法性
        if (!static::checkIpValid($this->ip)) {
            trigger_error('获取IP地理位置失败：不是有效的IP地址', E_USER_WARNING);
            return false;
        }

        if ($this->getLocationProvider() === 'ip2location') {
            if (!$this->getIpLocationByIp2Location()) {
                // IP2Location.io失败时回落到ip-api，保证评论区仍能拿到位置
                $this->country = '';
                $this->region = '';
                $this->city = '';
                $this->getIpLocationByIpApi();
            }
        } else {
            $this->getIpLocationByIpApi();
        }

        $data = $this->outputLocation();
        if ($this->checkCompleteness($data)) {
            return $data;
        } else {
            trigger_error('获取IP地理位置失败', E_USER_WARNING);
            return false;
        }
    }
}

/**
 * IP地理位置解析输出
 */
class IpLocationParse
{
    //国家
    public $country;
    //地区
    public $region;
    //城市
    public $city;

    public function __construct(array $data)
    {
        $this->country = $data['country'];
        $this->region = $data['region'];
        $this->city = $data['city'];
    }

    /**
     * 通过HTML格式输出IP地理位置信息
     *
     * @return string HTML格式地理位置信息
     */
    public function getLocationHtml()
    {
        $html = '';
        $html.= '<div class="ip-location">';
        $html.= '<div class="ip-location-country">'.$this->country.'</div>';
        $html.= '<div class="ip-location-region">'.$this->region.'</div>';
        $html.= '<div class="ip-location-city">'.$this->city.'</div>';
        $html.= '</div>';
        return $html;
    }

    /**
     * 获取简洁的IP地址地理信息
     *
     * @return string “国家 地区（省份） 城市”
     */
    public function getLocationConcision()
    {
        return $this->country.' '.$this->region.' '.$this->city;
    }

    /**
     * 通过评论ID获取IP地理位置信息，当数据库里不存在IP地理位置信息时会自动请求接口获取
     *
     * @param int $comment_id 评论ID
     * @return string 成功时返回IP地理位置信息：“国家 地区（省份） 城市”；失败时返回“Unknown”或“Reserved Address”或“Empty Address”
     */
    public static function getIpLocationByCommentId(int $commentId)
    {
        $ipLocation = get_comment_meta($commentId, 'iro_ip_location', true);
        if ($ipLocation) {
            $location = new IpLocationParse($ipLocation);
            return $location->getLocationConcision();
        } else {
            // 解析IP地址地理位置
            $commentIp = get_comment_author_IP($commentId);
            if (!empty($commentIp)) {
                if (IPLocation::checkIpValid($commentIp)) {
                    $ipLocation = new IPLocation($commentIp);
                    $location = $ipLocation->getLocation();
                    // 记录IP地理位置信息
                    if ($location) {
                        if (iro_opt('save_location')) add_comment_meta($commentId, 'iro_ip_location', $location);
                        $locationParse = new IpLocationParse($location);
                        return $locationParse->getLocationConcision();
                    } else {
                        return __('Unknown');
                    }
                } else {
                    return __('Reserved Address');
                }
            } else {
                return __('Empty Address');
            }
        }
    }

    /**
     * 获取单个IP地址地理位置信息
     *
     * @param string $ip IP地址
     * @return string 成功时返回IP地理位置信息：“国家 地区（省份） 城市”；失败时返回“Unknown”或“Reserved Address”或“Empty Address”
     */
    public static function getIpLocationByIp(string $ip)
    {
        if (empty($ip)) {
            return __('Empty Address');
        }
        if (IPLocation::checkIpValid($ip)) {
            $ipLocation = new IPLocation($ip);
            $location = $ipLocation->getLocation();
            if ($location) {
                $locationParse = new IpLocationParse($location);
                return $locationParse->getLocationConcision();
            } else {
                return __('Unknown');
            }
        } else {
            return __('Reserved Address');
        }
    }
}