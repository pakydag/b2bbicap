<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class B2bProduct extends Model
{
    protected $fillable = ['name', 'slug', 'code', 'b2b_brand_id', 'season', 'description', 'image', 'has_stock', 'is_active', 'price', 'characteristics'];

    protected $casts = [
        'characteristics' => 'array',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($product) {
            if (empty($product->slug) && !empty($product->name)) {
                $product->slug = static::generateUniqueSlug($product->name, $product->id);
            }
        });
    }

    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $baseSlug = \Illuminate\Support\Str::slug($name);
        if (empty($baseSlug)) {
            $baseSlug = 'prodotto';
        }
        $slug = $baseSlug;
        $counter = 1;

        while (static::where('slug', $slug)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public static function normalizeCode(?string $code): string
    {
        if (empty($code)) {
            return '';
        }
        $clean = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $code));
        $prefixes = ['MAGEX', 'MAG', 'EXP', 'SAL', 'SCA', 'SCH', 'SCJ', 'SCP', 'SC'];
        foreach ($prefixes as $prefix) {
            if (str_starts_with($clean, $prefix)) {
                $clean = substr($clean, strlen($prefix));
                break;
            }
        }
        return $clean;
    }

    public static function getPhpCliBinary(): string
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            foreach (['C:\\xampp\\php\\php.exe', 'C:\\php\\php.exe'] as $winCandidate) {
                if (file_exists($winCandidate)) {
                    return $winCandidate;
                }
            }
        }

        if (defined('PHP_BINARY') && !str_contains(PHP_BINARY, 'fpm') && !str_contains(strtolower(PHP_BINARY), 'httpd') && !str_contains(strtolower(PHP_BINARY), 'apache') && file_exists(PHP_BINARY)) {
            return PHP_BINARY;
        }
        foreach (['/usr/bin/php', '/usr/bin/php8.3', '/usr/bin/php8.4', '/usr/bin/php8.2', '/usr/bin/php8.1', '/usr/local/bin/php'] as $candidate) {
            if (file_exists($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        return 'php';
    }

    public static function triggerAsyncSync(bool $force = false): void
    {
        $forceFlag = $force ? ' --force' : '';
        $phpBinary = self::getPhpCliBinary();
        $artisan = base_path('artisan');

        try {
            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                pclose(popen("start /B \"\" \"{$phpBinary}\" \"{$artisan}\" b2b:sync-giacenze{$forceFlag} > NUL 2>&1", "r"));
            } else {
                exec("\"{$phpBinary}\" \"{$artisan}\" b2b:sync-giacenze{$forceFlag} > /dev/null 2>&1 &");
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[AsyncSync] Errore avvio sync giacenze in background: " . $e->getMessage());
        }
    }

    public function getImageUrlAttribute(): string
    {
        if (empty($this->image)) {
            return asset('storage/logo/logo-bicap.png');
        }

        if (\Illuminate\Support\Str::startsWith($this->image, ['http://', 'https://'])) {
            return $this->image;
        }

        if (file_exists(public_path('storage/' . $this->image))) {
            return asset('storage/' . $this->image);
        }

        if (file_exists(public_path($this->image))) {
            return asset($this->image);
        }

        return asset('storage/' . $this->image);
    }

    /**
     * Restituisce il prezzo al pubblico con IVA per l'e-commerce (/sito),
     * letto dalla colonna "PREZZO CON IVA" del Google Sheet salvata in characteristics.
     * Se non valorizzato, effettua fallback sul prezzo B2B.
     */
    public function getEcommercePriceAttribute(): float
    {
        $c = $this->characteristics ?? [];
        $raw = $c['PREZZO CON IVA'] ?? ($c['prezzo-con-iva'] ?? null);
        if ($raw !== null && $raw !== '') {
            if (is_numeric($raw)) {
                $val = (float) $raw;
            } else {
                $val = (float) str_replace(',', '.', preg_replace('/[^\d.,]/', '', (string) $raw));
            }
            if ($val > 0) {
                return $val;
            }
        }

        return (float) ($this->price ?? 0);
    }

    /**
     * Restituisce la descrizione localizzata in base alla lingua corrente (IT / EN).
     */
    public function getLocalizedDescriptionAttribute(): string
    {
        $locale = app()->getLocale();
        if ($locale === 'en') {
            $c = $this->characteristics ?? [];
            if (!empty($c['descrizione-articolo-en'])) {
                return $c['descrizione-articolo-en'];
            }
            if (!empty($c['descrizione-articolo-EN'])) {
                return $c['descrizione-articolo-EN'];
            }
            if (!empty($c['DESCRIZIONE-ARTICOLO-EN'])) {
                return $c['DESCRIZIONE-ARTICOLO-EN'];
            }
        }
        return $this->description ?? '';
    }

    /**
     * Restituisce solo le foto della galleria effettivamente esistenti (esclude 404).
     * Il risultato viene memorizzato in cache per garantire velocità istantanea.
     */
    public function getValidGalleryPhotos(): array
    {
        $cacheKey = "b2b_product_valid_photos_{$this->id}";
        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 86400, function () {
            $c = $this->characteristics ?? [];
            $candidates = [];
            if (!empty($this->image_url)) $candidates[] = $this->image_url;
            if (!empty($c['FOTO-PRINCIPALE-PRODOTTO-WEB'])) $candidates[] = $c['FOTO-PRINCIPALE-PRODOTTO-WEB'];
            for ($i = 1; $i <= 10; $i++) {
                if (!empty($c["FOTO-AGGIUNTIVA-{$i}"])) {
                    $candidates[] = $c["FOTO-AGGIUNTIVA-{$i}"];
                }
            }
            if (!empty($c['FOTO SUOLA'])) $candidates[] = $c['FOTO SUOLA'];
            $candidates = array_values(array_unique(array_filter($candidates)));

            if (empty($candidates)) {
                return !empty($this->image_url) ? [$this->image_url] : [];
            }

            // Validazione rapida in parallelo via curl_multi
            $mh = curl_multi_init();
            $handles = [];
            foreach ($candidates as $url) {
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_NOBODY, true);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 2);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_multi_add_handle($mh, $ch);
                $handles[$url] = $ch;
            }

            $running = null;
            do {
                curl_multi_exec($mh, $running);
                curl_multi_select($mh);
            } while ($running > 0);

            $valid = [];
            foreach ($handles as $url => $ch) {
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code >= 200 && $code < 400) {
                    $valid[] = $url;
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);

            return !empty($valid) ? $valid : (!empty($this->image_url) ? [$this->image_url] : []);
        });
    }

    /**
     * Restituisce la descrizione estesa HTML localizzata (IT / EN).
     */
    public function getLocalizedExtendedHtmlAttribute(): ?string
    {
        $locale = app()->getLocale();
        $c = $this->characteristics ?? [];
        if ($locale === 'en') {
            return $c['DESCRIZIONE ESTESA HTML EN'] ?? $c['DESCRIZIONE ESTESA HTML IT'] ?? null;
        }
        return $c['DESCRIZIONE ESTESA HTML IT'] ?? $c['DESCRIZIONE ESTESA HTML EN'] ?? null;
    }

    public function brand()
    {
        return $this->belongsTo(B2bBrand::class, 'b2b_brand_id');
    }

    public function variants()
    {
        return $this->hasMany(B2bProductVariant::class, 'b2b_product_id');
    }

    public function priceListItems()
    {
        return $this->hasMany(B2bPriceListItem::class, 'b2b_product_id');
    }

    /**
     * Ritorna i dettagli del prezzo calcolato per un dato cliente e quantità.
     */
    public function getPriceDetailsForCustomer($customer, int $quantity = 1): array
    {
        $basePrice = (float) $this->price;
        $result = [
            'unit_price' => $basePrice,
            'original_price' => $basePrice,
            'discount_type' => null,
            'discount_value' => 0,
            'discount_2' => null,
            'discount_3' => null,
            'tier' => null,
            'is_product_exception' => false,
            'price_list' => null,
            'price_list_name' => null,
            'rule_summary' => null,
        ];

        if (!$customer) {
            return $result;
        }

        $priceListId = $customer->b2b_price_list_id;
        if (!$priceListId) {
            return $result;
        }

        $priceList = B2bPriceList::find($priceListId);
        if (!$priceList) {
            return $result;
        }

        $result['price_list'] = $priceList;
        $result['price_list_name'] = $priceList->name;

        // 1. Cerca prima fascia specifica valida per questo prodotto (con discount_value > 0)
        $tier = B2bPriceListItem::where('b2b_price_list_id', $priceList->id)
            ->where('b2b_product_id', $this->id)
            ->where('min_quantity', '<=', $quantity)
            ->where(function ($q) use ($quantity) {
                $q->whereNull('max_quantity')
                  ->orWhere('max_quantity', '>=', $quantity);
            })
            ->where('discount_value', '>', 0)
            ->orderBy('min_quantity', 'desc')
            ->first();

        $isProductException = false;
        if ($tier) {
            $isProductException = true;
        } else {
            // 2. Se non c'è una fascia specifica valida, cerca la fascia GENERALE per tutti i prodotti (b2b_product_id null)
            $tier = B2bPriceListItem::where('b2b_price_list_id', $priceList->id)
                ->whereNull('b2b_product_id')
                ->where('min_quantity', '<=', $quantity)
                ->where(function ($q) use ($quantity) {
                    $q->whereNull('max_quantity')
                      ->orWhere('max_quantity', '>=', $quantity);
                })
                ->where('discount_value', '>', 0)
                ->orderBy('min_quantity', 'desc')
                ->first();
        }

        if ($tier) {
            $result['tier'] = $tier;
            $result['is_product_exception'] = $isProductException;
            $result['rule_summary'] = $tier->rule_summary;
            $result['discount_type'] = $tier->discount_type;
            $result['discount_value'] = (float) $tier->discount_value;
            $result['discount_2'] = $tier->discount_2 ? (float) $tier->discount_2 : null;
            $result['discount_3'] = $tier->discount_3 ? (float) $tier->discount_3 : null;
            $result['unit_price'] = $tier->calculateUnitPrice($basePrice);
        } elseif ($priceList->general_discount_percent > 0) {
            $result['discount_type'] = 'percentage';
            $result['discount_value'] = (float) $priceList->general_discount_percent;
            $result['rule_summary'] = 'Sconto Listino: -' . floatval($priceList->general_discount_percent) . '%';
            $discountAmount = $basePrice * ($priceList->general_discount_percent / 100);
            $result['unit_price'] = max(0, round($basePrice - $discountAmount, 2));
        }

        return $result;
    }
}
