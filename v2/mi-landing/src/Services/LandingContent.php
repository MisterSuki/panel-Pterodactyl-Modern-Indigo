<?php

declare(strict_types=1);

namespace ModernIndigo\Landing\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * What the home page shows to visitors who are not signed in, as on 1.x: the texts the administration wrote (Admin >
 * Home page), or the default ones of the language files.
 */
class LandingContent
{
    /** The icons a block of the page can have (drawn by the view). */
    public const array ICONS = ['server', 'bolt', 'shield', 'headset', 'globe', 'database', 'star', 'users', 'gamepad', 'cloud'];

    public const int MAX_FEATURES = 6;

    public const int MAX_FAQ = 8;

    /** The longest each text can be. */
    private const array LIMITS = [
        'title' => 120, 'subtitle' => 300,
        'features_title' => 80, 'about_title' => 80, 'about_text' => 2000, 'offers_title' => 80, 'footer_text' => 200,
        'games_title' => 80, 'faq_title' => 80,
    ];

    /** The fields that are texts, in the order of the page. */
    public const array TEXTS = ['title', 'subtitle', 'features_title', 'games_title', 'about_title', 'about_text', 'offers_title', 'faq_title', 'footer_text'];

    private ?ExtensionSettings $store = null;

    public function __construct(?ExtensionSettings $store = null)
    {
        $this->store = $store;
    }

    /** Whether visitors see this page. When it is off they are sent to the sign-in page. */
    public function enabled(): bool
    {
        return (bool) $this->store()->get('enabled', true);
    }

    public function setEnabled(bool $enabled): void
    {
        $this->store()->set('enabled', $enabled);
    }

    /**
     * Everything the page shows: what the administration wrote, or the default.
     *
     * @return array<string, mixed>
     */
    public function get(?string $locale = null): array
    {
        $saved = $this->saved();
        $defaults = $this->defaults($locale);

        $content = [];
        foreach (self::TEXTS as $key) {
            $content[$key] = array_key_exists($key, $saved) ? (string) $saved[$key] : $defaults[$key];
        }
        // The sign-in and registration buttons are always the same, so the way in never breaks.
        foreach (['cta_primary_text', 'cta_secondary_text'] as $key) {
            $content[$key] = $defaults[$key];
        }
        $content['features'] = is_array($saved['features'] ?? null) ? $saved['features'] : $defaults['features'];
        $content['faq'] = is_array($saved['faq'] ?? null) ? $saved['faq'] : $defaults['faq'];
        $content['show_offers'] = (bool) ($saved['show_offers'] ?? true);
        $content['show_stats'] = (bool) ($saved['show_stats'] ?? true);

        return $content;
    }

    /**
     * Keeps what the administration sent, after cleaning it: only texts, and icons of the list.
     *
     * @param array<string, mixed> $input
     */
    public function save(array $input): void
    {
        $saved = [];
        foreach (self::TEXTS as $key) {
            $saved[$key] = mb_substr(trim(str_replace("\r\n", "\n", $this->text($input[$key] ?? ''))), 0, self::LIMITS[$key]);
        }

        $features = [];
        foreach (array_slice(array_values(is_array($input['features'] ?? null) ? $input['features'] : []), 0, self::MAX_FEATURES) as $feature) {
            if (! is_array($feature)) {
                continue;
            }
            $title = mb_substr(trim($this->text($feature['title'] ?? '')), 0, 60);
            if ($title === '') {
                continue;
            }
            $icon = $this->text($feature['icon'] ?? '');
            $features[] = [
                'icon' => in_array($icon, self::ICONS, true) ? $icon : 'star',
                'title' => $title,
                'text' => mb_substr(trim($this->text($feature['text'] ?? '')), 0, 240),
            ];
        }
        $saved['features'] = $features;

        $faq = [];
        foreach (array_slice(array_values(is_array($input['faq'] ?? null) ? $input['faq'] : []), 0, self::MAX_FAQ) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $question = mb_substr(trim($this->text($item['q'] ?? '')), 0, 160);
            $answer = mb_substr(trim(str_replace("\r\n", "\n", $this->text($item['a'] ?? ''))), 0, 600);
            if ($question !== '' && $answer !== '') {
                $faq[] = ['q' => $question, 'a' => $answer];
            }
        }
        $saved['faq'] = $faq;
        $saved['show_offers'] = (bool) ($input['show_offers'] ?? false);
        $saved['show_stats'] = (bool) ($input['show_stats'] ?? false);

        $this->store()->set('content', $saved);
    }

    /** Goes back to the texts of the language files. */
    public function reset(): void
    {
        $this->store()->forget('content');
    }

    /** @return array<string, mixed> */
    private function saved(): array
    {
        $saved = $this->store()->get('content');

        return is_array($saved) ? $saved : [];
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function store(): ExtensionSettings
    {
        return $this->store ??= Extensions::settings('mi-landing');
    }

    /** @return array<string, mixed> */
    private function defaults(?string $locale): array
    {
        $t = fn (string $key): string => (string) trans('ext-mi-landing::landing.'.$key, [], $locale);

        return [
            'title' => $t('title'),
            'subtitle' => $t('subtitle'),
            'cta_primary_text' => $t('cta_primary_text'),
            'cta_secondary_text' => $t('cta_secondary_text'),
            'features_title' => $t('features_title'),
            'about_title' => '',
            'about_text' => '',
            'offers_title' => $t('offers_title'),
            'games_title' => $t('games_title'),
            'faq_title' => $t('faq_title'),
            'footer_text' => '',
            'faq' => array_map(fn (string $key): array => [
                'q' => $t('faq.'.$key.'.q'),
                'a' => $t('faq.'.$key.'.a'),
            ], ['delivery', 'payment', 'upgrade', 'backups']),
            'features' => array_map(fn (array $feature): array => [
                'icon' => $feature[0],
                'title' => $t('features.'.$feature[1].'.title'),
                'text' => $t('features.'.$feature[1].'.text'),
            ], [['bolt', 'speed'], ['server', 'console'], ['shield', 'backups'], ['headset', 'support']]),
        ];
    }
}
