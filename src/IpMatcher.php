<?php

declare(strict_types=1);

namespace BipSimple;

final class IpMatcher
{
    public static function clientIp(Request $request, bool $trustProxy): string
    {
        if ($trustProxy) {
            $xff = trim($request->header('x-forwarded-for') ?? '');
            if ($xff !== '') {
                $commaPos = strpos($xff, ',');
                if ($commaPos !== false) {
                    return trim(substr($xff, 0, $commaPos));
                }
                return $xff;
            }

            $xri = trim($request->header('x-real-ip') ?? '');
            if ($xri !== '') {
                return $xri;
            }
        }

        return self::stripPort($request->remoteAddr);
    }

    public static function isAllowed(string $clientIp, string $allowedIp): bool
    {
        $allowed = trim($allowedIp);
        if ($allowed === '*') {
            return true;
        }

        $clientPacked = self::parseCanonicalIp($clientIp);
        $allowedPacked = self::parseCanonicalIp($allowed);
        if ($clientPacked === null || $allowedPacked === null) {
            return false;
        }

        if ($clientPacked === $allowedPacked) {
            return true;
        }

        if (self::isLoopback($allowedPacked) && self::isLoopback($clientPacked)) {
            return true;
        }

        return false;
    }

    private static function parseCanonicalIp(string $raw): ?string
    {
        $ip = self::stripPort($raw);
        if ($ip === '') {
            return null;
        }

        // Remove IPv6 zone identifier if present (e.g. fe80::1%eth0)
        $zonePos = strpos($ip, '%');
        if ($zonePos !== false) {
            $ip = substr($ip, 0, $zonePos);
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return null;
        }

        // Unmap IPv4-mapped IPv6 addresses (::ffff:a.b.c.d -> a.b.c.d)
        if (strlen($packed) === 16 && substr($packed, 0, 12) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff") {
            return substr($packed, 12, 4);
        }

        return $packed;
    }

    private static function isLoopback(string $packed): bool
    {
        if (strlen($packed) === 4) {
            return ord($packed[0]) === 127;
        }
        if (strlen($packed) === 16) {
            return $packed === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x01";
        }
        return false;
    }

    private static function stripPort(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        // Bracketed IPv6: [::1]:5555 or [::1]
        if ($raw[0] === '[') {
            $closePos = strpos($raw, ']');
            if ($closePos !== false) {
                return substr($raw, 1, $closePos - 1);
            }
            return trim($raw, '[]');
        }

        // IPv4 with port: 127.0.0.1:4321 (exactly one colon)
        if (substr_count($raw, ':') === 1) {
            [$host] = explode(':', $raw, 2);
            return trim($host);
        }

        return $raw;
    }
}
