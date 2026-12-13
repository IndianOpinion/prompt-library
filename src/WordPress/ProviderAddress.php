<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\WordPress;

/**
 * The address check for the generic provider's base URL.
 *
 * The provider key is sent to that URL, from the server. A base URL whose
 * host is, or resolves to, a loopback, private, link-local (cloud metadata
 * lives there), carrier-grade NAT, unique-local or other reserved address is
 * refused, at save and again before each call, unless the site opts in with
 * the filter promptlib_allow_local_provider (for a self-hosted model server
 * on the same machine or network). That includes localhost: on a network, a
 * site administrator must not be able to point the server at its own
 * internal services.
 */
final class ProviderAddress
{
    /**
     * Ranges that are never a public provider: [network, prefix length].
     *
     * @var list<array{0: string, 1: int}>
     */
    private const DENIED = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.88.99.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
        ['::', 128],
        ['::1', 128],
        ['::', 96],
        ['64:ff9b::', 96],
        ['64:ff9b:1::', 48],
        ['100::', 64],
        ['2001::', 23],
        ['2001:db8::', 32],
        ['2002::', 16],
        ['fc00::', 7],
        ['fe80::', 10],
        ['fec0::', 10],
        ['ff00::', 8],
    ];

    /** @var (callable(string): list<string>)|null */
    private static $resolver = null;

    /**
     * Replace DNS resolution (tests only; no lookup is made then).
     *
     * @internal
     * @param (callable(string): list<string>)|null $resolver
     */
    public static function useResolver(?callable $resolver): void
    {
        self::$resolver = $resolver;
    }

    /** Whether the site allows a non-public provider address for this URL. */
    public static function localAllowed(string $url): bool
    {
        return apply_filters('promptlib_allow_local_provider', false, $url) === true;
    }

    /**
     * Why the URL may not be used, or null when it may.
     *
     * @param bool $requireResolution true before a call: a host that does not
     *                                resolve is refused. At save it is allowed,
     *                                because DNS may be down for a moment.
     */
    public static function refusal(string $url, bool $requireResolution): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return 'The base URL has no host.';
        }
        if (self::localAllowed($url)) {
            return null;
        }
        $host = strtolower(trim($host, '[]'));
        $addresses = $host === 'localhost' ? ['127.0.0.1'] : self::resolve($host);
        if ($addresses === []) {
            return $requireResolution ? 'The base URL host does not resolve.' : null;
        }
        foreach ($addresses as $address) {
            if (!self::isPublic($address)) {
                return 'The base URL points at a loopback, private, link-local or reserved address. A self-hosted provider needs the promptlib_allow_local_provider filter.';
            }
        }

        return null;
    }

    /** Whether an address is a public unicast address. */
    public static function isPublic(string $address): bool
    {
        $packed = inet_pton($address);
        if ($packed === false) {
            return false;
        }
        // IPv4 mapped into IPv6 (::ffff:a.b.c.d): judge the IPv4 address.
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
            $v4 = inet_ntop(substr($packed, 12));

            return $v4 !== false && self::isPublic($v4);
        }
        foreach (self::DENIED as [$network, $bits]) {
            $net = inet_pton($network);
            if ($net !== false && strlen($net) === strlen($packed) && self::inPrefix($packed, $net, $bits)) {
                return false;
            }
        }

        return true;
    }

    private static function inPrefix(string $address, string $network, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        if (substr($address, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }

    /**
     * Every A and AAAA address of a host (an IP literal resolves to itself).
     *
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        if (self::$resolver !== null) {
            return array_values(array_map('strval', (self::$resolver)($host)));
        }
        $out = [];
        // DNS lookups warn on failure; collect nothing instead of printing.
        set_error_handler(static fn (): bool => true);
        try {
            $v4 = gethostbynamel($host);
            if (is_array($v4)) {
                $out = $v4;
            }
            if (function_exists('dns_get_record')) {
                $records = dns_get_record($host, DNS_AAAA);
                foreach (is_array($records) ? $records : [] as $record) {
                    if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                        $out[] = $record['ipv6'];
                    }
                }
            }
        } finally {
            restore_error_handler();
        }

        return array_values(array_unique($out));
    }
}
