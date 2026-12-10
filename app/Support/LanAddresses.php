<?php

namespace App\Support;

use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Where phones on the shop Wi-Fi find Shop Ledger on the shop computer: its
 * private network addresses (the ones a home or shop router hands out) with
 * the port the start script serves on. Not final, so tests can swap in fixed
 * addresses.
 */
class LanAddresses
{
    /**
     * This computer's private IPv4 addresses, such as 192.168.1.23.
     *
     * @return list<string>
     */
    public function ipv4(): array
    {
        $addresses = [];

        foreach (@net_get_interfaces() ?: [] as $interface) {
            if (($interface['up'] ?? true) === false) {
                continue;
            }

            foreach ($interface['unicast'] ?? [] as $unicast) {
                if (isset($unicast['address']) && is_string($unicast['address'])) {
                    $addresses[] = $unicast['address'];
                }
            }
        }

        if ($addresses === []) {
            $addresses = @gethostbynamel((string) gethostname()) ?: [];
        }

        return array_values(array_unique(array_filter($addresses, self::isPrivateIpv4(...))));
    }

    /** 10.x, 172.16–31.x and 192.168.x; not loopback (127.x) or "no network" (169.254.x). */
    public static function isPrivateIpv4(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE) === false;
    }

    /**
     * The addresses to type into a phone's browser.
     *
     * @return list<string>
     */
    public function urls(int $port): array
    {
        return array_map(fn (string $ip): string => 'http://'.$ip.($port === 80 ? '' : ':'.$port), $this->ipv4());
    }

    /** A QR code a phone camera opens, as inline SVG: dark on white, so it scans in the dark theme too. */
    public static function qrSvg(string $url, int $size = 168): string
    {
        $svg = (new Writer(new ImageRenderer(
            new RendererStyle($size, 1, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(17, 24, 39))),
            new SvgImageBackEnd,
        )))->writeString($url);

        // Without the XML declaration, so it can sit inside the page.
        return trim(substr($svg, (int) strpos($svg, "\n") + 1));
    }
}
