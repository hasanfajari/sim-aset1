<?php
declare(strict_types=1);

function ghReadEnv(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false && trim((string) $val) !== '') {
        return trim((string) $val);
    }

    static $dotEnv = null;
    if ($dotEnv === null) {
        $dotEnv  = [];
        $envFile = __DIR__ . '/../../.env';
        if (is_file($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $dotEnv[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }

    return $dotEnv[$key] ?? $default;
}

function ghGetLocalGitInfo(string $rootDir): array
{
    $gitDir   = rtrim($rootDir, '/') . '/.git';
    $headFile = $gitDir . '/HEAD';

    if (!is_file($headFile)) {
        return ['sha' => null, 'branch' => null, 'error' => 'Folder .git tidak ditemukan di root proyek server.'];
    }

    $head = trim((string) file_get_contents($headFile));
    if (!str_starts_with($head, 'ref:')) {
        return ['sha' => $head, 'branch' => 'detached', 'error' => null];
    }

    $ref    = trim(substr($head, 4));
    $branch = basename($ref);
    $refAbs = $gitDir . '/' . $ref;

    if (is_file($refAbs)) {
        return ['sha' => trim((string) file_get_contents($refAbs)), 'branch' => $branch, 'error' => null];
    }

    $packedFile = $gitDir . '/packed-refs';
    if (is_file($packedFile)) {
        foreach (file($packedFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if ($line[0] === '#' || $line[0] === '^') {
                continue;
            }
            $parts = preg_split('/\s+/', trim($line));
            if (count($parts) >= 2 && $parts[1] === $ref) {
                return ['sha' => $parts[0], 'branch' => $branch, 'error' => null];
            }
        }
    }

    return ['sha' => null, 'branch' => $branch, 'error' => 'Commit lokal pada branch ' . $branch . ' tidak terbaca.'];
}

function ghApiGet(string $url, string $token): array
{
    $headers = [
        'User-Agent: SIM-INDUK-UpdateChecker',
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
    ];
    if ($token !== '') {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    $raw  = false;
    $code = 0;
    $err  = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) {
            $err = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'header'        => implode("\r\n", $headers) . "\r\n",
                'timeout'       => 8,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
    }

    if ($raw === false) {
        return ['ok' => false, 'code' => 0, 'data' => null, 'error' => 'Gagal terhubung ke GitHub: ' . ($err ?: 'periksa koneksi internet server.')];
    }

    $decoded = json_decode((string) $raw, true);

    if ($code === 401) {
        return ['ok' => false, 'code' => 401, 'data' => null, 'error' => 'Token GitHub tidak valid atau sudah kedaluwarsa (HTTP 401).'];
    }
    if ($code === 403) {
        return ['ok' => false, 'code' => 403, 'data' => null, 'error' => 'Akses ditolak / izin Contents belum Read-only atau rate limit tercapai (HTTP 403).'];
    }
    if ($code === 404) {
        return ['ok' => false, 'code' => 404, 'data' => null, 'error' => 'Repo/branch tidak ditemukan atau token belum diberi akses ke repo private ini (HTTP 404).'];
    }
    if ($code !== 200 || !is_array($decoded)) {
        return ['ok' => false, 'code' => $code, 'data' => null, 'error' => 'Respons GitHub tidak valid (HTTP ' . $code . ').'];
    }

    return ['ok' => true, 'code' => 200, 'data' => $decoded, 'error' => null];
}

function ghCheckUpdateStatus(bool $force = false): array
{
    $owner  = ghReadEnv('GITHUB_USER');
    $repo   = ghReadEnv('GITHUB_REPO');
    $branch = ghReadEnv('GITHUB_BRANCH', 'main');
    $token  = ghReadEnv('GITHUB_TOKEN');

    $local = ghGetLocalGitInfo(__DIR__ . '/../../');
    if (!empty($local['branch']) && $local['branch'] !== 'detached') {
        $branch = $local['branch'];
    }

    if ($owner === '' || $repo === '') {
        return [
            'ok'         => false,
            'has_update' => false,
            'branch'     => $branch,
            'local_sha'  => $local['sha'],
            'error'      => 'GITHUB_USER dan GITHUB_REPO belum diisi di file .env server.',
            'commits'    => [],
        ];
    }

    $cacheFile = sys_get_temp_dir() . '/siminduk_gh_update_' . md5($owner . '/' . $repo . '/' . $branch) . '.json';
    $cacheTtl  = 900; // 15 menit
    $remote    = null;

    if (!$force && is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < $cacheTtl) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['latest_sha'])) {
            $remote = $cached;
        }
    }

    if ($remote === null) {
        $url = "https://api.github.com/repos/{$owner}/{$repo}/commits?sha=" . rawurlencode($branch) . '&per_page=5';
        $res = ghApiGet($url, $token);

        if (!$res['ok'] || empty($res['data'][0]['sha'])) {
            return [
                'ok'         => false,
                'has_update' => false,
                'owner'      => $owner,
                'repo'       => $repo,
                'branch'     => $branch,
                'has_token'  => ($token !== ''),
                'local_sha'  => $local['sha'],
                'error'      => $res['error'] ?: 'Daftar commit GitHub kosong.',
                'commits'    => [],
            ];
        }

        $commits = [];
        foreach ($res['data'] as $c) {
            $commits[] = [
                'sha'     => (string) ($c['sha'] ?? ''),
                'short'   => substr((string) ($c['sha'] ?? ''), 0, 7),
                'message' => strtok((string) ($c['commit']['message'] ?? '-'), "\n"),
                'author'  => (string) ($c['commit']['author']['name'] ?? '-'),
                'date'    => !empty($c['commit']['committer']['date'])
                    ? date('d/m/Y H:i', strtotime((string) $c['commit']['committer']['date']))
                    : '-',
                'url'     => (string) ($c['html_url'] ?? ''),
            ];
        }

        $remote = [
            'latest_sha' => $commits[0]['sha'],
            'checked_at' => date('d/m/Y H:i:s'),
            'commits'    => $commits,
        ];
        @file_put_contents($cacheFile, json_encode($remote));
    }

    $localSha   = $local['sha'];
    $latestSha  = $remote['latest_sha'];
    $latestItem = $remote['commits'][0] ?? [];
    $hasUpdate  = ($localSha !== null && $localSha !== $latestSha);

    return [
        'ok'             => ($localSha !== null),
        'has_update'     => $hasUpdate,
        'owner'          => $owner,
        'repo'           => $repo,
        'branch'         => $branch,
        'has_token'      => ($token !== ''),
        'local_sha'      => $localSha,
        'local_short'    => $localSha ? substr($localSha, 0, 7) : '-',
        'remote_sha'     => $latestSha,
        'remote_short'   => substr($latestSha, 0, 7),
        'commit_message' => $latestItem['message'] ?? '-',
        'commit_date'    => $latestItem['date'] ?? '-',
        'commit_url'     => $latestItem['url'] ?? '',
        'checked_at'     => $remote['checked_at'] ?? '-',
        'commits'        => $remote['commits'] ?? [],
        'error'          => $local['error'],
    ];
}