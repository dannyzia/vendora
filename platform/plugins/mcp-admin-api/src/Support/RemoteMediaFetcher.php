<?php

namespace Botble\McpAdminApi\Support;

use Botble\McpAdminApi\Exceptions\ApiRuleViolationException;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Downloads a remote image/document for `POST /media/upload` behind UrlGuard.
 *
 * Redirects are not followed, the connection is pinned to the address the guard
 * validated (so a DNS answer cannot change between check and fetch), and the
 * body, type and size are capped before anything reaches RvMedia.
 */
final class RemoteMediaFetcher
{
    /**
     * @param  string[]  $allowedMimeTypes
     */
    public static function download(string $url, array $allowedMimeTypes, int $maxBytes): UploadedFile
    {
        $safe = UrlGuard::assertSafe($url);

        $body = self::fetch($safe, $maxBytes);

        if ($body === '') {
            throw new ApiRuleViolationException('remote_file_empty', 'The remote file is empty.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'mcp-media-');

        if ($tmp === false) {
            throw new ApiRuleViolationException('remote_file_failed', 'A temporary file could not be created.');
        }

        file_put_contents($tmp, $body);

        $mime = null;

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo !== false) {
                $mime = finfo_file($finfo, $tmp) ?: null;
                finfo_close($finfo);
            }
        }

        if ($mime !== null && $allowedMimeTypes !== [] && ! in_array($mime, $allowedMimeTypes, true)) {
            @unlink($tmp);

            throw new ApiRuleViolationException(
                'remote_file_type_rejected',
                sprintf('The remote file type [%s] is not allowed.', $mime),
                422,
                ['allowed_mime_types' => $allowedMimeTypes]
            );
        }

        $name = basename((string) parse_url($safe['url'], PHP_URL_PATH)) ?: 'remote-file';
        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', $name) ?: 'remote-file';

        return new UploadedFile($tmp, $name, $mime ?? 'application/octet-stream', null, true);
    }

    /**
     * @param  array{url: string, host: string, port: int, ip: string, scheme: string}  $safe
     */
    protected static function fetch(array $safe, int $maxBytes): string
    {
        if (function_exists('curl_init')) {
            return self::fetchWithCurl($safe, $maxBytes);
        }

        return self::fetchWithStream($safe, $maxBytes);
    }

    /**
     * @param  array{url: string, host: string, port: int, ip: string, scheme: string}  $safe
     */
    protected static function fetchWithCurl(array $safe, int $maxBytes): string
    {
        $pinnedIp = str_contains($safe['ip'], ':') ? '['.$safe['ip'].']' : $safe['ip'];

        $handle = curl_init();

        curl_setopt_array($handle, [
            CURLOPT_URL => $safe['url'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $safe['host'], $safe['port'], $pinnedIp)],
            CURLOPT_USERAGENT => 'VendoraAdminMCP/1.0',
        ]);

        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);

        curl_close($handle);

        if ($body === false) {
            throw new ApiRuleViolationException('remote_file_failed', 'The remote file could not be downloaded: '.$error);
        }

        if ($status >= 300 && $status < 400) {
            throw new ApiRuleViolationException('remote_redirect_not_allowed', 'The remote url redirects; redirects are not followed.');
        }

        if ($status >= 400 || $status === 0) {
            throw new ApiRuleViolationException(
                'remote_file_failed',
                sprintf('The remote server answered with HTTP %d.', $status)
            );
        }

        if (strlen($body) > $maxBytes) {
            throw new ApiRuleViolationException('remote_file_too_large', 'The remote file is larger than the allowed limit.');
        }

        return (string) $body;
    }

    /**
     * @param  array{url: string, host: string, port: int, ip: string, scheme: string}  $safe
     */
    protected static function fetchWithStream(array $safe, int $maxBytes): string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'follow_location' => 0,
                'max_redirects' => 1,
                'timeout' => 30,
                'user_agent' => 'VendoraAdminMCP/1.0',
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        try {
            $body = @file_get_contents($safe['url'], false, $context, 0, $maxBytes + 1);
        } catch (Throwable $exception) {
            throw new ApiRuleViolationException('remote_file_failed', 'The remote file could not be downloaded: '.$exception->getMessage());
        }

        if ($body === false) {
            throw new ApiRuleViolationException('remote_file_failed', 'The remote file could not be downloaded.');
        }

        if (strlen($body) > $maxBytes) {
            throw new ApiRuleViolationException('remote_file_too_large', 'The remote file is larger than the allowed limit.');
        }

        return $body;
    }
}
