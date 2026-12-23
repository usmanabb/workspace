<?php
declare(strict_types=1);

final class WorkspaceBranding
{
    public static function stylesheet(array $details): string
    {
        $primary = self::colour($details['brand_color'] ?? null, CompanyProfile::PRIMARY_COLOUR);
        $secondary = self::colour($details['secondary_brand_color'] ?? null, CompanyProfile::SECONDARY_COLOUR);
        $primaryText = self::foreground($primary);
        $secondaryText = self::foreground($secondary);
        return ':root{--dt-primary:' . $primary
            . ';--dt-primary-on:' . $primaryText
            . ';--dt-secondary:' . $secondary
            . ';--dt-secondary-on:' . $secondaryText
            . ';--dt-secondary-ink:' . self::darkInk($secondary)
            . ';--tblr-primary-rgb:' . implode(',', self::channels($primary))
            . '}';
    }

    private static function colour(mixed $value, string $fallback): string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD',$value) ? strtolower($value) : $fallback;
    }

    private static function channels(string $colour): array
    {
        return array_map('hexdec',str_split(substr($colour,1),2));
    }

    private static function luminance(string $colour): float
    {
        $linear = array_map(static function ($channel): float {
            $value = $channel / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($colour));
        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    private static function foreground(string $colour): string
    {
        return self::luminance($colour) > 0.179 ? '#000000' : '#ffffff';
    }

    private static function darkInk(string $colour): string
    {
        while (self::luminance($colour) > 0.135) {
            $colour = vsprintf('#%02x%02x%02x',array_map(static fn($channel)=>(int)($channel*0.90),self::channels($colour)));
        }
        return $colour;
    }
}
