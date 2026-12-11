<?php
/**
 * Backend External Job API Service (Server-side fetch + file caching)
 * Supports Adzuna Jobs API (with API keys) and Remotive Public Jobs API (no key required).
 */

require_once __DIR__ . '/config.php';

if (!function_exists('sanitizeExternalJobUrl')) {
    function sanitizeExternalJobUrl(?string $url): string {
        $url = trim((string)$url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }
        return $url;
    }
}

if (!function_exists('performHttpGetJson')) {
    /**
     * Perform a server-side HTTP GET request and decode JSON safely.
     */
    function performHttpGetJson(string $url, int $timeoutSeconds = 8): array {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'PHP cURL extension is not enabled on this server.', 'data' => []];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'User-Agent: StudentJobPortal/1.0'
            ],
        ]);

        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
            return [
                'ok'    => false,
                'error' => $curlErr !== '' ? "API request failed: {$curlErr}" : "API returned HTTP {$httpCode}.",
                'data'  => []
            ];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Invalid JSON response from external job provider.', 'data' => []];
        }

        return ['ok' => true, 'error' => '', 'data' => $decoded];
    }
}

if (!function_exists('fetchFromRemotiveApi')) {
    /**
     * Fetch legitimate remote tech & business openings from Remotive Public API.
     */
    function fetchFromRemotiveApi(string $keyword = '', int $limit = 12): array {
        $endpoint = 'https://remotive.com/api/remote-jobs?limit=' . max(1, min(30, $limit));
        if ($keyword !== '') {
            $endpoint .= '&search=' . rawurlencode($keyword);
        }

        $res = performHttpGetJson($endpoint);
        if (!$res['ok']) {
            return ['ok' => false, 'source' => 'Remotive API', 'error' => $res['error'], 'jobs' => []];
        }

        $items = $res['data']['jobs'] ?? [];
        $normalized = [];

        foreach ($items as $item) {
            $applyUrl = sanitizeExternalJobUrl($item['url'] ?? '');
            if ($applyUrl === '') {
                continue;
            }

            $rawDesc = strip_tags((string)($item['description'] ?? ''));
            $shortDesc = mb_substr(preg_replace('/\s+/', ' ', trim($rawDesc)), 0, 220);

            $tags = [];
            if (!empty($item['tags']) && is_array($item['tags'])) {
                $tags = array_slice(array_filter(array_map('trim', $item['tags'])), 0, 4);
            }

            $normalized[] = [
                'external_id'  => 'remotive_' . ($item['id'] ?? uniqid()),
                'title'        => trim((string)($item['title'] ?? 'Untitled Role')),
                'company_name' => trim((string)($item['company_name'] ?? 'Verified Employer')),
                'city'         => trim((string)($item['candidate_required_location'] ?? 'Remote')),
                'job_type'     => ucwords(str_replace('_', '-', (string)($item['job_type'] ?? 'Full-Time'))),
                'work_mode'    => 'Remote',
                'salary_range' => trim((string)($item['salary'] ?? '')),
                'description'  => $shortDesc !== '' ? $shortDesc . '...' : 'View full role specifications on the official company job page.',
                'skills'       => $tags,
                'posted_at'    => !empty($item['publication_date']) ? date('M d, Y', strtotime($item['publication_date'])) : 'Recent',
                'apply_url'    => $applyUrl,
                'source_label' => 'Remotive Verified Feed',
            ];
        }

        return ['ok' => true, 'source' => 'Remotive Public API', 'error' => '', 'jobs' => $normalized];
    }
}

