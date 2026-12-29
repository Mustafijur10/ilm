<?php

namespace App\Integrations\Video;

use Illuminate\Support\Facades\Http;

/** Recordings in S3-compatible storage. Links are signed here, so no storage library is needed. */
class VideoFiles
{
    public function isReady(): bool
    {
        return count(array_filter(array_intersect_key(config('services.recordings'), array_flip(['url', 'key', 'secret', 'bucket'])))) === 4;
    }

    /** A link that works for some hours, also when the browser asks for later parts of the video. */
    public function link(string $path, int $minutes = 240): string
    {
        return $this->sign('GET', $path, $minutes);
    }

    public function delete(string $path): void
    {
        Http::timeout(20)->delete($this->sign('DELETE', $path, 5))->throw();
    }

    /** AWS Signature Version 4, in the address. */
    private function sign(string $method, string $path, int $minutes): string
    {
        $store = config('services.recordings');
        $host = parse_url($store['url'], PHP_URL_HOST).(($port = parse_url($store['url'], PHP_URL_PORT)) ? ":{$port}" : '');
        $file = "/{$store['bucket']}/".implode('/', array_map(rawurlencode(...), explode('/', $path)));
        $time = now()->utc()->format('Ymd\THis\Z');
        $scope = substr($time, 0, 8)."/{$store['region']}/s3/aws4_request";
        $query = http_build_query([
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256', 'X-Amz-Credential' => "{$store['key']}/{$scope}", 'X-Amz-Date' => $time,
            'X-Amz-Expires' => $minutes * 60, 'X-Amz-SignedHeaders' => 'host',
        ], '', '&', PHP_QUERY_RFC3986);
        $request = implode("\n", [$method, $file, $query, "host:{$host}", '', 'host', 'UNSIGNED-PAYLOAD']);
        $key = array_reduce(
            [substr($time, 0, 8), $store['region'], 's3', 'aws4_request'],
            fn (string $key, string $part): string => hash_hmac('sha256', $part, $key, true),
            "AWS4{$store['secret']}",
        );
        $signature = hash_hmac('sha256', implode("\n", ['AWS4-HMAC-SHA256', $time, $scope, hash('sha256', $request)]), $key);

        return parse_url($store['url'], PHP_URL_SCHEME)."://{$host}{$file}?{$query}&X-Amz-Signature={$signature}";
    }
}
