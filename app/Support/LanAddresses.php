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
     * Network adapters that phones can't reach the computer through: the
     * computer's own switches for virtual machines (Hyper-V and WSL, Docker,
     * VirtualBox, VMware), VPN tunnels and loopbacks. Windows names them in
     * the description, Linux and macOS in the interface name. Not the
     * network card of a computer that is itself a virtual machine, such as
     * "Microsoft Hyper-V Network Adapter": that one reaches the network.
     */
    private const VIRTUAL = '/virtual (ethernet|adapter|port|miniport)|host-only|loopback|tunnel|tap-windows|wintun|wireguard|tailscale|zerotier|npcap|vpn|^(lo|docker|br-|veth|virbr|vboxnet|vmnet|tun|tap|utun|wg|zt)/i';

    /**
     * This computer's private IPv4 addresses, such as 192.168.1.23.
     *
     * @return list<string>
     */
    public function ipv4(): array
    {
        $addresses = self::fromInterfaces(@net_get_interfaces() ?: []);

        if ($addresses === []) {
            $addresses = array_values(array_filter(@gethostbynamel((string) gethostname()) ?: [], self::isPrivateIpv4(...)));
        }

        return $addresses;
    }

    /**
     * The private IPv4 addresses of the adapters that are up and not virtual,
     * as net_get_interfaces() lists them. 192.168.x comes first (what home and
     * shop routers hand out), then 10.x, then 172.16–31.x.
     *
     * @param  array<array-key, mixed>  $interfaces
     * @return list<string>
     */
    public static function fromInterfaces(array $interfaces): array
    {
        $addresses = [];

        foreach ($interfaces as $name => $interface) {
            if (! is_array($interface) || ($interface['up'] ?? true) === false) {
                continue;
            }

            $description = is_string($interface['description'] ?? null) ? $interface['description'] : '';

            if (preg_match(self::VIRTUAL, (string) $name) === 1 || preg_match(self::VIRTUAL, $description) === 1) {
                continue;
            }

            foreach (is_array($interface['unicast'] ?? null) ? $interface['unicast'] : [] as $unicast) {
                $address = is_array($unicast) ? ($unicast['address'] ?? null) : null;

                if (is_string($address) && self::isPrivateIpv4($address)) {
                    $addresses[] = $address;
                }
            }
        }

        $rank = fn (string $address): int => str_starts_with($address, '192.168.') ? 0 : (str_starts_with($address, '10.') ? 1 : 2);
        $addresses = array_values(array_unique($addresses));
        // Within a range in number order (192.168.0.9 before 192.168.0.10).
        usort($addresses, fn (string $a, string $b): int => ($rank($a) <=> $rank($b)) ?: strcmp((string) inet_pton($a), (string) inet_pton($b)));

        return $addresses;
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