if (!function_exists('fetchFromAdzunaApi')) {
    /**
     * Fetch legitimate regional company openings from Adzuna API (requires free APP_ID and APP_KEY).
     */
    function fetchFromAdzunaApi(string $keyword = '', string $city = '', int $limit = 12): array {
        $appId = defined('ADZUNA_APP_ID') ? trim((string)ADZUNA_APP_ID) : '';
        $appKey = defined('ADZUNA_APP_KEY') ? trim((string)ADZUNA_APP_KEY) : '';
        $country = defined('ADZUNA_COUNTRY') ? trim((string)ADZUNA_COUNTRY) : 'in';

        if ($appId === '' || $appKey === '') {
            return ['ok' => false, 'source' => 'Adzuna API', 'error' => 'Adzuna API keys are not configured.', 'jobs' => []];
        }

        $queryParams = [
            'app_id'           => $appId,
            'app_key'          => $appKey,
            'results_per_page' => max(1, min(30, $limit)),
            'content-type'     => 'application/json',
        ];
        if ($keyword !== '') {
            $queryParams['what'] = $keyword;
        }
        if ($city !== '') {
            $queryParams['where'] = $city;
        }

        $endpoint = "https://api.adzuna.com/v1/api/jobs/" . rawurlencode($country) . "/search/1?" . http_build_query($queryParams);
        $res = performHttpGetJson($endpoint);
        if (!$res['ok']) {
            return ['ok' => false, 'source' => 'Adzuna API', 'error' => $res['error'], 'jobs' => []];
        }

        $items = $res['data']['results'] ?? [];
        $normalized = [];

        foreach ($items as $item) {
            $applyUrl = sanitizeExternalJobUrl($item['redirect_url'] ?? '');
            if ($applyUrl === '') {
                continue;
            }

            $salaryStr = '';
            if (!empty($item['salary_min']) || !empty($item['salary_max'])) {
                $min = !empty($item['salary_min']) ? number_format((float)$item['salary_min']) : '';
                $max = !empty($item['salary_max']) ? number_format((float)$item['salary_max']) : '';
                $salaryStr = ($min && $max) ? "{$min} - {$max}" : ($min ?: $max);
            }

            $rawDesc = strip_tags((string)($item['description'] ?? ''));
            $shortDesc = mb_substr(preg_replace('/\s+/', ' ', trim($rawDesc)), 0, 220);

            $normalized[] = [
                'external_id'  => 'adzuna_' . ($item['id'] ?? uniqid()),
                'title'        => trim((string)($item['title'] ?? 'Untitled Role')),
                'company_name' => trim((string)($item['company']['display_name'] ?? 'Verified Company')),
                'city'         => trim((string)($item['location']['display_name'] ?? ($city !== '' ? $city : 'India'))),
                'job_type'     => ucwords(str_replace('_', ' ', (string)($item['contract_time'] ?? 'Full-Time'))),
                'work_mode'    => 'On-Site / Hybrid',
                'salary_range' => $salaryStr,
                'description'  => $shortDesc !== '' ? $shortDesc . '...' : 'View complete job requirements on the employer listing.',
                'skills'       => !empty($item['category']['label']) ? [$item['category']['label']] : [],
                'posted_at'    => !empty($item['created']) ? date('M d, Y', strtotime($item['created'])) : 'Recent',
                'apply_url'    => $applyUrl,
                'source_label' => 'Adzuna Verified Feed',
            ];
        }

        return ['ok' => true, 'source' => 'Adzuna API', 'error' => '', 'jobs' => $normalized];
    }
}

if (!function_exists('getExternalVerifiedJobs')) {
    /**
     * Fetch cached external jobs (30-minute TTL) to respect API rate limits and keep pages fast.
     */
    function getExternalVerifiedJobs(string $keyword = '', string $city = '', int $limit = 9): array {
        $provider = defined('EXTERNAL_JOBS_PROVIDER') ? strtolower(trim((string)EXTERNAL_JOBS_PROVIDER)) : 'auto';
        $hasAdzunaKeys = (defined('ADZUNA_APP_ID') && trim((string)ADZUNA_APP_ID) !== '')
                      && (defined('ADZUNA_APP_KEY') && trim((string)ADZUNA_APP_KEY) !== '');

        $useAdzuna = ($provider === 'adzuna') || ($provider === 'auto' && $hasAdzunaKeys);

        $cacheDir = __DIR__ . '/../cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $cacheKey = md5(($useAdzuna ? 'adzuna' : 'remotive') . '|' . strtolower($keyword) . '|' . strtolower($city) . '|' . $limit);
        $cacheFile = $cacheDir . '/ext_jobs_' . $cacheKey . '.json';
        $cacheTtlSeconds = 1800; // 30 minutes

        if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTtlSeconds) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['jobs'])) {
                $cached['from_cache'] = true;
                return $cached;
            }
        }

        $result = $useAdzuna
            ? fetchFromAdzunaApi($keyword, $city, $limit)
            : fetchFromRemotiveApi($keyword, $limit);

        // Fallback to Remotive if Adzuna failed and provider is 'auto'
        if (!$result['ok'] && $useAdzuna && $provider === 'auto') {
            $result = fetchFromRemotiveApi($keyword, $limit);
        }

        $result['from_cache'] = false;

        if ($result['ok'] && !empty($result['jobs'])) {
            @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE));
        }

        return $result;
    }
}