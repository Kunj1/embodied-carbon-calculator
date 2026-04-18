<?php
declare(strict_types=1);

/**
 * Material database access layer (ICE v3.0).
 * Loads data/ice_database.json + data/material_categories.json once per request.
 */
class IceLookup
{
    private static ?array $materials = null;
    private static ?array $categories = null;
    private static ?array $codes = null;

    private static function load(): void
    {
        if (self::$materials !== null) return;
        $root = Paths::root();
        $ice = json_decode(file_get_contents($root . '/data/ice_database.json'), true);
        $cat = json_decode(file_get_contents($root . '/data/material_categories.json'), true);
        $cod = json_decode(file_get_contents($root . '/data/building_codes.json'), true);
        if (!$ice || !$cat || !$cod) {
            throw new RuntimeException('Failed to load material database JSONs.');
        }
        unset($ice['_meta']);
        self::$materials  = $ice;
        self::$categories = $cat;
        self::$codes      = $cod;
    }

    public static function meta(): array
    {
        self::load();
        return [
            'a1_share' => 0.40,
            'a2_share' => 0.05,
            'a3_share' => 0.55,
            'a4_kgCO2e_per_kg_km' => 0.00010,
            'a5_default_waste_pct' => 0.05,
        ];
    }

    public static function material(string $key): array
    {
        self::load();
        if (!isset(self::$materials[$key])) {
            throw new InvalidArgumentException("Unknown material key: $key");
        }
        return self::$materials[$key];
    }

    public static function allMaterials(): array
    {
        self::load();
        return self::$materials;
    }

    public static function categoriesFor(string $type): array
    {
        self::load();
        return self::$categories['categories'][$type] ?? self::$categories['categories']['other'] ?? [];
    }

    public static function defaultThickness(string $type): int
    {
        self::load();
        return (int)(self::$categories['default_thickness_mm'][$type] ?? 100);
    }

    public static function minThickness(string $type): int
    {
        self::load();
        return (int)(self::$codes['min_thickness_mm'][$type] ?? 50);
    }
    public static function maxThickness(string $type): int
    {
        self::load();
        return (int)(self::$codes['max_thickness_mm'][$type] ?? 500);
    }
    public static function maxUValue(string $type): ?float
    {
        self::load();
        $v = self::$codes['max_u_value_w_m2k'][$type] ?? null;
        return $v === null ? null : (float)$v;
    }

    public static function defaultMaterialFor(string $type): string
    {
        $cs = self::categoriesFor($type);
        return $cs[0] ?? 'concrete_normal';
    }

    public static function fullCatalog(): array
    {
        self::load();
        return [
            'materials'            => self::$materials,
            'categories'           => self::$categories['categories'],
            'default_thickness_mm' => self::$categories['default_thickness_mm'],
            'codes'                => self::$codes,
        ];
    }
}
