<?php

declare(strict_types=1);

namespace ModernIndigo\Landing\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettingFiles;
use Throwable;

/**
 * Everything the home page needs: the content, the offers of the shop (mi-shop), how many servers the panel hosts, the
 * logo and the accent colour of the Modern Indigo theme, and the texts in the language of the visitor.
 */
class LandingPage
{
    /** The accent colours of the theme (data-mi-accent), as on 1.x. */
    private const array ACCENTS = [
        'blue' => '#0a84ff', 'indigo' => '#5e5ce6', 'purple' => '#bf5af2', 'pink' => '#ff375f', 'red' => '#ff453a',
        'orange' => '#ff9f0a', 'green' => '#30d158', 'teal' => '#30b0c7', 'graphite' => '#8e8e93',
    ];

    public function __construct(private readonly LandingContent $content) {}

    /** @return array<string, mixed> */
    public function data(Request $request): array
    {
        $locale = $this->locale();
        $content = $this->content->get($locale);
        [$offers, $games] = $content['show_offers'] ? $this->offers() : [[], []];
        $phrases = trans('ext-mi-landing::phrases', [], $locale);

        return [
            'locale' => $locale,
            'name' => (string) config('app.name', 'Pterodactyl'),
            'content' => $content,
            'offers' => $offers,
            'games' => $games,
            'stats' => $content['show_stats'] ? $this->stats() : null,
            'registration' => $this->registration(),
            'signedIn' => $request->user() !== null,
            'shop' => $this->shopEnabled(),
            'logo' => $this->logo(),
            'accent' => $this->accent(),
            'host' => $request->getHost(),
            'phrases' => is_array($phrases) ? $phrases : [],
        ];
    }

    /** The language of the page: the one the panel chose for this visitor (fr or en). */
    public function locale(): string
    {
        return str_starts_with(app()->getLocale(), 'fr') ? 'fr' : 'en';
    }

    /** Whether people can create an account (mi-account). */
    public function registration(): bool
    {
        return (bool) $this->setting('mi-account', 'registration', false);
    }

    private function shopEnabled(): bool
    {
        return (bool) $this->setting('mi-shop', 'enabled', false) && Schema::hasTable('shop_offers');
    }

