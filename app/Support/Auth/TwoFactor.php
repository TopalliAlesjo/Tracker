<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

/**
 * Verifica in due passaggi con codici TOTP (RFC 6238: 6 cifre ogni 30 secondi,
 * compatibili con Google Authenticator, Microsoft Authenticator, 1Password…)
 * e codici di recupero monouso.
 */
final class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    private const DIGITS = 6;

    /** Passi di 30 secondi accettati prima e dopo (orologio del telefono non preciso). */
    private const WINDOW = 1;

    public static function generateSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $chunk): string => self::ALPHABET[(int) bindec(str_pad($chunk, 5, '0')) & 31], str_split($bits, 5)));
    }

    public static function code(string $secret, int $step): string
    {
        $key = self::decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function currentStep(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /**
     * Passo di tempo del codice se valido e non già usato (contro il riutilizzo), altrimenti null.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }
        $now = self::currentStep($time);
        for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
            if (($lastStep === null || $step > $lastStep) && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function recoveryCodes(): array
    {
        return array_map(fn (): string => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
    }

    public static function otpauthUri(User $user, string $secret): string
    {
        $issuer = (string) config('app.name');

        return 'otpauth://totp/'.rawurlencode($issuer.':'.$user->username).'?'.http_build_query([
            'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function qrSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }

    /** Ruoli per cui la verifica in due passaggi è obbligatoria (config/tracker/users.php). */
    public static function requiredFor(User $user): bool
    {
        return in_array($user->role, (array) config('tracker.users.two_factor_required_roles', []), true);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($secret, '='))) as $char) {
            $index = strpos(self::ALPHABET, $char);
            if ($index !== false) {
                $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
            }
        }

        return implode('', array_map(fn (string $byte): string => chr((int) bindec($byte) & 255), array_filter(str_split($bits, 8), fn (string $b): bool => strlen($b) === 8)));
    }
}
