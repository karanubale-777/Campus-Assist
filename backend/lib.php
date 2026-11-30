<?php
require_once __DIR__ . '/config.php';

function http_json(string $url, array $headers, array $payload, int $timeout): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    $cainfo = (string)cfg('CURL_CAINFO', '');
    if ($cainfo !== '' && is_file($cainfo)) $opts[CURLOPT_CAINFO] = $cainfo;
    if (filter_var(cfg('ALLOW_INSECURE_SSL', false), FILTER_VALIDATE_BOOLEAN)) {
        $opts[CURLOPT_SSL_VERIFYPEER] = false;
        $opts[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $out = ['http' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), 'errno' => curl_errno($ch), 'error' => curl_error($ch), 'body' => $resp];
    curl_close($ch);
    return $out;
}

function nvidia_request(array $messages, array $o = []): array {
    $apiKey = (string)cfg('NVIDIA_API_KEY', '');
    $base   = rtrim((string)cfg('NVIDIA_BASE_URL', 'https://integrate.api.nvidia.com/v1'), '/');
    $models = array_values(array_unique(array_filter(array_merge(
        [(string)cfg('NVIDIA_MODEL', 'meta/llama-3.3-70b-instruct')],
        array_map('trim', explode(',', (string)cfg('NVIDIA_FALLBACKS', '')))
    ))));
    $delays  = $o['retry_delays'] ?? [2, 5];
    $timeout = $o['timeout'] ?? 90;

    $first = null; $res = null;
    foreach ($models as $model) {
        $payload = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => $o['temperature'] ?? 0.3,
            'top_p'       => 0.9,
            'max_tokens'  => $o['max_tokens'] ?? 2048,
            'stream'      => false,
        ];
        $attempt = 0;
        while (true) {
            $res = http_json($base . '/chat/completions', ['Authorization: Bearer ' . $apiKey], $payload, $timeout);
            if ($res['errno'] === 0 && $res['http'] === 429 && $attempt < count($delays)) {
                sleep((int)$delays[$attempt]);
                $attempt++;
                continue;
            }
            break;
        }
        if ($first === null) $first = $res;
        if ($res['errno'] === 0 && in_array($res['http'], [404, 429, 503], true)) continue;
        break;
    }
    if ($res !== null && $res['http'] !== 200 && $first !== null) $res = $first;
    return $res;
}

function nvidia_text(array $res): string {
    $data = json_decode((string)$res['body'], true);
    $text = (string)($data['choices'][0]['message']['content'] ?? '');
    return trim((string)preg_replace('#<think>.*?</think>#s', '', $text));
}

function api_error_message(array $res): string {
    $data = json_decode((string)$res['body'], true);
    $msg = '';
    if (is_array($data)) {
        $msg = is_string($data['detail'] ?? null) ? $data['detail']
             : ($data['error']['message'] ?? ($data['message'] ?? ($data['title'] ?? '')));
    }
    return $msg !== '' ? (string)$msg : 'No details returned.';
}

function tavily_enabled(): bool {
    $k = (string)cfg('TAVILY_API_KEY', '');
    return $k !== '' && strpos($k, 'PASTE_') !== 0;
}

