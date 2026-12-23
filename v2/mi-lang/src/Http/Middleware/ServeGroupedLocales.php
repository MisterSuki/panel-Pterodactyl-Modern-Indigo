<?php

declare(strict_types=1);

namespace ModernIndigo\Lang\Http\Middleware;

use Closure;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Translation\Translator;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * Answers the translation requests that ask for several languages or namespaces at once.
 *
 * The dashboard of Pterodactyl 2 loads its translations with i18next's multi-load backend: in any language but English
 * it asks for the language and English together (`locale=fr+en`), which the panel's own /locales/locale.json refuses
 * (its rules take one language). Every extension then shows its keys instead of its texts. This answers those requests
 * the way the panel answers a single one, and leaves every other request to the panel.
 */
class ServeGroupedLocales
{
    private const string LOCALE = '/^[a-z][a-z]$/D';

    private const string NAMESPACE = '/^(?:[a-z]{1,191}|ext-[a-z][a-z0-9-]{0,47}::[a-z][a-z0-9_-]{0,63})$/D';

    private const string REVISION = '/^[a-f0-9]{32}$/D';

    public function __construct(private readonly Translator $translator) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->path() !== 'locales/locale.json') {
            return $next($request);
        }

        // "+" in a query string reads as a space.
        $locales = $this->split($request->query('locale'));
        $namespaces = $this->split($request->query('namespace'));
        $revision = $request->query('revision');

        $grouped = count($locales) > 1 || count($namespaces) > 1;
        $valid = $locales !== [] && $namespaces !== []
            && count($locales) <= 4 && count($namespaces) <= 32
            && array_all($locales, fn (string $locale): bool => preg_match(self::LOCALE, $locale) === 1)
            && array_all($namespaces, fn (string $namespace): bool => preg_match(self::NAMESPACE, $namespace) === 1)
            && ($revision === null || (is_string($revision) && preg_match(self::REVISION, $revision) === 1));

        if (! $grouped || ! $valid) {
            return $next($request);
        }

        $loader = $this->translator->getLoader();
        $response = [];
        $extension = false;
        foreach ($locales as $locale) {
            foreach ($namespaces as $namespace) {
                $response[$locale][$namespace] = $this->i18n($this->load($loader, $locale, $namespace));
                $extension = $extension || str_contains($namespace, '::');
            }
        }

        // As the panel does: cached for an hour, except an extension's translations with no revision in the URL.
        $json = new JsonResponse($response, 200, [
            'Cache-Control' => $extension && $revision === null ? 'no-cache' : 'public, max-age=3600, stale-while-revalidate=86400',
        ]);
        $json->setEtag(hash('sha256', json_encode($response, JSON_THROW_ON_ERROR)));
        $json->isNotModified($request);

        return $json;
    }

    /** @return list<string> */
    private function split(mixed $value): array
    {
        if (! is_string($value) || mb_strlen($value) > 4096) {
            return [];
        }

        return array_values(array_filter(preg_split('/[\s+]+/', $value) ?: [], fn (string $part): bool => $part !== ''));
    }

    /** @return array<mixed> */
    private function load(Loader $loader, string $locale, string $namespace): array
    {
        $segments = explode('::', $namespace, 2);

        return count($segments) === 2 ? $loader->load($locale, $segments[1], $segments[0]) : $loader->load($locale, $namespace);
    }

    /**
     * Laravel's ":name" placeholders become the "{{name}}" of i18next, as the panel's LocaleController does.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function i18n(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->i18n($value);
            } else {
                if (! is_string($value)) {
                    throw new UnexpectedValueException('Translation leaves must be strings.');
                }
                $data[$key] = preg_replace('/:([\w.-]+\w)([^\w:]?|$)/m', '{{$1}}$2', $value);
            }
        }

        return $data;
    }
}