    /**
     * The offers put forward (six at most, "Popular" first) and one card per category or game with its price "from".
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function offers(): array
    {
        if (! $this->shopEnabled()) {
            return [[], []];
        }
        try {
            $currency = mb_strtoupper((string) $this->setting('mi-shop', 'currency', 'EUR'));
            $currency = preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : 'EUR';
            $hasCategories = Schema::hasTable('shop_categories');
            $rows = DB::table('shop_offers')
                ->leftJoin('eggs', 'eggs.id', '=', 'shop_offers.egg_id')
                ->when($hasCategories, fn ($query) => $query->leftJoin('shop_categories', 'shop_categories.id', '=', 'shop_offers.category_id'))
                ->where('shop_offers.enabled', true)
                ->orderBy('shop_offers.position')->orderBy('shop_offers.price_cents')
                ->select(array_merge(['shop_offers.*', 'eggs.name as egg_name', 'eggs.features as egg_features'], $hasCategories ? ['shop_categories.name as category_name'] : []))
                ->limit(200)->get();
        } catch (Throwable) {
            return [[], []];
        }

        $price = fn (int $cents): string => number_format($cents / 100, 2, '.', '').' '.$currency;
        $monthly = fn (object $offer): bool => $offer->duration_days >= 28 && $offer->duration_days <= 31;

        $games = $rows->groupBy(fn (object $offer): string => (string) ($offer->category_name ?? $offer->egg_name ?? '-'))
            ->map(function ($list, $name) use ($price, $monthly): array {
                $cheapest = $list->sortBy('price_cents')->first();

                return [
                    'name' => (string) $name,
                    'game' => self::game($cheapest),
                    'from' => $price((int) $cheapest->price_cents),
                    'monthly' => $monthly($cheapest),
                    'days' => (int) $cheapest->duration_days,
                    'count' => $list->count(),
                    'memory_min' => (int) $list->min('memory'),
                    'memory_max' => (int) $list->max('memory'),
                ];
            })->values()->take(8)->all();

        $offers = $rows->sortBy(fn (object $offer): int => $offer->featured ? 0 : 1)->take(6)
            ->map(fn (object $offer): array => [
                'name' => (string) $offer->name,
                'description' => $offer->description,
                'price' => $price((int) $offer->price_cents),
                'days' => (int) $offer->duration_days,
                'monthly' => $monthly($offer),
                'memory' => (int) $offer->memory,
                'disk' => (int) $offer->disk,
                'cpu' => (int) $offer->cpu,
                'featured' => (bool) $offer->featured,
                'game' => self::game($offer),
                'available' => $offer->stock === null || (int) $offer->stock > 0,
            ])->values()->all();

        return [$offers, $games];
    }

    /** The kind of game of an offer, for its icon and colours (as OfferGame of mi-shop). */
    public static function game(object $offer): string
    {
        $features = json_decode((string) ($offer->egg_features ?? ''), true);
        $features = is_array($features) ? $features : [];
        if (in_array('web', $features, true)) {
            return 'website';
        }
        if (in_array('mini_vps', $features, true)) {
            return 'linux';
        }
        if (in_array('eula', $features, true) || in_array('java_version', $features, true)) {
            return 'minecraft';
        }
        $name = mb_strtolower((string) ($offer->egg_name ?? ''));

        return match (true) {
            str_contains($name, 'minecraft') || str_contains($name, 'paper') || str_contains($name, 'forge') => 'minecraft',
            str_contains($name, 'fivem') || str_contains($name, 'redm') => 'fivem',
            str_contains($name, 'rust') || str_contains($name, 'ark') || str_contains($name, 'valheim') => 'survival',
            str_contains($name, 'bot') || str_contains($name, 'node') || str_contains($name, 'python') => 'bot',
            default => 'game',
        };
    }

    /**
     * How many servers the panel hosts, kept five minutes.
     *
     * @return array{servers: int}
     */
    private function stats(): array
    {
        return Cache::remember('mi-landing:stats', 300, function (): array {
            try {
                return ['servers' => (int) DB::table('servers')->count()];
            } catch (Throwable) {
                return ['servers' => 0];
            }
        });
    }

    /** The logo chosen for the theme (Admin > Themes), or none. */
    private function logo(): ?string
    {
        $value = $this->setting('modern-indigo', 'theme.logo');
        if (! is_string($value) || $value === '') {
            return null;
        }
        if (str_starts_with($value, '/') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return preg_match('/^[a-f0-9]{40}\.[a-z0-9]{2,5}$/', $value) === 1 ? ExtensionSettingFiles::url('modern-indigo', $value) : null;
    }

    /**
     * The accent colour of the theme, in the five shades the page uses (red green blue, for rgb()).
     *
     * @return array<int, string>
     */
    public function accent(): array
    {
        $chosen = $this->setting('modern-indigo', 'theme.accent', 'blue');
        $hex = self::ACCENTS[is_string($chosen) ? $chosen : 'blue'] ?? self::ACCENTS['blue'];
        $rgb = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $mix = fn (array $with, float $amount): string => implode(' ', array_map(fn (int|float $c, int $w): int => (int) round($c + ($w - $c) * $amount), $rgb, $with));

        return [
            200 => $mix([255, 255, 255], 0.55),
            300 => $mix([255, 255, 255], 0.35),
            400 => $mix([255, 255, 255], 0.15),
            500 => implode(' ', $rgb),
            600 => $mix([0, 0, 0], 0.12),
        ];
    }

    private function setting(string $extension, string $key, mixed $default = null): mixed
    {
        try {
            return Extensions::settings($extension)->get($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }
}