function tavily_search(string $query, int $max = 5): array {
    if (!tavily_enabled()) return [];
    $r = http_json('https://api.tavily.com/search', ['Authorization: Bearer ' . cfg('TAVILY_API_KEY')], [
        'query' => mb_substr($query, 0, 390), 'search_depth' => 'basic', 'max_results' => $max, 'include_answer' => false,
    ], 25);
    if ($r['errno'] !== 0 || $r['http'] !== 200) return [];
    $out = [];
    foreach ((json_decode((string)$r['body'], true)['results'] ?? []) as $it) {
        $url = (string)($it['url'] ?? '');
        if ($url === '') continue;
        $out[] = ['title' => (string)($it['title'] ?? $url), 'url' => $url, 'content' => trim((string)($it['content'] ?? ''))];
    }
    return $out;
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function kb_find(PDO $pdo, string $query): array {
    $q = mb_strtolower($query);

    if (preg_match('/lat(?:itude)?\s*:?\s*(-?\d+(?:\.\d+)?)\s*,?\s*(?:lng|lon|longitude)\s*:?\s*(-?\d+(?:\.\d+)?)/i', $query, $m)) {
        $lat = (float)$m[1]; $lng = (float)$m[2];
        $rows = $pdo->query("SELECT * FROM colleges WHERE lat IS NOT NULL AND lng IS NOT NULL")->fetchAll();
        foreach ($rows as &$r) $r['distance_km'] = round(haversine_km($lat, $lng, (float)$r['lat'], (float)$r['lng']), 1);
        unset($r);
        usort($rows, fn($a, $b) => $a['distance_km'] <=> $b['distance_km']);
        $rows = array_slice($rows, 0, 8);
        if ($rows && $rows[0]['distance_km'] <= 150) return ['mode' => 'nearby', 'rows' => $rows];
        return ['mode' => 'none', 'rows' => []];
    }

    $stop = ['college','of','engineering','institute','technology','university','the','and','for','in','at','pune','mumbai',
             'navi','thane','school','science','sciences','arts','commerce','women','management','medical','society','dr','shri'];
    $all = $pdo->query("SELECT * FROM colleges")->fetchAll();
    $scored = [];
    foreach ($all as $c) {
        $score = 0;
        foreach (array_filter(array_map('trim', explode(',', mb_strtolower((string)$c['aliases'])))) as $alias) {
            if (mb_strlen($alias) >= 3 && preg_match('/(?<![a-z0-9])' . preg_quote($alias, '/') . '(?![a-z0-9])/u', $q)) { $score = max($score, 10); }
        }
        if ($score < 10) {
            $words = array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower((string)$c['name'])), fn($w) => strlen($w) >= 3 && !in_array($w, $stop, true));
            $hit = 0;
            foreach ($words as $w) if (preg_match('/(?<![a-z0-9])' . preg_quote($w, '/') . '(?![a-z0-9])/', $q)) $hit++;
            if ($hit >= 2 || ($hit === 1 && count($words) === 1)) $score = $hit * 3;
        }
        if ($score >= 3) { $c['_score'] = $score; $scored[] = $c; }
    }
    if ($scored) {
        usort($scored, fn($a, $b) => $b['_score'] <=> $a['_score']);
        return ['mode' => 'named', 'rows' => array_slice($scored, 0, 4)];
    }

    $cities = [];
    if (preg_match('/\bpune\b|\bpimpri\b|\bchinchwad\b/', $q)) $cities = ['Pune'];
    elseif (preg_match('/\bmumbai\b|\bpowai\b|\bandheri\b|\bbandra\b|\bthane\b|\bnavi mumbai\b|\bnerul\b/', $q)) $cities = ['Mumbai', 'Navi Mumbai', 'Thane'];
    if ($cities) {
        $type = null;
        if (preg_match('/engineer|b\.?tech|\bcet\b|\bjee\b|\bcap\b/', $q)) $type = 'Engineering';
        elseif (preg_match('/medical|mbbs|\bneet\b/', $q)) $type = 'Medical';
        elseif (preg_match('/\barts\b|commerce|\bbcom\b|\bbsc\b|\bba\b|science college/', $q)) $type = 'Arts%';
        $in = implode(',', array_fill(0, count($cities), '?'));
        $sql = "SELECT * FROM colleges WHERE city IN ($in)" . ($type ? " AND type LIKE ?" : "") . " ORDER BY (trained_at IS NULL), name LIMIT 8";
        $st = $pdo->prepare($sql);
        $st->execute($type ? array_merge($cities, [$type]) : $cities);
        $rows = $st->fetchAll();
        if ($rows) return ['mode' => 'city', 'rows' => $rows];
    }
    return ['mode' => 'none', 'rows' => []];
}

function kb_has_data(array $rows): bool {
    foreach ($rows as $r) if (!empty($r['trained_at'])) return true;
    return false;
}

function kb_context(array $found): string {
    $out = '';
    foreach ($found['rows'] as $i => $c) {
        $t = fn($v) => ($v === null || $v === '') ? 'Not found' : mb_substr((string)$v, 0, 700);
        $out .= '[' . ($i + 1) . '] ' . $c['name'] . ' — ' . $c['area'] . ', ' . $c['city'] . ' (' . $c['type'] . ")\n";
        if (isset($c['distance_km'])) $out .= 'Distance from student: ~' . $c['distance_km'] . " km (straight line)\n";
        if (empty($c['trained_at'])) { $out .= "No stored detail for this college yet.\n\n"; continue; }
        $out .= 'Data collected: ' . substr((string)$c['trained_at'], 0, 10) . ' (data year: ' . ($c['data_year'] ?: 'unknown') . ")\n";
        $out .= 'Summary: ' . $t($c['summary']) . "\nCourses: " . $t($c['courses']) . "\nAccreditation: " . $t($c['accreditation']) .
                "\nFees: " . $t($c['fees']) . "\nHostel: " . $t($c['hostel']) . "\nCutoffs: " . $t($c['cutoffs']) .
                "\nPlacements: " . $t($c['placements']) . "\nAmenities: " . $t($c['amenities']) .
                "\nAdmission: " . $t($c['admission_process']) . "\nWebsite: " . $t($c['website']) . "\n\n";
    }
    return $out;
}

function kb_source_urls(array $rows, int $max = 4): array {
    $urls = [];
    foreach ($rows as $c) {
        foreach ((json_decode((string)($c['sources_json'] ?? '[]'), true) ?: []) as $u) {
            if (is_string($u) && $u !== '' && !in_array($u, $urls, true)) $urls[] = $u;
            if (count($urls) >= $max) return $urls;
        }
    }
    return $urls;
}
