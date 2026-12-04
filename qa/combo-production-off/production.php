<?php
declare(strict_types=1);
namespace SangIT\Combo\Production;

/** P3A release-locked library. Explicitly unwired; no activation path in this revision. */
if (defined('ABSPATH')) {
final class Release
{
    public static function policy(): array
    {
        return [
            'enabled' => false,
            'price_authority_confirmed' => true,
            'units_confirmed' => true,
            'model_profile_verified' => true,
            'service_area_confirmed' => false,
            'units' => [16=>'m',18=>'bộ',20=>'máy',99=>'bộ',103=>'m',104=>'m'],
            'profiles' => [
                70538 => ['sku'=>'QC-12IU36A','install_allowed'=>true,'pipe_ids'=>[103]],
                70540 => ['sku'=>'GC-18IS33','install_allowed'=>true,'pipe_ids'=>[104]],
            ],
        ];
    }

    public static function available(): bool
    {
        $policy = self::policy();
        foreach (['enabled','price_authority_confirmed','units_confirmed','model_profile_verified','service_area_confirmed'] as $key) {
            if (($policy[$key] ?? null) !== true) return false;
        }
        return true;
    }

    public static function renderHost(): string
    {
        if (!self::available()) return '';
        require_once __DIR__.'/quick-order-preview.php';
        return \SangIT\Combo\QuickOrder\render_host(self::policy());
    }

    public static function quote(array $selection): array
    {
        if (!self::available()) throw new \RuntimeException('preview_unavailable');
        require_once __DIR__.'/wp-preview.php';
        return \SangIT\Combo\WpPreview\Provider::run($selection,self::policy());
    }
}
}
